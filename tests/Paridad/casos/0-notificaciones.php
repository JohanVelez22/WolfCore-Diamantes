<?php

/**
 * Campana de notificaciones (misc/C_Notificaciones): GET notificaciones solo AJAX o JSON, con los grupos según los
 * permisos de cada usuario. Con un cierre sintético con faltante (id 990410) para el grupo "cierres por revisar";
 * se borra después (la copia no tiene cierres).
 */
$limpiar = ['DELETE FROM dipei.caja_cierre', "SELECT setval('dipei.caja_cierre_cierre_id_seq', 1, false)"];
$conCierre = array_merge($limpiar, ["INSERT INTO dipei.caja_cierre (cierre_id, fk_negocio, cierre_fecha, fk_usuario, cierre_creado, cierre_saldo_inicial,
        cierre_ingresos, cierre_egresos, cierre_saldo_sistema, cierre_no_efectivo, cierre_efectivo_esperado, cierre_efectivo_contado,
        cierre_diferencia, cierre_denominaciones, cierre_operaciones, cierre_observacion, cierre_activo)
    VALUES (990410, 13, '2026-12-19', 101, '2026-12-19 18:05:00-05', 900000, 300000, 200000, 1000000, 50000, 950000, 940000, -10000,
        '{\"b50000\": 10}', 12, 'FALTANTE DE PRUEBA <b>NOTIFICACIÓN</b>', true)"]);
$json = ['ajax' => true];

return [
    'admin' => ['ruta' => 'notificaciones', 'antes' => $limpiar] + $json,
    'admin_con_cierre_por_revisar' => ['ruta' => 'notificaciones', 'antes' => $conCierre, 'despues' => $limpiar] + $json,
    'cajero' => ['ruta' => 'notificaciones', 'usuario' => 'cajero_notif'] + $json,
    'jefe' => ['ruta' => 'notificaciones', 'usuario' => 'jefe_notif'] + $json,
    'sin_ajax_404' => ['ruta' => 'notificaciones'],
    'post_404' => ['ruta' => 'notificaciones', 'metodo' => 'POST'] + $json,
    'sin_sesion' => ['ruta' => 'notificaciones', 'usuario' => 'ninguno'] + $json,
];
