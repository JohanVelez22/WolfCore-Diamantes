<?php

// Ola 1 · Gerencia › Flujo de Caja (permiso 118). Ficha: docs/modulos/1-flujo-caja.md
// flujo_caja_exportar (Excel) sigue en CodeIgniter.

use App\Http\Controllers\Gerencia\FlujoCajaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:118'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'flujo_caja', [FlujoCajaController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'flujo_caja_datos', [FlujoCajaController::class, 'datos']);
    Route::match(['GET', 'HEAD'], 'flujo_caja_exportar', [FlujoCajaController::class, 'exportar']);
});
