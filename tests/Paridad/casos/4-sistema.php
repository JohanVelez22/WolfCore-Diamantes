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
$sinPermisos = ['#<section class="dl-seccion" aria-labelledby="sec-res-permiso".*?</section>#s' => ''];
// R-010: descargar es un permiso por persona. En estos casos lo tiene solo el administrador de prueba (101).
$permiso = ['DELETE FROM dipei.respaldo_descarga', 'DELETE FROM dipei.respaldo_autorizado',
    "INSERT INTO dipei.respaldo_autorizado (fk_usuario, es_dueno, otorga_motivo) VALUES (101, true, 'PARIDAD')"];
$efectoDescarga = "SELECT (SELECT json_agg(r) FROM ($efectoRespaldo) r) AS respaldos, (SELECT json_agg(json_build_array(d.fk_respaldo, d.fk_usuario, d.descarga_parte, d.descarga_permitida)) FROM dipei.respaldo_descarga d) AS registro";
$descargar = fn (array $datos, array $extra = []) => $extra + ['ruta' => 'respaldos_descargar', 'metodo' => 'POST', 'datos' => $datos,
    'efecto' => $efectoDescarga, 'antes' => [$borrar, $sinteticos, $shaZip, ...$permiso], 'despues' => [$borrar]];

// Acciones que escriben (WCD-FEAT-064). Respaldo 990005: manual correcto de hace 5 días, sin «Conservar», con un
// archivo .dump VÁLIDO pero diminuto (pg_dump de una base sintética de una tabla y 3 filas, creada y borrada aquí), así
// verificar, restaurar y eliminar corren de verdad sin volcar la copia del laboratorio. Las bases
// "diamond_app_prueba_verif_*" que crea restaurar se borran después de cada aplicación.
$mini = '/tmp/wc_paridad_mini.dump';
if (is_dir($dirRespaldos) && ! is_file($mini)) {
    global $env;
    $dsnMini = preg_replace('/dbname=[A-Za-z0-9_]+/', 'dbname=wc_paridad_mini_prueba', (string) ($env['PARIDAD_PG_DSN'] ?? ''));
    sqlPrueba(['DROP DATABASE IF EXISTS wc_paridad_mini_prueba', 'CREATE DATABASE wc_paridad_mini_prueba']);
    $pdoMini = new PDO($dsnMini, $env['PARIDAD_PG_USUARIO'] ?? '', $env['PARIDAD_PG_CLAVE'] ?? '');
    $pdoMini->exec("CREATE TABLE public.mini (id integer PRIMARY KEY, nombre text); INSERT INTO public.mini VALUES (1, 'uno'), (2, 'dos'), (3, 'tres')");
    $pdoMini = null;
    preg_match('/host=([^;]+)/', $dsnMini, $h);
    preg_match('/port=(\d+)/', $dsnMini, $pt);
    $proc = proc_open(['pg_dump', '--host='.($h[1] ?? '127.0.0.1'), '--port='.($pt[1] ?? '5432'), '--username='.($env['PARIDAD_PG_USUARIO'] ?? ''),
        '--no-password', '--format=custom', '--no-owner', '--file='.$mini, 'wc_paridad_mini_prueba'], [], $tub, null,
        array_merge(getenv(), ['PGPASSWORD' => $env['PARIDAD_PG_CLAVE'] ?? '']));
    proc_close($proc);
    sqlPrueba(['DROP DATABASE IF EXISTS wc_paridad_mini_prueba']);
}
$shaMini = is_file($mini) ? hash_file('sha256', $mini) : str_repeat('0', 64);
$tamMini = is_file($mini) ? filesize($mini) : 0;
$con990005 = "INSERT INTO dipei.respaldo (respaldo_id, respaldo_fecha, respaldo_tipo, respaldo_estado, respaldo_base, respaldo_archivo, respaldo_tamano,
        respaldo_sha256, respaldo_conteos, respaldo_duracion_ms, respaldo_conservar, fk_usuario)
    VALUES (990005, date_trunc('minute', localtimestamp) - interval '5 days', 'MANUAL', 'OK', 'diamond_app_prueba', 'wc_990005.dump', $tamMini,
        '$shaMini', '{\"public.mini\": 3}', 700, false, 990200)";
