<?php

namespace App\Support\Sistema;

use App\Services\Sistema\RespaldosService;
use stdClass;

/**
 * Copias de seguridad, parte de SOLO LECTURA de application/libraries/Respaldos.php (Proyectodiamantes 3.9.0): configuración,
 * problemas, herramientas de PostgreSQL, estado del respaldo automático, plan de retención y comandos de restauración
 * a mano. Crear, verificar, descargar, eliminar, aplicar la retención, probar la restauración y borrar bases de
 * verificación siguen en CodeIgniter (escriben en disco o en dipei.respaldo).
 *
 * Diferencia con el original: problemas() no crea BACKUP_DIR ni deja en ella el .htaccess de bloqueo (eso lo hace
 * CodeIgniter al abrir su pantalla o al respaldar); si la carpeta no existe, lo informa.
 */
class Respaldos
{
    public function __construct(private RespaldosService $respaldos) {}

    /**
     * application/config/respaldos.php: variables BACKUP_* y PG_*_PATH (las mismas del .env de CodeIgniter).
     *
     * @return array{dir: string, pg_dump: string, pg_restore: string, esquema: string, retener_diarios: int, retener_semanales: int, retener_mensuales: int, retener_manuales_dias: int, incluir_archivos: string, alerta_horas: int}
     */
    public function config(): array
    {
        $v = (array) config('wolfcore.respaldos', []);
        $texto = fn (string $clave): string => (string) ($v[$clave] ?? '');
        $entero = fn (string $clave, int $omision): int => $texto($clave) !== '' ? (int) $texto($clave) : $omision;

        return [
            'dir' => $texto('dir'),
            'pg_dump' => $texto('pg_dump'),
            'pg_restore' => $texto('pg_restore'),
            'esquema' => $texto('esquema'),
            'retener_diarios' => max(1, (int) ($texto('retener_diarios') ?: 7)),
            'retener_semanales' => max(0, $entero('retener_semanales', 4)),
            'retener_mensuales' => max(0, $entero('retener_mensuales', 6)),
            'retener_manuales_dias' => max(0, $entero('retener_manuales_dias', 30)),
            'incluir_archivos' => strtolower($texto('incluir_archivos') !== '' ? $texto('incluir_archivos') : 'semanal'),
            'alerta_horas' => max(1, (int) ($texto('alerta_horas') ?: 24)),
        ];
    }

    /**
     * Problemas de configuración que impiden crear respaldos (lista vacía = todo bien). Solo lectura.
     *
     * @return list<string>
     */
    public function problemas(): array
    {
        $p = [];
        $dir = $this->dir();
        if ($dir === '') {
            return ['Falta BACKUP_DIR en el .env (carpeta de los respaldos, fuera de la carpeta del sitio).'];
        }
        if (! preg_match('#^([A-Za-z]:/|//|/)#', $dir)) {
            return ['BACKUP_DIR debe ser una ruta absoluta.'];
        }
        if (! is_dir($dir)) {
            return ['La carpeta BACKUP_DIR no existe todavía (CodeIgniter la crea al abrir su pantalla de respaldos).'];
        }
        if (! is_writable($dir)) {
            $p[] = 'La carpeta BACKUP_DIR no tiene permiso de escritura para el usuario del servidor.';
        }
        if ($this->dentroDelSitio($dir)) {
            $p[] = 'BACKUP_DIR está dentro de la carpeta publicada por el servidor web: los respaldos se podrían descargar sin iniciar sesión. Muévala fuera del sitio.';
        }
        if ($this->binario('pg_dump') === null) {
            $p[] = 'No se encontró pg_dump. Configure PG_DUMP_PATH en el .env.';
        }

        return $p;
    }

    /** BACKUP_DIR normalizada (barras /, sin barra final), o ''. */
    public function dir(): string
    {
        $d = trim($this->config()['dir']);

        return $d === '' ? '' : rtrim(str_replace('\\', '/', $d), '/');
    }

