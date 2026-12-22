<?php

namespace App\Services\Sistema;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Sistema\EstadoSistema;
use App\Support\Sistema\Respaldos;
use App\Support\Vista;
use Illuminate\Http\Request;

/**
 * Herramientas › Estado del Sistema (sistema/M_EstadoSistema::revisar de Proyectodiamantes 3.9.0), en solo lectura.
 * Mismas secciones, comprobaciones y niveles; lo que en CodeIgniter revisa su propia instalación (registro de errores,
 * entorno, cookie, CSP, clave de cifrado) aquí revisa la de Laravel, que es la que sirve esta pantalla. Las carpetas
 * de fotos y planos y la de sesiones son las mismas de CodeIgniter (CI_RUTA_PUBLICA y CI_SESION_RUTA).
 */
class EstadoSistemaService
{
    /** @var array<string, array{0: bool, 1: string}> extensión => [requerida, para qué] (config/sistema.php de CI) */
    public const EXTENSIONES = [
        'pgsql' => [true, 'conexión a PostgreSQL'],
        'mbstring' => [true, 'textos con tildes, PDF y planos'],
        'gd' => [true, 'fotos y códigos QR'],
        'curl' => [true, 'facturación electrónica (Mekano)'],
        'openssl' => [true, 'HTTPS hacia servicios externos'],
        'fileinfo' => [true, 'validación de las fotos subidas'],
        'json' => [true, 'respuestas de las pantallas'],
        'zip' => [false, 'respaldo de fotos y planos, exportar a Excel en el servidor'],
        'intl' => [false, 'formatos regionales'],
        'opcache' => [false, 'rendimiento (Zend OPcache)'],
    ];

    public function __construct(private EstadoSistema $basico, private Respaldos $respaldos) {}

    /**
     * Todas las secciones: título => comprobaciones {nombre, valor, nivel ok|aviso|error|info, detalle}.
     *
     * @return array<string, list<array{nombre: string, valor: string, nivel: string, detalle: string}>>
     */
    public function revisar(Request $request): array
    {
        return [
            'PHP' => $this->php($request),
            'Base de datos' => $this->baseDatos(),
            'Migraciones' => $this->basico->migraciones(),
            'Servidor' => $this->servidor(),
            'Seguridad' => $this->seguridad($request),
        ];
    }

