<?php

// Ola 1 · Vencidos › Proceso de remate (permisos 60, 61 y 62). Ficha: docs/modulos/1-compras-vencidas.md

use App\Http\Controllers\Informes\ComprasVencidasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'compras_vencidas_restriccion', [ComprasVencidasController::class, 'vigentes'])->middleware('ci.permiso:60');
    Route::match(['GET', 'HEAD', 'POST'], 'compras_vencidas_restriccion_mayor', [ComprasVencidasController::class, 'mayores'])->middleware('ci.permiso:61');
    Route::match(['GET', 'HEAD', 'POST'], 'compras_vencidas_restriccion_vehiculo', [ComprasVencidasController::class, 'vehiculos'])->middleware('ci.permiso:62');
});