    /** ¿La carpeta queda dentro de la carpeta pública de CodeIgniter, la de Laravel o el DocumentRoot? */
    public function dentroDelSitio(string $dir): bool
    {
        $raices = array_filter([(string) config('wolfcore.ruta_publica_ci'), public_path(), $_SERVER['DOCUMENT_ROOT'] ?? '']);
        $real = realpath($dir) ?: $dir;
        foreach ($raices as $raiz) {
            if ($this->contiene(realpath($raiz) ?: $raiz, $real)) {
                return true;
            }
        }

        return false;
    }

    /** Ruta de un archivo de respaldo (nombres simples dentro de BACKUP_DIR), o null. */
    public function ruta(string $nombre): ?string
    {
        $dir = $this->dir();
        if ($nombre === '' || ! preg_match('/^[A-Za-z0-9_.-]+$/', $nombre) || str_contains($nombre, '..') || $dir === '') {
            return null;
        }
        $ruta = $dir.'/'.$nombre;
        $real = realpath($ruta);
        if ($real !== false && ! $this->contiene(realpath($dir) ?: $dir, $real)) {
            return null;
        }

        return $ruta;
    }

    /** Ruta de pg_dump o pg_restore: la del .env, junto a la otra herramienta o la del PATH; null si no está. */
    public function binario(string $cual): ?string
    {
        $exe = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
        $cfg = $this->config();
        $conf = trim($cfg[$cual === 'pg_dump' ? 'pg_dump' : 'pg_restore']);
        if ($conf !== '') {
            return is_file($conf) ? $conf : null;
        }
        $otra = trim($cfg[$cual === 'pg_dump' ? 'pg_restore' : 'pg_dump']);
        if ($otra !== '' && is_file(dirname($otra).'/'.$cual.$exe)) {
            return dirname($otra).'/'.$cual.$exe;
        }

        return $this->ejecutar([$cual.$exe, '--version'])['codigo'] === 0 ? $cual.$exe : null;
    }

    /** Versión de una herramienta ("pg_dump (PostgreSQL) 16.4"), o null. */
    public function versionBinario(string $cual): ?string
    {
        $b = $this->binario($cual);
        if ($b === null) {
            return null;
        }
        $r = $this->ejecutar([$b, '--version']);

        return $r['codigo'] === 0 ? trim($r['salida']) : null;
    }

    /**
     * Estado de los respaldos automáticos: último correcto, su antigüedad en horas, alerta y último intento.
     *
     * @return array{ultimo: stdClass|null, horas: float|null, alerta: string|null, ultimoIntento: stdClass|null}
     */
    public function estado(): array
    {
        $ultimo = $this->respaldos->ultimo('AUTOMATICO', 'OK');
        $intento = $this->respaldos->ultimo('AUTOMATICO');
        $horas = $ultimo ? (time() - strtotime($ultimo->respaldo_fecha)) / 3600 : null;
        $alertaHoras = $this->config()['alerta_horas'];
        $alerta = null;
        if (! $ultimo) {
            $alerta = 'No hay ningún respaldo automático correcto. Programe la tarea (ver la ayuda de esta pantalla).';
        } elseif ($horas > $alertaHoras) {
            $alerta = 'El último respaldo automático correcto tiene '.floor($horas).' horas (más de '.$alertaHoras.'). Revise la tarea programada.';
        }
        if ($intento && $intento->respaldo_estado === 'ERROR') {
            $alerta = trim($alerta.' El último intento automático falló: '.$intento->respaldo_mensaje);
        }

        return ['ultimo' => $ultimo, 'horas' => $horas, 'alerta' => $alerta, 'ultimoIntento' => $intento];
    }

