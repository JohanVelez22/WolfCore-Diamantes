<?php

// Ola 1 · Gerencia › Vitrina y Etiquetas (docs/modulos/1-vitrina.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 117; el cajero no (sesión aparte). "ms" cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$datos = fn (array $q): array => ['ruta' => 'vitrina_datos', 'ajax' => true, 'datos' => $q] + $sinTiempo;

return [
    'pantalla' => ['ruta' => 'vitrina'],
    'pantalla_cajero_negado' => ['ruta' => 'vitrina', 'usuario' => 'cajero_vitrina'],
    'pantalla_sin_sesion' => ['ruta' => 'vitrina', 'usuario' => 'ninguno'],
    'disponible' => $datos([]),
    'disponible_tipo_5' => $datos(['vista' => 'disponible', 'tipo' => '5']),
    'buscar_por_codigo' => $datos(['q' => '13560']),
    'buscar_por_texto' => $datos(['q' => 'reloj']),
    'buscar_comodines' => $datos(['q' => 'r_l%j']),
    'buscar_comilla' => $datos(['q' => "D'ORO"]),
    'separado' => $datos(['vista' => 'separado']),
    'vendido_por_defecto' => $datos(['vista' => 'vendido']),
    'vendido_rango_invertido' => $datos(['vista' => 'vendido', 'desde' => '2026-12-19', 'hasta' => '2026-11-01']),
    'vista_invalida' => $datos(['vista' => 'otra']),
    'datos_sin_ajax' => ['ruta' => 'vitrina_datos'],
    'datos_cajero_negado' => ['ruta' => 'vitrina_datos', 'ajax' => true, 'usuario' => 'cajero_vitrina'],
];
