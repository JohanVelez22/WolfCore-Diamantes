<?php

// Ola 1 · Tablero (docs/modulos/1-dashboard.md). Formato de cada caso: tests/Paridad/paridad.php.
// 'informe' es el administrador de prueba (ve cartera, almacén y caja); 'cajero' tiene menos permisos.

return [
    'pagina_admin' => ['ruta' => 'dashboard'],
    'pagina_cajero' => ['ruta' => 'dashboard', 'usuario' => 'cajero'],
    'pagina_post' => ['ruta' => 'dashboard', 'metodo' => 'POST'],
    'pagina_sin_sesion' => ['ruta' => 'dashboard', 'usuario' => 'ninguno'],
    'estadisticas_admin' => ['ruta' => 'dashboard/estadisticas', 'ajax' => true],
    'estadisticas_cajero' => ['ruta' => 'dashboard/estadisticas', 'ajax' => true, 'usuario' => 'cajero'],
    'estadisticas_sin_ajax_404' => ['ruta' => 'dashboard/estadisticas'],
    'estadisticas_post_404' => ['ruta' => 'dashboard/estadisticas', 'metodo' => 'POST', 'ajax' => true],
    'estadisticas_sin_sesion' => ['ruta' => 'dashboard/estadisticas', 'ajax' => true, 'usuario' => 'ninguno'],
];
