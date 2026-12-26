<?php

/**
 * WCD-QA-007: enrutador para levantar el programa nuevo con el servidor de PHP. Los estilos y guiones que todavía están en Proyectodiamantes
 * se leen de su carpeta (variable PROYECTODIAMANTES). Lo usa servidores.cjs.
 */
$ruta = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$publica = dirname(__DIR__, 2).'/public';
foreach (array_filter([getenv('PROYECTODIAMANTES'), $publica]) as $raiz) {
    if (preg_match('#^/(assets|public|vendor|build|favicon)#', $ruta) && ! str_contains($ruta, '..') && ! str_ends_with($ruta, '.php') && is_file($raiz.$ruta)) {
        $tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ico' => 'image/x-icon'];
        header('Content-Type: '.($tipos[pathinfo($ruta, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
        header('Cache-Control: max-age=600');
        readfile($raiz.$ruta);

        return true;
    }
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $publica.'/index.php';
require $publica.'/index.php';
