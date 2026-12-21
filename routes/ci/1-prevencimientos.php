<?php

// Ola 1 · Gerencia › Pre-vencimientos (permiso 116). Ficha: docs/modulos/1-prevencimientos.md
// prevencimientos_exportar, prevencimientos_aviso y prevencimientos_enviar siguen en CodeIgniter.

use App\Http\Controllers\Gerencia\PrevencimientosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:116'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'prevencimientos', [PrevencimientosController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'prevencimientos_datos', [PrevencimientosController::class, 'datos']);
    Route::match(['GET', 'HEAD'], 'prevencimientos_exportar', [PrevencimientosController::class, 'exportar']);
});
