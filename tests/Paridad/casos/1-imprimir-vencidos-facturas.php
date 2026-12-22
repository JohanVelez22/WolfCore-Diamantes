<?php

// Ola 1 · Vencidos › Imprimir vencidos (37) e Informes › Facturación (69)
// (docs/modulos/1-imprimir-vencidos-facturas.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 37 y 69; el acceso negado se prueba en PHPUnit.

return [
    'imprimir_vencidos_admin' => ['ruta' => 'imprimir_vencidos'],
    'imprimir_vencidos_cajero' => ['ruta' => 'imprimir_vencidos', 'usuario' => 'cajero'],
    'imprimir_vencidos_post' => ['ruta' => 'imprimir_vencidos', 'metodo' => 'POST'],
    'imprimir_vencidos_sin_sesion' => ['ruta' => 'imprimir_vencidos', 'usuario' => 'ninguno'],
    'facturas_admin' => ['ruta' => 'facturas'],
    'facturas_cajero' => ['ruta' => 'facturas', 'usuario' => 'cajero'],
    'facturas_post' => ['ruta' => 'facturas', 'metodo' => 'POST'],
    'facturas_sin_sesion' => ['ruta' => 'facturas', 'usuario' => 'ninguno'],
];
