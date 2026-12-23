<?php

/**
 * Ola 4 · Renovaciones (WCD-FEAT-043): pantallas (9, 10, 11), botón Renovar de Consultas (renovar_compras) y
 * guardar_renovacion (dipei.fn_prorroga_nueva, medio de pago, factura de sobrecosto). Con el administrador de
 * prueba (negocio 13). Antes de cada aplicación se crean tres contratos sintéticos con dipei.fn_compra_nueva
 * (ids 990500+, cliente PARIDAD301, desde el 2026-09-01 para que deban meses): 990500 y 990502 normales de
 * $1.000.000 al 10 % y 990501 de mayores de $2.000.000 al 5 % (los tres de $100.000 al mes). Después se borra todo
 * lo que escribió la renovación (prórrogas, factura y su detalle, caja, histórico) y las secuencias vuelven al
 * máximo, así las dos aplicaciones generan los mismos números. La factura no se envía a Mekano en ninguna de las
 * dos (INTEGRACIONES_EXTERNAS=0 en el laboratorio).
 */
$hoy = date('Y-m-d');
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$limpiar = [
    'DELETE FROM dipei.factura_detalle WHERE fk_compra >= 990500',
    'UPDATE dipei.prorroga SET fk_caja = NULL, fk_factura = NULL WHERE fk_compra >= 990500',
    "DELETE FROM dipei.factura WHERE fk_persona = 990301 AND factura_fecha = '{$hoy}' AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)",
    'DELETE FROM dipei.prorroga WHERE fk_compra >= 990500',
    'DELETE FROM dipei.historico WHERE compra_id >= 990500',
    'DELETE FROM dipei.deco WHERE fk_compra >= 990500',
    'UPDATE dipei.compra SET fk_caja = NULL WHERE compra_id >= 990500',
    'DELETE FROM dipei.caja WHERE fk_compra >= 990500',
    'DELETE FROM dipei.compra WHERE compra_id >= 990500',
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "SELECT setval('dipei.prorrogas_prorroga_id_seq', (SELECT max(prorroga_id) FROM dipei.prorroga))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    $reiniciarPersona,
];
$contrato = fn (int $compra, int $tipo, int $valor, int $porcentaje) => "SELECT dipei.fn_compra_nueva(990301, 13, 101, 990001, {$compra}, {$tipo}, '2026-09-01', 4, {$valor}, {$porcentaje}, 'PARIDAD REN', '47', 1, NULL, false, 0)";
$preparar = array_merge($limpiar, [
    "SELECT setval('dipei.compra_compra_id_seq', 990500, false)",
    $contrato(181730, 1, 1000000, 10),
    $contrato(900001, 3, 2000000, 5),
    $contrato(181731, 1, 1000000, 10),
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, 47, 'ANILLO DE PARIDAD', 3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE compra_id >= 990500",
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, compra_feculpago, compra_fecvenci, compra_ultprorroga, compra_valpro, fk_estado_compra
        FROM dipei.compra WHERE compra_id >= 990500 ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(p) FROM (SELECT p.fk_compra, p.fk_tipo_compra, p.fk_nego, p.prorroga_fecha, p.prorroga_valor, p.prorroga_meses, p.fk_usuario, p.prorroga_activa,
        p.prorroga_numero, p.prorroga_key, p.prorroga_fecha_vence, f.factura_factura, f.factura_total, f.fk_resolucion, f.fe_estado,
        c.caja_descripcion, c.caja_ingreso, c.caja_egreso, c.cod_numero, c.cod_compra, c.fk_caja_tipo, c.caja_fecha, c.caja_valor_banco
        FROM dipei.prorroga p LEFT JOIN dipei.factura f ON f.factura_id = p.fk_factura LEFT JOIN dipei.caja c ON c.caja_id = p.fk_caja
        WHERE p.fk_compra >= 990500 ORDER BY p.prorroga_id) p) AS renovaciones,
    (SELECT json_agg(d) FROM (SELECT fk_compra, detalle_factura_descripcion, detalle_factura_meses, detalle_factura_valor, cod_numero, cod_compra
        FROM dipei.factura_detalle WHERE fk_compra >= 990500 ORDER BY factura_detalle_id) d) AS detalle,
    (SELECT count(*) FROM dipei.historico WHERE compra_id >= 990500) AS historico';
$renovacion = ['ruta' => 'renovacion_compras', 'negocio_id' => '13', 'numeroContratos' => '1', 'fechaProrroga' => $hoy,
    'numContrato_1' => '990500', 'valor_1' => '100000', 'numMeses_1' => '1', 'medio_pago' => 'EFECTIVO'];
$escritura = fn (string $usuario, array $datos) => ['ruta' => 'guardar_renovacion', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => $preparar, 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];

// WCD-FIN-007 y WCD-FIN-008 no existen en CodeIgniter: se apagan mientras se compara y vuelven a su valor por defecto
$sinReglasNuevas = "UPDATE dipei.configuracion SET valor = '0' WHERE clave IN ('abono_capital_mismo_contrato', 'prorroga_entre_sedes')";
$conReglasNuevas = "UPDATE dipei.configuracion SET valor = valor_defecto WHERE clave IN ('abono_capital_mismo_contrato', 'prorroga_entre_sedes')";
$comoCodeIgniter = fn (array $caso): array => ['antes' => [$sinReglasNuevas, ...($caso['antes'] ?? [])], 'despues' => [...($caso['despues'] ?? []), $conReglasNuevas]] + $caso;

return array_map($comoCodeIgniter, [
    'renovacion_compras' => ['ruta' => 'renovacion_compras'],
    'renovacion_compras_mayores' => ['ruta' => 'renovacion_compras_mayores'],
    'renovacion_compras_vehiculos' => ['ruta' => 'renovacion_compras_vehiculos'],
    'renovacion_despues_de_guardar' => ['ruta' => 'renovacion_compras', 'datos' => ['limpiarSessionStorage' => 'ok', 'clase' => 'comprobante', 'idTipo' => '5']],
    'renovacion_cajero' => ['ruta' => 'renovacion_compras', 'usuario' => 'cajero_ren_p'],
    'renovacion_jefe' => ['ruta' => 'renovacion_compras_mayores', 'usuario' => 'jefe_ren_p'],
    'renovacion_sin_sesion' => ['ruta' => 'renovacion_compras', 'usuario' => 'ninguno'],
    'renovar_desde_consulta' => ['ruta' => 'renovar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1', 'numeroCompra' => '181730']],
    'renovar_mayores_desde_consulta' => ['ruta' => 'renovar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '3', 'numeroCompra' => '900001']],
    'renovar_vehiculos_desde_consulta' => ['ruta' => 'renovar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '4', 'numeroCompra' => '7']],
    'renovar_tipo_invalido' => ['ruta' => 'renovar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '2'], 'usuario' => 'ren_tipo'],
    'renovar_cajero' => ['ruta' => 'renovar_compras', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1'], 'usuario' => 'cajero_ren_b'],
    'guardar_un_mes_efectivo' => $escritura('ren_g1', $renovacion),
    'guardar_dos_meses_banco' => $escritura('ren_g2', ['valor_1' => '200000', 'numMeses_1' => '2', 'medio_pago' => 'banco'] + $renovacion),
    'guardar_mixto' => $escritura('ren_g3', ['medio_pago' => 'MIXTO', 'valor_banco' => '$ 40.000'] + $renovacion),
    // CodeIgniter en desarrollo pinta el aviso de PHP de la consulta que deshace la transacción (producción no)
    'guardar_mixto_banco_mayor' => ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']]
        + $escritura('ren_g4', ['medio_pago' => 'MIXTO', 'valor_banco' => '150000'] + $renovacion),
    'guardar_mixto_sin_banco' => $escritura('ren_g5', ['medio_pago' => 'MIXTO', 'valor_banco' => ''] + $renovacion),
    'guardar_medio_invalido' => $escritura('ren_g6', ['medio_pago' => 'tarjeta', 'ruta' => 'renovacion_compras_mayores'] + $renovacion),
    'guardar_dos_contratos_una_factura' => $escritura('ren_g7', ['numeroContratos' => '2', 'numContrato_2' => '990502', 'valor_2' => '300000',
        'numMeses_2' => '3'] + $renovacion),
    'guardar_mayores' => $escritura('ren_g8', ['ruta' => 'renovacion_compras_mayores', 'numContrato_1' => '990501'] + $renovacion),
    'guardar_fecha_fuera_de_rango' => $escritura('ren_g9', ['fechaProrroga' => '2020-01-01'] + $renovacion),
    'guardar_sin_contratos' => $escritura('ren_g10', ['numeroContratos' => '0'] + $renovacion),
    'guardar_negocio_no_permitido' => $escritura('ren_g11', ['negocio_id' => '99'] + $renovacion),
    'guardar_ruta_externa' => $escritura('ren_g12', ['ruta' => '//otro.sitio/x', 'fechaProrroga' => '2020-01-01'] + $renovacion),
    'guardar_sin_datos' => ['ruta' => 'guardar_renovacion', 'usuario' => 'ren_g13'],
    'guardar_cajero' => $escritura('cajero_ren_g', $renovacion),
    // Valor o meses que no cuadran con la liquidación, contrato de otro negocio: la base rechaza (DL: ...). En el
    // laboratorio CodeIgniter corre con db_debug (500); se cubren en tests/Feature/Compras/RenovacionesTest.php.
]);
