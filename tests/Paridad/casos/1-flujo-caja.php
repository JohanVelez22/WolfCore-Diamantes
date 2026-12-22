<?php

// Ola 1 · Gerencia › Flujo de Caja (docs/modulos/1-flujo-caja.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 118 y 5 (todos los tipos); el cajero no tiene 118 (sesión aparte).
// "ms" (tiempo de la consulta) cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$datos = fn (array $q): array => ['ruta' => 'flujo_caja_datos', 'ajax' => true, 'datos' => $q] + $sinTiempo;

return [
    'pantalla' => ['ruta' => 'flujo_caja'],
    'pantalla_con_rango' => ['ruta' => 'flujo_caja', 'datos' => ['desde' => '2026-11-01', 'hasta' => '2026-11-15']],
    'pantalla_cajero_negado' => ['ruta' => 'flujo_caja', 'usuario' => 'cajero_negado'],
    'pantalla_sin_sesion' => ['ruta' => 'flujo_caja', 'usuario' => 'ninguno'],
    'datos_mes_por_defecto' => $datos([]),
    'datos_rango' => $datos(['desde' => '2026-12-01', 'hasta' => '2026-12-19']),
    'datos_rango_invertido' => $datos(['desde' => '2026-12-19', 'hasta' => '2026-12-10']),
    'datos_mas_de_92_dias' => $datos(['desde' => '2026-01-01', 'hasta' => '2026-12-19']),
    'datos_un_usuario' => $datos(['desde' => '2026-12-01', 'hasta' => '2026-12-19', 'usuario' => '10']),
    'datos_fecha_invalida' => $datos(['desde' => '2026-02-30', 'hasta' => 'x']),
    'datos_sin_ajax' => ['ruta' => 'flujo_caja_datos'],
    'datos_cajero_negado' => ['ruta' => 'flujo_caja_datos', 'ajax' => true, 'usuario' => 'cajero_negado'],
    'datos_sin_sesion' => ['ruta' => 'flujo_caja_datos', 'ajax' => true, 'usuario' => 'ninguno'],
];
