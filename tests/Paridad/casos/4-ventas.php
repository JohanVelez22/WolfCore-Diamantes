<?php

/**
 * Ola 4 · Venta de compra directa (WCD-FEAT-047): pantallas (17, 18), botón Vender de Consultas y guardar_venta
 * (dipei.fn_venta_nueva por compra, factura compartida en almacén y medios de pago). Con el administrador de prueba
 * (negocio 13). Tres compras directas sintéticas fijas (cliente PARIDAD301, rango 990350–990399): 990350 y 990351 de
 * almacén (tipo 2) por $500.000 y $800.000, y 990352 de mayores (tipo 5) por $600.000. Se crean la primera vez y no se
 * borran (el cambio de estado deja fila en dipei.historial_estado_compra); antes de cada aplicación vuelven a PARA
 * VENTA. Lo demás que escribió la venta se borra y las secuencias vuelven al máximo. Sin envío a Mekano.
 */
$hoy = date('Y-m-d');
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$rango = fn (string $columna) => "$columna BETWEEN 990350 AND 990399";
$fuera = 'compra_id < 990350 OR compra_id >= 990400';
$limpiar = [
    'DELETE FROM dipei.facturas_medios_pago WHERE '.$rango('fk_compra_id'),
    'DELETE FROM dipei.factura_detalle WHERE '.$rango('fk_compra'),
    'UPDATE dipei.retiro SET fk_factura = NULL, fk_movimiento = NULL WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura WHERE fk_persona = 990301 AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)',
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE $fuera))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.facturas_medios_pago_id_mp_seq', (SELECT coalesce(max(id_mp), 1) FROM dipei.facturas_medios_pago))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    $reiniciarPersona,
];
$compra = fn (int $id, int $numero, int $tipo, int $valor) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$numero}, {$tipo}, '2026-12-01', 4, {$valor}, 0, 'PARIDAD VEN', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    $compra(990350, 99035001, 2, 500000),
    $compra(990351, 99035002, 2, 800000),
    $compra(990352, 99035003, 5, 600000),
    'UPDATE dipei.compra SET fk_estado_compra = 3, compra_estado = true, fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE $fuera))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id'),
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_tipo_compra, fk_estado_compra FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.fk_tipo_compra, r.retiro_fecha, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_tipo, r.retiro_observacion, r.retiro_estado,
        f.factura_total, f.factura_subtotal, f.factura_iva, f.fk_tipo_pago FROM dipei.retiro r LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE '.$rango('r.fk_compra').' ORDER BY r.retiro_id) r) AS retiros,
    (SELECT json_agg(d) FROM (SELECT fk_compra, retiro_detalle_valor_inicial, retiro_detalle_sobrecosto, retiro_detalle_valor FROM dipei.retiro_detalle WHERE '.$rango('fk_compra').' ORDER BY 1) d) AS detalles,
    (SELECT json_agg(fd) FROM (SELECT fk_compra, detalle_factura_valor, detalle_factura_iva FROM dipei.factura_detalle WHERE '.$rango('fk_compra').' ORDER BY 1) fd) AS factura_detalle,
    (SELECT json_agg(c) FROM (SELECT fk_compra, caja_descripcion, caja_vinicial, caja_vsobre, caja_ingreso, caja_egreso, fk_caja_tipo, caja_fecha, caja_activa, caja_valor_banco
        FROM dipei.caja WHERE '.$rango('fk_compra').' ORDER BY caja_id) c) AS caja,
    (SELECT json_agg(m) FROM (SELECT fk_compra_id, fk_tipo_pago, valor FROM dipei.facturas_medios_pago WHERE '.$rango('fk_compra_id').' ORDER BY id_mp) m) AS medios,
    (SELECT json_agg(p) FROM (SELECT persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email, documento_tipo FROM dipei.persona WHERE persona_id = 990301) p) AS cliente,
    (SELECT count(*) FROM dipei.historico WHERE '.$rango('compra_id').') AS historico';
$cliente = ['idCliente' => '990301', 'Cedula_Cliente' => 'PARIDAD301', 'Nombres_Cliente' => 'cliente', 'Apellidos_Cliente' => 'de paridad',
    'Municipio_Cliente' => '66001', 'Direccion_Cliente' => 'calle 303', 'Telefono_Cliente' => '3030000000', 'Email_Cliente' => 'cliente@prueba.local'];
$vender = ['ruta' => 'venta_compras_almacen', 'numeroCompras' => '1', 'fechaVenta' => $hoy, 'numCompra_1' => '990350', 'valorVenta_1' => '550000',
    'Total_Venta' => '550,000', 'Venta_Compra' => '500,000', 'valorOculto' => '0', 'IVA_Compra' => '0.19', 'tipo_pago' => '1'] + $cliente;
