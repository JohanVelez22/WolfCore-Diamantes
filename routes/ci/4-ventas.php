<?php

// Ola 4 · Venta de compra directa (compras/C_VentaCompras): pantallas (17, 18), botón Vender de Consultas y
// guardar_venta. Ficha: docs/modulos/4-ventas.md

use App\Http\Controllers\Compras\VentasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach (['venta_compras_almacen' => 17, 'venta_compras_almacen_mayores' => 18] as $ruta => $permiso) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [VentasController::class, 'pantalla'])->defaults('ruta', $ruta)->middleware('ci.permiso:'.$permiso);
    }
    // El permiso depende del tipo de compra recibido (verificarPermisoBoton): lo revisa el controlador
    Route::match(['GET', 'HEAD', 'POST'], 'vender_compras', [VentasController::class, 'desdeConsulta']);
    // El gancho Fecha_operacion de CodeIgniter corre antes del método (y de su revisión de permisos)
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_venta', [VentasController::class, 'guardar'])
        ->middleware(['ci.fecha_operacion:fechaVenta', 'ci.permiso:9,17,18']);
});
