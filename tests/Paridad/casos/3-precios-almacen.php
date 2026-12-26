<?php

/**
 * Ola 3 · Herramientas › Precios Almacén (negocio 13 del administrador de prueba, permiso 91). Las escrituras
 * cambian compra.compra_valsal y los mínimos de deco y dejan historial en ajuste_precio / ajuste_precio_detalle.
 * 'antes' y 'despues' devuelven los precios desde el detalle del ajuste, borran el historial (vacío en la copia)
 * y reinician las secuencias para que el número de ajuste sea el mismo en las dos aplicaciones. Los casos de
 * escritura usan el subgrupo 68 (ORO NAL 16 K: una sola compra en la copia); la firma es la de su vista previa.
 * D-23 (WCD-REQ-010): la pantalla de Laravel cambió (sedes, rango de peso, artículos por fuera) y ya no se compara; la prueba
 * tests/Interfaz/precios_sedes.cjs. Sin los campos nuevos, la vista previa, lo escrito y la reversa siguen iguales: la respuesta
 * solo agrega la sede y si la compra tiene artículos de otra categoría.
 */
$restaurar = [
    'UPDATE dipei.compra c SET compra_valsal = d.valsal_antes FROM dipei.ajuste_precio_detalle d
        WHERE d.fk_compra = c.compra_id AND c.compra_valsal IS DISTINCT FROM d.valsal_antes',
    "UPDATE dipei.deco x SET deco_valor_min_admin = (e->>'admin')::numeric, deco_valminven = (e->>'minven')::numeric
        FROM dipei.ajuste_precio_detalle d, jsonb_array_elements(d.decos_antes) e
        WHERE x.deco_id = (e->>'deco_id')::int AND (x.deco_valor_min_admin IS DISTINCT FROM (e->>'admin')::numeric
            OR x.deco_valminven IS DISTINCT FROM (e->>'minven')::numeric)",
    'DELETE FROM dipei.ajuste_precio_detalle',
    'DELETE FROM dipei.ajuste_precio',
    "SELECT setval('dipei.ajuste_precio_ajuste_id_seq', 1, false), setval('dipei.ajuste_precio_detalle_ajuste_detalle_id_seq', 1, false)",
];
$compra = '(SELECT DISTINCT d.fk_compra FROM dipei.deco d JOIN dipei.compra c ON c.compra_id = d.fk_compra
    WHERE d.fk_subgrupo = 68 AND d.deco_estado AND c.fk_negocio = 13 AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5))';
$efecto = "SELECT c.compra_valsal,
    (SELECT json_agg(json_build_object('admin', deco_valor_min_admin, 'minven', deco_valminven) ORDER BY deco_id) FROM dipei.deco WHERE fk_compra = c.compra_id) AS decos,
    (SELECT json_agg(row_to_json(a)::jsonb - 'ajuste_fecha' - 'ajuste_reversa_fecha') FROM dipei.ajuste_precio a) AS ajustes,
    (SELECT json_agg(row_to_json(d)) FROM dipei.ajuste_precio_detalle d) AS detalle,
    (SELECT json_agg(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion, evento_cambios, evento_ip, evento_origen FROM dipei.evento
        WHERE evento_tabla = 'compra' AND evento_key = c.compra_id AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e) AS evento
    FROM dipei.compra c WHERE c.compra_id = $compra";
// Ajuste #1 ya aplicado sobre la compra del subgrupo 68 (+1.000), para probar la reversa.
$conAjuste = array_merge($restaurar, [
    "INSERT INTO dipei.ajuste_precio (ajuste_id, fk_usuario, fk_negocio, ajuste_modo, ajuste_valor, ajuste_redondeo, ajuste_criterio,
        ajuste_articulos, ajuste_total_antes, ajuste_total_despues)
        SELECT 1, 101, 13, 'PORCENTAJE', 1, 1000, 'Ajuste de prueba', 1, compra_valsal, compra_valsal + 1000 FROM dipei.compra WHERE compra_id = $compra",
    "INSERT INTO dipei.ajuste_precio_detalle (fk_ajuste, fk_compra, valsal_antes, valsal_despues, decos_antes, decos_despues)
        SELECT 1, c.compra_id, c.compra_valsal, c.compra_valsal + 1000, j, j FROM dipei.compra c,
        LATERAL (SELECT jsonb_agg(jsonb_build_object('deco_id', deco_id, 'admin', deco_valor_min_admin, 'minven', deco_valminven) ORDER BY deco_id) AS j
            FROM dipei.deco WHERE fk_compra = c.compra_id AND deco_estado) x WHERE c.compra_id = $compra",
    "SELECT setval('dipei.ajuste_precio_ajuste_id_seq', 2, false)",
    "UPDATE dipei.compra SET compra_valsal = compra_valsal + 1000 WHERE compra_id = $compra",
]);
$ajax = fn (string $ruta, array $datos, string $sesion = 'admin') => ['normalizar' => ['/"negocio":\d+,"mixta":(true|false),/' => ''], 'ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $sesion];
$escritura = fn (string $ruta, string $sesion, array $datos, array $antes) => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos,
    'usuario' => $sesion, 'antes' => $antes, 'efecto' => $efecto, 'despues' => $restaurar];
