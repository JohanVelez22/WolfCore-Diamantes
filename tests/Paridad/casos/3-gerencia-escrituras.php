<?php

/**
 * Ola 3 · Escrituras de Gerencia que faltaban: recalcular el Score (115), guardar metas de Indicadores (114) y
 * guardar precios del oro / pureza de un subgrupo en el Avalúo (112). Administrador de prueba, negocio 13.
 * Lo escrito se compara en la base y se devuelve al estado inicial: la primera vez se copia en tablas temporales
 * de la conexión de la prueba (cliente_score del negocio, gerencia_meta, oro_precio, oro_dolar,
 * oro_pureza_subgrupo) y 'antes'/'despues' lo restauran; el historial de precios vuelve a su último id.
 */
$copias = [
    'CREATE TEMP TABLE IF NOT EXISTS par_score AS SELECT * FROM dipei.cliente_score WHERE fk_negocio = 13',
    'CREATE TEMP TABLE IF NOT EXISTS par_meta AS SELECT * FROM dipei.gerencia_meta',
    'CREATE TEMP TABLE IF NOT EXISTS par_oro AS SELECT * FROM dipei.oro_precio',
    'CREATE TEMP TABLE IF NOT EXISTS par_dolar AS SELECT * FROM dipei.oro_dolar',
    'CREATE TEMP TABLE IF NOT EXISTS par_sub AS SELECT * FROM dipei.oro_pureza_subgrupo',
    'CREATE TEMP TABLE IF NOT EXISTS par_hist AS SELECT COALESCE(max(historial_id), 0) AS ultimo FROM dipei.oro_precio_historial',
];
// Marca del último evento antes de cada aplicación: el efecto compara solo los eventos que escribe la petición.
$marca = "SELECT set_config('paridad.evento', (SELECT COALESCE(max(evento_id), 0) FROM dipei.evento)::text, false)";
$restaurarScore = array_merge($copias, [
    'DELETE FROM dipei.cliente_score WHERE fk_negocio = 13',
    'INSERT INTO dipei.cliente_score SELECT * FROM par_score',
]);
$restaurarMetas = array_merge($copias, [
    'DELETE FROM dipei.gerencia_meta m WHERE NOT EXISTS (SELECT 1 FROM par_meta b WHERE row(b.*) IS NOT DISTINCT FROM row(m.*))',
    'INSERT INTO dipei.gerencia_meta SELECT * FROM par_meta b WHERE NOT EXISTS (SELECT 1 FROM dipei.gerencia_meta m WHERE row(b.*) IS NOT DISTINCT FROM row(m.*))',
]);
$restaurarOro = array_merge($copias, [
    'UPDATE dipei.oro_precio p SET valor_contrato = b.valor_contrato, valor_compra = b.valor_compra, actualizado = b.actualizado, fk_usuario = b.fk_usuario
        FROM par_oro b WHERE p.fk_negocio = b.fk_negocio AND p.fk_pureza = b.fk_pureza AND row(p.*) IS DISTINCT FROM row(b.*)',
    'DELETE FROM dipei.oro_precio p WHERE NOT EXISTS (SELECT 1 FROM par_oro b WHERE b.fk_negocio = p.fk_negocio AND b.fk_pureza = p.fk_pureza)',
    'UPDATE dipei.oro_dolar d SET valor = b.valor, actualizado = b.actualizado, fk_usuario = b.fk_usuario
        FROM par_dolar b WHERE d.fk_negocio = b.fk_negocio AND row(d.*) IS DISTINCT FROM row(b.*)',
    'DELETE FROM dipei.oro_dolar d WHERE NOT EXISTS (SELECT 1 FROM par_dolar b WHERE b.fk_negocio = d.fk_negocio)',
    'DELETE FROM dipei.oro_pureza_subgrupo s WHERE NOT EXISTS (SELECT 1 FROM par_sub b WHERE row(b.*) IS NOT DISTINCT FROM row(s.*))',
    'INSERT INTO dipei.oro_pureza_subgrupo SELECT * FROM par_sub b WHERE NOT EXISTS (SELECT 1 FROM dipei.oro_pureza_subgrupo s WHERE s.fk_subgrupo = b.fk_subgrupo)',
    'DELETE FROM dipei.oro_precio_historial WHERE historial_id > (SELECT ultimo FROM par_hist)',
    "SELECT setval('dipei.oro_precio_historial_historial_id_seq', GREATEST((SELECT ultimo FROM par_hist), 1), (SELECT ultimo FROM par_hist) > 0)",
]);
$evento = fn (string $tablas) => "(SELECT json_agg(e) FROM (SELECT evento_tabla, evento_operacion, evento_cambios #- '{antes,actualizado}' #- '{despues,actualizado}' AS cambios,
    fk_usuario, evento_ip, evento_origen FROM dipei.evento WHERE evento_tabla IN ($tablas) AND evento_id > current_setting('paridad.evento')::bigint ORDER BY evento_id) e)";