$copiarMini = function () use ($mini, $dirRespaldos): void {
    if (is_file($mini)) {
        copy($mini, "$dirRespaldos/wc_990005.dump");
    }
};
$borrarVerificacion = function (): void {
    foreach (sqlPrueba(["SELECT datname FROM pg_database WHERE datname ~ '^diamond_app_prueba_verif_[0-9]{14}$'"]) as $f) {
        sqlPrueba(['DROP DATABASE IF EXISTS "'.$f['datname'].'" WITH (FORCE)']);
    }
};
$efectoEscritura = "SELECT respaldo_id, respaldo_estado, verificado_ok, verificado_objetos, verificado_mensaje, eliminado_motivo, eliminado_por,
        eliminado_fecha IS NOT NULL AS eliminado, restaurado_ok, regexp_replace(restaurado_base, '[0-9]{14}$', 'F') AS restaurado_base,
        restaurado_detalle - 'segundos' AS restaurado_detalle, restaurado_base_borrada IS NOT NULL AS base_borrada,
        (SELECT count(*) FROM pg_database WHERE datname ~ '^diamond_app_prueba_verif_') AS bases_verif
    FROM dipei.respaldo WHERE respaldo_id BETWEEN 990001 AND 990005 ORDER BY 1";
$verifF = ['#_verif_\d{14}#' => '_verif_F', '#en [\d.]+ s:#' => 'en S s:', '#"segundos":[\d.]+#' => '"segundos":S'];
$accion = fn (string $ruta, array $datos, array $extra = []) => $extra + ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos,
    'efecto' => $efectoEscritura, 'antes' => [$borrar, $sinteticos, $shaZip, $con990005], 'despues' => [$borrar],
    'preparar' => $copiarMini, 'terminar' => $borrarVerificacion, 'normalizar' => $verifF];
$conBaseVerificacion = fn (string $base, ?string $borrada = null) => "UPDATE dipei.respaldo SET restaurado_base = '$base', restaurado_fecha = localtimestamp,
    restaurado_base_borrada = ".($borrada ?? 'NULL').' WHERE respaldo_id = 990005';

