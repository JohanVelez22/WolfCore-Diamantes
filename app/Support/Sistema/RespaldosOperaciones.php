<?php

namespace App\Support\Sistema;

use App\Services\Sistema\RespaldosService;
use Exception;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Copias de seguridad, parte que ESCRIBE de application/libraries/Respaldos.php (Proyectodiamantes 3.9.0): crear
 * (pg_dump con la instantánea de la aplicación y comprimido de fotos y planos), verificar (SHA-256 y pg_restore --list),
 * eliminar, aplicar la retención, probar la restauración en una base NUEVA "<base>_verif_<AAAAMMDDhhmmss>" y borrar esa
 * base. Mismos mensajes, columnas de dipei.respaldo y bloqueo (archivo + pg_try_advisory_lock) que CodeIgniter: un
 * respaldo de una aplicación bloquea el de la otra.
 *
 * Seguridad: la contraseña va solo en PGPASSWORD (nunca en argumentos); los programas se ejecutan sin shell; los
 * archivos solo se tocan dentro de BACKUP_DIR (Respaldos::ruta); solo se borra una base que se llame
 * "<base>_verif_<14 dígitos>", registrada en dipei.respaldo y distinta de la base en uso.
 */
class RespaldosOperaciones
{
    /** Clave del bloqueo de PostgreSQL compartido con CodeIgniter (Respaldos::CLAVE_BLOQUEO). */
    public const CLAVE_BLOQUEO = 20261107;

    /** Carpetas (relativas a la raíz pública de CodeIgniter) que van en el comprimido, y las que se excluyen. */
    private const CARPETAS = ['public/imagen', 'public/planos'];

    private const EXCLUIR = ['public/imagen/temp'];

    /** @var resource|null */
    private $bloqueo = null;

    public function __construct(private Respaldos $respaldos, private RespaldosService $registro) {}

    /**
     * problemas() de CodeIgniter para escribir: además de lo de solo lectura, crea BACKUP_DIR si falta y deja en ella el
     * .htaccess y el index.html de bloqueo.
     *
     * @return list<string>
     */
    public function prepararCarpeta(): array
    {
        $dir = $this->respaldos->dir();
        if ($dir !== '' && preg_match('#^([A-Za-z]:/|//|/)#', $dir) && ! is_dir($dir) && ! @mkdir($dir, 0750, true)) {
            return ['No se pudo crear la carpeta BACKUP_DIR.'];
        }
        $problemas = $this->respaldos->problemas();
        if ($dir !== '' && is_dir($dir)) {
            if (! is_file($dir.'/.htaccess')) {
                @file_put_contents($dir.'/.htaccess', "# Respaldos de WolfCore Diamantes: nunca se sirven por la web\nRequire all denied\nDeny from all\n");
            }
            if (! is_file($dir.'/index.html')) {
                @file_put_contents($dir.'/index.html', '');
            }
        }

        return $problemas;
    }

    // ------------------------------------------------------------------ crear

