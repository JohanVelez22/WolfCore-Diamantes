<?php

/**
 * Paridad CodeIgniter ↔ Laravel (ola 0 y piloto "Acumulado por usuario").
 *
 * Uso (con los dos servidores levantados contra la MISMA base de prueba, ver docs/PARIDAD.md):
 *   php tests/Paridad/paridad.php <instancia> <url_ci> <url_laravel> [--detalle]
 *   php tests/Paridad/paridad.php diamantes http://127.0.0.1:8201/ http://127.0.0.1:8202/
 *
 * Credenciales de prueba en .env.paridad (no versionado; claves puestas solo en la base de prueba).
 * Cada petición se hace con la MISMA cookie de sesión en las dos aplicaciones y se comparan código, cabeceras
 * de redirección y cuerpo normalizado (se quitan nonce, token CSRF, URL base, ?v= y comentarios HTML).
 * Sale con código 1 si alguna comparación falla.
 */

require __DIR__.'/../../vendor/autoload.php';

use App\Support\CodeIgniter\SesionCi;

[$_, $instancia, $urlCi, $urlLv] = $argv + [null, null, null, null];
$detalle = in_array('--detalle', $argv, true);
if (! $instancia || ! $urlCi || ! $urlLv) {
    fwrite(STDERR, "Uso: php tests/Paridad/paridad.php <instancia> <url_ci> <url_laravel> [--detalle]\n");
    exit(2);
}
$urlCi = rtrim($urlCi, '/').'/';
$urlLv = rtrim($urlLv, '/').'/';
$env = [];
foreach (file(__DIR__.'/../../.env.paridad', FILE_IGNORE_NEW_LINES) as $l) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $l, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$I = strtoupper($instancia);
$clave = $env['PARIDAD_CLAVE'];
$admin = $env["PARIDAD_{$I}_ADMIN"];
$cajero = $env["PARIDAD_{$I}_CAJERO"];
// En Dollar ningún usuario de la copia tiene el permiso 85 con su perfil normal: el administrador entra con
// el perfil de "mayores" (usuario en mayúsculas), que sí lo tiene.
$usuarioInforme = $instancia === 'dollar' ? strtoupper($admin) : $admin;
$cookieSesion = 'ci_session_diamond';
$cookieCsrf = 'csrf_diamond';
$rutaSesiones = rtrim(sys_get_temp_dir(), '/\\');
$salida = __DIR__.'/salida/'.$instancia;
@mkdir($salida, 0777, true);

$fallas = 0;
$resultados = [];

// ------------------------------------------------------------------ utilidades HTTP

/** @return array{codigo: int, cabeceras: array<string, string>, cuerpo: string, cookies: array<string, string>} */
function pedir(string $metodo, string $url, array $cookies = [], array $datos = [], array $extra = []): array
{
    // Las rutas de dinero exigen el campo que agrega seguridad.js; cada envío lleva uno distinto (WCD-SEC-016)
    if ($metodo === 'POST' && $datos && preg_match('#/guardar_(compras|renovacion|retroventa|retroventa_vencida)$#', $url)) {
        $datos += ['dl_envio' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4))];
    }
    $ch = curl_init($url);
    $cab = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HEADERFUNCTION => function ($c, $linea) use (&$cab) {
            if (preg_match('/^([^:]+):\s*(.*)$/', trim($linea), $m)) {
                $cab[strtolower($m[1])][] = $m[2];
            }

            return strlen($linea);
        },
    ]);
    $h = $extra;
    if ($cookies) {
        $h[] = 'Cookie: '.implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($cookies), $cookies));
    }
    if ($metodo === 'POST' && array_filter($datos, fn ($v) => $v instanceof CURLFile)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $datos); // multipart/form-data (subida de archivos)
    } elseif ($metodo === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos));
        $h[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
    $cuerpo = (string) curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $nuevas = [];
    foreach ($cab['set-cookie'] ?? [] as $sc) {
        if (preg_match('/^([^=]+)=([^;]*)/', $sc, $m)) {
            $nuevas[$m[1]] = $m[2];
        }
    }
    $planas = [];
    foreach ($cab as $k => $v) {
        $planas[$k] = implode(' | ', $v);
    }

    return ['codigo' => $codigo, 'cabeceras' => $planas, 'cuerpo' => $cuerpo, 'cookies' => $nuevas];
}

/** Contenido de un .xlsx (zip) como texto: cada parte con su nombre, sin las fechas del zip que cambian en cada petición. */
function xlsxTexto(string $bytes): string
{
    if (! str_starts_with($bytes, 'PK')) {
        return $bytes;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'parx');
    file_put_contents($tmp, $bytes);
    $zip = new ZipArchive;
    $texto = '';
    if ($zip->open($tmp) === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $texto .= '== '.$zip->getNameIndex($i)."\n".$zip->getFromIndex($i)."\n";
        }
        $zip->close();
    } else {
        $texto = 'ZIP INVÁLIDO '.md5($bytes);
    }
    @unlink($tmp);

    return $texto;
}

