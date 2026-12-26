<?php

// Ola 1 · Consultas › Otras Compraventas (docs/modulos/1-articulos-otras.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 130. Las búsquedas son AJAX (JSON).

$buscar = fn (array $datos): array => ['ruta' => 'articulos_otras_buscar', 'ajax' => true, 'datos' => $datos];
// D-22: Laravel dice además de qué sede viene un artículo trasladado (WCD-REQ-007)
$traslado = ['normalizar' => ["/ \\+ \\(a\\.sede_compra \\? '<br>Trasladado de ' \\+ esc\\(a\\.sede_compra\\) : ''\\)/" => '']];

return [
    'pantalla_admin' => ['ruta' => 'articulos_otras_compraventas'] + $traslado,
    'pantalla_cajero' => ['ruta' => 'articulos_otras_compraventas', 'usuario' => 'cajero'] + $traslado,
    'pantalla_post' => ['ruta' => 'articulos_otras_compraventas', 'metodo' => 'POST'] + $traslado,
    'pantalla_sin_sesion' => ['ruta' => 'articulos_otras_compraventas', 'usuario' => 'ninguno'],
    'venta_todas' => $buscar([]),
    'venta_joyeria_texto' => $buscar(['grupo' => '3', 'texto' => 'anillo']),
    'venta_peso_valor' => $buscar(['peso_min' => '2', 'peso_max' => '10,5', 'valor_min' => '$ 100.000', 'valor_max' => '2.000.000']),
    'contrato_negocios' => $buscar(['estado' => 'contrato', 'negocios' => ['16', '17'], 'texto' => 'cadena']),
    'contrato_valor' => $buscar(['estado' => 'contrato', 'grupo' => '1', 'valor_min' => '50000']),
    'comodin_like' => $buscar(['texto' => 'ORO_18%']),
    // H-07 corregido en Proyectodiamantes (2026-12-21): el texto ya no se pega sin escapar en ninguno de los dos lados
    'h07_inyeccion' => $buscar(['texto' => "x' or 1=1 --"]),
    'h07_comilla' => $buscar(['texto' => "D'ORO"]),
    'rango_letras' => $buscar(['peso_min' => 'abc']),
    'rango_negativo' => $buscar(['valor_max' => '-5']),
    'rango_invertido' => $buscar(['peso_min' => '10', 'peso_max' => '2']),
    'buscar_cajero' => $buscar(['texto' => 'TV']) + ['usuario' => 'cajero'],
    'buscar_sin_sesion' => $buscar([]) + ['usuario' => 'ninguno'],
];
