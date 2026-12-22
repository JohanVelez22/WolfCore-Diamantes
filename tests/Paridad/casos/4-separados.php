<?php

/**
 * Ola 4 · Separados y abonos (WCD-FEAT-046): pantallas de separar (20, 21) y abonar (23, 24), botones Separar y Abonar
 * de Consultas, guardar_separado (dipei.fn_separado_nuevo), guardar_abono (dipei.fn_abono_nuevo; si salda el valor
 * genera la venta con su factura) y la cancelación AJAX (dipei.fn_separado_cancelar). Con el administrador de prueba
 * (negocio 13). Tres compras directas sintéticas fijas (cliente PARIDAD301, rango 990300–990349): 990300 y 990301 de almacén (tipo 2) por
 * $500.000 y $800.000, y 990302 de mayores (tipo 5) por $600.000. Se crean la primera vez y no se borran: cambiar su
 * estado deja una fila en dipei.historial_estado_compra (disparador) que la aplicación no puede borrar; antes de cada
 * aplicación vuelven a PARA VENTA (estado 3). Lo demás que escribió la operación se borra y las secuencias vuelven al
 * máximo. Sin envío a Mekano.
 */
$hoy = date('Y-m-d');
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$rango = fn (string $columna) => "$columna BETWEEN 990300 AND 990349";
$separados = 'SELECT separado_id FROM dipei.separado WHERE '.$rango('fk_compra');
$limpiar = [
    "DELETE FROM dipei.abono WHERE fk_separado IN ($separados)",
    'DELETE FROM dipei.separado WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura_detalle WHERE '.$rango('fk_compra'),
    'UPDATE dipei.retiro SET fk_factura = NULL, fk_movimiento = NULL WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura WHERE fk_persona = 990301 AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)',
    'DELETE FROM dipei.movimiento WHERE fk_caja IN (SELECT caja_id FROM dipei.caja WHERE '.$rango('fk_compra').')',
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE compra_id < 990300 OR compra_id >= 990350))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.separado_separado_id_seq', (SELECT max(separado_id) FROM dipei.separado WHERE separado_id < 990300))",
    "SELECT setval('dipei.abono_id_abono_seq', (SELECT max(abono_id) FROM dipei.abono))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    $reiniciarPersona,
];
// Se crean solo si no existen (fn_compra_nueva toma el id de la secuencia); después vuelven a PARA VENTA
$compra = fn (int $id, int $numero, int $tipo, int $valor) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$numero}, {$tipo}, '2026-12-01', 4, {$valor}, 0, 'PARIDAD SEP', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    $compra(990300, 99030001, 2, 500000),
    $compra(990301, 99030002, 2, 800000),
    $compra(990302, 99030003, 5, 600000),
    'UPDATE dipei.compra SET fk_estado_compra = 3, compra_estado = true, fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra WHERE compra_id < 990300 OR compra_id >= 990350))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id'),
]);
// Separado previo de la 990301 ($800.000, abono inicial de $300.000) para abonar y cancelar
// (id fijo 990300: el formulario de abono lo envía en separadoID)
$separadoPrevio = "SELECT setval('dipei.separado_separado_id_seq', 990300, false), dipei.fn_separado_nuevo(990301, 990301, 13, 101, '{$hoy}', '{$hoy}'::date + 30, 800000, 300000, NULL, 'SEPARADO DE PARIDAD')";
$idSeparado = '(SELECT separado_id FROM dipei.separado WHERE fk_compra = 990301 ORDER BY separado_id DESC LIMIT 1)';
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_tipo_compra, fk_estado_compra, compra_estado FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(s) FROM (SELECT fk_compra, fk_persona, fk_tipo_compra, separado_valor, separado_abono, separado_saldo, separado_fecha, separado_fecha_max,
        separado_observacion, separado_estado, separado_cancelado, cancelado_tipo FROM dipei.separado WHERE '.$rango('fk_compra').' ORDER BY separado_id) s) AS separados,
    (SELECT json_agg(a) FROM (SELECT abono_numero, abono_valor, abono_saldo, abono_fecha, abono_estado, fk_tipo_compra FROM dipei.abono WHERE fk_separado IN ('.$separados.') ORDER BY abono_id) a) AS abonos,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.fk_tipo_compra, r.retiro_fecha, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_tipo, r.retiro_observacion, r.retiro_estado,
        f.factura_total, f.factura_subtotal, f.factura_iva FROM dipei.retiro r LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE '.$rango('r.fk_compra').' ORDER BY r.retiro_id) r) AS retiros,
    (SELECT json_agg(c) FROM (SELECT fk_compra, caja_descripcion, caja_ingreso, caja_egreso, fk_caja_tipo, caja_fecha, caja_activa, caja_valor_banco
        FROM dipei.caja WHERE '.$rango('fk_compra').' ORDER BY caja_id) c) AS caja,
    (SELECT json_agg(m) FROM (SELECT movimiento_valor, movimiento_descripcion, fk_movimiento_tipo, movimiento_activo FROM dipei.movimiento
        WHERE fk_caja IN (SELECT caja_id FROM dipei.caja WHERE '.$rango('fk_compra').') ORDER BY movimiento_id) m) AS movimientos,
    (SELECT json_agg(p) FROM (SELECT persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email FROM dipei.persona WHERE persona_id = 990301) p) AS cliente,
    (SELECT count(*) FROM dipei.historico WHERE '.$rango('compra_id').') AS historico';
