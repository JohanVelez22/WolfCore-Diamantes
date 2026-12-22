<?php

// Ola 4 · Vencidos › botones de Proceso de remate. Ficha: docs/modulos/4-compras-vencidas.md

use App\Http\Controllers\Compras\ComprasVencidasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'listar_vencidas', [ComprasVencidasController::class, 'listar'])->middleware('ci.permiso:29');
    Route::match(['GET', 'HEAD', 'POST'], 'rematar', [ComprasVencidasController::class, 'rematar'])->middleware('ci.permiso:29');
    Route::match(['GET', 'HEAD', 'POST'], 'retirar_vencidas', [ComprasVencidasController::class, 'retirar'])->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD', 'POST'], 'cancelar_remate', [ComprasVencidasController::class, 'cancelar'])->middleware('ci.permiso:29,38,60');
});
