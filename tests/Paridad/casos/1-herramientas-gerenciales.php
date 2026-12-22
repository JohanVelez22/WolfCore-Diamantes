<?php

// Ola 1 · Gerencia › Herramientas Gerenciales (docs/modulos/1-herramientas-gerenciales.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 113 y fecha de trabajo 2026-12-21; el cajero no (sesión aparte).
// "tiempos" (ms por consulta) cambia en cada petición: se normalizan todos sus valores.

$datos = fn (array $q): array => ['ruta' => 'gerencia_datos', 'ajax' => true, 'datos' => $q,
    'normalizar' => ['#"(por_clase_\w+|cartera|serie_\w+|ranking_\w+|operacional|total)":[0-9.eE+-]+#' => '"$1":0']];

return [
    'pantalla' => ['ruta' => 'herramientas_gerenciales'],
    'pantalla_periodo' => ['ruta' => 'herramientas_gerenciales', 'datos' => ['desde' => '2026-09-01', 'hasta' => '2026-11-30']],
    'pantalla_fechas_invertidas' => ['ruta' => 'herramientas_gerenciales', 'datos' => ['desde' => '2026-11-30', 'hasta' => '2026-02-31']],
    'pantalla_cajero_negado' => ['ruta' => 'herramientas_gerenciales', 'usuario' => 'cajero_gerencia'],
    'pantalla_sin_sesion' => ['ruta' => 'herramientas_gerenciales', 'usuario' => 'ninguno'],
    'resumen_mes' => $datos(['pestana' => 'resumen']),
    'resumen_octubre' => $datos(['pestana' => 'resumen', 'desde' => '2026-10-01', 'hasta' => '2026-10-31']),
    'resumen_rango_libre' => $datos(['pestana' => 'resumen', 'desde' => '2026-07-15', 'hasta' => '2026-09-20']),
    'resumen_sin_movimientos' => $datos(['pestana' => 'resumen', 'desde' => '2001-01-01', 'hasta' => '2001-01-31']),
    'resumen_rango_largo' => $datos(['pestana' => 'resumen', 'desde' => '2020-01-01', 'hasta' => '2026-12-31']),
    'temporal' => $datos(['pestana' => 'temporal', 'hasta' => '2026-11-15']),
    'rankings' => $datos(['pestana' => 'rankings', 'desde' => '2026-01-01', 'hasta' => '2026-12-31']),
    'operacional' => $datos(['pestana' => 'operacional', 'desde' => '2026-11-01', 'hasta' => '2026-12-21']),
    'pestana_desconocida' => $datos(['pestana' => 'otra']),
    'sin_pestana' => $datos([]),
    'datos_sin_ajax' => ['ruta' => 'gerencia_datos', 'datos' => ['pestana' => 'resumen']],
    'datos_cajero_negado' => ['ruta' => 'gerencia_datos', 'ajax' => true, 'datos' => ['pestana' => 'resumen'], 'usuario' => 'cajero_gerencia'],
];
