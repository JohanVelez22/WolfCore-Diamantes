<?php

/**
 * Ola 4 · Vencidos › Retirar vencidos y decisión de remate (WCD-FEAT-051): pantallas (38, 61, 62), consulta AJAX,
 * "Dar prórroga", contratos con su decisión, conceptos, decidir SÍ / NO / APLAZAR, retiro final, historial y listado de
 * decisión en PDF. Como los botones de vencidos (4-compras-vencidas.php), corre en el negocio 24 de la copia con los
 * contratos sintéticos fijos 990100–990103 y una sesión del administrador que cambia de punto. Lo que escriben las
 * operaciones (lotes, decisiones, retiros, caja, fecha de retiro) se borra y las secuencias vuelven al máximo.
 */
if (! isset($sesiones['remate'])) {
    $sesiones['remate'] = ingresar($urlCi, $usuarioInforme, $clave)[0];
    pedir('POST', $urlCi.'cambiar_negocio', $sesiones['remate'], ['negocio' => '24', $cookieCsrf => $sesiones['remate'][$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);
}
$hoy = date('Y-m-d');
$rango = fn (string $columna) => "$columna BETWEEN 990100 AND 990149";
$limpiar = [
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.remate_decision WHERE fk_lote IN (SELECT lote_id FROM dipei.remate_lote WHERE fk_negocio = 24)',
    'DELETE FROM dipei.remate_lote WHERE fk_negocio = 24',
    'DELETE FROM dipei.fecha_retiro WHERE fk_negocio = 24',
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.remate_lote_lote_id_seq', (SELECT coalesce(max(lote_id), 1) FROM dipei.remate_lote))",
];
$contrato = fn (int $id, int $compra, int $tipo, string $fecha, int $valor, int $porcentaje) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 24, 101, 990001, {$compra}, {$tipo}, '{$fecha}', 4, {$valor}, {$porcentaje}, 'PARIDAD VENCIDOS', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING",
    $contrato(990100, 99010001, 1, '2025-09-01', 1000000, 10),
    $contrato(990101, 99010002, 1, '2025-09-01', 800000, 10),
    $contrato(990102, 99010003, 1, $hoy, 900000, 10),
    $contrato(990103, 99010004, 3, '2025-09-01', 2000000, 5),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "UPDATE dipei.compra SET fk_estado_compra = 1, compra_estado = true WHERE {$rango('compra_id')} AND fk_estado_compra <> 1",
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, CASE WHEN compra_id = 990101 THEN 10 ELSE 47 END, CASE WHEN compra_id = 990101 THEN 'EQUIPO DE SONIDO DE PARIDAD' ELSE 'ANILLO DE PARIDAD' END,
            3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id'),
]);
$preparar[] = "UPDATE dipei.compra SET compra_obser = 'PARIDAD VENCIDOS' WHERE ".$rango('compra_id');
$enRemateSinLote = array_merge($preparar, [
    'UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id IN (990100, 990101, 990103)',
    "INSERT INTO dipei.fecha_retiro (fk_negocio, fk_tipo_compra, fecha_retiro) VALUES (24, 1, '2026-12-01')",
]);
$enRemate = array_merge($preparar, [
    'UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id IN (990100, 990101, 990103)',
    "INSERT INTO dipei.fecha_retiro (fk_negocio, fk_tipo_compra, fecha_retiro) VALUES (24, 1, '2026-12-01')",
    "INSERT INTO dipei.remate_lote (fk_negocio, fk_tipo_compra, lote_fecha_vencidos, lote_contratos, fk_usuario) VALUES (24, 1, '2026-12-01', 2, 101)",
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_estado_compra, compra_obser FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(f) FROM (SELECT fk_tipo_compra, fecha_retiro FROM dipei.fecha_retiro WHERE fk_negocio = 24) f) AS fecha_retiro,
    (SELECT json_agg(l) FROM (SELECT fk_tipo_compra, lote_fecha_vencidos, lote_estado, lote_contratos, fk_usuario, fk_usuario_cierre, lote_cerrado IS NOT NULL AS cerrado
        FROM dipei.remate_lote WHERE fk_negocio = 24 ORDER BY lote_id) l) AS lotes,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.fk_tipo_compra, r.fk_usuario, r.retiro_fecha, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_tipo, r.retiro_observacion,
        r.retiro_retiro, r.retiro_meses_vencido, r.fk_persona, d.retiro_detalle_valor, c.caja_ingreso, c.fk_caja_tipo, c.caja_fecha, c.cod_numero
        FROM dipei.retiro r JOIN dipei.retiro_detalle d ON d.fk_retiro = r.retiro_id LEFT JOIN dipei.caja c ON c.caja_id = d.fk_caja
        WHERE '.$rango('r.fk_compra').' ORDER BY r.fk_compra) r) AS retiros,
    (SELECT json_agg(d) FROM (SELECT d.fk_compra, d.decision, d.decision_motivo, d.decision_fecha_aplazamiento, d.decision_origen, d.activo, d.fk_usuario, d.fk_concepto
        FROM dipei.remate_decision d WHERE d.fk_negocio = 24 ORDER BY d.decision_id) d) AS decisiones';
