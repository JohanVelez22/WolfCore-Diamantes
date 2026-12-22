<?php

// WCD-PERF-001: tiempos de respuesta de las pantallas GET de los casos de paridad, en CodeIgniter y Laravel
// (3 pasadas por pantalla, mediana). Solo lectura: omite los casos que escriben o preparan datos.
// Uso: php tests/Rendimiento/tiempos.php [url_ci] [url_laravel]   (usuario y clave salen de .env.paridad, no versionado)
$raiz = dirname(__DIR__, 2);
$env = [];
foreach (file("$raiz/.env.paridad", FILE_IGNORE_NEW_LINES) as $l) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $l, $m)) {
        $env[$m[1]] = $m[2];
    }
}
function pedir($m, $url, $ck = [], $d = [], $ajax = false)
{
    $ch = curl_init($url);
    $nuevas = [];
    $h = $ck ? ['Cookie: '.implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($ck), $ck))] : [];
    if ($ajax) {
        $h[] = 'X-Requested-With: XMLHttpRequest';
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_TIMEOUT => 120,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$nuevas) {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $l, $x) && $x[2] !== 'deleted') {
                $nuevas[$x[1]] = $x[2];
            }

return strlen($l);
        }]);
    if ($m === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($d));
    }
    $t = microtime(true);
    $b = curl_exec($ch);
    $t = microtime(true) - $t;

    return ['t' => $t, 'cod' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'ck' => $nuevas, 'len' => strlen((string) $b)];
}
function ingresar($base, $u, $c)
{
    $r = pedir('GET', $base);
    $ck = $r['ck'];
    $r = pedir('POST', $base.'iniciar_sesion', $ck, ['usuario' => $u, 'password' => $c, 'csrf_diamond' => $ck['csrf_diamond']]);

    return array_merge($ck, $r['ck']);
}
$apps = ['ci' => $argv[1] ?? 'http://127.0.0.1:8201/', 'lv' => $argv[2] ?? 'http://127.0.0.1:8202/'];
$ck = [];
foreach ($apps as $a => $b) {
    $ck[$a] = ingresar($b, $env['PARIDAD_DIAMANTES_ADMIN'], $env['PARIDAD_CLAVE']);
}
$rutas = [];
foreach (glob("$raiz/tests/Paridad/casos/*.php") as $f) {
    if (preg_match('/sqlPrueba\\(|pedir\\(|ingresar\\(|file_put_contents/', file_get_contents($f))) {
        continue;
    }
    foreach ((require $f) as $n => $c) {
        if (($c['metodo'] ?? 'GET') !== 'GET' || isset($c['usuario']) || isset($c['antes'])) {
            continue;
        }
        $r = $c['ruta'].(! empty($c['datos']) ? '?'.http_build_query($c['datos']) : '');
        $rutas[$r] = $c['ajax'] ?? false;
    }
}
$filas = [];
foreach ($rutas as $r => $ajax) {
    $t = [];
    foreach ($apps as $a => $b) {
        $v = [];
        for ($i = 0; $i < 3; $i++) {
            $v[] = pedir('GET', $b.$r, $ck[$a], [], $ajax)['t'];
        } sort($v);
        $t[$a] = $v[1];
    }
    $filas[] = [$r, $t['ci'], $t['lv']];
}
usort($filas, fn ($x, $y) => max($y[1], $y[2]) <=> max($x[1], $x[2]));
$sci = array_sum(array_column($filas, 1));
$slv = array_sum(array_column($filas, 2));
printf("%d rutas GET · suma de medianas CI %.1f s · Laravel %.1f s\n", count($filas), $sci, $slv);
$lento = array_filter($filas, fn ($f) => $f[2] > $f[1] * 1.5 && $f[2] > 0.15);
printf("Laravel >1.5x más lento que CI (y >150 ms): %d\n", count($lento));
foreach (array_slice($lento, 0, 15) as $f) {
    printf("  %-60s CI %6.3f  LV %6.3f\n", substr($f[0], 0, 60), $f[1], $f[2]);
}
echo "Las 20 más lentas:\n";
foreach (array_slice($filas, 0, 20) as $f) {
    printf("  %-60s CI %6.3f  LV %6.3f\n", substr($f[0], 0, 60), $f[1], $f[2]);
}
