<?php

/**
 * Ola 4 · Retroventas (WCD-FEAT-045): pantallas (13, 14, 15) y de vencidos (31, 32, 33), botón Retirar de Consultas
 * (retirar_compras), guardar_retroventa (dipei.fn_retiro_nuevo, factura de sobrecosto, descuento con su egreso, abono
 * a capital con el contrato nuevo) y guardar_retroventa_vencida (dipei.fn_compra_vencida_retiro_manual). Con el
 * administrador de prueba (negocio 13). Tres contratos sintéticos fijos (cliente PARIDAD301, desde el 2026-09-01): 990400
 * y 990402 normales de $1.000.000 al 10 % y 990401 de mayores de $2.000.000 al 5 % (los tres de $100.000 al mes).
 * Se crean la primera vez y no se borran: retirarlos deja una fila en dipei.historial_estado_compra (disparador) que la
 * aplicación no puede borrar; antes de cada aplicación vuelven a vigentes. Lo demás que escribió la operación (y el
 * contrato nuevo del abono, 990403+) se borra y las secuencias vuelven al máximo. Sin envío a Mekano en ninguna.
 */
$hoy = date('Y-m-d');
$transcurrido = (new DateTime('2026-09-01'))->diff(new DateTime($hoy));
$meses = $transcurrido->y * 12 + $transcurrido->m + ($transcurrido->d > 0 ? 1 : 0);
$sobrecosto = (string) ($meses * 100000);
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$rango = fn (string $columna) => "$columna BETWEEN 990400 AND 990499";
$limpiar = [
    'DELETE FROM dipei.compra_rel_abono WHERE '.$rango('compra_fk_origen'),
    'DELETE FROM dipei.factura_detalle WHERE '.$rango('fk_compra'),
    'UPDATE dipei.retiro SET fk_factura = NULL, fk_movimiento = NULL WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura WHERE fk_persona = 990301 AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)',
    'DELETE FROM dipei.movimiento WHERE fk_caja IN (SELECT caja_id FROM dipei.caja WHERE '.$rango('fk_compra').')',
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    // WCD-FIN-014: el descuento aprobado apunta al retiro
    "DO \$\$ BEGIN IF to_regclass('dipei.retiro_descuento') IS NOT NULL THEN DELETE FROM dipei.retiro_descuento WHERE ".$rango('fk_compra').'; END IF; END $$',
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.compra WHERE compra_id BETWEEN 990403 AND 990499',
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento))",
    "SELECT setval('dipei.compra_rel_abono_id_cra_seq', (SELECT coalesce(max(id_cra), 1) FROM dipei.compra_rel_abono))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    $reiniciarPersona,
];
// Se crean solo si no existen (fn_compra_nueva toma el id de la secuencia); después vuelven a vigentes y al sufijo 1
$contrato = fn (int $id, int $compra, int $tipo, int $valor, int $porcentaje) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$compra}, {$tipo}, '2026-09-01', 4, {$valor}, {$porcentaje}, 'PARIDAD RET', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    $contrato(990400, 181730, 1, 1000000, 10),
    $contrato(990401, 900001, 3, 2000000, 5),
    $contrato(990402, 181731, 1, 1000000, 10),
    "UPDATE dipei.compra SET fk_estado_compra = 1, sufijo = 1, compra_fechaco = '2026-09-01', fk_caja = NULL WHERE compra_id BETWEEN 990400 AND 990402",
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.compra_compra_id_seq', 990402)", // el contrato nuevo del abono es el 990403
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE compra_id BETWEEN 990400 AND 990402",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        VALUES (2, 990400, 47, 'CADENA DE PARIDAD', 2, 0, 0, true, 0)",
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, compra_compra, fk_tipo_compra, compra_fechaco, compra_fecvenci, compra_valorico, compra_valactual,
        compra_sobre, compra_obser, compra_plazo, sufijo, fk_estado_compra, fk_usuario, fk_avaluador FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(d) FROM (SELECT fk_compra, deco_conse, deco_descrip, deco_peso, deco_valor, deco_valminven FROM dipei.deco WHERE '.$rango('fk_compra').' ORDER BY fk_compra, deco_conse) d) AS articulos,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.fk_tipo_compra, r.retiro_fecha, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_tipo, r.retiro_meses_vencido,
        r.retiro_observacion, r.retiro_estado, r.retiro_retiro, f.factura_factura, f.factura_total, m.movimiento_valor, m.movimiento_descripcion
        FROM dipei.retiro r LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura LEFT JOIN dipei.movimiento m ON m.movimiento_id = r.fk_movimiento
        WHERE '.$rango('r.fk_compra').' ORDER BY r.retiro_id) r) AS retiros,
    (SELECT json_agg(c) FROM (SELECT fk_compra, caja_descripcion, caja_ingreso, caja_egreso, cod_numero, cod_compra, fk_caja_tipo, caja_fecha, caja_activa, caja_valor_banco
        FROM dipei.caja WHERE '.$rango('fk_compra').' ORDER BY caja_id) c) AS caja,
    (SELECT json_agg(a) FROM (SELECT compra_fk_origen, compra_fk_abono, total_abono, compra_fk_negocio FROM dipei.compra_rel_abono WHERE '.$rango('compra_fk_origen').') a) AS abonos,
    (SELECT count(*) FROM dipei.historico WHERE '.$rango('compra_id').') AS historico';