// El historial de los contratos que cambian de estado crece en cada aplicación (dipei.historial_estado_compra no se
// puede borrar): se consulta el 990102, que nunca cambia de estado, con dos decisiones sintéticas
$conDecisiones = array_merge($enRemate, [
    "INSERT INTO dipei.remate_decision (fk_lote, fk_compra, fk_negocio, decision, decision_motivo, decision_origen, fk_usuario, decision_fecha_aplazamiento, activo)
        SELECT lote_id, 990102, 24, 'APLAZAR', 'Cliente pidió plazo', 'MANUAL', 101, '2027-01-15', false FROM dipei.remate_lote WHERE fk_negocio = 24",
    "INSERT INTO dipei.remate_decision (fk_lote, fk_compra, fk_negocio, decision, decision_motivo, decision_origen, fk_usuario)
        SELECT lote_id, 990102, 24, 'SI', NULL, 'MANUAL', 101 FROM dipei.remate_lote WHERE fk_negocio = 24",
]);
$pdf = ['#/CreationDate \\(D:[0-9]+\\)#' => '/CreationDate (D:FECHA)'];
$minuto = ['#\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}#' => 'FECHA HORA'];
$sinAvisoPhp = ['#<div style="border:1px solid \\#990000;.*?</div>#s' => ''];
$caso = fn (string $ruta, string $metodo, array $datos, array $antes, bool $ajax = true, string $usuario = 'remate', array $extra = []) => ['ruta' => $ruta, 'metodo' => $metodo,
    'ajax' => $ajax, 'usuario' => $usuario, 'datos' => $datos, 'antes' => $antes, 'efecto' => $efecto, 'despues' => $limpiar, 'normalizar' => $minuto] + $extra;
$consulta = 'informes/C_RetirarComprasVencidas/getComprasVencidas';
$prorroga = 'informes/C_RetirarComprasVencidas/actualizarEstadoCompra/';

