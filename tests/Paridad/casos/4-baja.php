<?php

/**
 * Ola 4 · Dar de baja (WCD-FEAT-049): pantallas (40, 41), dar_baja_compra (dipei.fn_compra_baja: estado 6, histórico y
 * evento; sin caja) y constancia_baja. Con el administrador de prueba (negocio 13). Compras directas sintéticas fijas
 * (cliente PARIDAD301, rango 990250–990299): 990250 de almacén y 990251 de mayores, PARA VENTA antes de cada
 * aplicación; 990252 de almacén vendida (estado 4) para el rechazo. Los eventos no se pueden borrar: se comparan los
 * nuevos de cada aplicación.
 */
$rango = fn (string $columna) => "$columna BETWEEN 990250 AND 990299";
$fuera = 'compra_id < 990250 OR compra_id >= 990300';
$limpiar = [
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
];
// Regla del dueño R-009: los casos de siempre corren con la regla apagada y los «_por_aprobar» con ella prendida.
// La petición que nace se borra y su número vuelve atrás, para que las dos aplicaciones den el mismo.
$regla = fn (string $valor) => "UPDATE dipei.configuracion SET valor = '$valor' WHERE clave = 'baja_con_aprobacion'";
$borrarPeticiones = ["DELETE FROM dipei.peticion WHERE peticion_tipo = 'baja_articulo' AND peticion_datos LIKE '%\"compra_id\" : 9902%'",
    "SELECT setval('dipei.peticion_peticion_id_seq', (SELECT COALESCE(max(peticion_id), 1) FROM dipei.peticion))"];
$limpiar = array_merge($limpiar, $borrarPeticiones, [$regla('1')]);
$compra = fn (int $id, int $numero, int $tipo, int $valor) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$numero}, {$tipo}, '2026-12-01', 4, {$valor}, 0, 'PARIDAD BAJA', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    $compra(990250, 99025001, 2, 500000),
    $compra(990251, 99025002, 5, 600000),
    $compra(990252, 99025003, 2, 700000),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE $fuera))",
    'UPDATE dipei.compra SET fk_estado_compra = CASE WHEN compra_id = 990252 THEN 4 ELSE 3 END, compra_estado = true WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id'),
    $regla('0'),
    'CREATE TEMP TABLE IF NOT EXISTS par_baja (desde bigint)',
    'DELETE FROM par_baja',
    'INSERT INTO par_baja SELECT last_value FROM dipei.evento_evento_id_seq', // hay eventos con id manual muy alto: se usa la secuencia,
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_estado_compra, compra_estado FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT count(*) FROM dipei.historico WHERE '.$rango('compra_id').') AS historico,
    (SELECT count(*) FROM dipei.caja WHERE '.$rango('fk_compra').") AS caja,
    (SELECT json_agg(e) FROM (SELECT evento_tabla, evento_key, evento_descripcion, evento_observacion, fk_usuario, fk_negocio FROM dipei.evento
        WHERE evento_id > (SELECT desde FROM par_baja) AND evento_tabla = 'compra' AND evento_descripcion LIKE '{\"baja compra\"%' ORDER BY evento_id) e) AS eventos";
$baja = fn (string $usuario, array $datos) => ['ruta' => 'dar_baja_compra', 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $usuario,
    'antes' => $preparar, 'efecto' => $efecto, 'despues' => $limpiar];
$porAprobar = fn (string $usuario, array $datos) => ['antes' => array_merge($preparar, [$regla('1')]),
    'efecto' => "SELECT c.fk_estado_compra AS estado, p.fk_usuario_solicita, p.peticion_tipo, p.peticion_datos, p.peticion_resumen, p.peticion_motivo, p.peticion_estado, p.peticion_origen
        FROM dipei.compra c LEFT JOIN dipei.peticion p ON p.peticion_tipo = 'baja_articulo' AND p.peticion_datos LIKE '%\"compra_id\" : 9902%' WHERE c.compra_id = 990250", ]
    + $baja($usuario, $datos);
$motivo = 'Artículo dañado en vitrina, pérdida de piedra';

return [
    'baja' => ['ruta' => 'baja_compras_almacen', 'antes' => [$regla('0')]],
    'baja_mayores' => ['ruta' => 'baja_compras_almacen_mayores', 'antes' => [$regla('0')], 'despues' => [$regla('1')]],
    'baja_cajero' => ['ruta' => 'baja_compras_almacen_mayores', 'usuario' => 'cajero_baja_p'],
    'dar_baja' => $baja('baja_1', ['compra' => '99025001', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_mayores' => $baja('baja_2', ['compra' => '99025002', 'tipo' => '5', 'observacion' => "  $motivo\n  con   espacios "]),
    'dar_baja_vendida' => $baja('baja_3', ['compra' => '99025003', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_inexistente' => $baja('baja_3', ['compra' => '99999999', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_motivo_corto' => $baja('baja_3', ['compra' => '99025001', 'tipo' => '2', 'observacion' => 'corto']),
    'dar_baja_numero_invalido' => $baja('baja_3', ['compra' => '12a', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_tipo_invalido' => $baja('baja_3', ['compra' => '99025001', 'tipo' => '1', 'observacion' => $motivo]),
    'dar_baja_cajero' => $baja('cajero_baja_d', ['compra' => '99025002', 'tipo' => '5', 'observacion' => $motivo]),
    'pantalla_por_aprobar' => ['ruta' => 'baja_compras_almacen', 'usuario' => 'baja_5', 'antes' => array_merge($preparar, [$regla('1')]), 'despues' => $limpiar],
    'dar_baja_por_aprobar' => $porAprobar('baja_5', ['compra' => '99025001', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_por_aprobar_vendida' => $porAprobar('baja_5', ['compra' => '99025003', 'tipo' => '2', 'observacion' => $motivo]),
    'dar_baja_por_aprobar_corta' => $porAprobar('baja_5', ['compra' => '99025001', 'tipo' => '2', 'observacion' => 'corto']),
    'constancia' => ['ruta' => 'constancia_baja?compra=990250', 'usuario' => 'baja_4', 'antes' => array_merge($preparar, [
        "SELECT dipei.fn_compra_baja(990250, 13, 101, 'MOTIVO DE PARIDAD PARA LA CONSTANCIA')"]), 'despues' => $limpiar,
        'normalizar' => ['#\d{4}-\d{2}-\d{2} \d{2}:\d{2}#' => 'FECHA']],
    'constancia_sin_baja' => ['ruta' => 'constancia_baja?compra=990251', 'usuario' => 'baja_4', 'antes' => $preparar, 'despues' => $limpiar],
    'constancia_invalida' => ['ruta' => 'constancia_baja?compra=abc', 'usuario' => 'baja_4'],
];
