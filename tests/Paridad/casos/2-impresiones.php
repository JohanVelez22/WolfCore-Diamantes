<?php

// Ola 2 · Impresiones y QR (docs/modulos/2-impresiones.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 37.

return [
    'fechas_vencidos' => ['ruta' => 'contratos_vencidos_fechas'],
    'fechas_vencidos_cajero' => ['ruta' => 'contratos_vencidos_fechas', 'usuario' => 'cajero'],
    'fechas_vencidos_sin_sesion' => ['ruta' => 'contratos_vencidos_fechas', 'usuario' => 'ninguno'],
];
