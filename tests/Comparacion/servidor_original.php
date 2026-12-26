<?php

/**
 * WCD-QA-007: enrutador para levantar el programa original (CodeIgniter) con el servidor de PHP, sin tocar sus archivos y sin envíos.
 *
 *   php -d disable_functions=mail -d allow_url_fopen=0 -S 127.0.0.1:8301 -t <carpeta del original> servidor_original.php
 *
 * Con PHP 7.4 y sin la extensión curl. En PHP 8 el original falla al renovar mayores y vehículos: compara el texto 'null' con 0, y eso cambió.
 */
if (extension_loaded('curl') || ini_get('allow_url_fopen') || function_exists('mail') || PHP_VERSION_ID >= 80000) {
    http_response_code(500);
    exit('El original se levanta con PHP 7.4, sin la extensión curl, y con mail y allow_url_fopen desactivados: así funciona como en las sucursales y no envía nada.');
}
require __DIR__.'/sin_envios.php';

$ruta = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$raiz = $_SERVER['DOCUMENT_ROOT'];
if ($ruta !== '/' && is_file($raiz.$ruta) && substr($ruta, -4) !== '.php') {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $raiz.'/index.php';
$_SERVER['PATH_INFO'] = $ruta;
$_SERVER['PHP_SELF'] = '/index.php'.$ruta;
$_SERVER['CI_ENV'] = 'production';
chdir($raiz);
require $raiz.'/index.php';
