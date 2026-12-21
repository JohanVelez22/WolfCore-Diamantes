<?php

// Ola 1 · Vencidos › Imprimir vencidos (permiso 37) e Informes › Facturación (permiso 69).
// Ficha: docs/modulos/1-imprimir-vencidos-facturas.md

use App\Http\Controllers\Informes\FacturacionController;
use App\Http\Controllers\Informes\ImprimirVencidosController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'imprimir_vencidos', ImprimirVencidosController::class)->middleware('ci.permiso:37');
    Route::match(['GET', 'HEAD', 'POST'], 'facturas', FacturacionController::class)->middleware('ci.permiso:69');
});
