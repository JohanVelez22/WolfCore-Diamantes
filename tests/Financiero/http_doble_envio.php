<?php

/**
 * WCD-FIN-004 · Doble envío y permisos por HTTP en el laboratorio (orden de continuidad 2026-12-22, punto 4).
 *
 * Complementa e2e_operaciones.php (funciones de la base) con lo que pasa por las aplicaciones: un mismo formulario
 * de movimiento de caja (campo dl_envio) enviado varias veces A LA VEZ a Laravel, de Laravel a CodeIgniter y al
 * revés, y operaciones de dinero sin sesión o sin permiso. Cuenta lo que quedó en dipei.movimiento y dipei.caja.
 * Para que las peticiones lleguen de verdad en paralelo levanta un Laravel aparte con 4 procesos
 * (PHP_CLI_SERVER_WORKERS=4) en 127.0.0.1:8203 y lo apaga al final.
 *
 * Los movimientos de prueba llevan la descripción "PARIDAD MOV DOBLE ..." y se borran al final con su caja (y las
 * secuencias vuelven al máximo). Solo contra una copia _prueba (lee .env.paridad).
 *
 * Uso: php tests/Financiero/http_doble_envio.php [url CodeIgniter] [url Laravel]
 *   (por defecto http://127.0.0.1:8201/ y http://127.0.0.1:8202/). Sale con código 1 si algo falla.
 */
$raiz = dirname(__DIR__, 2);
$env = [];
foreach (is_file("$raiz/.env.paridad") ? file("$raiz/.env.paridad", FILE_IGNORE_NEW_LINES) : [] as $linea) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $linea, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$dsn = (string) ($env['PARIDAD_PG_DSN'] ?? '');
if (! preg_match('/dbname=[A-Za-z0-9_]+_prueba(;|$)/', $dsn)) {
    fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba.\n");
    exit(2);
}
$pdo = new PDO($dsn, (string) ($env['PARIDAD_PG_USUARIO'] ?? ''), (string) ($env['PARIDAD_PG_CLAVE'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET TIME ZONE 'America/Bogota'");
$urlCi = $argv[1] ?? 'http://127.0.0.1:8201/';
$urlLv = $argv[2] ?? 'http://127.0.0.1:8202/';
$urlLvParalelo = 'http://127.0.0.1:8203/';
// En Windows PHP no abre varios procesos (PHP_CLI_SERVER_WORKERS): se dan varios servidores ya abiertos, separados por comas
$paralelos = array_values(array_filter(explode(',', (string) getenv('PARIDAD_PARALELOS'))));
$clave = (string) ($env['PARIDAD_CLAVE'] ?? '');

$fallas = 0;
function verificar(string $nombre, bool $cumple, string $detalle = ''): void
{
    global $fallas;
    $fallas += $cumple ? 0 : 1;
    printf("%s %s%s\n", $cumple ? 'OK    ' : 'FALLA ', $nombre, $detalle !== '' ? "  ($detalle)" : '');
}

/** @return array{codigo: int, cuerpo: string, cookies: array<string, string>} */
function pedir(string $metodo, string $url, array $cookies = [], array $datos = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, opciones($metodo, $cookies, $datos));
    $cuerpo = (string) curl_exec($ch);
    $r = ['codigo' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'cuerpo' => $cuerpo, 'cookies' => $GLOBALS['ultimasCookies'] ?? []];
    curl_close($ch);

    return $r;
}

/** @return array<int, mixed> */
function opciones(string $metodo, array $cookies, array $datos): array
{
    $GLOBALS['ultimasCookies'] = [];
    $o = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => array_merge($cookies ? ['Cookie: '.implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($cookies), $cookies))] : [],
            ($GLOBALS['ajax'] ?? false) ? ['X-Requested-With: XMLHttpRequest'] : []),
        CURLOPT_HEADERFUNCTION => function ($ch, string $h): int {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $h, $m) && $m[2] !== 'deleted') {
                $GLOBALS['ultimasCookies'][$m[1]] = $m[2];
            }

            return strlen($h);
        },
    ];
    if ($metodo === 'POST') {
        $o[CURLOPT_POSTFIELDS] = http_build_query($datos);
    }

    return $o;
}

/** Inicia sesión y devuelve las cookies (sesión y CSRF). */
function ingresar(string $base, string $usuario, string $clave): array
{
    $inicio = pedir('GET', $base);
    $ck = $inicio['cookies'];
    $r = pedir('POST', $base.'iniciar_sesion', $ck, ['usuario' => $usuario, 'password' => $clave, 'csrf_diamond' => $ck['csrf_diamond'] ?? '']);

    return array_merge($ck, $r['cookies']);
}