$efectoScore = "SELECT count(*) AS filas, md5(string_agg(concat_ws('|', fk_persona, score, segmento, contratos, retiros_tiempo, retiros_tarde, perdidos, vigentes,
    vencidos, prorrogas, separados_ok, separados_cancel, capital, primer_contrato, ultimo_contrato), ',' ORDER BY fk_persona)) AS huella,
    count(*) FILTER (WHERE calculado < now() - interval '1 minute') AS sin_recalcular FROM dipei.cliente_score WHERE fk_negocio = 13";
$efectoMetas = "SELECT json_build_object('metas', (SELECT json_agg(row_to_json(m)::jsonb - 'actualizado' ORDER BY meta_mes, meta_clave) FROM dipei.gerencia_meta m WHERE fk_negocio = 13),
    'evento', ".$evento("'gerencia_meta'").')';
$efectoOro = "SELECT json_build_object(
    'precios', (SELECT json_agg(json_build_object('pureza', fk_pureza, 'contrato', valor_contrato, 'compra', valor_compra, 'usuario', fk_usuario) ORDER BY fk_pureza) FROM dipei.oro_precio WHERE fk_negocio = 13),
    'dolar', (SELECT json_build_object('valor', valor, 'usuario', fk_usuario) FROM dipei.oro_dolar WHERE fk_negocio = 13),
    'historial', (SELECT json_agg(row_to_json(h)::jsonb - 'fecha' ORDER BY historial_id) FROM dipei.oro_precio_historial h WHERE historial_id > (SELECT ultimo FROM par_hist)),
    'subgrupos', (SELECT json_agg(row_to_json(s) ORDER BY fk_subgrupo) FROM dipei.oro_pureza_subgrupo s),
    'evento', ".$evento("'oro_precio', 'oro_dolar', 'oro_pureza_subgrupo'").')';
$escritura = fn (string $ruta, string $sesion, array $datos, array $restaurar, string $efecto) => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true,
    'datos' => $datos, 'usuario' => $sesion, 'antes' => [...$restaurar, $marca], 'efecto' => $efecto, 'despues' => $restaurar];
$ms = ['/"ms":[0-9.]+/' => '"ms":0', '/clientes en [0-9.]+,[0-9] s\./' => 'clientes en 0,0 s.'];

