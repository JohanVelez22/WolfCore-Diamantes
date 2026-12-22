<?php

// Ola 1 · Informes › Inventario (permisos 60–64) y app móvil (87). Ficha: docs/modulos/1-inventario.md

use App\Http\Controllers\Informes\InventarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    $metodos = ['GET', 'HEAD', 'POST'];
    Route::match($metodos, 'inventario_con_restriccion', [InventarioController::class, 'vigentes'])->middleware('ci.permiso:60');
    Route::match($metodos, 'inventario_con_restriccion_mayor', [InventarioController::class, 'mayores'])->middleware('ci.permiso:61');
    Route::match($metodos, 'inventario_con_restriccion_vehiculos', [InventarioController::class, 'vehiculos'])->middleware('ci.permiso:62');
    Route::match($metodos, 'inventario_directa', [InventarioController::class, 'almacen'])->middleware('ci.permiso:63');
    Route::match($metodos, 'inventario_directa_mayor', [InventarioController::class, 'almacenMayores'])->middleware('ci.permiso:64');
    Route::match($metodos, 'inventario_detallado', [InventarioController::class, 'detallado'])->middleware('ci.permiso:60,61,62,63,64');
    Route::match($metodos, 'inventarios_app_movil', [InventarioController::class, 'appMovil'])->middleware('ci.permiso:87');
    Route::match($metodos, 'informe_inventarios_app', [InventarioController::class, 'appMovilInforme'])->middleware('ci.permiso:87');
    Route::match($metodos, 'inventario_acumulado', [InventarioController::class, 'acumulado'])->middleware('ci.permiso:60,61,62,63,64');
});
