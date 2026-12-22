<?php

// Herramientas › Copias de Seguridad (100) y Estado del Sistema (101), solo lectura (docs/modulos/4-sistema.md).
// Formato: tests/Paridad/paridad.php. El administrador de prueba tiene 100, 101 y 102. La copia de laboratorio no tiene
// respaldos ni BACKUP_DIR: la pantalla muestra el aviso de configuración y la lista vacía.
// Estado del Sistema revisa la instalación que la sirve (registro de errores, entorno, cookie, CSP): CodeIgniter y
// Laravel no pueden dar los mismos valores. Se compara la estructura (secciones y comprobaciones de PHP, base de datos
// y migraciones, que sí son las mismas) quitando las secciones Servidor y Seguridad y la hora.

$estructura = ['normalizar' => [
    '#<section class="dl-seccion" aria-labelledby="sec-est-(servidor|seguridad)">.*?</section>#s' => '',
    '#<section class="dl-seccion" aria-labelledby="sec-est-resumen">.*?</section>#s' => '',
    '#\(solo lectura\) · \d{2}/\d{2}/\d{4} \d{2}:\d{2}#' => '(solo lectura) · F',
    '#<tr data-nivel="\w+">\s*<td><strong>Servidor web</strong>.*?</tr>#s' => '',
]];

