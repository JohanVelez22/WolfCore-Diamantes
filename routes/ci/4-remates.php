<?php

// Ola 4 · Vencidos › Retirar vencidos y decisión de remate. Ficha: docs/modulos/4-remates.md

use App\Http\Controllers\Informes\RematesController;
use App\Http\Controllers\Informes\RetirarVencidosController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'retirar_vencidos', [RetirarVencidosController::class, 'vigentes'])->middleware('ci.permiso:38');
    Route::match(['GET', 'HEAD', 'POST'], 'retirar_vencidos_mayores', [RetirarVencidosController::class, 'mayores'])->middleware('ci.permiso:61');
    Route::match(['GET', 'HEAD', 'POST'], 'retirar_vencidos_vehiculos', [RetirarVencidosController::class, 'vehiculos'])->middleware('ci.permiso:62');
    Route::match(['GET', 'HEAD', 'POST'], 'informes/C_RetirarComprasVencidas/getComprasVencidas', [RetirarVencidosController::class, 'consultar']);
    Route::match(['GET', 'HEAD', 'POST'], 'informes/C_RetirarComprasVencidas/actualizarEstadoCompra/{numero}', [RetirarVencidosController::class, 'prorroga'])
        ->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD', 'POST'], 'remate_contratos', [RematesController::class, 'contratos'])->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD'], 'remate_conceptos', [RematesController::class, 'conceptos'])->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD', 'POST'], 'remate_decidir', [RematesController::class, 'decidir'])->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD', 'POST'], 'remate_retirar', [RematesController::class, 'retirar'])->middleware('ci.permiso:29,38');
    Route::match(['GET', 'HEAD', 'POST'], 'remate_historial', [RematesController::class, 'historial'])->middleware('ci.permiso:29,37,38');
    Route::match(['GET', 'HEAD', 'POST'], 'remate_imprimir_decision', [RematesController::class, 'imprimirDecision'])->middleware('ci.permiso:29,38');
});
