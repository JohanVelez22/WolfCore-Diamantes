<?php

// Ola 1 · Consultas › Compras (docs/modulos/1-consulta-compras.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 52–56; el cajero 52 y 55 (los demás, negados en una sesión aparte).

$casos = [];
foreach (['consulta_compras', 'consulta_compras_mayores', 'consulta_compras_vehiculos', 'consulta_compras_almacen', 'consulta_compras_almacen_mayores'] as $ruta) {
    $casos["{$ruta}_admin"] = ['ruta' => $ruta];
    $casos["{$ruta}_cajero"] = ['ruta' => $ruta, 'usuario' => in_array($ruta, ['consulta_compras', 'consulta_compras_almacen'], true) ? 'cajero' : 'cajero_negado'];
}
$casos += [
    'con_numero' => ['ruta' => 'consulta_compras', 'datos' => ['numero' => '150922']],
    'numero_con_html' => ['ruta' => 'consulta_compras_almacen', 'datos' => ['numero' => '"><b>x']],
    'imprimir_contrato' => ['ruta' => 'consulta_compras', 'datos' => ['print' => 'contrato', 'idCompra' => '12 34']],
    'imprimir_otro_solo_qr' => ['ruta' => 'consulta_compras', 'datos' => ['print' => 'javascript:alert(1)', 'idCompra' => '7']],
    'factura' => ['ruta' => 'consulta_compras', 'datos' => ['clase' => 'factura', 'idFactura' => '55', 'tipo' => 'VENTA']],
    'comprobante' => ['ruta' => 'consulta_compras', 'datos' => ['clase' => 'comprobante', 'idTipo' => '9', 'tipo' => 'RETIRO', 'negocioId' => '4']],
    'movimiento' => ['ruta' => 'consulta_compras_almacen', 'datos' => ['movimiento' => 'ok', 'idMovimiento' => '3&x']],
    'post' => ['ruta' => 'consulta_compras', 'metodo' => 'POST'],
    'sin_sesion' => ['ruta' => 'consulta_compras', 'usuario' => 'ninguno'],
];

return $casos;
