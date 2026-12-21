<?php

// Ola 1 · Administración › Eventos (docs/modulos/1-eventos.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 84; el cajero no (sesión aparte). La copia tiene unos 2.200 eventos del negocio 13
// o sin negocio (cinco páginas del detalle técnico) y contratos con historia (14378, 6586).

$eventos = fn (array $q): array => ['ruta' => 'eventos', 'datos' => $q];

return [
    'operaciones' => $eventos([]),
    'operaciones_anteriores' => $eventos(['antes' => '2026-11-20 10:00:00.000000+00']),
    'operaciones_filtros' => $eventos(['fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-12-21', 'tabla' => 'compra', 'operacion' => 'MODIFICACION']),
    'operaciones_sistema' => $eventos(['usuario' => '0']),
    'operaciones_aplicacion' => $eventos(['operacion' => 'EVENTO']),
    'operaciones_contrato' => $eventos(['contrato' => '14378']),
    'detalle' => $eventos(['vista' => 'detalle']),
    'detalle_pagina_3' => $eventos(['vista' => 'detalle', 'pagina' => '3']),
    'detalle_ultima' => $eventos(['vista' => 'detalle', 'pagina' => '5']),
    'detalle_usuario' => $eventos(['vista' => 'detalle', 'usuario' => '4', 'tabla' => 'prorroga']),
    'linea' => $eventos(['vista' => 'linea', 'contrato' => '14378']),
    'linea_otro' => $eventos(['vista' => 'linea', 'contrato' => '6586']),
    'linea_inexistente' => $eventos(['vista' => 'linea', 'contrato' => '999999999']),
    'linea_sin_contrato' => $eventos(['vista' => 'linea']),
    'valores_invalidos' => $eventos(['vista' => 'otra', 'fecha_inicio' => '2026-02-31', 'usuario' => 'x', 'tabla' => 'Compra;', 'operacion' => 'BORRAR',
        'contrato' => '1234567890', 'antes' => "2026-11-01' or 1=1", 'pagina' => '-2']),
    'cajero_negado' => ['ruta' => 'eventos', 'usuario' => 'cajero_eventos'],
    'sin_sesion' => ['ruta' => 'eventos', 'usuario' => 'ninguno'],
    'sistema_diseno' => ['ruta' => 'sistema_diseno'],
    'sistema_diseno_negado' => ['ruta' => 'sistema_diseno', 'usuario' => 'cajero_eventos'],
];
