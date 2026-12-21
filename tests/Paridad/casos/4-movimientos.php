<?php

/**
 * Ola 4 · Movimientos de caja (WCD-FEAT-038): Ingresos (26), Egresos (27), Movimientos M (28), catálogos AJAX y
 * guardar_movimientos (dipei.fn_movimiento_nuevo). Los movimientos de prueba llevan la descripción "PARIDAD MOV ..."
 * y se borran después de cada aplicación con su caja; las secuencias vuelven al máximo para que las dos
 * aplicaciones reciban el mismo id (el comprobante va en la redirección). Persona sintética 990301 (PARIDAD301);
 * la persona nueva PARIDAD382 se borra al final. La fecha es la del día de trabajo de la sesión (hoy).
 */
$hoy = date('Y-m-d');
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$limpiar = [
    "WITH m AS (DELETE FROM dipei.movimiento WHERE movimiento_descripcion LIKE 'PARIDAD MOV%' RETURNING fk_caja) DELETE FROM dipei.caja WHERE caja_id IN (SELECT fk_caja FROM m)",
    "DELETE FROM dipei.persona WHERE persona_cedula = 'PARIDAD382'",
    "SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.persona_persona_id_seq', (SELECT max(persona_id) FROM dipei.persona WHERE persona_id < 990000))",
    $reiniciarPersona,
];
$efecto = "SELECT (SELECT json_agg(x) FROM (SELECT m.fk_negocio, m.fk_tipo_compra, m.fk_usuario, p.persona_cedula, m.fk_movimiento_tipo, m.movimiento_valor,
        m.movimiento_descripcion, m.movimiento_fecha, m.movimiento_activo, m.movimiento_numero, m.movimiento_tipo, m.fk_negocio_contraparte,
        m.movimiento_grupo_id IS NOT NULL AS con_grupo, c.caja_descripcion, c.caja_ingreso, c.caja_egreso, c.fk_caja_tipo, c.caja_activa, c.caja_valor_banco
        FROM dipei.movimiento m JOIN dipei.persona p ON p.persona_id = m.fk_persona LEFT JOIN dipei.caja c ON c.caja_id = m.fk_caja
        WHERE m.movimiento_descripcion LIKE 'PARIDAD MOV%' ORDER BY m.movimiento_id) x) AS movimientos,
    (SELECT json_agg(p) FROM (SELECT persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email, documento_tipo
        FROM dipei.persona WHERE persona_cedula IN ('PARIDAD301', 'PARIDAD382') ORDER BY persona_cedula) p) AS personas";
$ingreso = ['idCliente' => '990301', 'Tipo_Documento' => '1', 'Cedula_Cliente' => 'PARIDAD301', 'Telefono_Cliente' => '3015550000',
    'Nombres_Cliente' => 'cliente mov', 'Apellidos_Cliente' => 'de paridad', 'Direccion_Cliente' => 'calle 38', 'Email_Cliente' => 'mov@prueba.local',
    'Departamento_Cliente' => '66', 'Municipio_Cliente' => '66001', 'Concepto_Movimiento' => '3', 'Fecha_Movimiento' => $hoy,
    'obs' => 'paridad mov ingreso', 'Valor_Movimiento' => '125.000', 'ruta' => 'ingresos', 'numero' => '1', 'Tipo_Movimiento' => '1', 'Tipo_Compra' => '1'];
