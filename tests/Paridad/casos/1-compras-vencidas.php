<?php

// Ola 1 · Vencidos › Proceso de remate (docs/modulos/1-compras-vencidas.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 60, 61 y 62; el cajero solo 60. Los accesos negados van en una sesión aparte
// del cajero ('cajero_negado'): el aviso "No tiene permiso" saldría en la siguiente página de otros módulos.

$casos = [];
foreach (['vigentes' => 'compras_vencidas_restriccion', 'mayores' => 'compras_vencidas_restriccion_mayor',
    'vehiculos' => 'compras_vencidas_restriccion_vehiculo'] as $nombre => $ruta) {
    $casos["{$nombre}_admin"] = ['ruta' => $ruta];
    $casos["{$nombre}_cajero"] = ['ruta' => $ruta, 'usuario' => $nombre === 'vigentes' ? 'cajero' : 'cajero_negado'];
    $casos["{$nombre}_sin_sesion"] = ['ruta' => $ruta, 'usuario' => 'ninguno'];
}
$casos['vigentes_sin_registros'] = ['ruta' => 'compras_vencidas_restriccion', 'datos' => ['respuesta' => '0']];
$casos['vigentes_post'] = ['ruta' => 'compras_vencidas_restriccion', 'metodo' => 'POST'];

return $casos;