// Crear de verdad (pg_dump de la copia del laboratorio, ~185 MB y ~30 s por aplicación): cada aplicación hace su
// respaldo y lo verifica; se comparan el mensaje (sin número, tamaño ni segundos) y la fila. Después de cada aplicación
// se borran la fila y el archivo creados (solo respaldos de diamond_app_prueba fuera del rango sintético).
$borrarCreados = function () use ($dirRespaldos): void {
    foreach (sqlPrueba(["DELETE FROM dipei.respaldo WHERE respaldo_id NOT BETWEEN 990001 AND 990010 AND respaldo_base = 'diamond_app_prueba'
            AND respaldo_tipo = 'MANUAL' RETURNING respaldo_archivo, respaldo_archivos"]) as $f) {
        foreach ([$f['respaldo_archivo'], $f['respaldo_archivos']] as $nombre) {
            if ($nombre && preg_match('/^wolfcore_diamond_app_prueba_\\d{8}_\\d{6}_manual(_archivos\\.zip|\\.dump)$/', $nombre)) {
                @unlink("$dirRespaldos/$nombre");
            }
        }
    }
};
$efectoCreado = "SELECT respaldo_tipo, respaldo_estado, respaldo_base, respaldo_esquema, respaldo_archivos IS NULL AS sin_fotos, fk_usuario, respaldo_ip,
        verificado_ok, verificado_objetos, verificado_mensaje, respaldo_archivo ~ '^wolfcore_diamond_app_prueba_[0-9]{8}_[0-9]{6}_manual[.]dump$' AS nombre_ok,
        respaldo_conteos->>'dipei.compra_compra' AS compras, respaldo_mensaje
    FROM dipei.respaldo WHERE respaldo_id NOT BETWEEN 990001 AND 990010";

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
    // Escrituras (WCD-FEAT-064)
    'crear_real' => ['ruta' => 'respaldos_crear', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['archivos' => '0'], 'efecto' => $efectoCreado,
        'antes' => [$borrar], 'despues' => [$borrar], 'preparar' => $borrarCreados, 'terminar' => $borrarCreados,
        'normalizar' => ['/#\d+ creada \([\d,.]+ [KMG]?B\) en [\d.]+ s\./' => '#N creada (T) en S s.', '/"id":\d+/' => '"id":N']],
    'verificar_valido' => $accion('respaldos_verificar', ['id' => '990005']),
    'verificar_sha_y_lista_mal' => $accion('respaldos_verificar', ['id' => '990001']),
    'verificar_sin_archivo' => $accion('respaldos_verificar', ['id' => '990002']),
    'verificar_con_error' => $accion('respaldos_verificar', ['id' => '990003']),
    'verificar_eliminado' => $accion('respaldos_verificar', ['id' => '990004']),
    'verificar_inexistente' => $accion('respaldos_verificar', ['id' => '999999']),
    'verificar_sin_ajax' => $accion('respaldos_verificar', ['id' => '990005'], ['ajax' => false]),
    'eliminar_sin_confirmar' => $accion('respaldos_eliminar', ['id' => '990005']),
    'eliminar_confirmar_minusculas' => $accion('respaldos_eliminar', ['id' => '990005', 'confirmar' => 'eliminar']),
    'eliminar_valido' => $accion('respaldos_eliminar', ['id' => '990005', 'confirmar' => 'ELIMINAR']),
    'eliminar_conservado' => $accion('respaldos_eliminar', ['id' => '990002', 'confirmar' => 'ELIMINAR']),
    'eliminar_ultimo' => $accion('respaldos_eliminar', ['id' => '990001', 'confirmar' => 'ELIMINAR']),
    'eliminar_ya_eliminado' => $accion('respaldos_eliminar', ['id' => '990004', 'confirmar' => 'ELIMINAR']),
    'eliminar_inexistente' => $accion('respaldos_eliminar', ['id' => '999999', 'confirmar' => 'ELIMINAR']),
    'eliminar_sin_ajax' => $accion('respaldos_eliminar', ['id' => '990005', 'confirmar' => 'ELIMINAR'], ['ajax' => false]),
    'retencion_sin_confirmar' => $accion('respaldos_retencion', []),
    'retencion_nada_que_borrar' => $accion('respaldos_retencion', ['confirmar' => '1']),
    'retencion_sin_ajax' => $accion('respaldos_retencion', ['confirmar' => '1'], ['ajax' => false]),
    'restaurar_valido' => $accion('respaldos_restaurar', ['id' => '990005']),
    'restaurar_no_verifica' => $accion('respaldos_restaurar', ['id' => '990001']),
    'restaurar_con_error' => $accion('respaldos_restaurar', ['id' => '990003']),
    'restaurar_sin_ajax' => $accion('respaldos_restaurar', ['id' => '990005'], ['ajax' => false]),
    'borrar_base_ya_borrada' => $accion('respaldos_borrar_base', ['id' => '990002']),
    'borrar_base_sin_restaurar' => $accion('respaldos_borrar_base', ['id' => '990001']),
    'borrar_base_nombre_invalido' => $accion('respaldos_borrar_base', ['id' => '990005'], ['antes' => [$borrar, $sinteticos, $con990005, $conBaseVerificacion('diamond_app_prueba')]]),
    'borrar_base_no_existe' => $accion('respaldos_borrar_base', ['id' => '990005'], ['antes' => [$borrar, $sinteticos, $con990005, $conBaseVerificacion('diamond_app_prueba_verif_20261222000000')]]),
    'borrar_base_real' => $accion('respaldos_borrar_base', ['id' => '990005'], ['antes' => [$borrar, $sinteticos, $con990005,
        $conBaseVerificacion('diamond_app_prueba_verif_20261222000001'), 'CREATE DATABASE diamond_app_prueba_verif_20261222000001 TEMPLATE template0']]),
    'borrar_base_sin_ajax' => $accion('respaldos_borrar_base', ['id' => '990002'], ['ajax' => false]),
    // WCD-SEC-014 (D-15): «Quién puede descargar» solo existe en Laravel
    'respaldos' => ['ruta' => 'respaldos', 'normalizar' => $sinPermisos],
    'respaldos_lista' => ['ruta' => 'respaldos_lista', 'ajax' => true],
    'respaldos_lista_sin_ajax' => ['ruta' => 'respaldos_lista'],
    'respaldos_sin_sesion' => ['ruta' => 'respaldos', 'usuario' => 'ninguno'],
    'respaldos_con_filas' => $conRespaldos(['ruta' => 'respaldos', 'normalizar' => $sinPermisos]),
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
    'verificar_cajero' => $accion('respaldos_verificar', ['id' => '990005'], ['usuario' => 'cajero_resp5']),
    'eliminar_cajero' => $accion('respaldos_eliminar', ['id' => '990005', 'confirmar' => 'ELIMINAR'], ['usuario' => 'cajero_resp6']),
    'crear_cajero' => $accion('respaldos_crear', [], ['usuario' => 'cajero_resp7']),
    'crear_sin_ajax' => $accion('respaldos_crear', [], ['ajax' => false]),
    'descargar_jefe_sin_autorizacion' => $descargar(['id' => '990001'], ['usuario' => 'jefe_resp']),
];
