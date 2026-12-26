<?php

/**
 * Ola 4 · Anular (WCD-FEAT-048): pantalla, consultar_operacion (AJAX) y anular_operacion con cada función
 * dipei.fn_*_inactivar. Con el administrador de prueba (negocio 13, con facturación). Compras sintéticas fijas
 * (cliente PARIDAD301, rango 990200–990249): 990200 contrato retirado con factura de sobrecosto, 990201 vehículo
 * retirado (fn_retiro_inactivar con sql/2026-12_anular_retiro_vehiculo.sql, aún sin publicar), 990202 venta de almacén
 * con factura, 990203 venta de mayores, 990204 separado con su abono (990200 y 990200), 990205 contrato de hoy; y un
 * egreso "PARIDAD ANU MOV". 990206 es un contrato renovado un mes con factura (WCD-FIX-019: renovación y retroventa no se confunden). Antes de cada aplicación todo vuelve al estado previo con los mismos números (secuencias al
 * máximo); la consulta de cada caso de anulación la hace el caso de consulta anterior con la misma sesión, como en la
 * pantalla. Los eventos de la base no se pueden borrar: se comparan los nuevos de cada aplicación.
 */
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$rango = fn (string $columna) => "$columna BETWEEN 990200 AND 990249";
$fuera = 'compra_id < 990200 OR compra_id >= 990250';
$separados = 'SELECT separado_id FROM dipei.separado WHERE '.$rango('fk_compra');
$movimiento = "movimiento_descripcion = 'PARIDAD ANU MOV'";
$limpiar = [
    "DELETE FROM dipei.abono WHERE fk_separado IN ($separados)",
    'DELETE FROM dipei.separado WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.facturas_medios_pago WHERE '.$rango('fk_compra_id'),
    'DELETE FROM dipei.factura_detalle WHERE '.$rango('fk_compra'),
    'UPDATE dipei.retiro SET fk_factura = NULL, fk_movimiento = NULL WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.prorroga WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura WHERE fk_persona = 990301 AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)',
    'DELETE FROM dipei.movimiento WHERE fk_caja IN (SELECT caja_id FROM dipei.caja WHERE '.$rango('fk_compra').')',
    "WITH m AS (DELETE FROM dipei.movimiento WHERE $movimiento RETURNING fk_caja) DELETE FROM dipei.caja WHERE caja_id IN (SELECT fk_caja FROM m)",
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE $fuera))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.separado_separado_id_seq', (SELECT max(separado_id) FROM dipei.separado WHERE separado_id < 990200))",
    "SELECT setval('dipei.abono_id_abono_seq', (SELECT max(abono_id) FROM dipei.abono WHERE abono_id < 990200))",
    "SELECT setval('dipei.prorrogas_prorroga_id_seq', (SELECT max(prorroga_id) FROM dipei.prorroga))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.facturas_medios_pago_id_mp_seq', (SELECT coalesce(max(id_mp), 1) FROM dipei.facturas_medios_pago))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    $reiniciarPersona,
];
$compra = fn (int $id, int $numero, int $tipo, int $valor, int $porcentaje, string $subgrupo = '47') => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$numero}, {$tipo}, '2026-09-01', 4, {$valor}, {$porcentaje}, 'PARIDAD ANU', '{$subgrupo}', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$retirar = fn (int $id, int $capital) => "SELECT dipei.fn_retiro_nuevo({$id}, 13, 101, current_date, {$capital}, l.meses, l.debe, NULL, 0) FROM dipei.fn_compra_liquidacion({$id}, current_date) l";
$preparar = array_merge($limpiar, [
    $compra(990200, 99020001, 1, 1000000, 10),
    $compra(990201, 99020002, 4, 5000000, 5, 'MOTO'),
    $compra(990202, 99020003, 2, 500000, 0),
    $compra(990203, 99020004, 5, 600000, 0),
    $compra(990204, 99020005, 2, 800000, 0),
    $compra(990205, 99020006, 1, 700000, 10),
    $compra(990206, 99020007, 1, 900000, 10),
    "INSERT INTO dipei.vehiculo (fk_compra, fk_negocio, vehiculo_placa, vehiculo_clase, vehiculo_estado)
        SELECT 990201, 13, 'PAR201', 'MOTOCICLETA', true WHERE NOT EXISTS (SELECT 1 FROM dipei.vehiculo WHERE fk_compra = 990201)",
    "UPDATE dipei.compra SET fk_estado_compra = CASE WHEN fk_tipo_compra IN (2, 5) THEN 3 ELSE 1 END, compra_estado = true, fk_caja = NULL, sufijo = 1,
        compra_fechaco = CASE WHEN compra_id = 990205 THEN current_date ELSE '2026-09-01' END, compra_valpro = 0, compra_valabon = 0 WHERE ".$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE $fuera))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id').' AND compra_id <> 990201',
    $retirar(990200, 1000000),
    $retirar(990201, 5000000),
    'SELECT dipei.fn_prorroga_nueva(990206, 13, 101, current_date, 90000, 1, 0, 0, NULL, NULL)',
    'SELECT dipei.fn_venta_nueva(990301, 990202, 13, 101, current_date, 550000, 0, NULL, NULL, 0.19, 1)',
    'SELECT dipei.fn_venta_nueva(990301, 990203, 13, 101, current_date, 650000, 0, NULL, NULL, 0.19, 1)',
    "SELECT setval('dipei.separado_separado_id_seq', 990200, false), setval('dipei.abono_id_abono_seq', 990200, false)",
    "SELECT dipei.fn_separado_nuevo(990301, 990204, 13, 101, current_date, current_date + 30, 800000, 300000, NULL, 'SEPARADO DE PARIDAD')",
    "SELECT dipei.fn_movimiento_nuevo(13, 1, 101, 990301, 4, 45000, 'PARIDAD ANU MOV', current_date)",
    // Eventos nuevos desde aquí (la tabla de eventos no se puede borrar)
    'CREATE TEMP TABLE IF NOT EXISTS par_anu (desde bigint)',
    'DELETE FROM par_anu',
    'INSERT INTO par_anu SELECT last_value FROM dipei.evento_evento_id_seq', // hay eventos con id manual muy alto: se usa la secuencia,
]);
// Números de cada operación (iguales en cada preparación: las secuencias vuelven al máximo)
sqlPrueba($preparar);
$num = sqlPrueba(["SELECT
    (SELECT f.factura_factura FROM dipei.retiro r JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE r.fk_compra = 990200) AS fac_ret,
    (SELECT f.fk_resolucion FROM dipei.retiro r JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE r.fk_compra = 990200) AS res_ret,
    (SELECT r.fk_factura FROM dipei.retiro r WHERE r.fk_compra = 990200) AS id_fac_ret,
    (SELECT f.factura_factura FROM dipei.prorroga p JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE p.fk_compra = 990206) AS fac_pro,
    (SELECT f.fk_resolucion FROM dipei.prorroga p JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE p.fk_compra = 990206) AS res_pro,
    (SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = 990206) AS id_fac_pro,
    (SELECT retiro_retiro FROM dipei.retiro WHERE fk_compra = 990201) AS ret_veh,
    (SELECT retiro_id FROM dipei.retiro WHERE fk_compra = 990201) AS id_ret_veh,
    (SELECT f.factura_factura FROM dipei.retiro r JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE r.fk_compra = 990202) AS fac_ven,
    (SELECT f.fk_resolucion FROM dipei.retiro r JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE r.fk_compra = 990202) AS res_ven,
    (SELECT r.fk_factura FROM dipei.retiro r WHERE r.fk_compra = 990202) AS id_fac_ven,
    (SELECT retiro_retiro FROM dipei.retiro WHERE fk_compra = 990203) AS ret_may,
    (SELECT retiro_id FROM dipei.retiro WHERE fk_compra = 990203) AS id_ret_may,
    (SELECT movimiento_numero FROM dipei.movimiento WHERE $movimiento) AS mov,
    (SELECT movimiento_id FROM dipei.movimiento WHERE $movimiento) AS id_mov"])[0];
sqlPrueba($limpiar);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_estado_compra, compra_estado FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.retiro_tipo, r.retiro_estado, r.retiro_valor_total, f.factura_estado FROM dipei.retiro r
        LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE '.$rango('r.fk_compra').' ORDER BY r.retiro_id) r) AS retiros,
    (SELECT json_agg(p) FROM (SELECT p.fk_compra, p.prorroga_activa, p.prorroga_valor, f.factura_estado FROM dipei.prorroga p
        LEFT JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE '.$rango('p.fk_compra').') p) AS renovaciones,
    (SELECT json_agg(c) FROM (SELECT fk_compra, caja_descripcion, caja_ingreso, caja_egreso, fk_caja_tipo, caja_activa FROM dipei.caja WHERE '.$rango('fk_compra')."
        OR caja_id IN (SELECT fk_caja FROM dipei.movimiento WHERE $movimiento) ORDER BY caja_id) c) AS caja,
    (SELECT json_agg(s) FROM (SELECT separado_estado, separado_cancelado, cancelado_tipo, separado_abono, separado_saldo FROM dipei.separado WHERE ".$rango('fk_compra').') s) AS separados,
    (SELECT json_agg(a) FROM (SELECT abono_valor, abono_estado FROM dipei.abono WHERE fk_separado IN ('.$separados.")) a) AS abonos,
    (SELECT json_agg(m) FROM (SELECT movimiento_valor, movimiento_activo FROM dipei.movimiento WHERE $movimiento) m) AS movimiento,
    (SELECT json_agg(e) FROM (SELECT evento_tabla, evento_descripcion, evento_observacion, evento_operacion, evento_compra, fk_usuario, fk_negocio FROM dipei.evento
        WHERE evento_id > (SELECT desde FROM par_anu) AND evento_observacion LIKE 'PARIDAD ANU%' ORDER BY evento_id) e) AS eventos";
$consulta = fn (string $usuario, array $datos) => ['ruta' => 'consultar_operacion', 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos,
    'usuario' => $usuario, 'antes' => $preparar, 'despues' => $limpiar];
$anulacion = fn (string $usuario, array $datos, array $extra = []) => ['ruta' => 'anular_operacion', 'metodo' => 'POST', 'datos' => $datos + ['observacion' => 'PARIDAD ANU '.$usuario],
    'usuario' => $usuario, 'antes' => array_merge($preparar, $extra), 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
// El abono del separado 990204 (abono_id 990200) anulado antes, como lo haría la cajera en Anular › Abono
$anularAbono = "SELECT dipei.fn_abono_inactivar(990200, 101, 13, 'PARIDAD ANU abono previo')";
// CodeIgniter en desarrollo pinta los avisos de PHP (variable indefinida con una clase desconocida); producción no
$sinAvisoPhp = ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']];

return [
    'anular' => ['ruta' => 'anular'],
    'anular_cajero' => ['ruta' => 'anular', 'usuario' => 'cajero_anu_p'],
    'anular_con_aviso' => ['ruta' => 'anular?Error=ok'],
    // Consultas que no validan
    'consulta_sin_datos' => $consulta('anu_c1', ['codigo' => '', 'tipo' => '1', 'clase' => 'compra']),
    'consulta_compra_no_encontrada' => $consulta('anu_c1', ['codigo' => '99999999', 'tipo' => '1', 'clase' => 'compra']),
    'consulta_contrato_retirado' => $consulta('anu_c1', ['codigo' => '99020001', 'tipo' => '1', 'clase' => 'compra']),
    'consulta_compra_vendida' => $consulta('anu_c1', ['codigo' => '99020003', 'tipo' => '2', 'clase' => 'compra']),
    'consulta_compra_separada' => $consulta('anu_c1', ['codigo' => '99020005', 'tipo' => '2', 'clase' => 'compra']),
    'consulta_retiro_inexistente' => $consulta('anu_c1', ['codigo' => '99999999', 'tipo' => '4', 'clase' => 'retroventa', 'resolucion' => '0']),
    'consulta_movimiento_inexistente' => $consulta('anu_c1', ['codigo' => '99999999', 'tipo' => '2', 'clase' => 'movimiento']),
    'consulta_clase_desconocida' => $consulta('anu_c1', ['codigo' => '1', 'tipo' => '1', 'clase' => 'otra', 'resolucion' => '']) + $sinAvisoPhp,
    'anular_sin_consultar' => $anulacion('anu_c1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'COMPRA']),
    // Cada anulación con su consulta previa en la misma sesión
    'consulta_compra' => $consulta('anu_1', ['codigo' => '99020006', 'tipo' => '1', 'clase' => 'compra']),
    'anular_compra_sin_motivo' => $anulacion('anu_1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'COMPRA CON RESTRICCIÓN', 'observacion' => ' ']),
    'anular_compra_otra_clase' => $anulacion('anu_1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'VENTA']),
    'anular_compra' => $anulacion('anu_1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'COMPRA CON RESTRICCIÓN']),
    'consulta_compra_ya_anulada' => ['antes' => array_merge($preparar, ["SELECT dipei.fn_compra_inactivar(990205, 101, 13, 'PARIDAD ANU primera')"])]
        + $consulta('anu_1b', ['codigo' => '99020006', 'tipo' => '1', 'clase' => 'compra']),
    // WCD-FIX-021: lo que cambió entre consultar y anular se explica, sin llamar la base
    'anular_compra_doble' => $anulacion('anu_1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'COMPRA CON RESTRICCIÓN'],
        ["SELECT dipei.fn_compra_inactivar(990205, 101, 13, 'PARIDAD ANU primera')"]),
    'anular_compra_renovada' => $anulacion('anu_1', ['operacionID' => '990205', 'operacionTipo' => 'compra', 'operacionClase' => 'COMPRA CON RESTRICCIÓN'],
        ['SELECT dipei.fn_prorroga_nueva(990205, 13, 101, current_date, 70000, 1, 0, 0, NULL, NULL)']),
    'consulta_retroventa_factura' => $consulta('anu_2', ['codigo' => $num['fac_ret'], 'tipo' => '1', 'clase' => 'retroventa', 'resolucion' => $num['res_ret']]),
    'anular_retroventa_factura' => $anulacion('anu_2', ['operacionID' => $num['id_fac_ret'], 'operacionTipo' => 'retroventa', 'operacionClase' => 'RETROVENTA']),
    // Renovación y retroventa comparten el número de factura (WCD-FIX-019): la otra se explica y no toca nada
    'consulta_renovacion_que_es_retroventa' => $consulta('anu_2b', ['codigo' => $num['fac_ret'], 'tipo' => '1', 'clase' => 'renovacion', 'resolucion' => $num['res_ret']]),
    'anular_renovacion_que_es_retroventa' => $anulacion('anu_2b', ['operacionID' => $num['id_fac_ret'], 'operacionTipo' => 'renovacion', 'operacionClase' => 'PRORROGA']),
    'consulta_retroventa_que_es_renovacion' => $consulta('anu_2c', ['codigo' => $num['fac_pro'], 'tipo' => '1', 'clase' => 'retroventa', 'resolucion' => $num['res_pro']]),
    'anular_retroventa_que_es_renovacion' => $anulacion('anu_2c', ['operacionID' => $num['id_fac_pro'], 'operacionTipo' => 'retroventa', 'operacionClase' => 'RETROVENTA']),
    'consulta_renovacion_mayor_inexistente' => $consulta('anu_2d', ['codigo' => '99999999', 'tipo' => '3', 'clase' => 'renovacion', 'resolucion' => '0']),
    'consulta_renovacion_factura' => $consulta('anu_2e', ['codigo' => $num['fac_pro'], 'tipo' => '1', 'clase' => 'renovacion', 'resolucion' => $num['res_pro']]),
    'anular_renovacion_factura' => $anulacion('anu_2e', ['operacionID' => $num['id_fac_pro'], 'operacionTipo' => 'renovacion', 'operacionClase' => 'PRORROGA']),
    'consulta_renovacion_que_es_retroventa_vehiculo' => $consulta('anu_2f', ['codigo' => $num['ret_veh'], 'tipo' => '4', 'clase' => 'renovacion', 'resolucion' => '0']),
    'consulta_retroventa_vehiculo' => $consulta('anu_3', ['codigo' => $num['ret_veh'], 'tipo' => '4', 'clase' => 'retroventa', 'resolucion' => '0']),
    'anular_retroventa_vehiculo' => $anulacion('anu_3', ['operacionID' => $num['id_ret_veh'], 'operacionTipo' => 'retroventa', 'operacionClase' => 'RETROVENTA VEHICULO']),
    // Doble envío: la primera anulación ya pasó (misma función de la base); la segunda no toca nada
    'anular_retroventa_vehiculo_doble' => $anulacion('anu_3', ['operacionID' => $num['id_ret_veh'], 'operacionTipo' => 'retroventa', 'operacionClase' => 'RETROVENTA VEHICULO'],
        ["SELECT dipei.fn_retiro_inactivar({$num['id_ret_veh']}, 101, 13, 'PARIDAD ANU primera')"]),
    'consulta_venta_factura' => $consulta('anu_4', ['codigo' => $num['fac_ven'], 'tipo' => '2', 'clase' => 'venta', 'resolucion' => $num['res_ven']]),
    'anular_venta_factura' => $anulacion('anu_4', ['operacionID' => $num['id_fac_ven'], 'operacionTipo' => 'venta', 'operacionClase' => 'VENTA']),
    'anular_venta_factura_doble' => $anulacion('anu_4', ['operacionID' => $num['id_fac_ven'], 'operacionTipo' => 'venta', 'operacionClase' => 'VENTA'],
        ["SELECT dipei.fn_venta_factura_inactivar({$num['id_fac_ven']}, 101, 13, 'PARIDAD ANU primera')"]),
    'consulta_venta_mayor' => $consulta('anu_5', ['codigo' => $num['ret_may'], 'tipo' => '5', 'clase' => 'venta', 'resolucion' => '0']),
    'anular_venta_mayor' => $anulacion('anu_5', ['operacionID' => $num['id_ret_may'], 'operacionTipo' => 'venta', 'operacionClase' => 'VENTA MAYOR']),
    // Regla A-1 (opción 3, WCD-FIN-005): un separado con abonos activos (el primer pago también es un abono) no se anula
    'consulta_separado' => $consulta('anu_6', ['codigo' => '990200', 'tipo' => '2', 'clase' => 'separado']),
    'anular_separado' => $anulacion('anu_6', ['operacionID' => '990200', 'operacionTipo' => 'separado', 'operacionClase' => 'SEPARADO COMPRA DIRECTA']),
    // Con el abono anulado antes, la consulta valida; si al anular el abono vuelve a estar activo, se bloquea de nuevo
    'consulta_separado_sin_abonos' => ['antes' => array_merge($preparar, [$anularAbono])] + $consulta('anu_6b', ['codigo' => '990200', 'tipo' => '2', 'clase' => 'separado']),
    'anular_separado_con_abono_nuevo' => $anulacion('anu_6b', ['operacionID' => '990200', 'operacionTipo' => 'separado', 'operacionClase' => 'SEPARADO COMPRA DIRECTA']),
    'consulta_separado_sin_abonos_2' => ['antes' => array_merge($preparar, [$anularAbono])] + $consulta('anu_6c', ['codigo' => '990200', 'tipo' => '2', 'clase' => 'separado']),
    'anular_separado_sin_abonos' => $anulacion('anu_6c', ['operacionID' => '990200', 'operacionTipo' => 'separado', 'operacionClase' => 'SEPARADO COMPRA DIRECTA'], [$anularAbono]),
    'consulta_abono' => $consulta('anu_7', ['codigo' => '990200', 'tipo' => '2', 'clase' => 'abono']),
    'anular_abono' => $anulacion('anu_7', ['operacionID' => '990200', 'operacionTipo' => 'abono', 'operacionClase' => 'ABONO COMPRA DIRECTA']),
    'consulta_movimiento' => $consulta('anu_8', ['codigo' => $num['mov'], 'tipo' => '2', 'clase' => 'movimiento']),
    'anular_movimiento' => $anulacion('anu_8', ['operacionID' => $num['id_mov'], 'operacionTipo' => 'movimiento', 'operacionClase' => 'EGRESO']),
    'anular_sin_formulario' => ['ruta' => 'anular_operacion', 'usuario' => 'anu_9'],
];