/**
 * El mismo POST $n veces a la vez (curl_multi), repartido si se dan varias direcciones.
 *
 * @param  string|list<string>  $url
 * @return list<int> códigos HTTP
 */
function enParalelo(string|array $url, array $cookies, array $datos, int $n): array
{
    $multi = curl_multi_init();
    $hs = [];
    for ($i = 0; $i < $n; $i++) {
        $ch = curl_init(((array) $url)[$i % count((array) $url)]);
        curl_setopt_array($ch, opciones('POST', $cookies, $datos));
        curl_multi_add_handle($multi, $ch);
        $hs[] = $ch;
    }
    do {
        curl_multi_exec($multi, $activos);
        curl_multi_select($multi);
    } while ($activos > 0);
    $codigos = [];
    foreach ($hs as $ch) {
        $codigos[] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);

    return $codigos;
}

function uuid(): string
{
    $b = bin2hex(random_bytes(16));

    return substr($b, 0, 8).'-'.substr($b, 8, 4).'-4'.substr($b, 13, 3).'-a'.substr($b, 17, 3).'-'.substr($b, 20, 12);
}

$uno = fn (string $sql, array $p = []) => (function () use ($pdo, $sql, $p) {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetchColumn();
})();
$limpiar = function () use ($pdo): void {
    $pdo->exec("WITH m AS (DELETE FROM dipei.movimiento WHERE movimiento_descripcion LIKE 'PARIDAD MOV DOBLE%' RETURNING fk_caja) DELETE FROM dipei.caja WHERE caja_id IN (SELECT fk_caja FROM m)");
    $pdo->exec("SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento))");
    $pdo->exec("SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))");
};
$movimientos = fn (string $marca) => (int) $uno('SELECT count(*) FROM dipei.movimiento WHERE movimiento_descripcion = ?', [strtoupper($marca)]);
$cajas = fn (string $marca) => (int) $uno('SELECT count(*) FROM dipei.caja c JOIN dipei.movimiento m ON m.fk_caja = c.caja_id WHERE m.movimiento_descripcion = ? AND c.caja_activa', [strtoupper($marca)]);