$retiro = ['ruta' => 'retroventa_compras', 'numeroContratos' => '1', 'fechaRetiro' => $hoy, 'numContrato_1' => '990400',
    'valorContrato_1' => '1000000', 'sobreContrato_1' => $sobrecosto, 'numMeses_1' => (string) $meses, 'descuentoContrato_1' => '0', 'medio_pago' => 'EFECTIVO'];
$vencida = ['ruta' => 'vencidos_compras', 'numeroContratos' => '1', 'fechaRetiro' => $hoy, 'numContrato_1' => '990400',
    'valorContrato_1' => '1000000', 'sobreContrato_1' => $sobrecosto, 'numMeses_1' => (string) $meses, 'descuentoContrato_1' => '0', 'medio_pago' => 'EFECTIVO'];
$escritura = fn (string $usuario, array $datos, string $ruta = 'guardar_retroventa', array $extra = []) => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos,
    'usuario' => $usuario, 'antes' => array_merge($preparar, $extra), 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
// CodeIgniter en desarrollo pinta el aviso de PHP de la consulta que deshace la transacción (producción no)
$sinAvisoPhp = ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']];

// WCD-FIN-007 y WCD-FIN-008 no existen en CodeIgniter: se apagan mientras se compara y vuelven a su valor por defecto
$sinReglasNuevas = "UPDATE dipei.configuracion SET valor = '0' WHERE clave IN ('abono_capital_mismo_contrato', 'prorroga_entre_sedes')";
$conReglasNuevas = "UPDATE dipei.configuracion SET valor = valor_defecto WHERE clave IN ('abono_capital_mismo_contrato', 'prorroga_entre_sedes')";
$comoCodeIgniter = fn (array $caso): array => ['antes' => [$sinReglasNuevas, ...($caso['antes'] ?? [])], 'despues' => [...($caso['despues'] ?? []), $conReglasNuevas]] + $caso;