function normalizar(string $html, array $bases): string
{
    foreach ($bases as $b) {
        $html = str_replace([$b, str_replace('/', '\/', $b)], ['BASE/', 'BASE\/'], $html);
    }
    // D-24: «Leer QR» en Venta y Separar solo existe en Laravel
    $html = preg_replace('#<!-- WCD-REQ-017 -->.*?<!-- /WCD-REQ-017 -->#s', '', $html);
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $html = preg_replace('/\{\{--.*?--\}\}/s', '', $html);
    $html = preg_replace('/nonce="[0-9a-f]{32}"/', 'nonce="N"', $html);
    // Dollar (CodeIgniter) aún no pone nonce en sus <script> en línea; Laravel sí (CSP de Diamantes, V-15).
    // Es la única diferencia aceptada del marco: se iguala aquí y se documenta en docs/PARIDAD.md.
    $html = preg_replace('/<script( type="text\/javascript")?>/', '<script nonce="N">', $html);
    $html = preg_replace('/(name="csrf_diamond" value=")[0-9a-f]{32}/', '$1T', $html);
    $html = preg_replace('/(name="csrf-token" content=")[0-9a-f]{32}/', '$1T', $html);
    $html = preg_replace('/\?v=[0-9.]+/', '?v=V', $html);
    // Hora y minuto del pie de impresión (dos peticiones pueden caer en minutos distintos)
    $html = preg_replace('/( el \d{4}-\d{2}-\d{2}) \d{2}:\d{2}( \(fecha de trabajo)/', '$1 HH:MM$2', $html);
    $html = preg_replace('/\s+/', ' ', $html);
    $html = preg_replace('/>\s+</', '><', $html);
    $html = preg_replace('/\s+>/', '>', $html);

    return trim($html);
}

/** El contenido propio de la pantalla (sin barra, menú ni pie). */
function contenido(string $html): string
{
    return preg_match('#<section class ?="section-container">.*?</section>#s', $html, $m) ? $m[0] : '';
}

function normalizarCabecera(?string $v, array $bases): string
{
    // Nombres de archivo con la hora de la petición (etiquetas_AAAAMMDDHHMMSS.pdf, Contrato_<id>-AAMMDDHHMMSS.pdf)
    return (string) preg_replace('/(filename="[^"]*?)(\d{14}|\d{12}(?=\.pdf"))/', '$1AAAAMMDDHHMMSS', str_replace($bases, 'BASE/', (string) $v));
}

function comparar(string $nombre, array $ci, array $lv, array $bases, bool $soloContenido = false): void
{
    global $fallas, $resultados, $salida, $detalle;
    $nCi = normalizar($ci['cuerpo'], $bases);
    $nLv = normalizar($lv['cuerpo'], $bases);
    $diferencias = [];
    if ($ci['codigo'] !== $lv['codigo']) {
        $diferencias[] = "código {$ci['codigo']} ≠ {$lv['codigo']}";
    }
    foreach (['location', 'refresh', 'content-type', 'content-disposition', 'pragma', 'expires'] as $c) {
        $a = normalizarCabecera($ci['cabeceras'][$c] ?? null, $bases);
        $b = normalizarCabecera($lv['cabeceras'][$c] ?? null, $bases);
        if ($c === 'content-type') {
            [$a, $b] = [strtolower(str_replace(' ', '', $a)), strtolower(str_replace(' ', '', $b))];
        }
        if ($a !== $b) {
            $diferencias[] = "$c «{$a}» ≠ «{$b}»";
        }
    }
    $completo = $nCi === $nLv;
    $cCi = normalizar(contenido($ci['cuerpo']), $bases);
    $cLv = normalizar(contenido($lv['cuerpo']), $bases);
    $igualContenido = $cCi === $cLv;
    if (! $soloContenido && ! $completo) {
        $diferencias[] = 'cuerpo distinto';
    } elseif ($soloContenido && ! $igualContenido) {
        $diferencias[] = 'contenido de la pantalla distinto';
    }
    file_put_contents("$salida/$nombre.ci.html", $nCi);
    file_put_contents("$salida/$nombre.laravel.html", $nLv);
    $ok = $diferencias === [];
    $fallas += $ok ? 0 : 1;
    $resultados[] = [$nombre, $ok, $ci['codigo'], strlen($nCi), $completo, $igualContenido, $diferencias];
    printf("%s %-44s %3d  cuerpo %s  contenido %s%s\n", $ok ? 'OK  ' : 'FALLA', $nombre, $ci['codigo'],
        $completo ? 'igual' : 'distinto', $cCi === '' ? '—' : ($igualContenido ? 'igual' : 'distinto'),
        $diferencias ? '  ← '.implode('; ', $diferencias) : '');
    if (! $ok && $detalle) {
        primeraDiferencia($soloContenido ? $cCi : $nCi, $soloContenido ? $cLv : $nLv);
    }
}

