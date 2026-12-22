<?php

// Ola 1 · Gerencia › Avalúo de Joyas, partes de lectura (docs/modulos/1-avaluo.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 111 y 112 (campos editables); el cajero no tiene 111 ni 112 pero sí 3 y 6, que le
// dejan leer los precios vigentes (sin "editar"). No hay usuario de prueba sin ninguno de los permisos de lectura:
// esa negación la cubre tests/Feature/Gerencia/AvaluoTest.php.

return [
    'pantalla' => ['ruta' => 'avaluo_joyas'],
    'pantalla_cajero_negado' => ['ruta' => 'avaluo_joyas', 'usuario' => 'cajero_avaluo'],
    'pantalla_sin_sesion' => ['ruta' => 'avaluo_joyas', 'usuario' => 'ninguno'],
    'vigentes' => ['ruta' => 'precios_oro_vigentes', 'ajax' => true],
    'vigentes_cajero' => ['ruta' => 'precios_oro_vigentes', 'ajax' => true, 'usuario' => 'cajero'],
    'vigentes_sin_ajax' => ['ruta' => 'precios_oro_vigentes'],
    'vigentes_sin_sesion' => ['ruta' => 'precios_oro_vigentes', 'ajax' => true, 'usuario' => 'ninguno'],
];
