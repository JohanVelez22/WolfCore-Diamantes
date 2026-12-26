<?php

/**
 * Ola 4 · Cierre de Caja (WCD-FEAT-040): pantalla, guardar el arqueo (validaciones, compras sin fotos, autorización),
 * reabrir y comprobante PDF. La copia no tiene cierres: los de prueba se crean con id 990400+ (usuario 101) y se
 * borran después con los que escriba la aplicación; la secuencia vuelve a su valor para que las dos den el mismo id.
 * En el laboratorio fotos_minimas = 1 y las compras del 18 y 19 de diciembre no tienen fotos: esos días piden
 * autorización. El 20 no tiene caja ni compras. Rango de fechas: administrador 3 días, jefe 30.
 * Lo que se guarda usa anteayer (WCD-QA-004; ayer lo ocupan los contratos sintéticos de Anular): con el 19 y el 20 fijos, el caso dejaba de probar el guardado a los 3 días.
 * El día sin fotos se arma con un contrato sintético (990410) que se borra al terminar.
 */
$diaCierre = date('Y-m-d', strtotime('-2 days'));
$quitarContrato = [
    'DELETE FROM dipei.deco WHERE fk_compra = 990410', 'UPDATE dipei.compra SET fk_caja = NULL WHERE compra_id = 990410',
    'DELETE FROM dipei.caja WHERE fk_compra = 990410', 'DELETE FROM dipei.historico WHERE compra_id = 990410', 'DELETE FROM dipei.compra WHERE compra_id = 990410',
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))", "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
];
$contratoSinFotos = array_merge($quitarContrato, ["SELECT setval('dipei.compra_compra_id_seq', 990410, false),
    dipei.fn_compra_nueva((SELECT min(persona_id) FROM dipei.persona), 13, 101, (SELECT min(avaluador_id) FROM dipei.avaluador), 99041001, 1, '$diaCierre', 4, 100000, 10, 'PARIDAD CIERRE', '47', 1, NULL, false, 0)"]);
$limpiar = [
    'DELETE FROM dipei.caja_cierre',
    "SELECT setval('dipei.caja_cierre_cierre_id_seq', 1, false)",
];
// Regla del dueño R-006: los casos de siempre corren con la regla apagada y los «_por_aprobar» con ella prendida.
// La petición que nace se borra y su número vuelve atrás, para que las dos aplicaciones den el mismo.
$regla = fn (string $valor) => "UPDATE dipei.configuracion SET valor = '$valor' WHERE clave = 'cierre_diferencia_aprueba'";
$borrarPeticiones = ["DELETE FROM dipei.peticion WHERE peticion_tipo = 'diferencia_caja'",
    "SELECT setval('dipei.peticion_peticion_id_seq', (SELECT COALESCE(max(peticion_id), 1) FROM dipei.peticion))"];
$conRegla = array_merge($limpiar, $borrarPeticiones, [$regla('1')]);
$limpiar = array_merge($limpiar, $borrarPeticiones, [$regla('0')]);
$cierre = fn (int $id, string $fecha, bool $activo = true, string $saldo = '1000000') => "INSERT INTO dipei.caja_cierre (cierre_id, fk_negocio, cierre_fecha,
        fk_usuario, cierre_creado, cierre_saldo_inicial, cierre_ingresos, cierre_egresos, cierre_saldo_sistema, cierre_no_efectivo,
        cierre_efectivo_esperado, cierre_efectivo_contado, cierre_diferencia, cierre_denominaciones, cierre_operaciones, cierre_observacion,
        cierre_activo, fk_usuario_reabre, cierre_reabierto, cierre_motivo_reabre)
    VALUES ($id, 13, '$fecha', 101, '2026-12-19 18:05:00-05', 900000, 300000, 200000, $saldo, 50000, 950000, 940000, -10000,
        '{\"b50000\": 10, \"b20000\": 15, \"m500\": 20, \"otros\": 130000}', 12, 'FALTANTE DE PRUEBA PARIDAD ÑANDÚ', ".($activo ? 'true, NULL, NULL, NULL' : "false, 101, '2026-12-19 19:00:00-05', 'REABIERTO PARA PRUEBA DE PARIDAD'").')';
$efecto = "SELECT k.fk_negocio, k.cierre_fecha, k.fk_usuario, k.cierre_saldo_inicial, k.cierre_ingresos, k.cierre_egresos, k.cierre_saldo_sistema,
        k.cierre_no_efectivo, k.cierre_efectivo_esperado, k.cierre_efectivo_contado, k.cierre_diferencia, k.cierre_denominaciones,
        k.cierre_operaciones, k.cierre_observacion, k.cierre_activo, k.fk_usuario_reabre, k.cierre_reabierto IS NOT NULL AS reabierto,
        k.cierre_motivo_reabre, k.fk_usuario_autoriza_fotos, k.cierre_fotos_pendientes,
        (SELECT json_build_object('d', e.evento_descripcion, 'u', e.fk_usuario) FROM dipei.evento e
            WHERE e.evento_tabla LIKE '%caja_cierre' AND e.evento_key = k.cierre_id ORDER BY e.evento_id DESC LIMIT 1) AS evento
    FROM dipei.caja_cierre k ORDER BY k.cierre_id";
$ajax = ['ajax' => true, 'metodo' => 'POST'];
$pdf = ['#/CreationDate \\(D:[0-9]+\\)#' => '/CreationDate (D:FECHA)'];
$arqueo = ['b50000' => '10', 'b20000' => '3', 'm500' => '4', 'otros' => '$ 12.500', 'observacion' => '  diferencia   de prueba paridad ñandú '];
$guardar = fn (string $usuario, array $datos, array $antes = []) => ['ruta' => 'cierre_caja_guardar', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => array_merge($limpiar, $antes), 'efecto' => $efecto, 'despues' => $limpiar] + $ajax;
$reabrir = fn (string $usuario, array $datos) => ['ruta' => 'cierre_caja_reabrir', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => array_merge($limpiar, [$cierre(990401, '2026-12-19')]), 'efecto' => $efecto, 'despues' => $limpiar] + $ajax;
$conCierres = array_merge($limpiar, [$cierre(990401, '2026-12-18', true, '123456'), $cierre(990402, '2026-12-19', false), $cierre(990403, '2026-12-19')]);

// WCD-UX-001 (diferencia aprobada, pedida por el dueño el 2026-12-22): Laravel avisa en vivo que la observación
// pide mínimo 10 caracteres cuando hay diferencia. Se quita aquí para comparar el resto de la pantalla.
$ux001 = [
    '#: mínimo 10 caracteres\)</small>#u' => ')</small>',
    '# aria-describedby="ccObsAyuda ccObsEstado"#' => '',
    '#<small class="form-text d-none" id="ccObsEstado" aria-live="polite"></small>#' => '',
    '#avisoObservacion\(dif\);#' => '',
    '#/\* WCD-UX-001:.*?\$\(\'\#formArqueo\'\)\.on\(\'input\', \'\#ccObservacion\', function\(\)\{ recalcular\(\); \}\);#s' => '',
    // WCD-UX-003/004 (D-07, Codex): al confirmar, Laravel cuenta el texto útil como el controlador (espacios seguidos = uno,
    // un carácter Unicode = uno); CodeIgniter cuenta con $.trim(...).length. Solo esas dos comparaciones.
    "#longitudMotivo\\((\\$\\('\\#ccObservacion'\\)\\.val\\(\\))\\) < 10#" => '$.trim($1).length < 10',
    '#longitudMotivo\\(motivo\\) < 10#' => '$.trim(motivo).length < 10',
];

return [
    'pantalla' => ['ruta' => 'cierre_caja', 'antes' => $limpiar, 'normalizar' => $ux001],
    'pantalla_dia_sin_fotos' => ['ruta' => 'cierre_caja?fecha=2026-12-18', 'normalizar' => $ux001],
    'pantalla_fecha_fuera_de_rango' => ['ruta' => 'cierre_caja?fecha=2026-11-01', 'normalizar' => $ux001],
    // CodeIgniter en desarrollo pinta el aviso "Array to string conversion"; en producción no se ve
    'pantalla_fecha_rara' => ['ruta' => 'cierre_caja?fecha[]=2026-12-19', 'normalizar' => ['#<div style="border:1px solid \\#990000;.*?</div>#s' => ''] + $ux001],
    'pantalla_jefe_mes' => ['ruta' => 'cierre_caja?fecha=2026-12-01', 'usuario' => 'jefe_cierre', 'normalizar' => $ux001],
    'pantalla_cajero' => ['ruta' => 'cierre_caja?fecha=2026-12-19', 'usuario' => 'cajero_cierre', 'normalizar' => $ux001],
    'pantalla_sin_sesion' => ['ruta' => 'cierre_caja', 'usuario' => 'ninguno'],
    'pantalla_con_cierres' => ['ruta' => 'cierre_caja?fecha=2026-12-18', 'antes' => $conCierres, 'despues' => $limpiar, 'normalizar' => $ux001],
    'pantalla_cerrado_y_reabierto' => ['ruta' => 'cierre_caja?fecha=2026-12-19', 'antes' => $conCierres, 'despues' => $limpiar, 'normalizar' => $ux001],
    'pantalla_cajero_cerrado' => ['ruta' => 'cierre_caja?fecha=2026-12-19', 'usuario' => 'cajero_cierre2', 'antes' => $conCierres, 'despues' => $limpiar, 'normalizar' => $ux001],
    'guardar_sin_ajax' => ['ruta' => 'cierre_caja_guardar', 'metodo' => 'POST', 'datos' => ['fecha' => $diaCierre]],
    'guardar_fecha_fuera' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => '2026-11-01'] + $arqueo] + $ajax,
    'guardar_fecha_futura' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => date('Y-m-d', strtotime('+1 day'))] + $arqueo] + $ajax,
    'guardar_cantidad_mala' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'b20000' => '2.5'] + $arqueo] + $ajax,
    'guardar_cantidad_grande' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'm50' => '100001'] + $arqueo] + $ajax,
    'guardar_otros_malo' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'otros' => '12,5x'] + $arqueo] + $ajax,
    'guardar_diferencia_sin_observacion' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'observacion' => ' corta '] + $arqueo] + $ajax,
    'guardar_sin_fotos' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre] + $arqueo, 'usuario' => 'cierre_f1', 'antes' => $contratoSinFotos, 'despues' => $quitarContrato] + $ajax,
    'guardar_sin_fotos_cajero_autoriza' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'autorizar_fotos' => '1', 'motivo_fotos' => 'se suben mañana sin falta'] + $arqueo, 'usuario' => 'cajero_cierre_f', 'antes' => $contratoSinFotos, 'despues' => $quitarContrato] + $ajax,
    'guardar_sin_fotos_sin_motivo' => ['ruta' => 'cierre_caja_guardar', 'datos' => ['fecha' => $diaCierre, 'autorizar_fotos' => '1', 'motivo_fotos' => ' corto '] + $arqueo, 'usuario' => 'cierre_f2', 'antes' => $contratoSinFotos, 'despues' => $quitarContrato] + $ajax,
    'guardar' => $guardar('cierre_g1', ['fecha' => $diaCierre] + $arqueo),
    'guardar_por_aprobar' => ['despues' => $conRegla, 'efecto' => "SELECT fk_negocio, fk_usuario_solicita, peticion_datos, peticion_resumen, peticion_motivo, peticion_estado
        FROM dipei.peticion WHERE peticion_tipo = 'diferencia_caja'"] + $guardar('cierre_g4', ['fecha' => $diaCierre] + $arqueo, [$regla('1')]),
    'guardar_sin_fotos_autorizado' => ['despues' => array_merge($limpiar, $quitarContrato)] + $guardar('cierre_g2', ['fecha' => $diaCierre, 'autorizar_fotos' => '1', 'motivo_fotos' => '  se   suben mañana sin falta '] + $arqueo, $contratoSinFotos),
    'guardar_ya_cerrado' => $guardar('cierre_g3', ['fecha' => $diaCierre] + $arqueo, [$cierre(990401, $diaCierre)]),
    'reabrir' => $reabrir('cierre_r1', ['id' => '990401', 'motivo' => '  corregir   un ingreso mal digitado ']),
    'reabrir_sin_motivo' => $reabrir('cierre_r2', ['id' => '990401', 'motivo' => 'corto']),
    'reabrir_inexistente' => $reabrir('cierre_r3', ['id' => '1', 'motivo' => 'corregir un ingreso mal digitado']),
    'reabrir_cajero' => $reabrir('cajero_cierre_r', ['id' => '990401', 'motivo' => 'corregir un ingreso mal digitado']),
    'reabrir_sin_ajax' => ['ruta' => 'cierre_caja_reabrir', 'metodo' => 'POST', 'datos' => ['id' => '990401']],
    'imprimir' => ['ruta' => 'cierre_caja_imprimir?id=990401', 'antes' => $conCierres, 'despues' => $limpiar, 'normalizar' => $pdf],
    'imprimir_reabierto' => ['ruta' => 'cierre_caja_imprimir?id=990402', 'antes' => $conCierres, 'despues' => $limpiar, 'normalizar' => $pdf],
    'imprimir_inexistente' => ['ruta' => 'cierre_caja_imprimir?id=5'],
    'imprimir_sin_id' => ['ruta' => 'cierre_caja_imprimir'],
    // Deja la regla prendida, como viene
    'regla_prendida' => ['ruta' => 'cierre_caja_imprimir?id=5', 'despues' => $conRegla],
];