function primeraDiferencia(string $a, string $b): void
{
    $n = min(strlen($a), strlen($b));
    for ($i = 0; $i < $n && $a[$i] === $b[$i]; $i++);
    echo '      CI:      …'.substr($a, max(0, $i - 120), 260)."…\n";
    echo '      Laravel: …'.substr($b, max(0, $i - 120), 260)."…\n";
}

function verificar(string $nombre, bool $cond, string $nota = ''): void
{
    global $fallas, $resultados;
    $fallas += $cond ? 0 : 1;
    $resultados[] = [$nombre, $cond, null, null, null, null, $cond ? [] : [$nota]];
    printf("%s %-44s %s\n", $cond ? 'OK  ' : 'FALLA', $nombre, $nota);
}

/** Inicia sesión en una de las dos aplicaciones y devuelve las cookies. */
function ingresar(string $base, string $usuario, string $clave): array
{
    global $cookieSesion, $cookieCsrf;
    $inicio = pedir('GET', $base);
    $cookies = $inicio['cookies'];
    if (! isset($cookies[$cookieCsrf])) {
        $cookies[$cookieCsrf] = md5(uniqid('', true)); // por si la pantalla de ingreso no la envía: la cookie CSRF la pone el cliente
    }
    $r = pedir('POST', $base.'iniciar_sesion', $cookies, ['usuario' => $usuario, 'password' => $clave, $cookieCsrf => $cookies[$cookieCsrf]]);

    return [array_merge($cookies, $r['cookies']), $r];
}

/**
 * Casos de escritura (ola 3+): 'antes' y 'despues' son sentencias que se corren en la base de prueba antes y
 * después de la petición a CADA aplicación (dejan el mismo punto de partida); 'efecto' es una consulta cuyo
 * resultado tras la petición debe ser igual en las dos. Solo se conecta a una base cuyo nombre termina en
 * _prueba (PARIDAD_PG_DSN en .env.paridad). Devuelve las filas de la última sentencia.
 *
 * @param  list<string>  $sentencias
 * @return list<array<string, mixed>>
 */
