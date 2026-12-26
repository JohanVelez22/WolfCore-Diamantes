<?php

/**
 * WCD-QA-007: evita que el programa original envíe algo fuera del equipo durante la comparación lado a lado.
 *
 * El original llama a Mekano, WhatsApp y Amazon con direcciones escritas en el código. Se levanta con un PHP SIN la extensión curl y estas
 * funciones ocupan su lugar: ninguna abre una conexión. A Mekano se le contesta lo que contestaría una factura nueva (el tercero y la referencia
 * existen, la factura todavía no) para que la operación termine como en la sucursal. Cada llamada evitada queda anotada en SIN_ENVIOS_REGISTRO.
 *
 * Escrito para PHP 7.4, la versión con la que se comporta bien el original.
 */
foreach (['POST' => 47, 'POSTFIELDS' => 10015, 'CONNECTTIMEOUT' => 78, 'TIMEOUT' => 13, 'RETURNTRANSFER' => 19913, 'SSL_VERIFYPEER' => 64, 'SSL_VERIFYHOST' => 81, 'URL' => 10002, 'HTTPHEADER' => 10023, 'CUSTOMREQUEST' => 10036, 'FOLLOWLOCATION' => 52, 'MAXREDIRS' => 68, 'ENCODING' => 10102, 'HTTP_VERSION' => 84, 'HTTPGET' => 80, 'HEADER' => 42, 'USERPWD' => 10005] as $nombre => $numero) {
    define('CURLOPT_'.$nombre, $numero);
}
define('CURL_HTTP_VERSION_1_1', 2);
define('CURLINFO_HTTP_CODE', 2097154);
define('CURLINFO_EFFECTIVE_URL', 1048577);

function curl_init($destino = '')
{
    return (object) ['destino' => (string) $destino];
}

function curl_setopt($peticion, $opcion, $valor)
{
    if ($opcion === CURLOPT_URL) {
        $peticion->destino = (string) $valor;
    }

    return true;
}

function curl_setopt_array($peticion, $opciones)
{
    foreach ($opciones as $opcion => $valor) {
        curl_setopt($peticion, $opcion, $valor);
    }

    return true;
}

function curl_exec($peticion)
{
    static $consultas = 0;
    file_put_contents(getenv('SIN_ENVIOS_REGISTRO') ?: sys_get_temp_dir().'/envios_evitados.log', date('c').' '.$peticion->destino.PHP_EOL, FILE_APPEND);
    if (strpos($peticion->destino, 'TApoloRestInterface/executequery') !== false) {
        return ++$consultas % 3 === 0 ? '{}' : '{"data":[1]}';
    }

    return strpos($peticion->destino, 'TApoloRestInterface') !== false ? '{"ok":1}' : false;
}

function curl_errno($peticion)
{
    return 7;
}

function curl_error($peticion)
{
    return 'Envío desactivado: entorno de comparación';
}

function curl_getinfo($peticion, $dato = null)
{
    return $dato === null ? ['http_code' => 0, 'url' => $peticion->destino] : ($dato === CURLINFO_EFFECTIVE_URL ? $peticion->destino : 0);
}

function curl_close($peticion): void {}
