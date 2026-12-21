<?php

// Ola 2 · Impresiones y QR. Ficha: docs/modulos/2-impresiones.md
// Los PDF siguen en CodeIgniter hasta pasarlos con FPDF (aprobado por el dueño el 2026-12-21).

use App\Http\Controllers\Imprimibles\DuplicadosController;
use App\Http\Controllers\Informes\ContratosVencidosFechasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'contratos_vencidos_fechas', ContratosVencidosFechasController::class)->middleware('ci.permiso:37');
    Route::middleware('ci.permiso:48')->group(function () {
        Route::match(['GET', 'HEAD', 'POST'], 'duplicados', [DuplicadosController::class, 'index']);
        Route::match(['GET', 'HEAD', 'POST'], 'generar_duplicado', [DuplicadosController::class, 'generar']);
        Route::match(['GET', 'HEAD', 'POST'], 'consultar_operacion_duplicado', [DuplicadosController::class, 'consultar']);
    });
});
