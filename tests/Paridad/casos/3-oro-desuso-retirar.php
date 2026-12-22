<?php

/**
 * Ola 3 · Gerencia › Oro en desuso: retirar un lote para fundición (oro_desuso_retirar, permiso 119 y Dar de Baja
 * 40/41). Da de baja con dipei.fn_compra_baja: cambia el estado de la compra y escribe historico, el lote, su detalle
 * y eventos. Todo se devuelve al estado inicial (copias en tablas temporales de la conexión de la prueba); el
 * efecto compara solo lo que escribe cada petición (marcas de historico, lote y evento tomadas en 'antes').
 */
$ids = [665435, 665060];
$enLista = implode(',', array_merge($ids, [398421]));
$antes = [
    "CREATE TEMP TABLE IF NOT EXISTS par_odc AS SELECT compra_id, fk_estado_compra FROM dipei.compra WHERE compra_id IN ($enLista)",
    'CREATE TEMP TABLE IF NOT EXISTS par_odl AS SELECT COALESCE(max(lote_id), 0) AS lote, (SELECT COALESCE(max(detalle_id), 0) FROM dipei.oro_desuso_detalle) AS detalle,
        (SELECT COALESCE(max(historico_id), 0) FROM dipei.historico) AS historico FROM dipei.oro_desuso_lote',
    "SELECT set_config('paridad.evento', (SELECT COALESCE(max(evento_id), 0) FROM dipei.evento)::text, false)",
];
$despues = [
    'DELETE FROM dipei.oro_desuso_detalle WHERE detalle_id > (SELECT detalle FROM par_odl)',
    'DELETE FROM dipei.oro_desuso_lote WHERE lote_id > (SELECT lote FROM par_odl)',
    'DELETE FROM dipei.historico WHERE historico_id > (SELECT historico FROM par_odl)',
    'UPDATE dipei.compra c SET fk_estado_compra = b.fk_estado_compra FROM par_odc b WHERE c.compra_id = b.compra_id AND c.fk_estado_compra IS DISTINCT FROM b.fk_estado_compra',
    "SELECT setval('dipei.oro_desuso_lote_lote_id_seq', GREATEST((SELECT lote FROM par_odl), 1), (SELECT lote FROM par_odl) > 0),
        setval('dipei.oro_desuso_detalle_detalle_id_seq', GREATEST((SELECT detalle FROM par_odl), 1), (SELECT detalle FROM par_odl) > 0),
        setval('dipei.historico_historico_id_seq', GREATEST((SELECT historico FROM par_odl), 1), (SELECT historico FROM par_odl) > 0)",
];
$efecto = "SELECT json_build_object(
    'lotes', (SELECT json_agg(row_to_json(l)::jsonb - 'lote_fecha' ORDER BY lote_id) FROM dipei.oro_desuso_lote l WHERE lote_id > (SELECT lote FROM par_odl)),
    'detalle', (SELECT json_agg(row_to_json(d) ORDER BY detalle_id) FROM dipei.oro_desuso_detalle d WHERE detalle_id > (SELECT detalle FROM par_odl)),
    'historico', (SELECT json_agg(row_to_json(h)::jsonb - 'fecha_creacion_historico' ORDER BY historico_id) FROM dipei.historico h WHERE historico_id > (SELECT historico FROM par_odl)),
    'compras', (SELECT json_agg(json_build_object('id', compra_id, 'estado', fk_estado_compra) ORDER BY compra_id) FROM dipei.compra WHERE compra_id IN ($enLista)),
    'eventos', (SELECT json_agg(e) FROM (SELECT evento_tabla, evento_operacion, evento_cambios #- '{antes,fecha_creacion_historico}' #- '{despues,fecha_creacion_historico}'
        #- '{despues,lote_fecha}' AS cambios, fk_usuario, evento_ip, evento_origen FROM dipei.evento
        WHERE evento_id > current_setting('paridad.evento')::bigint ORDER BY evento_id) e))";
$retirar = fn (array $datos, string $usuario, bool $conEfecto = true): array => ['metodo' => 'POST', 'ruta' => 'oro_desuso_retirar', 'ajax' => true,
    'datos' => $datos, 'usuario' => $usuario, 'antes' => $antes, 'despues' => $despues] + ($conEfecto ? ['efecto' => $efecto] : []);
$obs = 'Entrega a fundición de prueba';

return [
    'sin_ajax' => ['metodo' => 'POST', 'ruta' => 'oro_desuso_retirar', 'datos' => ['observacion' => $obs, 'ids' => $ids], 'usuario' => 'oro_sin_ajax'],
    'por_get' => ['ruta' => 'oro_desuso_retirar', 'ajax' => true],
    'observacion_corta' => $retirar(['observacion' => '  corta   ', 'ids' => $ids], 'oro_corta', false),
    'observacion_larga' => $retirar(['observacion' => str_repeat('x', 201), 'ids' => $ids], 'oro_larga', false),
    // CodeIgniter en desarrollo pinta el aviso «Array to string conversion» (en producción no se ve)
    'observacion_arreglo' => $retirar(['observacion' => ['a', 'b'], 'ids' => $ids], 'oro_obs_arreglo', false)
        + ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']],
    'sin_ids' => $retirar(['observacion' => $obs], 'oro_sin_ids', false),
    'ids_texto' => $retirar(['observacion' => $obs, 'ids' => '665435'], 'oro_ids_texto', false),
    'ids_solo_ceros' => $retirar(['observacion' => $obs, 'ids' => ['0', 'abc']], 'oro_ids_ceros'),
    'demasiados' => $retirar(['observacion' => $obs, 'ids' => range(1, 501)], 'oro_501', false),
    'articulo_inexistente' => $retirar(['observacion' => $obs, 'ids' => [665435, 99999999]], 'oro_inexistente'),
    'articulo_no_para_venta' => $retirar(['observacion' => $obs, 'ids' => [665435, 398421]], 'oro_no_venta'),
    'retira_dos' => $retirar(['observacion' => "  $obs\n con\tsaltos ", 'ids' => [665435, '665060', 665435]], 'oro_dos'),
    'retira_uno' => $retirar(['observacion' => $obs.' y comillas "D\'ORO" <b>', 'ids' => [665060]], 'oro_uno'),
    'cajero_negado' => $retirar(['observacion' => $obs, 'ids' => $ids], 'cajero_oro_retirar', false),
    'sin_sesion' => ['metodo' => 'POST', 'ruta' => 'oro_desuso_retirar', 'ajax' => true, 'datos' => ['observacion' => $obs, 'ids' => $ids], 'usuario' => 'ninguno'],
];