$base = ['modo' => 'PORCENTAJE', 'valor' => '5', 'redondeo' => '1000', 'minimo' => '1', 'tipo' => '', 'origen' => '', 'grupo' => '', 'subgrupo' => '',
    'kilataje' => '', 'desde' => '', 'hasta' => ''];
$sub68 = ['subgrupo' => '68', 'grupo' => '3'] + $base;

return [
    'pantalla_cajero' => ['ruta' => 'precios_almacen', 'usuario' => 'cajero_precios'],
    'vista_sin_ajax' => ['ruta' => 'precios_almacen_vista', 'metodo' => 'POST', 'datos' => $base],
    'vista_sin_modo' => $ajax('precios_almacen_vista', ['modo' => ''] + $base),
    'vista_valor_texto' => $ajax('precios_almacen_vista', ['valor' => 'abc'] + $base),
    'vista_porcentaje_cero' => $ajax('precios_almacen_vista', ['valor' => '0'] + $base),
    'vista_porcentaje_alto' => $ajax('precios_almacen_vista', ['valor' => '100,5'] + $base),
    'vista_gramo_cero' => $ajax('precios_almacen_vista', ['modo' => 'GRAMO', 'valor' => '0'] + $base),
    'vista_fechas_invertidas' => $ajax('precios_almacen_vista', ['desde' => '2026-05-01', 'hasta' => '2026-01-01'] + $base),
    'vista_todo_5' => $ajax('precios_almacen_vista', $base),
    'vista_baja_sin_minimo' => $ajax('precios_almacen_vista', ['valor' => '-3,5', 'redondeo' => '100', 'minimo' => '0'] + $base),
    'vista_gramo_filtros' => $ajax('precios_almacen_vista', ['modo' => 'GRAMO', 'valor' => '$ 250.000', 'redondeo' => '7', 'tipo' => '5', 'origen' => 'remate',
        'grupo' => '3', 'kilataje' => '18', 'desde' => '2024-01-01', 'hasta' => '2026-12-31'] + $base),
    'vista_directas_herramientas' => $ajax('precios_almacen_vista', ['tipo' => '2', 'origen' => 'directa', 'grupo' => '2', 'subgrupo' => '39', 'redondeo' => '500'] + $base),
    'vista_subgrupo_68' => $ajax('precios_almacen_vista', $sub68),
    'vista_cajero' => $ajax('precios_almacen_vista', $base, 'cajero_precios_vista'),
    'aplicar_sin_ajax' => ['ruta' => 'precios_almacen_aplicar', 'metodo' => 'POST', 'datos' => $sub68, 'usuario' => 'pre_sin_ajax',
        'antes' => $restaurar, 'efecto' => $efecto, 'despues' => $restaurar],
    'aplicar_firma_vieja' => $escritura('precios_almacen_aplicar', 'pre_firma', ['firma' => 'otra'] + $sub68, $restaurar),
    'aplicar' => $escritura('precios_almacen_aplicar', 'pre_aplicar', ['firma' => '8132c3344eb4780b25f6a85efc3e186e'] + $sub68, $restaurar),
    'aplicar_bajo_costo_sin_confirmar' => $escritura('precios_almacen_aplicar', 'pre_costo', ['valor' => '-50', 'firma' => '60fa4f80885a14fc43868c3b4c4ae0c5'] + $sub68, $restaurar),
    'aplicar_bajo_costo_confirmado' => $escritura('precios_almacen_aplicar', 'pre_costo_ok', ['valor' => '-50', 'bajoCosto' => '1', 'firma' => '60fa4f80885a14fc43868c3b4c4ae0c5'] + $sub68, $restaurar),
    'aplicar_bajo_minimo' => $escritura('precios_almacen_aplicar', 'pre_minimo', ['valor' => '-50', 'minimo' => '0', 'firma' => 'd41d8cd98f00b204e9800998ecf8427e'] + $sub68, $restaurar),
    'aplicar_cajero' => $escritura('precios_almacen_aplicar', 'cajero_pre_aplicar', ['firma' => '8132c3344eb4780b25f6a85efc3e186e'] + $sub68, $restaurar),
    'reversar' => $escritura('precios_almacen_reversar', 'pre_reversar', ['id' => '1'], $conAjuste),
    'reversar_otro' => $escritura('precios_almacen_reversar', 'pre_reversar_otro', ['id' => '2'], $conAjuste),
    'reversar_vendido' => $escritura('precios_almacen_reversar', 'pre_reversar_mod', ['id' => '1'],
        array_merge($conAjuste, ["UPDATE dipei.compra SET compra_valsal = compra_valsal + 1 WHERE compra_id = $compra"])),
];