return [
    // Score
    'score_recalcular_sin_ajax' => ['ruta' => 'score_recalcular', 'metodo' => 'POST', 'datos' => []],
    'score_recalcular_get' => ['ruta' => 'score_recalcular', 'ajax' => true],
    'score_recalcular_cajero' => ['ruta' => 'score_recalcular', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'cajero_score', 'datos' => []],
    'score_recalcular' => $escritura('score_recalcular', 'ger_score', [], $restaurarScore, $efectoScore) + ['normalizar' => $ms],

    // Metas
    'metas_sin_ajax' => ['ruta' => 'metas_guardar', 'metodo' => 'POST', 'datos' => ['mes' => '2026-12', 'meta' => ['ventas' => '1']]],
    'metas_cajero' => ['ruta' => 'metas_guardar', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'cajero_metas', 'datos' => ['meta' => ['ventas' => '1']]],
    'metas_sin_metas' => $escritura('metas_guardar', 'ger_metas_vacio', ['mes' => '2026-12'], $restaurarMetas, $efectoMetas),
    'metas_invalida' => $escritura('metas_guardar', 'ger_metas_mal', ['mes' => '2026-12', 'meta' => ['ventas' => '12a', 'contratos' => '5']], $restaurarMetas, $efectoMetas),
    'metas_porcentaje_alto' => $escritura('metas_guardar', 'ger_metas_pct', ['mes' => '2026-12', 'meta' => ['cartera_vencida' => '1000,5']], $restaurarMetas, $efectoMetas),
    'metas_guardar' => $escritura('metas_guardar', 'ger_metas', ['mes' => '2026-12', 'meta' => ['ventas' => '$ 150.000.000', 'contratos' => '1.200',
        'capitalizacion' => '', 'cartera_vencida' => '12,5 %', 'rotacion' => '8.25', 'otra' => '9']], $restaurarMetas, $efectoMetas),
    'metas_mes_por_defecto' => $escritura('metas_guardar', 'ger_metas_def', ['mes' => '2026-13', 'meta' => ['ventas' => '7']], $restaurarMetas, $efectoMetas),

    // Avalúo
    'precios_sin_ajax' => ['ruta' => 'precios_oro_guardar', 'metodo' => 'POST', 'datos' => ['contrato' => ['4' => '190000']]],
    'precios_cajero' => ['ruta' => 'precios_oro_guardar', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'cajero_precios_oro', 'datos' => ['contrato' => ['4' => '1']]],
    'precios_valor_malo' => $escritura('precios_oro_guardar', 'ger_oro_mal', ['contrato' => ['4' => 'abc']], $restaurarOro, $efectoOro),
    'precios_valor_alto' => $escritura('precios_oro_guardar', 'ger_oro_alto', ['compra' => ['4' => '10.000.001']], $restaurarOro, $efectoOro),
    'precios_pureza_cero' => $escritura('precios_oro_guardar', 'ger_oro_cero', ['compra' => ['0' => '1']], $restaurarOro, $efectoOro),
    'precios_dolar_malo' => $escritura('precios_oro_guardar', 'ger_oro_dolar', ['dolar' => '100.001,00'], $restaurarOro, $efectoOro),
    'precios_sin_cambios' => $escritura('precios_oro_guardar', 'ger_oro_igual', ['contrato' => ['4' => '184.900'], 'compra' => ['4' => '$355.000']], $restaurarOro, $efectoOro),
    'precios_guardar' => $escritura('precios_oro_guardar', 'ger_oro', ['contrato' => ['4' => '$ 190.000', '3' => '', '99' => '5'], 'compra' => ['4' => '360.000', '8' => '2.500'],
        'dolar' => '4.150,25', 'observacion' => '  ajuste de la mañana  '], $restaurarOro, $efectoOro),
    'precios_dolar_con_punto' => $escritura('precios_oro_guardar', 'ger_oro_punto', ['dolar' => '4150.5'], $restaurarOro, $efectoOro),
    'subgrupo_sin_ajax' => ['ruta' => 'precios_oro_subgrupo', 'metodo' => 'POST', 'datos' => ['subgrupo' => '30', 'pureza' => '3']],
    'subgrupo_no_joyeria' => $escritura('precios_oro_subgrupo', 'ger_sub_no', ['subgrupo' => '2', 'pureza' => '3'], $restaurarOro, $efectoOro),
    'subgrupo_pureza_no_existe' => $escritura('precios_oro_subgrupo', 'ger_sub_pur', ['subgrupo' => '30', 'pureza' => '99'], $restaurarOro, $efectoOro),
    'subgrupo_asignar' => $escritura('precios_oro_subgrupo', 'ger_sub', ['subgrupo' => '30', 'pureza' => '3'], $restaurarOro, $efectoOro),
    'subgrupo_cambiar' => $escritura('precios_oro_subgrupo', 'ger_sub_cambio', ['subgrupo' => '46', 'pureza' => '4'], $restaurarOro, $efectoOro),
    'subgrupo_quitar' => $escritura('precios_oro_subgrupo', 'ger_sub_quitar', ['subgrupo' => '46', 'pureza' => '0'], $restaurarOro, $efectoOro),
];