    /**
     * Plan de retención: respaldo_id => motivos para conservarlo ("Último, Diario...") o null si la retención lo borraría.
     *
     * @return array<int|string, string|null>
     */
    public function planRetencion(): array
    {
        $c = $this->config();
        $plan = [];
        $dias = $semanas = $meses = [];
        $limiteManual = strtotime('-'.$c['retener_manuales_dias'].' days');
        foreach ($this->respaldos->vigentes() as $i => $r) {
            $t = strtotime($r->respaldo_fecha);
            $motivos = [];
            if ($i === 0) {
                $motivos[] = 'Último';
            }
            if ($r->respaldo_conservar === 't') {
                $motivos[] = 'Conservar';
            }
            if ($r->respaldo_tipo === 'MANUAL' && $t >= $limiteManual) {
                $motivos[] = 'Manual (hasta '.date('d/m/Y', strtotime('+'.$c['retener_manuales_dias'].' days', $t)).')';
            }
            [$d, $s, $m] = [date('Y-m-d', $t), date('o-W', $t), date('Y-m', $t)];
            if (! isset($dias[$d]) && count($dias) < $c['retener_diarios']) {
                $dias[$d] = $r->respaldo_id;
                $motivos[] = 'Diario';
            }
            if (! isset($semanas[$s]) && count($semanas) < $c['retener_semanales']) {
                $semanas[$s] = $r->respaldo_id;
                $motivos[] = 'Semanal';
            }
            if (! isset($meses[$m]) && count($meses) < $c['retener_mensuales']) {
                $meses[$m] = $r->respaldo_id;
                $motivos[] = 'Mensual';
            }
            $plan[$r->respaldo_id] = $motivos ? implode(', ', $motivos) : null;
        }

        return $plan;
    }

    /**
     * Comandos para que el administrador restaure a mano en una base nueva (sin contraseña).
     *
     * @return array{crear: string, restaurar: string, listar: string, nueva: string}
     */
    public function comandos(stdClass $r): array
    {
        $conexion = config('database.connections.'.config('database.default'));
        $pgRestore = $this->binario('pg_restore') ?: 'pg_restore';
        $psql = (string) preg_replace('/pg_restore(\.exe)?$/i', 'psql$1', $pgRestore);
        $ruta = (string) $this->ruta((string) $r->respaldo_archivo);
        if (DIRECTORY_SEPARATOR === '\\') {
            [$ruta, $pgRestore, $psql] = str_replace('/', '\\', [$ruta, $pgRestore, $psql]);
        }
        $nueva = $conexion['database'].'_restaurada';
        $conx = ['-h', (string) $conexion['host'], '-p', (string) ($conexion['port'] ?: 5432), '-U', (string) $conexion['username']];
        $cita = fn (array $partes): string => implode(' ', array_map([self::class, 'citar'], $partes));

        return [
            'crear' => $cita(array_merge([$psql], $conx, ['-d', 'postgres', '-c', 'CREATE DATABASE '.$nueva.' TEMPLATE template0'])),
            'restaurar' => $cita(array_merge([$pgRestore], $conx, ['-d', $nueva, '--no-owner', '--exit-on-error', $ruta])),
            'listar' => $cita([$pgRestore, '--list', $ruta]),
            'nueva' => $nueva,
        ];
    }

    /** Argumento citado para mostrarlo en la consola (escapeshellarg en Linux, comillas dobles en Windows). */
    public static function citar(string $arg): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return preg_match('/^[A-Za-z0-9_.:\/\\\\=-]+$/', $arg) ? $arg : '"'.str_replace('"', '\\"', $arg).'"';
        }

        return escapeshellarg($arg);
    }

    /** Tamaño legible: 1536 → "1,5 KB". */
    public static function tamano(float|int|string|null $bytes): string
    {
        $bytes = (float) $bytes;
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($u) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return number_format($bytes, $i ? 1 : 0, ',', '.').' '.$u[$i];
    }

    /** ¿$hija está dentro de $padre (o es la misma)? Sin distinguir mayúsculas en Windows. */
    private function contiene(string $padre, string $hija): bool
    {
        $norm = function (string $r): string {
            $r = rtrim(str_replace('\\', '/', $r), '/').'/';

            return DIRECTORY_SEPARATOR === '\\' ? strtolower($r) : $r;
        };

        return str_starts_with($norm($hija), $norm($padre));
    }

    /**
     * Ejecuta un programa sin shell (proc_open con arreglo de argumentos).
     *
     * @param  list<string>  $comando
     * @return array{codigo: int, salida: string, error: string}
     */
    private function ejecutar(array $comando): array
    {
        $salida = tempnam(sys_get_temp_dir(), 'wcr');
        $error = tempnam(sys_get_temp_dir(), 'wcr');
        $proceso = @proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $salida, 'w'], 2 => ['file', $error, 'w']], $tuberias, null, null, ['bypass_shell' => true]);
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
