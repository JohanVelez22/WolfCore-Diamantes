<?php

// Ola 1 · Gerencia › Herramientas Gerenciales (permiso 113). Ficha: docs/modulos/1-herramientas-gerenciales.md
// gerencia_exportar (Excel) y gerencia_pdf siguen en CodeIgniter.

use App\Http\Controllers\Gerencia\HerramientasGerencialesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:113'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'herramientas_gerenciales', [HerramientasGerencialesController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'gerencia_datos', [HerramientasGerencialesController::class, 'datos']);
    Route::match(['GET', 'HEAD'], 'gerencia_exportar', [HerramientasGerencialesController::class, 'exportar']);
    Route::match(['GET', 'HEAD'], 'gerencia_pdf', [HerramientasGerencialesController::class, 'pdf']);
});
