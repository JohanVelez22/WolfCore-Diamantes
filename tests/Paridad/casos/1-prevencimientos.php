<?php

// Ola 1 · Gerencia › Pre-vencimientos (docs/modulos/1-prevencimientos.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 116 y los tres tipos; el cajero no tiene 116 (sesión aparte). "ms" cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$datos = fn (array $q): array => ['ruta' => 'prevencimientos_datos', 'ajax' => true, 'datos' => $q] + $sinTiempo;

return [
    'pantalla' => ['ruta' => 'prevencimientos'],
    'pantalla_cajero_negado' => ['ruta' => 'prevencimientos', 'usuario' => 'cajero_prevencimientos'],
    'pantalla_sin_sesion' => ['ruta' => 'prevencimientos', 'usuario' => 'ninguno'],
    'datos_por_defecto' => $datos([]),
    'datos_sin_vencidos' => $datos(['vencidos' => '0']),
    'datos_un_anio' => $datos(['vencidos' => '365']),
    'datos_tope' => $datos(['vencidos' => '99999']),
    'datos_negativo' => $datos(['vencidos' => '-5']),
    'datos_texto' => $datos(['vencidos' => 'abc']),
    'datos_sin_ajax' => ['ruta' => 'prevencimientos_datos'],
    'datos_cajero_negado' => ['ruta' => 'prevencimientos_datos', 'ajax' => true, 'usuario' => 'cajero_prevencimientos'],
];