function sqlPrueba(array $sentencias): array
{
    global $env;
    static $pdo = null;
    if ($sentencias === []) {
        return [];
    }
    if ($pdo === null) {
        $dsn = $env['PARIDAD_PG_DSN'] ?? '';
        if (! preg_match('/dbname=[A-Za-z0-9_]+_prueba(;|$)/', $dsn)) {
            fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba\n");
            exit(2);
        }
        $pdo = new PDO($dsn, $env['PARIDAD_PG_USUARIO'] ?? '', $env['PARIDAD_PG_CLAVE'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
    $filas = [];
    foreach ($sentencias as $sql) {
        $filas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    return $filas;
}

/**
 * Avisos (flashdata) que dejó la última petición en la sesión: claves marcadas 'new' en __ci_vars, con su valor.
 *
 * @return array<string, mixed>
 */
function avisosNuevos(string $id): array
{
    $datos = sesionArchivo($id) ?? [];
    $nuevos = [];
    foreach ((array) ($datos['__ci_vars'] ?? []) as $clave => $marca) {
        if ($marca === 'new') {
            $nuevos[$clave] = $datos[$clave] ?? null;
        }
    }
    ksort($nuevos);

    return $nuevos;
}

function sesionArchivo(string $id): ?array
{
    global $rutaSesiones, $cookieSesion;
    $f = $rutaSesiones.DIRECTORY_SEPARATOR.$cookieSesion.$id;

    return is_file($f) ? SesionCi::decodificar((string) file_get_contents($f)) : null;
}

$bases = [$urlCi, $urlLv];
// WCD-UX-026: los meses que quedan al renovar no existen en CodeIgniter; se apagan mientras se compara y al terminar vuelven
if (sqlPrueba(["SELECT valor FROM dipei.configuracion WHERE clave = 'renovacion_resultado' AND valor = '1'"]) !== []) {
    sqlPrueba(["UPDATE dipei.configuracion SET valor = '0' WHERE clave = 'renovacion_resultado'"]);
    register_shutdown_function(fn () => sqlPrueba(["UPDATE dipei.configuracion SET valor = '1' WHERE clave = 'renovacion_resultado'"]));
}
echo "== Paridad $instancia: CodeIgniter $urlCi  ↔  Laravel $urlLv\n\n";

// ------------------------------------------------------------------ 1. Login en CodeIgniter y en Laravel: misma sesión
[$ckCi, $rCi] = ingresar($urlCi, $usuarioInforme, $clave);
[$ckLv, $rLv] = ingresar($urlLv, $usuarioInforme, $clave);
$rCi['cuerpo'] = $rLv['cuerpo'] = '';
comparar('login_correcto', $rCi, $rLv, $bases);
$sCi = sesionArchivo($ckCi[$cookieSesion] ?? '');
$sLv = sesionArchivo($ckLv[$cookieSesion] ?? '');
verificar('login_sesion_archivo_legible', is_array($sCi) && is_array($sLv), 'archivos de sesión decodificables');
if (is_array($sCi) && is_array($sLv)) {
    $ignorar = ['__ci_last_regenerate', 'dl_csp_nonce', 'ultimaActividad', '__ci_vars'];
    $a = array_diff_key($sCi, array_flip($ignorar));
    $b = array_diff_key($sLv, array_flip($ignorar));
    $distintas = [];
    foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
        if (serialize($a[$k] ?? null) !== serialize($b[$k] ?? null)) {
            $distintas[] = $k;
        }
    }
    verificar('login_sesion_mismas_claves_y_valores', $distintas === [], $distintas ? 'distintas: '.implode(', ', $distintas) : count($a).' claves idénticas (tipos incluidos)');
    file_put_contents("$salida/sesion_claves.txt", implode("\n", array_keys($a)));
}

// Sesión creada por Laravel usada por CodeIgniter (y al revés)
$dashCiConLv = pedir('GET', $urlCi.'dashboard', $ckLv);
verificar('sesion_laravel_abre_dashboard_ci', $dashCiConLv['codigo'] === 200 && str_contains($dashCiConLv['cuerpo'], 'dl-menu-pie'), 'código '.$dashCiConLv['codigo']);
$formLvConCi = pedir('GET', $urlLv.'acumulado_usuario', $ckCi);
verificar('sesion_ci_abre_pantalla_laravel', $formLvConCi['codigo'] === 200 && str_contains($formLvConCi['cuerpo'], 'Acumulado por Usuario'), 'código '.$formLvConCi['codigo']);

// ------------------------------------------------------------------ Módulos migrados (tests/Paridad/casos/<modulo>.php)
// Cada archivo devuelve [nombre => caso]. Un caso:
//   'metodo' => 'GET'|'POST', 'ruta' => 'uri', 'datos' => [...] (el token CSRF se agrega solo en POST),
//   'ajax' => bool, 'usuario' => 'informe' (por defecto: administrador con permiso de informes) | 'cajero' | 'ninguno'
//   | 'cajero_<algo>' (el cajero en una sesión aparte: para accesos negados, cuyo aviso saldría en el caso siguiente),
//   'instancias' => ['diamantes', 'dollar'] (por defecto las dos), 'solo_contenido' => bool,
//   'normalizar' => [regex => reemplazo] (SOLO para valores que cambian en cada petición: horas, aleatorios; y avisos de
//   PHP que CodeIgniter pinta solo en desarrollo, porque en producción no se ven;
//   cualquier otra diferencia debe estar aprobada en docs/DIFERENCIAS_APROBADAS.md y citada en 'diferencia').
//   'archivo' => ruta absoluta de un archivo que escribe la petición (p. ej. un plano CSV): se borra antes de cada
//   aplicación y su contenido debe quedar idéntico byte a byte ('sin_archivo' => true: ninguna de las dos lo escribe).
//   Con una lista de rutas se comparan todas (presencia y md5 de cada una).
//   'normalizar_cabeceras' => [regex => reemplazo]: como 'normalizar', en las cabeceras (p. ej. la hora en el nombre de un PDF).
//   'xlsx' => true: la respuesta es un .xlsx; se compara el contenido de cada parte del zip (no las fechas del zip).
//   'sesion' => [clave => valor]: antes de cada aplicación se crea un archivo de sesión nuevo con esos datos (p. ej.
//     flashdata con '__ci_vars') y la petición va con su cookie. 'cookie_sesion' => true compara además si la respuesta
//     crea, borra o no toca la cookie de sesión, si el archivo de la sesión enviada sigue y las claves de la nueva.
//   'subidas' => ['campo' => [ruta, ...]]: POST multipart con esos archivos como campo[0], campo[1]...; con
//     'campo' => ruta va un solo archivo en el campo simple.
//   'preparar' => callable: se llama antes de cada aplicación, después de 'antes' (p. ej. dejar en BACKUP_DIR los
//     archivos sintéticos que la petición borra); 'terminar' => callable: se llama después de cada aplicación, tras
//     'despues' (p. ej. borrar las bases de verificación que crea la petición).
$soloModulos = [];
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--modulo=')) {
        $soloModulos = array_filter(explode(',', substr($arg, 9)));
    }
}
$sesiones = ['informe' => $ckCi];
foreach (glob(__DIR__.'/casos/*.php') ?: [] as $archivoCasos) {
    $modulo = basename($archivoCasos, '.php');
    if ($soloModulos && ! in_array($modulo, $soloModulos, true)) {
        continue;
    }
    echo "\n-- módulo $modulo\n";
    foreach ((require $archivoCasos) as $nombre => $caso) {
        if (! in_array($instancia, $caso['instancias'] ?? ['diamantes', 'dollar'], true)) {
            continue;
        }
        $quien = $caso['usuario'] ?? 'informe';
        if (! isset($sesiones[$quien])) {
            $sesiones[$quien] = $quien === 'ninguno' ? [$cookieCsrf => md5('anonimo')] : ingresar($urlCi, match (true) {
                str_starts_with($quien, 'cajero') => $cajero,
                str_starts_with($quien, 'jefe') => $env["PARIDAD_{$I}_JEFE"],
                default => $usuarioInforme,
            }, $clave)[0];
        }
        $ckCaso = $sesiones[$quien];
        $datos = $caso['datos'] ?? [];
        $metodo = $caso['metodo'] ?? 'GET';
        if ($metodo === 'POST') {
            $datos[$cookieCsrf] = $ckCaso[$cookieCsrf];
        }
        foreach ($caso['subidas'] ?? [] as $campo => $rutas) {
            if (is_string($rutas)) { // Un solo archivo en un campo simple (p. ej. foto_1)
                $datos[$campo] = new CURLFile($rutas, '', basename($rutas));

                continue;
            }
            foreach (array_values($rutas) as $i => $rutaSubida) {
                $datos["{$campo}[{$i}]"] = new CURLFile($rutaSubida, '', basename($rutaSubida));
            }
        }
        $ruta = $caso['ruta'].($metodo === 'GET' && $datos ? '?'.http_build_query($datos) : '');
        $extra = ($caso['ajax'] ?? false) ? ['X-Requested-With: XMLHttpRequest'] : [];
        $efectos = $respuestas = $avisos = $archivos = $cookiesSesion = [];
        foreach (['ci' => $urlCi, 'laravel' => $urlLv] as $app => $base) {
            sqlPrueba($caso['antes'] ?? []);
            if (isset($caso['preparar'])) {
                ($caso['preparar'])();
            }
            foreach ((array) ($caso['archivo'] ?? []) as $rutaArchivo) {
                @unlink($rutaArchivo);
            }
            $ckPeticion = $ckCaso;
            if (isset($caso['sesion'])) { // Sesión preparada (p. ej. con flashdata): un archivo nuevo por aplicación
                $ckPeticion[$cookieSesion] = bin2hex(random_bytes(16));
                file_put_contents($rutaSesiones.DIRECTORY_SEPARATOR.$cookieSesion.$ckPeticion[$cookieSesion], SesionCi::codificar($caso['sesion']));
            }
            $r = pedir($metodo, $base.$ruta, $ckPeticion, $metodo === 'POST' ? $datos : [], $extra);
            if ($caso['cookie_sesion'] ?? false) {
                $nueva = $r['cookies'][$cookieSesion] ?? null;
                $cookiesSesion[$app] = match (true) {
                    $nueva === null => 'sin cookie',
                    $nueva === '' || $nueva === 'deleted' => 'cookie borrada',
                    default => 'cookie nueva',
                }.(isset($ckPeticion[$cookieSesion]) ? (is_file($rutaSesiones.DIRECTORY_SEPARATOR.$cookieSesion.$ckPeticion[$cookieSesion]) ? ', archivo conservado' : ', archivo borrado') : '');
                if ($nueva && $nueva !== 'deleted') {
                    $cookiesSesion[$app] .= ', '.implode(',', array_keys(array_diff_key(sesionArchivo($nueva) ?? [], ['__ci_last_regenerate' => 1])));
                }
            }
            if (isset($caso['archivo'])) {
                clearstatcache();
                $archivos[$app] = is_array($caso['archivo'])
                    ? implode("\n", array_map(fn ($r) => basename($r).' '.(is_file($r) ? md5_file($r) : 'no existe'), $caso['archivo']))
                    : (is_file($caso['archivo']) ? (string) file_get_contents($caso['archivo']) : null);
            }
            $efectos[$app] = isset($caso['efecto']) ? sqlPrueba([$caso['efecto']]) : null;
            $avisos[$app] = ($caso['avisos'] ?? false) ? avisosNuevos($ckCaso[$cookieSesion] ?? '') : null;
            sqlPrueba($caso['despues'] ?? []);
            if (isset($caso['terminar'])) {
                ($caso['terminar'])();
            }
            $respuestas[$app] = $r;
        }
        [$a, $b] = [$respuestas['ci'], $respuestas['laravel']];
        foreach ($caso['normalizar'] ?? [] as $patron => $reemplazo) {
            $a['cuerpo'] = (string) preg_replace($patron, $reemplazo, $a['cuerpo']);
            $b['cuerpo'] = (string) preg_replace($patron, $reemplazo, $b['cuerpo']);
        }
        foreach ($caso['normalizar_cabeceras'] ?? [] as $patron => $reemplazo) {
            foreach (['a', 'b'] as $lado) {
                foreach ($$lado['cabeceras'] as $k => $v) {
                    $$lado['cabeceras'][$k] = (string) preg_replace($patron, $reemplazo, $v);
                }
            }
        }
        if ($caso['xlsx'] ?? false) {
            $a['cuerpo'] = xlsxTexto($a['cuerpo']);
            $b['cuerpo'] = xlsxTexto($b['cuerpo']);
        }
        comparar("$modulo.$nombre", $a, $b, $bases, (bool) ($caso['solo_contenido'] ?? false));
        if (isset($caso['efecto'])) {
            $jsonCi = json_encode($efectos['ci'], JSON_UNESCAPED_UNICODE);
            $jsonLv = json_encode($efectos['laravel'], JSON_UNESCAPED_UNICODE);
            verificar("$modulo.$nombre.efecto", $efectos['ci'] !== [] && $jsonCi === $jsonLv, $jsonCi === $jsonLv ? (string) $jsonCi : "CI $jsonCi ≠ Laravel $jsonLv");
        }
        if (isset($caso['archivo'])) {
            $iguales = $archivos['ci'] === $archivos['laravel'];
            $nota = $archivos['ci'] === null ? 'CodeIgniter no escribió el archivo' : strlen($archivos['ci']).' bytes, '.substr_count($archivos['ci'], "\n").' líneas, md5 '.md5($archivos['ci']);
            if (! $iguales && $archivos['ci'] !== null && $archivos['laravel'] !== null) {
                $la = explode("\n", $archivos['ci']);
                $lb = explode("\n", $archivos['laravel']);
                foreach ($la as $i => $linea) {
                    if (($lb[$i] ?? null) !== $linea) {
                        $nota = 'línea '.($i + 1).': CI «'.$linea.'» ≠ Laravel «'.($lb[$i] ?? '(no hay)').'»';
                        break;
                    }
                }
            }
            verificar("$modulo.$nombre.archivo", ($archivos['ci'] !== null || ($caso['sin_archivo'] ?? false)) && $iguales, $iguales ? $nota : ($archivos['laravel'] === null ? 'Laravel no escribió el archivo' : $nota));
        }
        if ($caso['cookie_sesion'] ?? false) {
            verificar("$modulo.$nombre.cookie_sesion", $cookiesSesion['ci'] === $cookiesSesion['laravel'], $cookiesSesion['ci'] === $cookiesSesion['laravel'] ? $cookiesSesion['ci'] : "CI {$cookiesSesion['ci']} ≠ Laravel {$cookiesSesion['laravel']}");
        }
        if ($caso['avisos'] ?? false) {
            $jsonCi = json_encode($avisos['ci'], JSON_UNESCAPED_UNICODE);
            $jsonLv = json_encode($avisos['laravel'], JSON_UNESCAPED_UNICODE);
            verificar("$modulo.$nombre.avisos", $jsonCi === $jsonLv, $jsonCi === $jsonLv ? (string) $jsonCi : "CI $jsonCi ≠ Laravel $jsonLv");
        }
    }
}
if ($soloModulos && ! in_array('base', $soloModulos, true)) { // --modulo=base sigue con las comprobaciones generales
    terminar();
}

// ------------------------------------------------------------------ 2. Piloto con la misma sesión (creada por CodeIgniter)
$ck = $ckCi;
$csrf = $ck[$cookieCsrf];
comparar('acumulado_usuario_formulario', pedir('GET', $urlCi.'acumulado_usuario', $ck), pedir('GET', $urlLv.'acumulado_usuario', $ck), $bases);

$hoy = date('Y-m-d');
$casos = [
    'informe_propio_mes' => ['propio' => '1', 'tipoInforme' => '1', 'fechaDesde' => date('Y-m-01', strtotime('-1 month')), 'fechaHasta' => $hoy],
    'informe_ajeno_mes' => ['propio' => '0', 'tipoInforme' => '1', 'fechaDesde' => date('Y-m-01', strtotime('-1 month')), 'fechaHasta' => $hoy],
    'informe_propio_anio_todos' => ['propio' => '1', 'tipoInforme' => '5', 'fechaDesde' => date('Y-01-01', strtotime('-1 year')), 'fechaHasta' => $hoy],
    'informe_ajeno_anio_todos' => ['propio' => '0', 'tipoInforme' => '5', 'fechaDesde' => date('Y-01-01', strtotime('-1 year')), 'fechaHasta' => $hoy],
    'informe_propio_sin_hasta' => ['propio' => '1', 'tipoInforme' => '1', 'fechaDesde' => date('Y-01-01', strtotime('-3 year'))],
    'informe_historico_completo' => ['propio' => '1', 'tipoInforme' => '5', 'fechaDesde' => '2000-01-01', 'fechaHasta' => $hoy],
    'informe_ajeno_historico' => ['propio' => '0', 'tipoInforme' => '5', 'fechaDesde' => '2000-01-01', 'fechaHasta' => $hoy],
    'informe_sin_fecha_vuelve' => ['propio' => '1', 'tipoInforme' => '1', 'fechaDesde' => ''],
];
foreach ($casos as $nombre => $datos) {
    $datos[$cookieCsrf] = $csrf;
    $a = pedir('POST', $urlCi.'informe_usuarios', $ck, $datos);
    $b = pedir('POST', $urlLv.'informe_usuarios', $ck, $datos);
    comparar($nombre, $a, $b, $bases);
    if (str_contains($a['cuerpo'], 'tblTotales')) {
        preg_match_all('#<tr>\s*<td>#', contenido($a['cuerpo']), $m);
        echo '      filas del informe: '.count($m[0])."\n";
    }
}
comparar('informe_por_get_vuelve', pedir('GET', $urlCi.'informe_usuarios', $ck), pedir('GET', $urlLv.'informe_usuarios', $ck), $bases);

// ------------------------------------------------------------------ 3. Seguridad igual
$sinToken = ['propio' => '1', 'tipoInforme' => '1', 'fechaDesde' => $hoy];
$a = pedir('POST', $urlCi.'informe_usuarios', $ck, $sinToken);
$b = pedir('POST', $urlLv.'informe_usuarios', $ck, $sinToken);
$a['cuerpo'] = strip_tags($a['cuerpo']);
$b['cuerpo'] = strip_tags($b['cuerpo']);
comparar('csrf_sin_token_403', $a, $b, $bases);
$ajax = ['X-Requested-With: XMLHttpRequest'];
comparar('csrf_sin_token_ajax_403', pedir('POST', $urlCi.'informe_usuarios', $ck, $sinToken, $ajax), pedir('POST', $urlLv.'informe_usuarios', $ck, $sinToken, $ajax), $bases);

$anonimo = [$cookieCsrf => $csrf];
comparar('sin_sesion_formulario', pedir('GET', $urlCi.'acumulado_usuario', $anonimo), pedir('GET', $urlLv.'acumulado_usuario', $anonimo), $bases);
comparar('sin_sesion_ajax_401', pedir('GET', $urlCi.'acumulado_usuario', $anonimo, [], $ajax), pedir('GET', $urlLv.'acumulado_usuario', $anonimo, [], $ajax), $bases);
$falsa = [$cookieSesion => str_repeat('a', 32), $cookieCsrf => $csrf];
comparar('sesion_inventada', pedir('GET', $urlCi.'acumulado_usuario', $falsa), pedir('GET', $urlLv.'acumulado_usuario', $falsa), $bases);

[$ckCaja] = ingresar($urlCi, $cajero, $clave);
$a = pedir('GET', $urlCi.'acumulado_usuario', $ckCaja);
$sA = sesionArchivo($ckCaja[$cookieSesion])['dl_aviso_pendiente'] ?? sesionArchivo($ckCaja[$cookieSesion])['error'] ?? null;
[$ckCaja2] = ingresar($urlCi, $cajero, $clave);
$b = pedir('GET', $urlLv.'acumulado_usuario', $ckCaja2);
$sB = sesionArchivo($ckCaja2[$cookieSesion])['dl_aviso_pendiente'] ?? null;
comparar('sin_permiso_85_al_dashboard', $a, $b, $bases);
verificar('sin_permiso_deja_aviso', $sB !== null, 'aviso CI: '.json_encode($sA, JSON_UNESCAPED_UNICODE).' · Laravel: '.json_encode($sB, JSON_UNESCAPED_UNICODE));
comparar('sin_permiso_ajax_403', pedir('GET', $urlCi.'acumulado_usuario', $ckCaja, [], $ajax), pedir('GET', $urlLv.'acumulado_usuario', $ckCaja2, [], $ajax), $bases);

// ------------------------------------------------------------------ 4. Login incorrecto y cierre de sesión
[$c1, $malCi] = ingresar($urlCi, $admin, $clave.'x');
[$c2, $malLv] = ingresar($urlLv, $admin, $clave.'x');
$malCi['cuerpo'] = $malLv['cuerpo'] = '';
comparar('login_clave_incorrecta', $malCi, $malLv, $bases);
$fCi = sesionArchivo($c1[$cookieSesion] ?? '') ?? [];
$fLv = sesionArchivo($c2[$cookieSesion] ?? '') ?? [];
verificar('login_incorrecto_mismo_aviso', ($fCi['alerta'] ?? null) === ($fLv['alerta'] ?? null) && ($fLv['alerta'] ?? null) === 'error_usuario()', 'alerta CI '.json_encode($fCi['alerta'] ?? null).' · Laravel '.json_encode($fLv['alerta'] ?? null));
// Desbloquear el contador del administrador tras el fallo (base de prueba)
[$ckOtra] = ingresar($urlCi, $admin, $clave); // desbloquea el contador tras el fallo
[$ckCsp] = ingresar($urlCi, $usuarioInforme, $clave);

// Proyectodiamantes 3.9.0: por GET no cierra (vuelve al tablero); solo por POST con el token CSRF
comparar('cerrar_sesion_por_get_no_cierra', pedir('GET', $urlCi.'cerrar_sesion', $ckCi), pedir('GET', $urlLv.'cerrar_sesion', $ckLv), $bases);
$a = pedir('POST', $urlCi.'cerrar_sesion', $ckCi, [$cookieCsrf => $ckCi[$cookieCsrf]]);
$b = pedir('POST', $urlLv.'cerrar_sesion', $ckLv, [$cookieCsrf => $ckLv[$cookieCsrf]]);
$a['cuerpo'] = $b['cuerpo'] = '';
comparar('cerrar_sesion', $a, $b, $bases);
$tras = pedir('GET', $urlCi.'dashboard', array_merge($ckLv, $b['cookies']));
verificar('tras_cerrar_en_laravel_ci_pide_ingreso', $tras['codigo'] !== 200 || ! str_contains($tras['cuerpo'], 'dl-menu-pie'), 'código '.$tras['codigo']);
verificar('id_anterior_invalidado', sesionArchivo($ckLv[$cookieSesion] ?? '') === null, 'el archivo de la sesión anterior ya no existe');
// Regresión: cerrar sesión pasados 5 minutos de la última rotación. La petición rota el id al empezar; el de la cookie
// también se tiene que borrar o seguiría abriendo el sistema hasta que venza (falla encontrada en el equipo local).
foreach (['ci' => $urlCi, 'laravel' => $urlLv] as $app => $url) {
    [$ckR] = ingresar($url, $admin, $clave);
    $archivoR = $rutaSesiones.DIRECTORY_SEPARATOR.$cookieSesion.($ckR[$cookieSesion] ?? '');
    $datosR = is_file($archivoR) ? SesionCi::decodificar((string) file_get_contents($archivoR)) : [];
    $datosR['__ci_last_regenerate'] = time() - 400;
    file_put_contents($archivoR, SesionCi::codificar($datosR));
    pedir('POST', $url.'cerrar_sesion', $ckR, [$cookieCsrf => $ckR[$cookieCsrf] ?? '']);
    clearstatcache(); // is_file() de arriba quedó en la caché de PHP
    $borrado = ! is_file($archivoR);
    $tras = pedir('GET', $urlCi.'dashboard', $ckR); // CodeIgniter abre un archivo vacío con ese id: no debe ver una sesión
    verificar("id_rotado_invalidado_al_cerrar_$app", $borrado && ! str_contains($tras['cuerpo'], 'dl-menu-pie'),
        'archivo '.($borrado ? 'borrado' : 'sigue').', tablero con la cookie anterior: código '.$tras['codigo']);
}

// ------------------------------------------------------------------ cabeceras de seguridad de Laravel
$f = pedir('GET', $urlLv.'acumulado_usuario', $ckCsp);
$csp = $f['cabeceras']['content-security-policy'] ?? '';
preg_match('/nonce="([0-9a-f]{32})"/', $f['cuerpo'], $mn);
verificar('csp_con_nonce_de_la_pagina', isset($mn[1]) && str_contains($csp, "'nonce-{$mn[1]}'") && ! str_contains($csp, 'unsafe-inline\' \'unsafe-eval\' connect'), 'CSP con el nonce de los <script>');
// Como CI_Session, la cookie solo se reenvía al crear o regenerar la sesión o en AJAX: se revisa la que crea la pantalla de ingreso
$fIngreso = pedir('GET', $urlLv.'inicio');
verificar('cookie_sesion_httponly_samesite', (bool) preg_match('/ci_session_diamond=.*httponly.*samesite=lax/i', implode(' ', (array) ($fIngreso['cabeceras']['set-cookie'] ?? ''))), $fIngreso['cabeceras']['set-cookie'] ?? '');
verificar('cabeceras_x_frame_y_nosniff', ($f['cabeceras']['x-frame-options'] ?? '') === 'SAMEORIGIN' && ($f['cabeceras']['x-content-type-options'] ?? '') === 'nosniff', '');

// ------------------------------------------------------------------ resumen
terminar();

function terminar(): never
{
    global $resultados, $instancia, $urlCi, $urlLv, $salida, $fallas;
    $md = "# Paridad $instancia — ".date('Y-m-d H:i')."\n\nCodeIgniter `$urlCi` ↔ Laravel `$urlLv`\n\n| Caso | Resultado | Código | Cuerpo | Contenido | Notas |\n|---|---|---:|---|---|---|\n";
    foreach ($resultados as [$n, $ok, $cod, $len, $comp, $cont, $dif]) {
        $md .= sprintf("| %s | %s | %s | %s | %s | %s |\n", $n, $ok ? 'OK' : '**FALLA**', $cod ?? '', $comp === null ? '' : ($comp ? 'igual' : 'distinto'), $cont === null ? '' : ($cont ? 'igual' : 'distinto'), str_replace('|', '/', implode('; ', $dif)));
    }
    file_put_contents("$salida/reporte.md", $md);
    echo "\n".($fallas === 0 ? 'TODO IGUAL' : "$fallas FALLA(S)")." · reporte: tests/Paridad/salida/$instancia/reporte.md\n";
    exit($fallas === 0 ? 0 : 1);
}
