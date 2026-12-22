<?php

/**
 * Ola 4 · Retiro automático de vencidos (WCD-FEAT-055, guardar_retroventa_vencida_auto, permiso 37): los retiros por
 * remate (tipo R) marcados en Imprimir vencidos pasan a retroventa (D) con dipei.fn_retiro_vencidos_tico1, que factura
 * los contratos (tipo 1) y cambia su caja de "por cobrar" (22) a retroventa (19); se muestran las facturas.
 * Con el administrador de prueba (negocio 13). Tres contratos sintéticos fijos (cliente PARIDAD301): 990010 y 990011
 * normales y 990012 de mayores (sin factura), cada uno con un retiro R fijo del mismo id y su caja 22 de hoy. Se crean la
 * primera vez y antes de cada aplicación vuelven a su estado; facturas, detalles y cajas se borran y las secuencias
 * vuelven al máximo. Retirar por remate no cambia el estado de la compra (no deja histórico de estados).
 */
$hoy = date('Y-m-d');
$rango = fn (string $columna) => "$columna BETWEEN 990010 AND 990019";
$contrato = fn (int $id, int $numero, int $tipo, int $valor, int $porcentaje) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 13, 101, 990001, {$numero}, {$tipo}, '2026-09-01', 4, {$valor}, {$porcentaje}, 'PARIDAD AUTO', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$limpiar = [
    'DELETE FROM dipei.factura_detalle WHERE '.$rango('fk_compra'),
    'UPDATE dipei.retiro SET fk_factura = NULL WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.factura WHERE fk_persona = 990301 AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)',
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro WHERE retiro_id < 990000))",
    "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
    "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
];
$preparar = array_merge($limpiar, [
    "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING",
    $contrato(990010, 99001001, 1, 1000000, 10),
    $contrato(990011, 99001002, 1, 500000, 10),
    $contrato(990012, 99001003, 3, 2000000, 5),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "INSERT INTO dipei.retiro (retiro_id, fk_compra, fk_negocio, fk_tipo_compra, fk_usuario, retiro_fecha, retiro_valor_sobre, retiro_valor_total, retiro_tipo,
        retiro_meses_vencido, retiro_observacion, retiro_estado, retiro_remate, retiro_retiro, retiro_compra, fk_persona)
        SELECT compra_id, compra_id, 13, fk_tipo_compra, 101, '{$hoy}', compra_valactual * compra_sobre * 3, compra_valactual * (1 + compra_sobre * 3), 'R',
            3, 'PARIDAD AUTO', true, true, compra_id - 989000, compra_compra, 990301 FROM dipei.compra WHERE ".$rango('compra_id'),
    "INSERT INTO dipei.caja (fk_negocio, fk_tipo_compra, caja_descripcion, caja_ingreso, caja_egreso, caja_fecha, caja_activa, cod_compra, cod_numero, fk_caja_tipo, fk_compra, fk_usuario)
        SELECT 13, fk_tipo_compra, 'RETIRO REMATE', retiro_valor_total, 0, '{$hoy}', true, retiro_compra, retiro_retiro, 22, fk_compra, 101 FROM dipei.retiro WHERE ".$rango('fk_compra'),
]);
$efecto = 'SELECT (SELECT json_agg(r) FROM (SELECT r.retiro_id, r.retiro_tipo, r.retiro_valor_sobre, r.retiro_valor_total, f.factura_factura, f.fk_resolucion, f.factura_fecha,
        f.factura_total, f.factura_subtotal, f.factura_iva, f.fk_tipo_pago, f.fk_usuario, f.factura_estado
        FROM dipei.retiro r LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE '.$rango('r.fk_compra').' ORDER BY r.retiro_id) r) AS retiros,
    (SELECT json_agg(d) FROM (SELECT fk_compra, detalle_factura_descripcion, detalle_factura_meses, detalle_factura_valor, detalle_factura_iva, cod_numero, cod_compra, fk_numero
        FROM dipei.factura_detalle WHERE '.$rango('fk_compra').' ORDER BY fk_compra) d) AS detalles,
    (SELECT json_agg(c) FROM (SELECT fk_compra, caja_descripcion, caja_ingreso, cod_numero, fk_caja_tipo, caja_activa, fk_numero IS NOT NULL AS con_factura
        FROM dipei.caja WHERE '.$rango('fk_compra').' ORDER BY caja_id) c) AS caja,
    (SELECT json_agg(e) FROM (SELECT compra_id, fk_estado_compra FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) e) AS compras';
$sinAvisoPhp = ['#<div style="border:1px solid \#990000;.*?</div>#s' => ''];
$auto = fn (string $usuario, array $retiros) => ['ruta' => 'guardar_retroventa_vencida_auto', 'metodo' => 'POST', 'usuario' => $usuario,
    'datos' => $retiros + ['fechaVencidos' => $hoy, 'tiposVencidos' => '1', 'ruta' => 'imprimir_vencidos'],
    'antes' => $preparar, 'efecto' => $efecto, 'despues' => $limpiar, 'normalizar' => $sinAvisoPhp];

return [
    'retira_dos_contratos_y_un_mayor' => $auto('auto_1', ['idRetiro1' => '990010', 'idRetiro2' => '990011', 'idRetiro3' => '990012']),
    'retira_un_contrato' => $auto('auto_2', ['idRetiro1' => '990011']),
    // Sin factura CI pinta el tiquete en blanco; en desarrollo, con avisos de PHP y sus saltos de línea (producción no):
    // se quitan los avisos y se compara sin espacios
    'retira_solo_mayores_sin_factura' => ['normalizar' => $sinAvisoPhp + ['#\s+#' => '']] + $auto('auto_3', ['idRetiro1' => '990012']),
    'sin_retiros_marcados' => $auto('auto_4', []),
    'cajero_con_permiso_37' => $auto('cajero_auto', ['idRetiro1' => '990010']),
    'jefe' => $auto('jefe_auto', ['idRetiro1' => '990010']),
    'por_get' => ['ruta' => 'guardar_retroventa_vencida_auto', 'usuario' => 'auto_5'],
];