return array_map($comoCodeIgniter, [
    'retroventa_compras' => ['ruta' => 'retroventa_compras'],
    'retroventa_compras_mayores' => ['ruta' => 'retroventa_compras_mayores'],
    'retroventa_compras_vehiculos' => ['ruta' => 'retroventa_compras_vehiculos'],
    'vencidos_compras' => ['ruta' => 'vencidos_compras'],
    'vencidos_compras_mayores' => ['ruta' => 'vencidos_compras_mayores'],
    'vencidos_compras_vehiculos' => ['ruta' => 'vencidos_compras_vehiculos'],
    'retroventa_despues_de_guardar' => ['ruta' => 'retroventa_compras', 'datos' => ['limpiarSessionStorage' => 'ok', 'clase' => 'comprobante', 'idTipo' => '5']],
    'vencidos_despues_de_guardar' => ['ruta' => 'vencidos_compras_mayores', 'datos' => ['limpiarSessionStorage' => 'ok']],
    'retroventa_cajero' => ['ruta' => 'retroventa_compras', 'usuario' => 'cajero_ret_p'],
    'vencidos_cajero' => ['ruta' => 'vencidos_compras', 'usuario' => 'cajero_ret_v'],
    'retroventa_jefe' => ['ruta' => 'retroventa_compras_mayores', 'usuario' => 'jefe_ret_p'],
    'retroventa_sin_sesion' => ['ruta' => 'retroventa_compras', 'usuario' => 'ninguno'],
    'retirar_desde_consulta' => ['ruta' => 'retirar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1', 'numeroCompra' => '181730']],
    'retirar_mayores_desde_consulta' => ['ruta' => 'retirar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '3', 'numeroCompra' => '900001']],
    'retirar_vehiculos_desde_consulta' => ['ruta' => 'retirar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '4', 'numeroCompra' => '7']],
    'retirar_cajero' => ['ruta' => 'retirar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1'], 'usuario' => 'cajero_ret_b'],
    'guardar_efectivo' => $escritura('ret_g1', $retiro),
    'guardar_banco' => $escritura('ret_g2', ['medio_pago' => 'banco'] + $retiro),
    'guardar_mixto' => $escritura('ret_g3', ['medio_pago' => 'MIXTO', 'valor_banco' => '$ 40.000'] + $retiro),
    'guardar_mixto_banco_mayor' => $sinAvisoPhp + $escritura('ret_g4', ['medio_pago' => 'MIXTO', 'valor_banco' => '9000000'] + $retiro),
    'guardar_medio_invalido' => $escritura('ret_g5', ['medio_pago' => 'tarjeta', 'ruta' => 'retroventa_compras_mayores'] + $retiro),
    'guardar_con_descuento' => $escritura('ret_g6', ['descuentoContrato_1' => '50000'] + $retiro),
    'guardar_dos_contratos_una_factura' => $escritura('ret_g7', ['numeroContratos' => '2', 'numContrato_2' => '990402', 'valorContrato_2' => '1000000',
        'sobreContrato_2' => $sobrecosto, 'numMeses_2' => (string) $meses, 'descuentoContrato_2' => '0'] + $retiro),
    'guardar_mayores' => $escritura('ret_g8', ['ruta' => 'retroventa_compras_mayores', 'numContrato_1' => '990401', 'valorContrato_1' => '2000000'] + $retiro),
    'guardar_fecha_fuera_de_rango' => $escritura('ret_g9', ['fechaRetiro' => '2020-01-01'] + $retiro),
    'guardar_sin_contratos' => $escritura('ret_g10', ['numeroContratos' => '0'] + $retiro),
    'guardar_ruta_externa' => $escritura('ret_g11', ['ruta' => '//otro.sitio/x', 'fechaRetiro' => '2020-01-01'] + $retiro),
    'guardar_sin_datos' => ['ruta' => 'guardar_retroventa', 'usuario' => 'ret_g12'],
    'guardar_cajero' => $escritura('cajero_ret_g', $retiro),
    'abono_capital' => $escritura('ret_a1', ['abonoCapital_1' => '400.000'] + $retiro),
    'abono_capital_igual_al_capital' => $escritura('ret_a2', ['abonoCapital_1' => '1000000'] + $retiro),
    'abono_capital_con_otro_contrato' => $escritura('ret_a3', ['abonoCapital_1' => '400000', 'numeroContratos' => '2', 'numContrato_2' => '990402',
        'valorContrato_2' => '1000000', 'sobreContrato_2' => $sobrecosto, 'numMeses_2' => (string) $meses] + $retiro),
    // Contrato que ya nació de un abono (sufijo 2) hace menos de un mes
    'abono_capital_meses_minimos' => $escritura('ret_a4', ['abonoCapital_1' => '400000'] + $retiro, 'guardar_retroventa',
        ["UPDATE dipei.compra SET sufijo = 2, compra_fechaco = '{$hoy}'::date - 5 WHERE compra_id = 990400"]),
    'vencida_manual' => $escritura('ret_v1', $vencida, 'guardar_retroventa_vencida'),
    'vencida_mixto_banco_mayor' => $sinAvisoPhp + $escritura('ret_v2', ['medio_pago' => 'MIXTO', 'valor_banco' => '9000000'] + $vencida, 'guardar_retroventa_vencida'),
    'vencida_fecha_fuera_de_rango' => $escritura('ret_v4', ['fechaRetiro' => '2020-01-01'] + $vencida, 'guardar_retroventa_vencida'),
    'vencida_sin_contratos' => $escritura('ret_v3', ['numeroContratos' => '0'] + $vencida, 'guardar_retroventa_vencida'),
    'vencida_cajero' => $escritura('cajero_ret_vg', $vencida, 'guardar_retroventa_vencida'),
    // Valores que no cuadran con la liquidación o descuento mayor que el sobrecosto: la base rechaza (DL: ...). En el
    // laboratorio CodeIgniter corre con db_debug (500); se cubren en tests/Feature/Compras/RetroventasTest.php.
]);
