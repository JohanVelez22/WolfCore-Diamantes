<?php

// Ola 1 · Gerencia › Score de Clientes (docs/modulos/1-score.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 115; el cajero no (sesión aparte), pero sí 52, que le permite pedir el chip.
// "ms" cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$lista = fn (array $q): array => ['ruta' => 'score_lista', 'ajax' => true, 'datos' => $q] + $sinTiempo;
$chip = fn (array $q, string $usuario = 'informe'): array => ['ruta' => 'score_cliente', 'ajax' => true, 'datos' => $q, 'usuario' => $usuario];

return [
    'pantalla' => ['ruta' => 'score_clientes'],
    'pantalla_cajero_negado' => ['ruta' => 'score_clientes', 'usuario' => 'cajero_score'],
    'pantalla_sin_sesion' => ['ruta' => 'score_clientes', 'usuario' => 'ninguno'],
    'lista' => $lista([]),
    'lista_pagina_3_menor' => $lista(['orden' => 'menor', 'pagina' => '3']),
    'lista_segmento_alto' => $lista(['segmento' => 'alto', 'orden' => 'capital']),
    'lista_busqueda' => $lista(['q' => 'mar', 'min_contratos' => '2', 'orden' => 'contratos']),
    'lista_cedula' => $lista(['q' => '1852']),
    'lista_orden_invalido' => $lista(['orden' => 'x; drop', 'segmento' => 'otro', 'pagina' => '-4']),
    'lista_sin_ajax' => ['ruta' => 'score_lista'],
    'lista_cajero_negado' => ['ruta' => 'score_lista', 'ajax' => true, 'usuario' => 'cajero_score'],
    'chip_con_score' => $chip(['cedula' => '18520323']),
    'chip_al_vuelo' => $chip(['persona' => '6']),
    'chip_sin_historial' => $chip(['cedula' => '10000037']),
    'chip_no_existe' => $chip(['cedula' => '000-000']),
    'chip_sin_datos' => $chip([]),
    'chip_cajero' => $chip(['cedula' => '18520323'], 'cajero'),
];