return [
    'pantalla' => $caso('retirar_vencidos', 'GET', [], $enRemate, false),
    'pantalla_con_fecha' => $caso('retirar_vencidos', 'POST', ['fechaRetiros' => '2026-12-01', 'tipoRetiros' => '1'], $enRemate, false),
    'pantalla_fecha_mal_escrita' => $caso('retirar_vencidos', 'POST', ['fechaRetiros' => '2026-13-45'], $enRemate, false, 'aviso_remate', ['avisos' => true]),
    'pantalla_mayores' => ['ruta' => 'retirar_vencidos_mayores', 'usuario' => 'remate', 'normalizar' => $sinAvisoPhp],
    'pantalla_vehiculos' => ['ruta' => 'retirar_vencidos_vehiculos', 'usuario' => 'remate', 'normalizar' => $sinAvisoPhp],
    'pantalla_sin_permiso' => ['ruta' => 'retirar_vencidos', 'usuario' => 'cajero_remates'],
    'consulta_hoy' => $caso($consulta, 'POST', ['tipoRetiros' => '1', 'fechaRetiros' => ''], $enRemate),
    'consulta_fecha' => $caso($consulta, 'POST', ['tipoRetiros' => '1', 'fechaRetiros' => '2026-12-01'], $enRemate),
    'consulta_fecha_mal_escrita' => $caso($consulta, 'POST', ['tipoRetiros' => '1', 'fechaRetiros' => 'ayer'], $enRemate),
    'consulta_mayores' => $caso($consulta, 'POST', ['tipoRetiros' => '3'], $enRemate),
    'consulta_tipo_desconocido' => $caso($consulta, 'POST', ['tipoRetiros' => '9'], $enRemate),
    'consulta_sin_permiso' => $caso($consulta, 'POST', ['tipoRetiros' => '1'], $enRemate, true, 'cajero_remates'),
    'prorroga' => $caso($prorroga.'99010001', 'POST', ['observacion' => 'Cliente pagó la prórroga'], $enRemate),
    'prorroga_sin_lote' => $caso($prorroga.'99010002', 'POST', ['observacion' => ''], $enRemateSinLote),
    'prorroga_no_en_remate' => $caso($prorroga.'99010003', 'POST', ['observacion' => 'x'], $enRemate),
    'prorroga_por_get' => $caso($prorroga.'99010001', 'GET', [], $enRemate),
    'contratos' => $caso('remate_contratos', 'POST', [], $enRemate),
    'contratos_crea_el_lote' => $caso('remate_contratos', 'POST', [], $enRemateSinLote),
    'contratos_sin_remate' => $caso('remate_contratos', 'POST', [], $preparar),
    'contratos_por_get' => $caso('remate_contratos', 'GET', [], $enRemate),
    'conceptos' => ['ruta' => 'remate_conceptos', 'ajax' => true, 'usuario' => 'remate'],
    'decidir_si' => $caso('remate_decidir', 'POST', ['compras' => '990100', 'decision' => 'si'], $enRemate),
    'decidir_varios_como_lista' => $caso('remate_decidir', 'POST', ['compras' => ['990100', '990101', 'x', '990100'], 'decision' => 'NO', 'motivo' => 'No se rematan'], $enRemate),
    'decidir_aplazar_con_concepto_y_fecha' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'APLAZAR', 'concepto' => '3', 'motivo' => 'hasta enero', 'fechaAplazamiento' => '2027-01-15'], $enRemate),
    'decidir_aplazar_sin_motivo' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'APLAZAR'], $enRemate),
    'decidir_decision_no_valida' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'TAL VEZ'], $enRemate),
    'decidir_concepto_inexistente' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'NO', 'concepto' => '999'], $enRemate),
    'decidir_sin_contratos' => $caso('remate_decidir', 'POST', ['compras' => '', 'decision' => 'SI'], $enRemate),
    'decidir_fecha_sin_aplazar' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'SI', 'fechaAplazamiento' => '2027-01-15'], $enRemate),
    'decidir_fecha_pasada' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'APLAZAR', 'motivo' => 'motivo', 'fechaAplazamiento' => '2026-01-15'], $enRemate),
    'decidir_fecha_mal_escrita' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'APLAZAR', 'motivo' => 'motivo', 'fechaAplazamiento' => '15/01/2027'], $enRemate),
    'decidir_otro_lote' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'SI', 'lote' => '1'], $enRemate),
    'decidir_sin_remate' => $caso('remate_decidir', 'POST', ['compras' => '990101', 'decision' => 'SI'], $preparar),
    'decidir_compra_de_otro_negocio' => $caso('remate_decidir', 'POST', ['compras' => '990400', 'decision' => 'SI'], $enRemate),
    'retirar' => $caso('remate_retirar', 'POST', ['compras' => '990100'], $enRemate),
    'retirar_sin_contratos' => $caso('remate_retirar', 'POST', ['compras' => ''], $enRemate),
    'retirar_sin_remate' => $caso('remate_retirar', 'POST', ['compras' => '990100'], $preparar),
    'historial' => $caso('remate_historial', 'POST', ['compra' => '990102'], $conDecisiones),
    'historial_por_get' => $caso('remate_historial', 'GET', ['compra' => '990102'], $conDecisiones),
    'historial_otro_negocio' => $caso('remate_historial', 'POST', ['compra' => '990400'], $enRemate),
    'imprimir_decision' => ['ruta' => 'remate_imprimir_decision', 'usuario' => 'remate', 'antes' => $enRemate, 'despues' => $limpiar, 'normalizar' => $pdf,
        'normalizar_cabeceras' => ['#DecisionRemate_([0-9]+)-[0-9]{12}\\.pdf#' => 'DecisionRemate_$1-HORA.pdf']],
    'imprimir_sin_lote' => ['ruta' => 'remate_imprimir_decision', 'usuario' => 'remate', 'antes' => $preparar, 'despues' => $limpiar],
    'decidir_sin_permiso' => $caso('remate_decidir', 'POST', ['compras' => '990100', 'decision' => 'SI'], $enRemate, true, 'cajero_remates'),
];
