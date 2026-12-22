<?php

/**
 * Ola 4 · Modificar > Movimientos (WCD-FEAT-039): pantalla, búsqueda, detalle, tercero y guardar
 * (dipei.fn_movimiento_modificar). Antes de cada aplicación se crea con fn_movimiento_nuevo un ingreso de prueba
 * de hoy ("PARIDAD MOV EDITAR", tercero sintético 990301) y se le fija el id 990380; después se borra con su caja.
 * Los eventos de auditoría no se pueden borrar: el efecto compara el último 'MODIFICA MOVIMIENTO' de ese id.
 */
$hoy = date('Y-m-d');
$limpiar = [
    "WITH m AS (DELETE FROM dipei.movimiento WHERE movimiento_descripcion LIKE 'PARIDAD MOV%' OR movimiento_id = 990380 RETURNING fk_caja) DELETE FROM dipei.caja WHERE caja_id IN (SELECT fk_caja FROM m)",
    "SELECT setval('dipei.movimiento_movimiento_id_seq', (SELECT max(movimiento_id) FROM dipei.movimiento WHERE movimiento_id < 990000))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
];
$crear = array_merge($limpiar, [
    "SELECT dipei.fn_movimiento_nuevo(13, 1, 101, 990301, 3, 50000, 'PARIDAD MOV EDITAR', '$hoy'::date, 1, NULL, NULL, NULL, NULL)",
    "UPDATE dipei.movimiento SET movimiento_id = 990380 WHERE movimiento_descripcion = 'PARIDAD MOV EDITAR'",
]);
$efecto = "SELECT m.fk_persona, m.fk_movimiento_tipo, m.movimiento_valor, m.movimiento_descripcion, m.movimiento_fecha, m.movimiento_activo,
        c.caja_ingreso, c.caja_egreso, c.caja_fecha, c.caja_descripcion, c.caja_activa, c.fk_persona AS caja_persona,
        (SELECT json_build_object('obs', e.evento_observacion, 'cambios', e.evento_cambios, 'usuario', e.fk_usuario) FROM dipei.evento e
            WHERE e.evento_tabla = 'movimiento' AND e.evento_key = 990380 AND e.evento_descripcion = 'MODIFICA MOVIMIENTO' ORDER BY e.evento_id DESC LIMIT 1) AS evento
    FROM dipei.movimiento m LEFT JOIN dipei.caja c ON c.caja_id = m.fk_caja WHERE m.movimiento_id = 990380";
$ajax = ['ajax' => true, 'metodo' => 'POST'];
$cambio = ['id' => '990380', 'concepto' => '2', 'personaId' => '990301', 'valor' => '$ 65.000', 'fecha' => $hoy,
    'obs' => 'paridad mov editar ñandú', 'motivo' => '  corrección   de prueba de paridad  '];
$guardar = fn (string $usuario, array $datos) => ['ruta' => 'modificar_movimientos_guardar', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => $crear, 'efecto' => $efecto, 'despues' => $limpiar] + $ajax;

return [
    'pantalla' => ['ruta' => 'modificar_movimientos'],
    'pantalla_cajero' => ['ruta' => 'modificar_movimientos', 'usuario' => 'cajero_modmov'],
    'pantalla_sin_sesion' => ['ruta' => 'modificar_movimientos', 'usuario' => 'ninguno'],
    'buscar_sin_ajax' => ['ruta' => 'modificar_movimientos_buscar', 'metodo' => 'POST'],
    'buscar_ultima_semana' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['desde' => date('Y-m-d', strtotime('-7 day')), 'hasta' => $hoy]] + $ajax,
    'buscar_filtros' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['clase' => 'E', 'tipoCompra' => '1', 'estado' => 'activos', 'desde' => '2026-11-01', 'hasta' => '2026-11-30']] + $ajax,
    'buscar_anulados' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['estado' => 'anulados', 'desde' => '2026-01-01']] + $ajax,
    'buscar_numero_concepto' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['numero' => '10', 'concepto' => '3']] + $ajax,
    'buscar_tercero_cedula' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['tercero' => '10']] + $ajax,
    'buscar_tercero_nombre' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['tercero' => 'maria  gomez', 'texto' => 'a']] + $ajax,
    'buscar_comodines' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['tercero' => "o'_%", 'texto' => '100%']] + $ajax,
    'buscar_mayores' => ['ruta' => 'modificar_movimientos_buscar', 'datos' => ['tipoCompra' => '3', 'clase' => 'I']] + $ajax,
    'detalle' => ['ruta' => 'modificar_movimientos_detalle', 'datos' => ['id' => '990380'], 'antes' => $crear, 'despues' => $limpiar] + $ajax,
    'detalle_automatico' => ['ruta' => 'modificar_movimientos_detalle', 'datos' => ['id' => '271300']] + $ajax,
    'detalle_inexistente' => ['ruta' => 'modificar_movimientos_detalle', 'datos' => ['id' => 'x']] + $ajax,
    'tercero' => ['ruta' => 'modificar_movimientos_tercero', 'datos' => ['cedula' => 'PARIDAD301']] + $ajax,
    'tercero_invalido' => ['ruta' => 'modificar_movimientos_tercero', 'datos' => ['cedula' => '<1>']] + $ajax,
    'tercero_inexistente' => ['ruta' => 'modificar_movimientos_tercero', 'datos' => ['cedula' => 'NOEXISTE999']] + $ajax,
    'guardar' => $guardar('modmov_g1', $cambio),
    'guardar_valor_invalido' => $guardar('modmov_g2', ['valor' => '0'] + $cambio),
    'guardar_fecha_invalida' => $guardar('modmov_g3', ['fecha' => '2026-02-30x'] + $cambio),
    'guardar_motivo_corto' => $guardar('modmov_g4', ['motivo' => ' corto  '] + $cambio),
    'guardar_fuera_de_rango' => $guardar('modmov_g5', ['fecha' => '2020-01-01'] + $cambio),
    'guardar_concepto_de_otro_signo' => $guardar('modmov_g6', ['concepto' => '1'] + $cambio),
    'guardar_tercero_inexistente' => $guardar('modmov_g7', ['personaId' => '0'] + $cambio),
    'guardar_inexistente' => $guardar('modmov_g8', ['id' => '1'] + $cambio),
    'guardar_cajero' => $guardar('cajero_modmov_g', $cambio),
];