    /**
     * Últimas líneas ERROR del registro de Laravel (storage/logs, archivos de los últimos 7 días), sin rutas del servidor.
     *
     * @return list<string>
     */
    public function ultimosErrores(int $max = 15): array
    {
        $archivos = glob(storage_path('logs').DIRECTORY_SEPARATOR.'*.log') ?: [];
        rsort($archivos);
        $lineas = [];
        $base = rtrim(base_path(), '/\\');
        foreach (array_slice($archivos, 0, 7) as $a) {
            if (filemtime($a) < time() - 7 * 86400) {
                continue;
            }
            $todas = @file($a, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            for ($i = count($todas) - 1; $i >= 0 && count($lineas) < $max; $i--) {
                if (preg_match('/^\[[^\]]+\] \w+\.ERROR: /', $todas[$i])) {
                    $lineas[] = mb_substr(str_replace([$base, str_replace('/', '\\', $base)], '', $todas[$i]), 0, 300);
                }
            }
            if (count($lineas) >= $max) {
                break;
            }
        }

        return $lineas;
    }

    /** @return array{nombre: string, valor: string, nivel: string, detalle: string} */
    private function c(string $nombre, mixed $valor, string $nivel = 'ok', mixed $detalle = ''): array
    {
        return ['nombre' => $nombre, 'valor' => (string) $valor, 'nivel' => $nivel, 'detalle' => (string) $detalle];
    }

    /** @return list<array{nombre: string, valor: string, nivel: string, detalle: string}> */
    private function php(Request $request): array
    {
        $produccion = app()->environment('production');
        $version = $this->basico->php();
        $r = [$this->c('Versión de PHP', PHP_VERSION.' ('.PHP_SAPI.', '.(PHP_INT_SIZE * 8).' bits'.(PHP_ZTS ? ', thread safe' : '').')', $version['nivel'], $version['detalle'])];
        $servidor = (string) $request->server('SERVER_SOFTWARE', PHP_SAPI);
        $apacheViejo = preg_match('#Apache/2\.4\.(\d+)#', $servidor, $m) && (int) $m[1] < 69;
        $r[] = $this->c('Servidor web', $servidor, $apacheViejo ? 'error' : 'info', $apacheViejo
            ? 'Apache 2.4.'.$m[1].' tiene fallas publicadas: actualice a 2.4.69 o superior (docs/SEGURIDAD.md §2).'
            : (stripos($servidor, 'Development Server') !== false ? 'Servidor embebido de PHP: solo para desarrollo y pruebas.' : 'Con ServerTokens Prod, Apache no muestra su versión aquí; verifíquela con httpd -v.'));
        $faltan = $opcionales = [];
        foreach (self::EXTENSIONES as $ext => [$requerida, $para]) {
            if (! extension_loaded($ext) && ! ($ext === 'opcache' && extension_loaded('Zend OPcache'))) {
                $requerida ? $faltan[] = $ext.' ('.$para.')' : $opcionales[] = $ext.' ('.$para.')';
            }
        }
        $r[] = $this->c('Extensiones requeridas', $faltan ? 'Faltan '.count($faltan) : 'Todas cargadas', $faltan ? 'error' : 'ok',
            $faltan ? 'Faltan: '.implode(', ', $faltan).'.' : 'pgsql, mbstring, gd, curl, openssl, fileinfo, json.');
        $r[] = $this->c('Extensiones recomendadas', $opcionales ? 'Faltan '.count($opcionales) : 'Todas cargadas', $opcionales ? 'aviso' : 'ok',
            $opcionales ? 'No cargadas: '.implode(', ', $opcionales).'.' : 'zip, intl, opcache.');
        $ini = [
            'display_errors' => ['0', $produccion],
            'expose_php' => ['0', true],
            'allow_url_include' => ['0', true],
            'session.upload_progress.enabled' => ['0', true],
            'session.use_strict_mode' => ['1', false],
        ];
        $malos = [];
        foreach ($ini as $clave => [$esperado, $revisar]) {
            $v = strtolower((string) ini_get($clave));
            $v = in_array($v, ['on', '1', 'true', 'yes'], true) ? '1' : (in_array($v, ['', 'off', '0', 'false', 'no'], true) ? '0' : $v);
            if ($revisar && $v !== $esperado) {
                $malos[] = $clave.' = '.($v === '1' ? 'On' : $v).' (recomendado '.($esperado === '1' ? 'On' : 'Off').')';
            }
        }
        $r[] = $this->c('php.ini de seguridad', $malos ? count($malos).' por ajustar' : 'Correcto', $malos ? 'aviso' : 'ok',
            $malos ? implode('; ', $malos).'. Ver docs/SEGURIDAD.md §3-4 (session.upload_progress.enabled = 0 mitiga CVE-2026-109619).'
                : 'display_errors, expose_php, allow_url_include y session.upload_progress como recomienda docs/SEGURIDAD.md.');
        $subida = $this->bytesIni((string) ini_get('upload_max_filesize'));
        $post = $this->bytesIni((string) ini_get('post_max_size'));
        $r[] = $this->c('Límites de subida', 'upload_max_filesize '.ini_get('upload_max_filesize').' · post_max_size '.ini_get('post_max_size').' · max_file_uploads '.ini_get('max_file_uploads'),
            $subida < 15 * 1048576 || $post < 3 * 15 * 1048576 / 2 ? 'aviso' : 'ok',
            'Las fotos de una compra admiten hasta 15 MB cada una (subida_helper.php): se recomienda upload_max_filesize = 16M y post_max_size = 32M.');
        $r[] = $this->c('Memoria y tiempo', 'memory_limit '.ini_get('memory_limit').' · max_execution_time '.ini_get('max_execution_time').' s', 'info',
            'Los informes grandes y los PDF masivos usan memoria; un memory_limit = -1 no se recomienda (docs/SEGURIDAD.md §3).');

        return $r;
    }

    /** "16M" → bytes. */
    private function bytesIni(string $v): float
    {
        $v = trim($v);
        $n = (float) $v;
        $unidad = strtolower(substr($v, -1));
        $exponente = ['k' => 1, 'm' => 2, 'g' => 3][$unidad] ?? 0;

        return $n * (1024 ** $exponente);
    }

    /** @return list<array{nombre: string, valor: string, nivel: string, detalle: string}> */
    private function baseDatos(): array
    {
        $v = ConsultaCi::fila("SELECT version() AS v, current_setting('server_version_num')::int AS n, current_database() AS base,
			pg_size_pretty(pg_database_size(current_database())) AS tam, pg_database_size(current_database()) AS bytes,
			(SELECT count(*) FROM pg_stat_activity WHERE datname = current_database()) AS conexiones,
			current_setting('max_connections') AS maximas, current_setting('TimeZone') AS zona,
			pg_encoding_to_char((SELECT encoding FROM pg_database WHERE datname = current_database())) AS codificacion");
        $mayor = (int) floor((int) $v->n / 10000);
        $r = [];
        $r[] = $this->c('PostgreSQL', preg_replace('/ on .*| compiled by.*/', '', $v->v), $mayor < 13 ? 'error' : ($mayor < 14 ? 'aviso' : 'ok'),
            $mayor < 13 ? 'La versión '.$mayor.' ya no tiene soporte: actualice.' : 'Mantenga la versión menor más reciente de la rama '.$mayor.' (https://www.postgresql.org/support/versioning/).');
        $r[] = $this->c('Tamaño de la base', $v->tam, 'info', 'Base '.$v->base.', codificación '.$v->codificacion.', zona horaria '.$v->zona.'.');
        $r[] = $this->c('Conexiones', $v->conexiones.' de '.$v->maximas, (int) $v->conexiones > 0.8 * (int) $v->maximas ? 'aviso' : 'ok', 'Conexiones abiertas a esta base y máximo del servidor.');
        $dump = $this->respaldos->versionBinario('pg_dump');
        $nivel = 'ok';
        $detalle = 'Se usa para las copias de seguridad.';
        if (! $dump) {
            $nivel = 'error';
            $detalle = 'No se encontró pg_dump: configure PG_DUMP_PATH en el .env.';
        } elseif (preg_match('/(\d+)(\.\d+)?/', $dump, $m) && (int) $m[1] < $mayor) {
            $nivel = 'error';
            $detalle = 'pg_dump '.$m[1].' es más viejo que el servidor ('.$mayor.'): no puede respaldarlo. Use el de la misma versión.';
        }
        $r[] = $this->c('pg_dump', $dump ?: 'No encontrado', $nivel, $detalle);
        $e = $this->respaldos->estado();
        $r[] = $this->c('Último respaldo automático', $e['ultimo'] ? substr($e['ultimo']->respaldo_fecha, 0, 16).' (hace '.round($e['horas'], 1).' h)' : 'Ninguno',
            $e['alerta'] ? 'error' : 'ok', $e['alerta'] ?: 'Herramientas > Copias de Seguridad.');

        return $r;
    }

    /** @return list<array{nombre: string, valor: string, nivel: string, detalle: string}> */
    private function servidor(): array
    {
        $r = [];
        $sitio = rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\');
        $raiz = $sitio !== '' ? $sitio : base_path();
        $libre = @disk_free_space($raiz);
        $total = @disk_total_space($raiz);
        if ($libre !== false && $total) {
            $pct = $libre / $total * 100;
            $r[] = $this->c('Disco del sitio', Respaldos::tamano($libre).' libres de '.Respaldos::tamano($total).' ('.round($pct).' %)',
                $pct < 10 || $libre < 2 * 1073741824 ? 'error' : ($pct < 20 ? 'aviso' : 'ok'), 'Fotos, planos, registros y sesiones se escriben aquí.');
        }
        $dir = $this->respaldos->dir();
        if ($dir !== '' && is_dir($dir)) {
            $l = @disk_free_space($dir);
            $r[] = $this->c('Disco de respaldos', $l !== false ? Respaldos::tamano($l).' libres' : '—', $l !== false && $l < 5 * 1073741824 ? 'aviso' : 'ok', $dir);
        }
        $carpetas = ['storage/logs' => storage_path('logs'), 'storage/framework' => storage_path('framework'), 'bootstrap/cache' => base_path('bootstrap/cache')];
        if ($sitio !== '') {
            foreach (['public/imagen', 'public/imagen/temp', 'public/planos'] as $c) {
                $carpetas[$c] = $sitio.'/'.$c;
            }
        }
        $mal = [];
        foreach ($carpetas as $nombre => $ruta) {
            if (! is_dir($ruta) || ! is_writable($ruta)) {
                $mal[] = $nombre.(! is_dir($ruta) ? ' (no existe)' : ' (sin escritura)');
            }
        }
        $sesiones = (string) config('wolfcore.sesion.ruta');
        if ($sesiones !== '' && (! is_dir($sesiones) || ! is_writable($sesiones))) {
            $mal[] = 'sesiones '.$sesiones;
        }
        $r[] = $this->c('Carpetas escribibles', $mal ? count($mal).' con problemas' : 'Correctas', $mal ? 'error' : 'ok',
            $mal ? implode(', ', $mal).'.' : implode(', ', array_keys($carpetas)).' y la carpeta de sesiones.');
        $r[] = $this->c('Carpeta de sesiones', $sesiones, 'info', 'CI_SESION_RUTA en el .env: la misma carpeta que SESS_SAVE_PATH de CodeIgniter (sesión compartida).');
        $errores = $this->ultimosErrores(15);
        $graves = array_filter($errores, fn (string $e): bool => stripos($e, 'Deprecated') === false);
        $r[] = $this->c('Últimos errores (storage/logs)', count($errores) ? count($errores).' recientes' : 'Sin errores', $graves ? 'aviso' : 'ok',
            $errores ? implode("\n", $errores) : 'Los archivos de los últimos 7 días no tienen líneas ERROR.');

        return $r;
    }

    /** @return list<array{nombre: string, valor: string, nivel: string, detalle: string}> */
    private function seguridad(Request $request): array
    {
        $r = [];
        $entorno = (string) app()->environment();
        $produccion = $entorno === 'production';
        $depuracion = (bool) config('app.debug');
        $r[] = $this->c('APP_ENV y APP_DEBUG', $entorno.' · depuración '.($depuracion ? 'sí' : 'no'), $produccion && ! $depuracion ? 'ok' : 'aviso',
            $produccion && ! $depuracion ? 'No muestra errores al usuario.' : 'En producción debe ser APP_ENV=production y APP_DEBUG=false (los errores con rutas y SQL se verían en pantalla).');
        $integraciones = (bool) config('wolfcore.integraciones_externas');
        $r[] = $this->c('INTEGRACIONES_EXTERNAS', $integraciones ? '1' : '0', 'info',
            $integraciones ? 'Encendidas: se contactan Mekano, AWS y WhatsApp.' : 'Apagadas: no se envían facturas a Mekano, SMS ni WhatsApp (correcto en pruebas; en producción debe ser 1).');
        $https = $request->secure();
        $base = (string) config('wolfcore.url_base');
        $r[] = $this->c('HTTPS', $https ? 'Activo' : 'No', $https ? 'ok' : ($produccion ? 'error' : 'aviso'),
            ($https ? '' : 'Sin HTTPS las claves y la cookie de sesión viajan sin cifrar. ').'CI_BASE_URL = '.$base.(str_starts_with($base, 'https://') || ! $https ? '' : ' (debería empezar por https://)'));
        $segura = Vista::cookieSegura();
        $r[] = $this->c('Cookie de sesión', 'HttpOnly sí · SameSite '.config('wolfcore.sesion.samesite').' · Secure '.($segura ? 'sí' : 'no').' · expira '.round((int) config('wolfcore.sesion.expiracion') / 3600, 1).' h',
            ! $https || $segura ? 'ok' : 'aviso', 'Secure se activa solo con HTTPS.');
        $politica = (string) config('wolfcore.csp');
        $csp = $politica === '' ? 'no definida' : (preg_match("/script-src[^;]*'unsafe-inline'/", $politica) ? 'aplicada (con unsafe-inline)' : 'aplicada con nonce');
        $r[] = $this->c('Política de contenido (CSP)', $csp, $csp === 'aplicada con nonce' ? 'ok' : 'aviso', 'La envía la aplicación en cada página (middleware PoliticaContenido, config wolfcore.csp) con un nonce por sesión.');
        $claves = (string) config('app.key') !== '' && (string) config('wolfcore.qr.llave') !== '';
        $r[] = $this->c('Claves de cifrado', $claves ? 'Definidas' : 'Falta alguna', $claves ? 'ok' : 'aviso', 'APP_KEY de Laravel y APP_ENCRYPTION_KEY (la misma de CodeIgniter; la usa la consulta por QR).');
        $publicos = array_values(array_diff(scandir(public_path()) ?: [], ['.', '..']));
        $internos = array_values(array_filter($publicos, fn (string $f): bool => in_array($f, ['.env', '.git', 'composer.json', 'storage'], true) || str_starts_with($f, '.env')));
        $r[] = $this->c('Archivos internos expuestos', $internos ? count($internos).' EXPUESTOS' : 'Ninguno', $internos ? 'error' : 'ok',
            ($internos ? 'En la carpeta pública: '.implode(', ', $internos).'. ' : '').'Laravel publica solo public/ (el .env y el código quedan fuera). La prueba por HTTP de CodeIgniter sigue en su Estado del Sistema.');

        return $r;
    }
}
