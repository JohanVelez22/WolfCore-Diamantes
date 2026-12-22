<?php

/**
 * Ola 4 · Vencidos › botones de Proceso de remate (WCD-FEAT-050): listar_vencidas (PDF), rematar, retirar_vencidas y
 * cancelar_remate. Rematar y cancelar tocan TODOS los contratos del negocio: por eso corren en el negocio 24 de la copia
 * (sin contratos vigentes), con una sesión del administrador que cambia de punto con cambiar_negocio de CodeIgniter.
 * Contratos sintéticos fijos 990100–990103 (cliente PARIDAD301, negocio 24): 990100 oro y 990101 electro normales desde
 * 2025-09-01 (vencidos), 990102 normal de hoy (no vencido) y 990103 de mayores desde 2025-09-01. Se crean la primera vez
 * y no se borran (cambiar su estado deja filas en dipei.historial_estado_compra); antes de cada aplicación vuelven a
 * vigentes. Lo que escriben las operaciones (fecha de retiro, lotes, retiros y su caja) se borra y las secuencias vuelven
 * al máximo. Los eventos de auditoría de los lotes no se pueden borrar y no se comparan.
 */
$sesiones['remate'] = ingresar($urlCi, $usuarioInforme, $clave)[0];
pedir('POST', $urlCi.'cambiar_negocio', $sesiones['remate'], ['negocio' => '24', $cookieCsrf => $sesiones['remate'][$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);
// Retiros por remate ya hechos (solo lectura): el negocio 16 de la copia tiene 15 del 2026-12-11.
$sesiones['retiros16'] = ingresar($urlCi, $usuarioInforme, $clave)[0];
pedir('POST', $urlCi.'cambiar_negocio', $sesiones['retiros16'], ['negocio' => '16', $cookieCsrf => $sesiones['retiros16'][$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);
$retiros = fn (array $datos, bool $ajax = true, string $usuario = 'retiros16') => ['ruta' => 'compras/C_ComprasVencidas/consultarRetirosVencidos', 'metodo' => 'POST',
    'ajax' => $ajax, 'datos' => $datos, 'usuario' => $usuario];
$hoy = date('Y-m-d');
$rango = fn (string $columna) => "$columna BETWEEN 990100 AND 990149";
$limpiar = [
    'DELETE FROM dipei.retiro_detalle WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.retiro WHERE '.$rango('fk_compra'),
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    'DELETE FROM dipei.remate_decision WHERE fk_lote IN (SELECT lote_id FROM dipei.remate_lote WHERE fk_negocio = 24)',
    'DELETE FROM dipei.remate_lote WHERE fk_negocio = 24',
    'DELETE FROM dipei.fecha_retiro WHERE fk_negocio = 24',
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.retiros_retiro_id_seq', (SELECT max(retiro_id) FROM dipei.retiro))",
    "SELECT setval('dipei.retiro_detalle_id_retiro_detalle_seq', (SELECT max(retiro_detalle_id) FROM dipei.retiro_detalle))",
    "SELECT setval('dipei.remate_lote_lote_id_seq', (SELECT coalesce(max(lote_id), 1) FROM dipei.remate_lote))",
];
$contrato = fn (int $id, int $compra, int $tipo, string $fecha, int $valor, int $porcentaje) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva(990301, 24, 101, 990001, {$compra}, {$tipo}, '{$fecha}', 4, {$valor}, {$porcentaje}, 'PARIDAD VENCIDOS', '47', 1, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = array_merge($limpiar, [
    "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING",
    $contrato(990100, 99010001, 1, '2025-09-01', 1000000, 10),
    $contrato(990101, 99010002, 1, '2025-09-01', 800000, 10),
    $contrato(990102, 99010003, 1, $hoy, 900000, 10),
    $contrato(990103, 99010004, 3, '2025-09-01', 2000000, 5),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "UPDATE dipei.compra SET fk_estado_compra = 1, compra_estado = true WHERE {$rango('compra_id')} AND fk_estado_compra <> 1",
    'UPDATE dipei.compra SET fk_caja = NULL WHERE '.$rango('compra_id'),
    'DELETE FROM dipei.caja WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        SELECT 1, compra_id, CASE WHEN compra_id = 990101 THEN 10 ELSE 47 END, CASE WHEN compra_id = 990101 THEN 'EQUIPO DE SONIDO DE PARIDAD' ELSE 'ANILLO DE PARIDAD' END,
            3, compra_valorico, compra_valorico, true, compra_valorico FROM dipei.compra WHERE ".$rango('compra_id'),
]);
$enRemate = array_merge($preparar, [
    'UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id IN (990100, 990101, 990103)',
    "INSERT INTO dipei.fecha_retiro (fk_negocio, fk_tipo_compra, fecha_retiro) VALUES (24, 1, '2026-12-01')",
    "INSERT INTO dipei.remate_lote (fk_negocio, fk_tipo_compra, lote_fecha_vencidos, lote_contratos, fk_usuario) VALUES (24, 1, '2026-12-01', 2, 101)",
]);
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, fk_estado_compra FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(f) FROM (SELECT fk_tipo_compra, fecha_retiro FROM dipei.fecha_retiro WHERE fk_negocio = 24) f) AS fecha_retiro,
    (SELECT json_agg(l) FROM (SELECT fk_tipo_compra, lote_fecha_vencidos, lote_estado, lote_contratos, fk_usuario, fk_usuario_cierre, lote_cerrado IS NOT NULL AS cerrado
        FROM dipei.remate_lote WHERE fk_negocio = 24 ORDER BY lote_id) l) AS lotes,
    (SELECT json_agg(r) FROM (SELECT r.fk_compra, r.fk_tipo_compra, r.fk_usuario, r.retiro_fecha, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_tipo, r.retiro_observacion,
        r.retiro_retiro, r.retiro_meses_vencido, r.fk_persona, d.retiro_detalle_valor, c.caja_ingreso, c.fk_caja_tipo, c.caja_fecha, c.cod_numero
        FROM dipei.retiro r JOIN dipei.retiro_detalle d ON d.fk_retiro = r.retiro_id LEFT JOIN dipei.caja c ON c.caja_id = d.fk_caja
        WHERE '.$rango('r.fk_compra').' ORDER BY r.fk_compra) r) AS retiros';
$pdf = ['#/CreationDate \\(D:[0-9]+\\)#' => '/CreationDate (D:FECHA)'];
$listar = fn (array $datos) => ['ruta' => 'listar_vencidas', 'metodo' => 'POST', 'usuario' => 'remate', 'datos' => $datos, 'antes' => $preparar,
    'despues' => $limpiar, 'normalizar' => $pdf, 'normalizar_cabeceras' => ['#ListarVencidos_24-[0-9]{12}\\.pdf#' => 'ListarVencidos_24-HORA.pdf']];
$boton = fn (string $ruta, array $datos, array $antes, string $usuario = 'remate') => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'usuario' => $usuario,
    'datos' => $datos, 'antes' => $antes, 'efecto' => $efecto, 'despues' => $limpiar];

return [
    'listar_oro' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '1', 'gruposVencidos' => 'oro', 'descripcionVencidos' => '']),
    'listar_electro' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '1', 'gruposVencidos' => 'electro', 'descripcionVencidos' => '']),
    'listar_todos' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '1', 'gruposVencidos' => 'todos', 'descripcionVencidos' => '']),
    'listar_grupo_desconocido' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '1', 'gruposVencidos' => 'x']),
    'listar_mayores' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '3', 'gruposVencidos' => 'todos']),
    'listar_sin_contratos' => $listar(['fechaVencidos' => '2025-10-01', 'tiposVencidos' => '1', 'gruposVencidos' => 'todos']),
    'listar_vehiculos_sin_contratos' => $listar(['fechaVencidos' => $hoy, 'tiposVencidos' => '4', 'gruposVencidos' => 'vehiculos']),
    'listar_sin_permiso' => ['ruta' => 'listar_vencidas', 'metodo' => 'POST', 'usuario' => 'cajero_vencidos', 'datos' => ['fechaVencidos' => $hoy, 'tiposVencidos' => '1']],
    'rematar' => $boton('rematar', ['fechaVencidos' => $hoy, 'tiposVencidos' => '1'], $preparar),
    'rematar_mayores' => $boton('rematar', ['fechaVencidos' => $hoy, 'tiposVencidos' => '3'], $preparar),
    'rematar_otra_vez_deshace_el_anterior' => $boton('rematar', ['fechaVencidos' => $hoy, 'tiposVencidos' => '3'], $enRemate),
    'rematar_sin_vencidos' => $boton('rematar', ['fechaVencidos' => '2025-10-01', 'tiposVencidos' => '1'], $preparar),
    'rematar_sin_permiso' => $boton('rematar', ['fechaVencidos' => $hoy, 'tiposVencidos' => '1'], $preparar, 'cajero_vencidos'),
    'retirar' => $boton('retirar_vencidas', ['tiposRetiros' => '1'], $enRemate),
    'retirar_mayores_no_habilitado' => $boton('retirar_vencidas', ['tiposRetiros' => '3'], $enRemate),
    'retirar_sin_contratos' => $boton('retirar_vencidas', ['tiposRetiros' => '1'], $preparar),
    'cancelar_remate' => $boton('cancelar_remate', [], $enRemate),
    'cancelar_sin_remate' => $boton('cancelar_remate', [], $preparar),
    'cancelar_por_get' => ['ruta' => 'cancelar_remate', 'ajax' => true, 'usuario' => 'remate', 'antes' => $enRemate, 'efecto' => $efecto, 'despues' => $limpiar],
    'cancelar_sin_permiso' => $boton('cancelar_remate', [], $enRemate, 'cajero_vencidos'),
    'retiros_remate' => $retiros(['fechaVencidos' => '2026-12-11', 'tipoVencidos' => '1']),
    'retiros_remate_mayores' => $retiros(['fechaVencidos' => '2026-12-11', 'tipoVencidos' => '3']),
    'retiros_remate_sin_retiros' => $retiros(['fechaVencidos' => '2026-12-12', 'tipoVencidos' => '1']),
    'retiros_remate_sin_tipo' => $retiros(['fechaVencidos' => '2026-12-11']),
    'retiros_remate_sin_ajax' => $retiros(['fechaVencidos' => '2026-12-11', 'tipoVencidos' => '1'], false),
    'retiros_remate_sin_permiso' => $retiros(['fechaVencidos' => '2026-12-11', 'tipoVencidos' => '1'], true, 'cajero_retiros_remate'),
];
