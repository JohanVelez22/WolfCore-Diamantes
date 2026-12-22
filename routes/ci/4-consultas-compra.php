<?php

// Ola 4 · Consultas AJAX de una compra (compras/C_ConsultaCompras): la usan Consultas › Compras y las pantallas de
// operaciones. Sesión y permiso operativo, como el constructor de CI. Ficha: docs/modulos/4-consultas-compra.md

use App\Http\Controllers\Compras\ConsultaComprasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.operativo'])->group(function () {
    $metodos = ['GET', 'HEAD', 'POST'];
    Route::match($metodos, 'consultarCompras', [ConsultaComprasController::class, 'consultarCompras']);
    foreach (['obtenerMesesVencidos' => 'obtenerMesesVencidos', 'consultarDetallesCompra' => 'detalles',
        'consultarDetallesCompraVehiculo' => 'detallesVehiculo', 'consultarRenovacionesCompra' => 'renovaciones',
        'consultarRetirosCompra' => 'retiros', 'consultarHistorialAbono' => 'historialAbono',
        'consultarSeparadosCompra' => 'separados', 'consultarAbonosCompra' => 'abonos'] as $accion => $metodo) {
        Route::match($metodos, 'compras/C_ConsultaCompras/'.$accion, [ConsultaComprasController::class, $metodo]);
    }
});