// Persona sintética de paridad (la crea la paridad de movimientos)
$pdo->exec("INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
$formulario = fn (string $marca, string $envio, string $csrf) => ['idCliente' => '990301', 'Tipo_Documento' => '1', 'Cedula_Cliente' => 'PARIDAD301',
    'Telefono_Cliente' => '3010000000', 'Nombres_Cliente' => 'cliente', 'Apellidos_Cliente' => 'de paridad', 'Direccion_Cliente' => 'calle 301',
    'Email_Cliente' => 'cliente@prueba.local', 'Departamento_Cliente' => '66', 'Municipio_Cliente' => '66001', 'Concepto_Movimiento' => '3',
    'Fecha_Movimiento' => date('Y-m-d'), 'obs' => $marca, 'Valor_Movimiento' => '10.000', 'ruta' => 'ingresos', 'numero' => '1',
    'Tipo_Movimiento' => '1', 'Tipo_Compra' => '1', 'dl_envio' => $envio, 'csrf_diamond' => $csrf];

// Laravel con 4 procesos para peticiones simultáneas de verdad
$servidor = null;
if ($paralelos) {
    $urlLvParalelo = $paralelos[0];
} else {
    $servidor = proc_open([PHP_BINARY, '-S', '127.0.0.1:8203', "$raiz/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $tubos, "$raiz/public",
        ['PHP_CLI_SERVER_WORKERS' => '4', 'WOLFCORE_INSTANCIA' => 'diamantes', 'PATH' => getenv('PATH'), 'TMPDIR' => sys_get_temp_dir()]);
    for ($i = 0; $i < 50 && @file_get_contents($urlLvParalelo.'inicio') === false; $i++) {
        usleep(100000);
    }
}

try {
    $limpiar();
    $admin = (string) $env['PARIDAD_DIAMANTES_ADMIN'];

    // 1. El mismo formulario 6 veces a la vez en Laravel (4 procesos)
    $ck = ingresar($urlLvParalelo, $admin, $clave);
    $marca = 'paridad mov doble simultaneo';
    $codigos = enParalelo(array_map(fn (string $u): string => $u.'guardar_movimientos', $paralelos ?: [$urlLvParalelo]), $ck, $formulario($marca, uuid(), $ck['csrf_diamond']), 6);
    verificar('Laravel, 6 envíos simultáneos del mismo formulario: un solo movimiento', $movimientos($marca) === 1, 'movimientos '.$movimientos($marca).', códigos '.implode(',', $codigos));
    verificar('Laravel, 6 envíos simultáneos: una sola fila activa en caja', $cajas($marca) === 1, 'cajas '.$cajas($marca));

    // 2. Mismo formulario: primero a CodeIgniter y luego a Laravel (tabla compartida dipei.envio_formulario)
    $marca = 'paridad mov doble ci luego laravel';
    $envio = uuid();
    $ckCi = ingresar($urlCi, $admin, $clave);
    pedir('POST', $urlCi.'guardar_movimientos', $ckCi, $formulario($marca, $envio, $ckCi['csrf_diamond']));
    $ckLv = ingresar($urlLv, $admin, $clave);
    pedir('POST', $urlLv.'guardar_movimientos', $ckLv, $formulario($marca, $envio, $ckLv['csrf_diamond']));
    verificar('CodeIgniter y luego Laravel con el mismo formulario: un solo movimiento', $movimientos($marca) === 1, 'movimientos '.$movimientos($marca));

    // 3. Al revés
    $marca = 'paridad mov doble laravel luego ci';
    $envio = uuid();
    pedir('POST', $urlLv.'guardar_movimientos', $ckLv, $formulario($marca, $envio, $ckLv['csrf_diamond']));
    pedir('POST', $urlCi.'guardar_movimientos', $ckCi, $formulario($marca, $envio, $ckCi['csrf_diamond']));
    verificar('Laravel y luego CodeIgniter con el mismo formulario: un solo movimiento', $movimientos($marca) === 1, 'movimientos '.$movimientos($marca));

    // 4. Dos formularios distintos (dos envíos legítimos) sí quedan los dos
    $marca = 'paridad mov doble dos formularios';
    pedir('POST', $urlLv.'guardar_movimientos', $ckLv, $formulario($marca, uuid(), $ckLv['csrf_diamond']));
    pedir('POST', $urlLv.'guardar_movimientos', $ckLv, $formulario($marca, uuid(), $ckLv['csrf_diamond']));
    verificar('dos formularios distintos: quedan los dos movimientos (el control no bloquea lo legítimo)', $movimientos($marca) === 2, 'movimientos '.$movimientos($marca));

    // 5. Sin sesión, sin CSRF y cajero sin permiso: nada se registra
    $marca = 'paridad mov doble sin sesion';
    $anonimo = ['csrf_diamond' => md5('anonimo')];
    foreach (['ci' => $urlCi, 'laravel' => $urlLv] as $app => $base) {
        pedir('POST', $base.'guardar_movimientos', $anonimo, $formulario($marca, uuid(), $anonimo['csrf_diamond']));
    }
    verificar('sin sesión (CI y Laravel): no registra movimiento', $movimientos($marca) === 0, 'movimientos '.$movimientos($marca));
    $marca = 'paridad mov doble sin csrf';
    foreach (['ci' => [$urlCi, $ckCi], 'laravel' => [$urlLv, $ckLv]] as $app => [$base, $c]) {
        $r = pedir('POST', $base.'guardar_movimientos', $c, ['csrf_diamond' => 'x'] + $formulario($marca, uuid(), 'otro'));
    }
    verificar('con token CSRF inválido (CI y Laravel): no registra movimiento', $movimientos($marca) === 0, 'movimientos '.$movimientos($marca));
    $cajero = (string) $env['PARIDAD_DIAMANTES_CAJERO'];
    $huellaCierres = fn () => (string) $uno('SELECT md5(COALESCE(string_agg(c::text, \'|\' ORDER BY c.cierre_id), \'\')) FROM dipei.caja_cierre c');
    $antes = $huellaCierres();
    $ultimo = (string) $uno('SELECT COALESCE(max(cierre_id), 0) FROM dipei.caja_cierre');
    foreach (['ci' => $urlCi, 'laravel' => $urlLv] as $app => $base) {
        $c = ingresar($base, $cajero, $clave);
        $GLOBALS['ajax'] = true;
        $r = pedir('POST', $base.'cierre_caja_reabrir', $c, ['id' => $ultimo, 'motivo' => 'prueba de permisos del laboratorio', 'csrf_diamond' => $c['csrf_diamond']]);
        $GLOBALS['ajax'] = false;
        verificar("cajero sin permiso 108 ($app): reabrir caja se niega y no cambia ningún cierre", $huellaCierres() === $antes && $r['codigo'] === 403, 'código '.$r['codigo'].', '.mb_substr(strip_tags($r['cuerpo']), 0, 80));
    }
} finally {
    $limpiar();
    if ($servidor) {
        proc_terminate($servidor);
        proc_close($servidor);
    }
    $restos = (int) $uno("SELECT count(*) FROM dipei.movimiento WHERE movimiento_descripcion LIKE 'PARIDAD MOV DOBLE%'");
    verificar('limpieza: no quedan movimientos de prueba', $restos === 0, "restos $restos");
}

echo $fallas ? "\n$fallas FALLA(S)\n" : "\nTODO CUADRA\n";
exit($fallas ? 1 : 0);
