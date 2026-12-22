<?php

// Ola 1 · Gerencia › Oro en Desuso (docs/modulos/1-oro-desuso.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 119, 40 y 41; el cajero no tiene 119 (sesión aparte). En la copia de laboratorio
// hay un lote sintético (observación con HTML) para comparar el historial. "ms" cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$datos = fn (array $q): array => ['ruta' => 'oro_desuso_datos', 'ajax' => true, 'datos' => $q] + $sinTiempo;

return [
    'pantalla' => ['ruta' => 'oro_desuso'],
    'pantalla_cajero_negado' => ['ruta' => 'oro_desuso', 'usuario' => 'cajero_oro'],
    'pantalla_sin_sesion' => ['ruta' => 'oro_desuso', 'usuario' => 'ninguno'],
    'candidatos' => $datos([]),
    'buscar_texto' => $datos(['q' => 'anillo']),
    'buscar_una_letra' => $datos(['q' => 'a']),
    'buscar_comodines' => $datos(['q' => 'an_llo%']),
    'datos_sin_ajax' => ['ruta' => 'oro_desuso_datos'],
    'datos_cajero_negado' => ['ruta' => 'oro_desuso_datos', 'ajax' => true, 'usuario' => 'cajero_oro'],
];
