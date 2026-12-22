<?php

// Ola 4 · Dar de baja (compras/C_BajaCompras): pantallas (40, 41), dar_baja_compra (AJAX) y constancia_baja.
// Ficha: docs/modulos/4-baja.md

use App\Http\Controllers\Compras\BajaController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'baja_compras_almacen', [BajaController::class, 'pantalla'])->defaults('ruta', 'baja_compras_almacen')->middleware('ci.permiso:40');
    Route::match(['GET', 'HEAD', 'POST'], 'baja_compras_almacen_mayores', [BajaController::class, 'pantalla'])->defaults('ruta', 'baja_compras_almacen_mayores')->middleware('ci.permiso:41');
    // El permiso depende del tipo (o de la compra): lo revisa el controlador
    Route::match(['GET', 'HEAD', 'POST'], 'dar_baja_compra', [BajaController::class, 'darBaja']);
    Route::match(['GET', 'HEAD', 'POST'], 'constancia_baja', [BajaController::class, 'constancia']);
});