// Respaldos sintéticos (990001-990004, solo en la base de prueba; se borran después): automático correcto de hace
// 2 horas con fotos y verificado, manual conservado de hace 3 días con restauración probada, automático con error y
// manual eliminado por retención.
$borrar = 'DELETE FROM dipei.respaldo WHERE respaldo_id BETWEEN 990001 AND 990010';
$sinteticos = "INSERT INTO dipei.respaldo (respaldo_id, respaldo_fecha, respaldo_tipo, respaldo_estado, respaldo_base, respaldo_archivo, respaldo_tamano,
        respaldo_sha256, respaldo_archivos, respaldo_archivos_tamano, respaldo_archivos_cuenta, respaldo_duracion_ms, respaldo_mensaje, respaldo_conservar,
        fk_usuario, respaldo_ip, verificado_fecha, verificado_ok, verificado_mensaje, descargas, restaurado_base, restaurado_fecha, restaurado_ok,
        restaurado_detalle, restaurado_base_borrada, eliminado_fecha, eliminado_motivo, eliminado_por)
    VALUES
    (990001, date_trunc('minute', localtimestamp) - interval '2 hours', 'AUTOMATICO', 'OK', 'diamond_app_prueba', 'wc_990001.dump', 1048576,
        repeat('a', 64), 'wc_990001.zip', 5242880, 12, 4200, 'Correcto', false, NULL, NULL, date_trunc('minute', localtimestamp) - interval '1 hour', true, '120 objetos', 0,
        NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
    (990002, date_trunc('minute', localtimestamp) - interval '3 days', 'MANUAL', 'OK', 'diamond_app_prueba', 'wc_990002.dump', 2048,
        repeat('b', 64), NULL, NULL, NULL, 900, 'Correcto', true, 990200, '127.0.0.1', NULL, NULL, NULL, 2,
        'diamond_app_prueba_verif_x', date_trunc('minute', localtimestamp) - interval '2 days', true, '{\"tablas\": 3}', date_trunc('minute', localtimestamp) - interval '1 day', NULL, NULL, NULL),
    (990003, date_trunc('minute', localtimestamp) - interval '1 hour', 'AUTOMATICO', 'ERROR', 'diamond_app_prueba', NULL, NULL,
        NULL, NULL, NULL, NULL, NULL, 'pg_dump: sin conexión', false, NULL, NULL, NULL, NULL, NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
    (990004, date_trunc('minute', localtimestamp) - interval '40 days', 'MANUAL', 'ELIMINADO', 'diamond_app_prueba', 'wc_990004.dump', 4096,
        repeat('c', 64), NULL, NULL, NULL, 800, 'Correcto', false, 990200, '127.0.0.1', NULL, NULL, NULL, 0, NULL, NULL, NULL, NULL, NULL,
        date_trunc('minute', localtimestamp) - interval '10 days', 'RETENCION', NULL)";
$conRespaldos = fn (array $caso) => $caso + ['antes' => [$borrar, $sinteticos], 'despues' => [$borrar]];

// Acciones en Laravel (WCD-FEAT-063): conservar y descargar. Archivos sintéticos del respaldo 990001 en BACKUP_DIR del
// laboratorio (/tmp/wc_respaldos, el mismo en las dos aplicaciones); el .dump de 990002 no existe a propósito.
$dirRespaldos = '/tmp/wc_respaldos';
if (is_dir($dirRespaldos)) {
    file_put_contents("$dirRespaldos/wc_990001.dump", "PGDMP sintético de paridad\n".str_repeat('x', 3000));
    file_put_contents("$dirRespaldos/wc_990001.zip", "PK sintético de paridad\n");
    @unlink("$dirRespaldos/wc_990002.dump");
}
$efectoRespaldo = 'SELECT respaldo_id, respaldo_conservar, descargas, descargado_por, descargado_fecha IS NOT NULL AS descargado
    FROM dipei.respaldo WHERE respaldo_id BETWEEN 990001 AND 990004 ORDER BY 1';
$conservar = fn (array $datos, array $extra = []) => $conRespaldos($extra + ['ruta' => 'respaldos_conservar', 'metodo' => 'POST', 'ajax' => true,
    'datos' => $datos, 'efecto' => $efectoRespaldo]);
// Un respaldo con fotos siempre tiene su sha256 (sin él, CodeIgniter de desarrollo pinta un aviso antes del archivo)
$shaZip = "UPDATE dipei.respaldo SET respaldo_archivos_sha256 = repeat('d', 64) WHERE respaldo_id = 990001";
$descargar = fn (array $datos, array $extra = []) => $extra + ['ruta' => 'respaldos_descargar', 'metodo' => 'POST', 'datos' => $datos,
    'efecto' => $efectoRespaldo, 'antes' => [$borrar, $sinteticos, $shaZip], 'despues' => [$borrar]];

return [
    'conservar_marca' => $conservar(['id' => '990001', 'conservar' => '1']),
    'conservar_desmarca' => $conservar(['id' => '990002', 'conservar' => '0']),
    'conservar_con_error' => $conservar(['id' => '990003', 'conservar' => '1']),
    'conservar_eliminado' => $conservar(['id' => '990004', 'conservar' => '1']),
    'conservar_inexistente' => $conservar(['id' => '999999', 'conservar' => '1']),
    'conservar_id_texto' => $conservar(['id' => '1 OR 1=1', 'conservar' => '1']),
    'conservar_sin_ajax' => $conservar(['id' => '990001', 'conservar' => '1'], ['ajax' => false]),
    'descargar_bd' => $descargar(['id' => '990001', 'parte' => 'bd']),
    'descargar_archivos' => $descargar(['id' => '990001', 'parte' => 'archivos']),
    'descargar_parte_rara' => $descargar(['id' => '990001', 'parte' => '../etc']),
    'descargar_archivo_ausente' => $descargar(['id' => '990002']),
    'descargar_sin_zip' => $descargar(['id' => '990002', 'parte' => 'archivos']),
    'descargar_con_error' => $descargar(['id' => '990003']),
    'descargar_eliminado' => $descargar(['id' => '990004']),
    'descargar_por_get' => $conRespaldos(['ruta' => 'respaldos_descargar', 'datos' => ['id' => '990001'], 'efecto' => $efectoRespaldo]),
    'respaldos' => ['ruta' => 'respaldos'],
    'respaldos_lista' => ['ruta' => 'respaldos_lista', 'ajax' => true],
    'respaldos_lista_sin_ajax' => ['ruta' => 'respaldos_lista'],
    'respaldos_sin_sesion' => ['ruta' => 'respaldos', 'usuario' => 'ninguno'],
    'respaldos_con_filas' => $conRespaldos(['ruta' => 'respaldos']),
    'respaldos_lista_con_filas' => $conRespaldos(['ruta' => 'respaldos_lista', 'ajax' => true]),
    'estado_sistema' => ['ruta' => 'estado_sistema'] + $estructura,
    'estado_sistema_con_respaldos' => $conRespaldos(['ruta' => 'estado_sistema']) + $estructura,
    'estado_sistema_sin_sesion' => ['ruta' => 'estado_sistema', 'usuario' => 'ninguno'],
    // Con aviso en la sesión (al final, sesión aparte)
    'respaldos_cajero' => ['ruta' => 'respaldos', 'usuario' => 'cajero_resp'],
    'respaldos_lista_cajero' => ['ruta' => 'respaldos_lista', 'ajax' => true, 'usuario' => 'cajero_resp2'],
    'estado_sistema_cajero' => ['ruta' => 'estado_sistema', 'usuario' => 'cajero_est'],
    'conservar_cajero' => $conservar(['id' => '990001', 'conservar' => '1'], ['usuario' => 'cajero_resp3']),
    'descargar_cajero' => $descargar(['id' => '990001'], ['usuario' => 'cajero_resp4']),
    'descargar_jefe_sin_102' => $descargar(['id' => '990001'], ['usuario' => 'jefe_resp']),
];