$cliente = ['idCliente' => '990301', 'Cedula_Cliente' => 'PARIDAD301', 'Nombres_Cliente' => 'cliente', 'Apellidos_Cliente' => 'de paridad',
    'Municipio_Cliente' => '66001', 'Direccion_Cliente' => 'calle 302', 'Telefono_Cliente' => '3020000000', 'Email_Cliente' => 'cliente@prueba.local'];
$separar = ['ruta' => 'separar_compras_almacen', 'compraSeparado' => '990300', 'numeroSeparado' => '1', 'fechaSeparado' => $hoy,
    'fechaLimite' => date('Y-m-d', strtotime($hoy.' +30 day')), 'valorSeparado' => '500.000', 'valorAbono' => '100.000',
    'observacionSeparado' => 'SEPARADO DE PARIDAD', 'medio_pago' => 'EFECTIVO'] + $cliente;
$abonar = ['ruta' => 'abonar_compras_almacen', 'separadoID' => '990300', 'compraAbono' => '990301', 'numeroAbono' => '1', 'fechaAbono' => $hoy,
    'valorAbono' => '200.000', 'totalSaldo' => '500.000', 'medio_pago' => 'EFECTIVO'];
// CodeIgniter en desarrollo pinta el aviso de PHP de la consulta que deshace la transacción (producción no)
$sinAvisoPhp = ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']];
$escritura = fn (string $usuario, array $datos, string $ruta, array $extra = []) => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos,
    'usuario' => $usuario, 'antes' => array_merge($preparar, $extra), 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
$conSeparado = fn (string $usuario, array $datos, string $ruta = 'guardar_abono') => $escritura($usuario, $datos, $ruta, [$separadoPrevio]);
$cancelar = fn (string $usuario, array $datos, bool $ajax = true) => ['ruta' => 'compras/C_SepararCompras/cancelarSeparados', 'metodo' => 'POST', 'ajax' => $ajax,
    'datos' => $datos, 'usuario' => $usuario, 'antes' => array_merge($preparar, [$separadoPrevio]), 'efecto' => $efecto, 'despues' => $limpiar];