    /**
     * Crea un respaldo. $tipo MANUAL o AUTOMATICO; $archivos incluye fotos y planos (null = según BACKUP_INCLUIR_ARCHIVOS).
     *
     * @return array{ok: bool, mensaje: string, id: int|null}
     */
    public function crear(string $tipo, ?bool $archivos = null, ?int $usuarioId = null, ?string $ip = null): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        $problemas = $this->prepararCarpeta();
        if ($problemas) {
            $id = null;
            if ($tipo === 'AUTOMATICO') {
                $id = $this->registro->crear(['respaldo_tipo' => 'AUTOMATICO', 'respaldo_estado' => 'ERROR',
                    'respaldo_base' => $this->conexion()['base'], 'respaldo_mensaje' => implode(' ', $problemas)]);
            }
            Log::error('Respaldo no creado: '.implode(' ', $problemas));

            return ['ok' => false, 'mensaje' => implode(' ', $problemas), 'id' => $id];
        }
        if (! $this->bloquear()) {
            return ['ok' => false, 'mensaje' => 'Ya hay una copia de seguridad en curso. Espere a que termine.', 'id' => null];
        }
        $this->registro->cerrarInterrumpidos();
        $cfg = $this->respaldos->config();
        if ($archivos === null) {
            $modo = $cfg['incluir_archivos'];
            $archivos = $modo === '1' || $modo === 'si' || ($modo === 'semanal' && ! $this->registro->hayArchivosDesde(7));
        }
        $con = $this->conexion();
        $inicio = microtime(true);
        $baseArchivo = 'wolfcore_'.preg_replace('/[^A-Za-z0-9_]/', '_', $con['base']).'_'.date('Ymd_His').'_'.($tipo === 'AUTOMATICO' ? 'auto' : 'manual');
        $id = $this->registro->crear([
            'respaldo_tipo' => $tipo === 'AUTOMATICO' ? 'AUTOMATICO' : 'MANUAL',
            'respaldo_estado' => 'EN_CURSO',
            'respaldo_base' => $con['base'],
            'respaldo_esquema' => $cfg['esquema'] !== '' ? $cfg['esquema'] : null,
            'fk_usuario' => $usuarioId ?: null,
            'respaldo_ip' => $ip ? mb_substr($ip, 0, 45) : null,
        ]);
        $avisos = [];
        try {
            $bd = $this->volcar($baseArchivo.'.dump');
            $datos = [
                'respaldo_archivo' => $baseArchivo.'.dump',
                'respaldo_tamano' => $bd['tamano'],
                'respaldo_sha256' => $bd['sha256'],
                'respaldo_conteos' => json_encode($bd['conteos']),
                'respaldo_pg_version' => mb_substr($bd['version'], 0, 80),
            ];
            if ($archivos) {
                $zip = $this->comprimirArchivos($baseArchivo.'_archivos.zip');
                if ($zip['ok']) {
                    $datos['respaldo_archivos'] = $baseArchivo.'_archivos.zip';
                    $datos['respaldo_archivos_tamano'] = $zip['tamano'];
                    $datos['respaldo_archivos_sha256'] = $zip['sha256'];
                    $datos['respaldo_archivos_cuenta'] = $zip['cuenta'];
                } else {
                    $avisos[] = 'La base quedó respaldada, pero no las fotos y planos: '.$zip['mensaje'];
                }
            }
            $datos['respaldo_estado'] = 'OK';
            $datos['respaldo_duracion_ms'] = (int) round((microtime(true) - $inicio) * 1000);
            $datos['respaldo_mensaje'] = $avisos ? implode(' ', $avisos) : null;
            $this->registro->actualizar($id, $datos);
            $v = $this->verificar($id);
            $this->desbloquear();
            $mensaje = 'Copia de seguridad #'.$id.' creada ('.Respaldos::tamano($bd['tamano'])
                .(isset($datos['respaldo_archivos']) ? ' + fotos y planos '.Respaldos::tamano($datos['respaldo_archivos_tamano']) : '')
                .') en '.round($datos['respaldo_duracion_ms'] / 1000, 1).' s. '.$v['mensaje'];
            Log::info('Respaldo '.$id.' creado: '.$datos['respaldo_archivo']);

            return ['ok' => $v['ok'], 'mensaje' => trim($mensaje.' '.implode(' ', $avisos)), 'id' => $id];
        } catch (Exception $e) {
            foreach (['.dump', '.dump.parcial', '_archivos.zip', '_archivos.zip.parcial'] as $sufijo) {
                $ruta = $this->respaldos->ruta($baseArchivo.$sufijo);
                if ($ruta && is_file($ruta)) {
                    @unlink($ruta);
                }
            }
            $this->registro->actualizar($id, [
                'respaldo_estado' => 'ERROR',
                'respaldo_mensaje' => $this->limpiarError($e->getMessage()),
                'respaldo_duracion_ms' => (int) round((microtime(true) - $inicio) * 1000),
            ]);
            $this->desbloquear();
            Log::error('Respaldo '.$id.' falló: '.$this->limpiarError($e->getMessage()));

            return ['ok' => false, 'mensaje' => 'No se pudo crear la copia de seguridad #'.$id.': '.$this->limpiarError($e->getMessage()), 'id' => $id];
        }
    }

    /**
     * pg_dump -Fc con la instantánea de una transacción REPEATABLE READ de la aplicación, en la que se cuentan las filas:
     * los conteos son exactamente los del archivo. Escribe "<archivo>.parcial" y lo renombra al terminar bien.
     *
     * @return array{tamano: int, sha256: string, conteos: array<string, int>, version: string}
     */
    private function volcar(string $nombre): array
    {
        $pgDump = $this->respaldos->binario('pg_dump');
        $destino = (string) $this->respaldos->ruta($nombre);
        $parcial = (string) $this->respaldos->ruta($nombre.'.parcial');
        $pdo = DB::connection()->getPdo();
        $version = (string) $pdo->query('SELECT version()')->fetchColumn();
        $esquema = $this->respaldos->config()['esquema'];
        $pdo->exec('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
        try {
            $snapshot = (string) $pdo->query('SELECT pg_export_snapshot()')->fetchColumn();
            $conteos = $this->contarFilas($pdo, $esquema);
            $args = array_merge([(string) $pgDump], $this->argsConexion(), ['--format=custom', '--compress=6', '--snapshot='.$snapshot, '--file='.$parcial]);
            if ($esquema !== '') {
                $args[] = '--schema='.$esquema;
            }
            $r = $this->ejecutar($args, $this->entornoPg());
            $pdo->exec('COMMIT');
        } catch (Exception $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
        if ($r['codigo'] !== 0 || ! is_file($parcial) || filesize($parcial) === 0) {
            throw new Exception('pg_dump terminó con código '.$r['codigo'].'. '.$r['error']);
        }
        if (! @rename($parcial, $destino)) {
            throw new Exception('No se pudo renombrar el archivo del respaldo.');
        }

        return ['tamano' => (int) filesize($destino), 'sha256' => (string) hash_file('sha256', $destino), 'conteos' => $conteos, 'version' => $version];
    }

    /**
     * Filas por tabla ("esquema.tabla" => n) de las tablas de usuario (o de un esquema) con la conexión recibida.
     *
     * @return array<string, int>
     */
    public function contarFilas(PDO $pdo, string $esquema = ''): array
    {
        $sql = "SELECT table_schema || '.' || table_name AS tabla,
		               (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM %I.%I', table_schema, table_name), false, true, '')))[1]::text::bigint AS filas
		          FROM information_schema.tables
		         WHERE table_type = 'BASE TABLE'
		           AND table_schema NOT IN ('pg_catalog', 'information_schema')
		           AND table_schema NOT LIKE 'pg\\_%'".($esquema !== '' ? ' AND table_schema = ?' : '').'
		         ORDER BY 1';
        $consulta = $pdo->prepare($sql);
        $consulta->execute($esquema !== '' ? [$esquema] : []);
        $filas = [];
        foreach ($consulta->fetchAll(PDO::FETCH_OBJ) as $f) {
            $filas[$f->tabla] = (int) $f->filas;
        }

        return $filas;
    }

    /**
     * Comprime public/imagen y public/planos de CodeIgniter (sin public/imagen/temp); las fotos se guardan sin volver a
     * comprimir.
     *
     * @return array{ok: bool, mensaje?: string, tamano?: int, sha256?: string, cuenta?: int}
     */
    private function comprimirArchivos(string $nombre): array
    {
        if (! class_exists(ZipArchive::class)) {
            return ['ok' => false, 'mensaje' => 'falta la extensión zip de PHP.'];
        }
        $raiz = rtrim(str_replace('\\', '/', (string) config('wolfcore.ruta_publica_ci')), '/').'/';
        $destino = (string) $this->respaldos->ruta($nombre);
        $parcial = (string) $this->respaldos->ruta($nombre.'.parcial');
        $zip = new ZipArchive;
        if ($zip->open($parcial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'mensaje' => 'no se pudo crear el comprimido.'];
        }
        $cuenta = 0;
        $excluir = array_map(fn (string $ex): string => rtrim($raiz.$ex, '/').'/', self::EXCLUIR);
        foreach (self::CARPETAS as $carpeta) {
            $base = $raiz.$carpeta;
            if ($raiz === '/' || ! is_dir($base)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile()) {
                    continue;
                }
                $ruta = str_replace('\\', '/', $f->getPathname());
                foreach ($excluir as $ex) {
                    if (str_starts_with($ruta, $ex)) {
                        continue 2;
                    }
                }
                $interna = $carpeta.'/'.ltrim(substr($ruta, strlen(str_replace('\\', '/', $base))), '/');
                $zip->addFile($f->getPathname(), $interna);
                if (preg_match('/\.(jpe?g|png|gif|webp|zip|pdf)$/i', $interna)) {
                    $zip->setCompressionName($interna, ZipArchive::CM_STORE);
                }
                $cuenta++;
            }
        }
        $zip->setArchiveComment('WolfCore Diamantes - fotos y planos - '.date('Y-m-d H:i:s').' - '.$cuenta.' archivos');
        if (! $zip->close() || ! is_file($parcial) || ! @rename($parcial, $destino)) {
            @unlink($parcial);

            return ['ok' => false, 'mensaje' => 'no se pudo cerrar el comprimido.'];
        }

        return ['ok' => true, 'tamano' => (int) filesize($destino), 'sha256' => (string) hash_file('sha256', $destino), 'cuenta' => $cuenta];
    }

    // ------------------------------------------------------------------ verificar

    /**
     * Verifica un respaldo (archivo, SHA-256, pg_restore --list y el .zip) y guarda el resultado.
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function verificar(mixed $id): array
    {
        @set_time_limit(0);
        $r = $this->registro->obtener($id);
        if (! $r || $r->respaldo_estado !== 'OK') {
            return ['ok' => false, 'mensaje' => 'El respaldo no existe o no tiene archivos.'];
        }
        $fallas = [];
        $objetos = null;
        $ruta = $this->respaldos->ruta((string) $r->respaldo_archivo);
        if (! $ruta || ! is_file($ruta)) {
            $fallas[] = 'No se encuentra el archivo de la base en BACKUP_DIR.';
        } else {
            if (filesize($ruta) != $r->respaldo_tamano || ! hash_equals((string) $r->respaldo_sha256, (string) hash_file('sha256', $ruta))) {
                $fallas[] = 'La suma SHA-256 del archivo de la base no coincide: el archivo cambió o está dañado.';
            }
            $pgRestore = $this->respaldos->binario('pg_restore');
            if ($pgRestore === null) {
                $fallas[] = 'No se encontró pg_restore (PG_RESTORE_PATH).';
            } else {
                $l = $this->ejecutar([$pgRestore, '--list', $ruta]);
                if ($l['codigo'] !== 0) {
                    $fallas[] = 'pg_restore no puede leer el archivo: '.$this->limpiarError($l['error']);
                } else {
                    $objetos = 0;
                    foreach (preg_split('/\r?\n/', $l['salida']) ?: [] as $linea) {
                        if ($linea !== '' && $linea[0] !== ';') {
                            $objetos++;
                        }
                    }
                    if ($objetos === 0) {
                        $fallas[] = 'El archivo no contiene objetos.';
                    }
                }
            }
        }
        if ($r->respaldo_archivos) {
            $z = $this->respaldos->ruta((string) $r->respaldo_archivos);
            if (! $z || ! is_file($z)) {
                $fallas[] = 'No se encuentra el comprimido de fotos y planos.';
            } elseif (! hash_equals((string) $r->respaldo_archivos_sha256, (string) hash_file('sha256', $z))) {
                $fallas[] = 'La suma SHA-256 del comprimido de fotos y planos no coincide.';
            } elseif (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive;
                if ($zip->open($z, ZipArchive::CHECKCONS) !== true) {
                    $fallas[] = 'El comprimido de fotos y planos está dañado.';
                } else {
                    $zip->close();
                }
            }
        }
        $ok = ! $fallas;
        $mensaje = $ok ? 'Verificado: SHA-256 correcta y pg_restore lee '.$objetos.' objetos.' : implode(' ', $fallas);
        $this->registro->actualizar((int) $r->respaldo_id, [
            'verificado_fecha' => date('Y-m-d H:i:s'),
            'verificado_ok' => $ok,
            'verificado_objetos' => $objetos,
            'verificado_mensaje' => $mensaje,
        ]);

        return ['ok' => $ok, 'mensaje' => $mensaje];
    }

    // ------------------------------------------------------------------ retención y eliminar

    /**
     * Elimina los archivos de los respaldos que el plan de retención no conserva.
     *
     * @return array{eliminados: list<int|string>, liberado: int}
     */
    public function retencion(?int $usuarioId = null): array
    {
        $eliminados = [];
        $liberado = 0;
        foreach ($this->respaldos->planRetencion() as $id => $motivo) {
            if ($motivo === null) {
                $r = $this->eliminar($id, 'RETENCION', $usuarioId, true);
                if ($r['ok']) {
                    $eliminados[] = $id;
                    $liberado += $r['liberado'] ?? 0;
                }
            }
        }

        return ['eliminados' => $eliminados, 'liberado' => $liberado];
    }

    /**
     * Borra los archivos de un respaldo y lo marca ELIMINADO (el registro queda). No borra uno marcado «Conservar» ni el
     * último respaldo correcto.
     *
     * @return array{ok: bool, mensaje: string, liberado?: int}
     */
    public function eliminar(mixed $id, string $motivo = 'MANUAL', ?int $usuarioId = null, bool $desdeRetencion = false): array
    {
        $r = $this->registro->obtener($id);
        if (! $r || $r->respaldo_estado !== 'OK') {
            return ['ok' => false, 'mensaje' => 'El respaldo no existe o ya no tiene archivos.'];
        }
        if ($r->respaldo_conservar === 't' && ! $desdeRetencion) {
            return ['ok' => false, 'mensaje' => 'El respaldo está marcado para conservar. Quite la marca antes de eliminarlo.'];
        }
        $ultimo = $this->registro->ultimo(null, 'OK');
        if ($ultimo && (int) $ultimo->respaldo_id === (int) $r->respaldo_id) {
            return ['ok' => false, 'mensaje' => 'Es el último respaldo correcto: no se elimina. Cree uno nuevo antes.'];
        }
        $liberado = 0;
        foreach ([$r->respaldo_archivo, $r->respaldo_archivos] as $nombre) {
            if (! $nombre) {
                continue;
            }
            $ruta = $this->respaldos->ruta((string) $nombre);
            if ($ruta && is_file($ruta)) {
                $liberado += (int) filesize($ruta);
                if (! @unlink($ruta)) {
                    return ['ok' => false, 'mensaje' => 'No se pudo borrar '.$nombre.'.'];
                }
            }
        }
        $this->registro->actualizar((int) $r->respaldo_id, [
            'respaldo_estado' => 'ELIMINADO',
            'eliminado_fecha' => date('Y-m-d H:i:s'),
            'eliminado_motivo' => $motivo === 'RETENCION' ? 'RETENCION' : 'MANUAL',
            'eliminado_por' => $usuarioId ?: null,
        ]);

        return ['ok' => true, 'mensaje' => 'Respaldo #'.$id.' eliminado ('.Respaldos::tamano($liberado).' liberados).', 'liberado' => $liberado];
    }

    // ------------------------------------------------------------------ restaurar en una base de verificación

    /**
     * Restaura el respaldo en una base NUEVA y compara las filas de cada tabla con las contadas al crearlo. La base en
     * uso no se toca. Requiere CREATEDB.
     *
     * @return array{ok: bool, mensaje: string, base?: string, detalle?: array<string, mixed>}
     */
    public function restaurarPrueba(mixed $id, ?int $usuarioId = null, bool $borrar = false): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        $v = $this->verificar($id);
        if (! $v['ok']) {
            return ['ok' => false, 'mensaje' => 'No se restaura un respaldo que no pasa la verificación: '.$v['mensaje']];
        }
        $r = $this->registro->obtener($id);
        $pgRestore = (string) $this->respaldos->binario('pg_restore');
        $nueva = substr((string) preg_replace('/[^a-z0-9_]/', '_', strtolower((string) $r->respaldo_base)), 0, 40).'_verif_'.date('YmdHis');
        $inicio = microtime(true);
        try {
            DB::connection()->getPdo()->exec('CREATE DATABASE "'.$nueva.'" TEMPLATE template0');
        } catch (Exception $e) {
            return ['ok' => false, 'mensaje' => 'No se pudo crear la base de verificación (¿el usuario de la base tiene permiso CREATEDB?): '
                .$this->limpiarError($e->getMessage()).' Use el comando manual que se muestra en la pantalla.'];
        }
        $this->registro->actualizar((int) $r->respaldo_id, ['restaurado_base' => $nueva, 'restaurado_fecha' => date('Y-m-d H:i:s'),
            'restaurado_ok' => null, 'restaurado_detalle' => null, 'restaurado_base_borrada' => null]);
        $args = array_merge([$pgRestore], $this->argsConexion($nueva), ['--no-owner', '--no-privileges', (string) $this->respaldos->ruta((string) $r->respaldo_archivo)]);
        $res = $this->ejecutar($args, $this->entornoPg());
        $conteos = [];
        $errorConteo = null;
        try {
            $c = $this->conexion();
            $otra = new PDO('pgsql:host='.$c['host'].';port='.$c['port'].';dbname='.$nueva, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $conteos = $this->contarFilas($otra, (string) $r->respaldo_esquema);
            $otra = null;
        } catch (Exception $e) {
            $errorConteo = 'No se pudo conectar a la base de verificación.';
        }
        $esperado = json_decode((string) $r->respaldo_conteos, true) ?: [];
        $diferentes = $faltan = [];
        foreach ($esperado as $tabla => $n) {
            if (! array_key_exists($tabla, $conteos)) {
                $faltan[] = $tabla;
            } elseif ((int) $conteos[$tabla] !== (int) $n) {
                $diferentes[] = ['tabla' => $tabla, 'respaldo' => (int) $n, 'restaurada' => (int) $conteos[$tabla]];
            }
        }
        $erroresRestore = 0;
        if (preg_match('/errors ignored on restore: (\d+)/i', $res['error'], $mm) || preg_match('/errores ignorados durante la restauraci\S+n: (\d+)/iu', $res['error'], $mm)) {
            $erroresRestore = (int) $mm[1];
        }
        $ok = $errorConteo === null && ! $diferentes && ! $faltan && count($esperado) > 0 && ($res['codigo'] === 0 || $erroresRestore === 0);
        $detalle = [
            'tablas' => count($esperado),
            'iguales' => count($esperado) - count($diferentes) - count($faltan),
            'filas' => array_sum($esperado),
            'diferentes' => $diferentes,
            'faltan' => $faltan,
            'codigo' => $res['codigo'],
            'avisos' => $res['codigo'] !== 0 ? $this->limpiarError($res['error']) : '',
            'error' => $errorConteo,
            'segundos' => round(microtime(true) - $inicio, 1),
        ];
        $this->registro->actualizar((int) $r->respaldo_id, ['restaurado_ok' => $ok, 'restaurado_detalle' => json_encode($detalle)]);
        $mensaje = $ok
            ? 'Restaurado en la base '.$nueva.' en '.$detalle['segundos'].' s: '.$detalle['tablas'].' tablas y '.number_format($detalle['filas'], 0, ',', '.').' filas iguales al respaldo.'
            : 'La restauración en '.$nueva.' no coincide con el respaldo: '.count($diferentes).' tablas con otra cantidad de filas, '.count($faltan).' faltantes'
                .($errorConteo ? ', '.$errorConteo : '').($detalle['avisos'] ? '. pg_restore: '.mb_substr($detalle['avisos'], 0, 300) : '').'.';
        if ($borrar) {
            $mensaje .= ' '.$this->borrarBaseVerificacion($id)['mensaje'];
        }

        return ['ok' => $ok, 'mensaje' => $mensaje, 'base' => $nueva, 'detalle' => $detalle];
    }

    /**
     * Borra la base de verificación de un respaldo: solo una registrada por una restauración de prueba, con el patrón
     * "<base>_verif_<14 dígitos>" y distinta de la base en uso. Nunca otra base.
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function borrarBaseVerificacion(mixed $id): array
    {
        $r = $this->registro->obtener($id);
        if (! $r || ! $r->restaurado_base || $r->restaurado_base_borrada) {
            return ['ok' => false, 'mensaje' => 'No hay una base de verificación pendiente para este respaldo.'];
        }
        $nombre = (string) $r->restaurado_base;
        if (! preg_match('/^[a-z0-9_]{1,40}_verif_\d{14}$/', $nombre) || $nombre === $this->conexion()['base']) {
            return ['ok' => false, 'mensaje' => 'Nombre de base no válido.'];
        }
        $pdo = DB::connection()->getPdo();
        $consulta = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $consulta->execute([$nombre]);
        if ($consulta->fetchColumn()) {
            try {
                $pdo->exec('DROP DATABASE IF EXISTS "'.$nombre.'" WITH (FORCE)');
            } catch (Exception) {
                try {
                    $pdo->exec('DROP DATABASE IF EXISTS "'.$nombre.'"');
                } catch (Exception $e) {
                    return ['ok' => false, 'mensaje' => 'No se pudo borrar la base '.$nombre.': '.$this->limpiarError($e->getMessage())];
                }
            }
        }
        $this->registro->actualizar((int) $r->respaldo_id, ['restaurado_base_borrada' => date('Y-m-d H:i:s')]);

        return ['ok' => true, 'mensaje' => 'Base de verificación '.$nombre.' borrada.'];
    }

    // ------------------------------------------------------------------ bloqueo, conexión y programas

    /** Toma el bloqueo (archivo en BACKUP_DIR + bloqueo de PostgreSQL compartido con CodeIgniter); false si hay otro respaldo. */
    public function bloquear(): bool
    {
        $this->bloqueo = @fopen($this->respaldos->dir().'/.respaldo.lock', 'c') ?: null;
        if (! $this->bloqueo || ! flock($this->bloqueo, LOCK_EX | LOCK_NB)) {
            if ($this->bloqueo) {
                fclose($this->bloqueo);
            }
            $this->bloqueo = null;

            return false;
        }
        $ok = DB::selectOne('SELECT pg_try_advisory_lock(?, 1) AS ok', [self::CLAVE_BLOQUEO])?->ok;
        if ($ok !== true && $ok !== 't') {
            $this->desbloquear(false);

            return false;
        }

        return true;
    }

    public function desbloquear(bool $conBase = true): void
    {
        if ($conBase) {
            DB::select('SELECT pg_advisory_unlock(?, 1)', [self::CLAVE_BLOQUEO]);
        }
        if ($this->bloqueo) {
            flock($this->bloqueo, LOCK_UN);
            fclose($this->bloqueo);
            $this->bloqueo = null;
        }
    }

    /** @return array{host: string, port: string, user: string, pass: string, base: string} */
    private function conexion(): array
    {
        $c = (array) config('database.connections.'.config('database.default'));

        return ['host' => (string) ($c['host'] ?? ''), 'port' => (string) (($c['port'] ?? '') ?: 5432), 'user' => (string) ($c['username'] ?? ''),
            'pass' => (string) ($c['password'] ?? ''), 'base' => (string) ($c['database'] ?? '')];
    }

    /** @return array<string, string> la contraseña solo en el entorno, nunca en los argumentos */
    private function entornoPg(): array
    {
        return ['PGPASSWORD' => $this->conexion()['pass'], 'PGCONNECT_TIMEOUT' => '15', 'PGAPPNAME' => 'wolfcore_respaldo'];
    }

    /** @return list<string> */
    private function argsConexion(?string $base = null): array
    {
        $c = $this->conexion();

        return ['--host='.$c['host'], '--port='.$c['port'], '--username='.$c['user'], '--no-password', '--dbname='.($base ?? $c['base'])];
    }

    /** Mensaje de error de pg_* sin datos sensibles y de largo razonable. */
    private function limpiarError(string $texto): string
    {
        return mb_substr(trim((string) preg_replace('/password[^\s]*/i', 'password=***', $texto)), 0, 1500);
    }

    /**
     * Ejecuta un programa sin shell con variables de entorno adicionales.
     *
     * @param  list<string>  $comando
     * @param  array<string, string>  $entorno
     * @return array{codigo: int, salida: string, error: string}
     */
    private function ejecutar(array $comando, array $entorno = []): array
    {
        $salida = (string) tempnam(sys_get_temp_dir(), 'wcr');
        $error = (string) tempnam(sys_get_temp_dir(), 'wcr');
        $env = array_merge(getenv(), $entorno);
        $proceso = @proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $salida, 'w'], 2 => ['file', $error, 'w']], $tuberias, null, $env, ['bypass_shell' => true]);
        if (! is_resource($proceso)) {
            @unlink($salida);
            @unlink($error);

            return ['codigo' => -1, 'salida' => '', 'error' => 'No se pudo ejecutar '.basename($comando[0]).'.'];
        }
        fclose($tuberias[0]);
        $codigo = proc_close($proceso);
        $r = ['codigo' => (int) $codigo, 'salida' => (string) @file_get_contents($salida), 'error' => (string) @file_get_contents($error)];
        @unlink($salida);
        @unlink($error);

        return $r;
    }
}