$escritura = fn (string $usuario, array $datos) => ['ruta' => 'guardar_movimientos', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => $limpiar, 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
$ajax = ['ajax' => true, 'metodo' => 'POST'];

return [
    'ingresos' => ['ruta' => 'ingresos'],
    'egresos' => ['ruta' => 'egresos'],
    'movimientos_m' => ['ruta' => 'movimientos_m'],
    'ingresos_cajero' => ['ruta' => 'ingresos', 'usuario' => 'cajero_mov_i'],
    'egresos_cajero' => ['ruta' => 'egresos', 'usuario' => 'cajero_mov_e'],
    'movimientos_m_cajero' => ['ruta' => 'movimientos_m', 'usuario' => 'cajero_mov_m'],
    'ingresos_sin_sesion' => ['ruta' => 'ingresos', 'usuario' => 'ninguno'],
    'conceptos_ingreso' => ['ruta' => 'obtener_movimientos', 'datos' => ['movimiento_id' => '1']] + $ajax,
    'conceptos_egreso' => ['ruta' => 'obtener_movimientos', 'datos' => ['movimiento_id' => '-1']] + $ajax,
    'conceptos_sin_signo' => ['ruta' => 'obtener_movimientos', 'datos' => ['movimiento_id' => 'x'],
        'normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']] + $ajax,
    'conceptos_sin_ajax' => ['ruta' => 'obtener_movimientos', 'metodo' => 'POST', 'datos' => ['movimiento_id' => '1']],
    'negocios_ingreso' => ['ruta' => 'obtener_negocios_ingreso'] + $ajax,
    'negocios_egreso' => ['ruta' => 'obtener_negocios_egreso'] + $ajax,
    'mi_negocio_ingreso' => ['ruta' => 'obtener_ingreso_mi_negocio', 'ajax' => true],
    'mi_negocio_egreso' => ['ruta' => 'obtener_egreso_mi_negocio'] + $ajax,
    'negocios_sin_sesion' => ['ruta' => 'obtener_negocios_egreso', 'usuario' => 'ninguno'] + $ajax,
    'guardar_ingreso_cliente_existente' => $escritura('mov_g1', $ingreso),
    'guardar_egreso_por_documento' => $escritura('mov_g2', ['idCliente' => '', 'Concepto_Movimiento' => '4', 'Tipo_Movimiento' => '-1',
        'obs' => 'Paridad mov egreso ñandú', 'Valor_Movimiento' => '40,500', 'ruta' => 'egresos'] + $ingreso),
    'guardar_cliente_nuevo' => $escritura('mov_g3', ['idCliente' => '', 'Cedula_Cliente' => 'PARIDAD382', 'Nombres_Cliente' => 'nuevo',
        'Apellidos_Cliente' => 'tercero', 'Direccion_Cliente' => '', 'Telefono_Cliente' => '', 'Email_Cliente' => '', 'obs' => 'paridad mov nuevo'] + $ingreso),
    'guardar_mayores_entre_negocios' => $escritura('mov_g4', ['Tipo_Compra' => '3', 'Concepto_Movimiento' => '128', 'conceptoNegocios' => '14',
        'obs' => 'paridad mov entre negocios', 'ruta' => 'movimientos_m'] + $ingreso),
    'guardar_valor_invalido' => $escritura('mov_g5', ['Valor_Movimiento' => '12a'] + $ingreso),
    'guardar_valor_cero' => $escritura('mov_g6', ['Valor_Movimiento' => '0'] + $ingreso),
    'guardar_fecha_fuera_de_rango' => $escritura('mov_g7', ['Fecha_Movimiento' => '2020-01-01'] + $ingreso),
    'guardar_fecha_invalida_ajax' => ['ajax' => true] + $escritura('mov_g8', ['Fecha_Movimiento' => '21/12/2026'] + $ingreso),
    // Concepto vacío o idCliente no numérico: la base rechaza la operación. El laboratorio corre CodeIgniter en
    // desarrollo (db_debug activo: página de error 500); en producción db_debug está apagado y vuelve con el aviso,
    // que es lo que hace Laravel. Se cubren en tests/Feature/Movimientos/MovimientosTest.php.
    'guardar_ruta_externa' => $escritura('mov_g11', ['Valor_Movimiento' => '', 'ruta' => 'http://otro.sitio/x'] + $ingreso),
    'guardar_cajero' => $escritura('cajero_mov_g', $ingreso),
];