return [
    // Pantallas
    'separar' => ['ruta' => 'separar_compras_almacen'],
    'separar_mayores' => ['ruta' => 'separar_compras_almacen_mayores'],
    'abonar' => ['ruta' => 'abonar_compras_almacen'],
    'abono_alias' => ['ruta' => 'abono_compras_almacen'],
    'abonar_mayores' => ['ruta' => 'abonar_compras_almacen_mayores'],
    'separar_con_comprobante' => ['ruta' => 'separar_compras_almacen?idTipo=1&ruta=separar_compras_almacen&tipo=Comprobante%20de%20Abono&retiro=5&factura=7'],
    'abonar_con_comprobante' => ['ruta' => 'abonar_compras_almacen?idTipo=1&ruta=abonar_compras_almacen&tipo=%22Comprobante%20de%20Abono%22&retiro=5&factura=7'],
    'separar_cajero' => ['ruta' => 'separar_compras_almacen_mayores', 'usuario' => 'cajero_sep_p'],
    'abonar_cajero' => ['ruta' => 'abonar_compras_almacen_mayores', 'usuario' => 'cajero_sep_a'],
    'separar_jefe' => ['ruta' => 'separar_compras_almacen', 'usuario' => 'jefe_sep_p'],
    // Botones de Consultas
    'boton_separar' => ['ruta' => 'separar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '2', 'numeroCompra' => '99030001']],
    'boton_separar_mayores' => ['ruta' => 'separar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '5', 'numeroCompra' => '99030003']],
    'boton_abonar' => ['ruta' => 'abonar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '2', 'numeroCompra' => '99030002']],
    'boton_abonar_mayores' => ['ruta' => 'abonar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '5', 'numeroCompra' => '99030003']],
    'boton_tipo_invalido' => ['ruta' => 'separar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '3'], 'usuario' => 'cajero_sep_b'],
    'boton_cajero' => ['ruta' => 'abonar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '5'], 'usuario' => 'cajero_sep_c'],
    // guardar_separado
    'separar_guardar' => $escritura('sep_g1', $separar, 'guardar_separado'),
    'separar_buscando_cliente' => $escritura('sep_g2', ['idCliente' => ''] + $separar, 'guardar_separado'),
    'separar_pagado_completo' => $escritura('sep_g3', ['valorAbono' => '500.000'] + $separar, 'guardar_separado'),
    'separar_mayores_guardar' => $escritura('sep_g4', ['ruta' => 'separar_compras_almacen_mayores', 'compraSeparado' => '990302', 'valorSeparado' => '600.000'] + $separar, 'guardar_separado'),
    'separar_banco' => $escritura('sep_g5', ['medio_pago' => 'BANCO'] + $separar, 'guardar_separado'),
    'separar_mixto_excedido' => $escritura('sep_g6', ['medio_pago' => 'MIXTO', 'valor_banco' => '900.000'] + $separar, 'guardar_separado') + $sinAvisoPhp,
    'separar_no_disponible' => $escritura('sep_g7', $separar, 'guardar_separado', ['UPDATE dipei.compra SET fk_estado_compra = 4 WHERE compra_id = 990300']),
    'separar_fecha_fuera_de_rango' => $escritura('sep_g8', ['fechaSeparado' => '2020-01-01'] + $separar, 'guardar_separado'),
    'separar_ruta_externa' => $escritura('sep_g9', ['ruta' => '//otro.sitio', 'compraSeparado' => '1'] + $separar, 'guardar_separado'),
    'separar_sin_formulario' => ['ruta' => 'guardar_separado', 'usuario' => 'sep_g10'],
    'separar_cajero_guardar' => $escritura('cajero_sep_g', $separar, 'guardar_separado'),
    // guardar_abono
    'abonar_guardar' => $conSeparado('sep_a1', $abonar),
    'abonar_salda' => $conSeparado('sep_a2', ['valorAbono' => '500.000', 'totalSaldo' => '500.000'] + $abonar),
    'abonar_fecha_fuera_de_rango' => $conSeparado('sep_a3', ['fechaAbono' => '2020-01-01'] + $abonar),
    'abonar_sin_formulario' => ['ruta' => 'guardar_abono', 'usuario' => 'sep_a4'],
    'abonar_cajero' => $conSeparado('cajero_sep_ag', $abonar),
    // Cancelación AJAX desde Consulta Compra Directa
    'cancelar_cliente' => $cancelar('sep_c1', ['idCompra' => '990301', 'tipoCompra' => '2', 'tipoCancelado' => '1']),
    'cancelar_negocio' => $cancelar('sep_c2', ['idCompra' => '990301', 'tipoCompra' => '2', 'tipoCancelado' => '2']),
    'cancelar_sin_separado' => $cancelar('sep_c3', ['idCompra' => '990300', 'tipoCompra' => '2', 'tipoCancelado' => '1']),
    'cancelar_incompleto' => $cancelar('sep_c4', ['idCompra' => '990301', 'tipoCompra' => '2']),
    'cancelar_sin_ajax' => $cancelar('sep_c5', ['idCompra' => '990301', 'tipoCompra' => '2', 'tipoCancelado' => '1'], false),
    'cancelar_cajero' => $cancelar('cajero_sep_cc', ['idCompra' => '990301', 'tipoCompra' => '2', 'tipoCancelado' => '1']),
];
