<?php

// Aviso de actividad para el cierre por inactividad (misc/C_Sesion; docs/modulos/1-inicio.md). Formato: tests/Paridad/paridad.php.

return [
    'actividad' => ['ruta' => 'sesion_actividad', 'metodo' => 'POST', 'ajax' => true],
    'actividad_sin_ajax' => ['ruta' => 'sesion_actividad', 'metodo' => 'POST'],
    'actividad_cajero' => ['ruta' => 'sesion_actividad', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'cajero_actividad'],
    'actividad_por_get' => ['ruta' => 'sesion_actividad', 'ajax' => true],
    'actividad_sin_sesion' => ['ruta' => 'sesion_actividad', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'ninguno'],
    'actividad_sin_sesion_sin_ajax' => ['ruta' => 'sesion_actividad', 'metodo' => 'POST', 'usuario' => 'ninguno'],
];
