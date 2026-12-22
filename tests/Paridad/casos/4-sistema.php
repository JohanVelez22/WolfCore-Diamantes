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

return [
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
];