$escritura = fn (string $usuario, array $datos, array $extra = []) => ['ruta' => 'guardar_venta', 'metodo' => 'POST', 'datos' => $datos,
    'usuario' => $usuario, 'antes' => array_merge($preparar, $extra), 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
// CodeIgniter en desarrollo pinta el aviso de PHP de la consulta que falla (producción no)
$sinAvisoPhp = ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']];

return [
    // Pantallas
    'venta' => ['ruta' => 'venta_compras_almacen'],
    'venta_mayores' => ['ruta' => 'venta_compras_almacen_mayores'],
    'venta_con_factura' => ['ruta' => 'venta_compras_almacen?limpiarSessionStorage=ok&clase=factura&idFactura=7&tipo=VENTA'],
    'venta_mayores_con_comprobante' => ['ruta' => 'venta_compras_almacen_mayores?limpiarSessionStorage=ok&clase=comprobante&idTipo=7&tipo=Salida%20de%20Almac%C3%A9n'],
    'venta_cajero' => ['ruta' => 'venta_compras_almacen_mayores', 'usuario' => 'cajero_ven_p'],
    'venta_jefe' => ['ruta' => 'venta_compras_almacen', 'usuario' => 'jefe_ven_p'],
    // Botón Vender de Consultas
    'boton_vender' => ['ruta' => 'vender_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '2', 'numeroCompra' => '99035001']],
    'boton_vender_mayores' => ['ruta' => 'vender_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '5', 'numeroCompra' => '99035003']],
    'boton_tipo_invalido' => ['ruta' => 'vender_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1'], 'usuario' => 'cajero_ven_b'],
    'boton_cajero' => ['ruta' => 'vender_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '5'], 'usuario' => 'cajero_ven_c'],
    // guardar_venta
    'vender_efectivo' => $escritura('ven_g1', $vender),
    'vender_buscando_cliente' => $escritura('ven_g2', ['idCliente' => '', 'Cedula_Cliente' => 'PARIDAD301'] + $vender),
    'vender_nit' => $escritura('ven_g3', ['Cedula_Cliente' => 'PARIDAD301-1'] + $vender),
    'vender_tarjeta' => $escritura('ven_g4', ['tipo_pago' => '3'] + $vender),
    'vender_tipo_pago_invalido' => $escritura('ven_g5', ['tipo_pago' => '9'] + $vender),
    'vender_dos_compras' => $escritura('ven_g6', ['numeroCompras' => '2', 'numCompra_2' => '990351', 'valorVenta_2' => '850000', 'Total_Venta' => '1,400,000', 'Venta_Compra' => '1,300,000'] + $vender),
    'vender_multipago' => $escritura('ven_g7', ['tipo_pago' => '7', 'jsonMediosPago' => '{"1":"300000","5":"250000","9":"10"}'] + $vender),
    'vender_multipago_descuadrado' => $escritura('ven_g8', ['tipo_pago' => '7', 'jsonMediosPago' => '{"1":"300000","5":"200000"}'] + $vender),
    'vender_bajo_el_minimo' => $escritura('ven_g9', ['Total_Venta' => '450,000', 'valorVenta_1' => '450000'] + $vender),
    'vender_bajo_el_minimo_configurado' => $escritura('ven_g10', $vender, ['UPDATE dipei.deco SET deco_valor_min_admin = 600000 WHERE fk_compra = 990350']),
    // WCD-SEC-013: lo que mande el navegador no cambia el mínimo, ni la sucursal, ni el estado
    'vender_con_minimo_alterado' => $escritura('ven_g15', ['valorOculto' => '1', 'Venta_Compra' => '1', 'Total_Venta' => '1,000', 'valorVenta_1' => '1000'] + $vender),
    'vender_dos_bajo_la_suma_de_minimos' => $escritura('ven_g16', ['numeroCompras' => '2', 'numCompra_2' => '990351', 'valorVenta_2' => '10000', 'Total_Venta' => '560,000'] + $vender),
    'vender_con_iva_alterado' => $escritura('ven_g21', ['IVA_Compra' => '0'] + $vender),
    'vender_suma_distinta_del_total' => $escritura('ven_g17', ['valorVenta_1' => '1000'] + $vender),
    'vender_articulo_repetido' => $escritura('ven_g18', ['numeroCompras' => '2', 'numCompra_2' => '990350', 'valorVenta_2' => '550000', 'Total_Venta' => '1,100,000'] + $vender),
    'vender_articulo_ya_vendido' => $escritura('ven_g19', $vender, ['UPDATE dipei.compra SET fk_estado_compra = 4 WHERE compra_id = 990350']),
    'vender_articulo_de_otra_sucursal' => ['despues' => array_merge(['UPDATE dipei.compra SET fk_negocio = 13 WHERE compra_id = 990350'], $limpiar)]
        + $escritura('ven_g20', $vender, ['UPDATE dipei.compra SET fk_negocio = 24 WHERE compra_id = 990350']),
    'vender_mayores' => $escritura('ven_g11', ['ruta' => 'venta_compras_almacen_mayores', 'numCompra_1' => '990352', 'valorVenta_1' => '650000', 'Total_Venta' => '650,000', 'Venta_Compra' => '600,000'] + $vender),
    'vender_fecha_fuera_de_rango' => $escritura('ven_g12', ['fechaVenta' => '2020-01-01'] + $vender),
    'vender_ruta_externa' => $escritura('ven_g13', ['ruta' => '//otro.sitio'] + $vender),
    'vender_cajero' => $escritura('cajero_ven_g', $vender),
    'vender_sin_formulario' => ['ruta' => 'guardar_venta', 'usuario' => 'ven_g14'],
];
