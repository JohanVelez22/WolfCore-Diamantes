<?php

// Ola 3 · Información del Punto (permiso 76). Ficha: docs/modulos/3-negocio.md
// actualizar_resoluciones sigue en CodeIgniter (facturación, al final por decisión del dueño).

use App\Http\Controllers\Parametrizacion\NegocioController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:76'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'negocio', [NegocioController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_negocio', [NegocioController::class, 'guardarInfo']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_impresion', [NegocioController::class, 'guardarImpresion']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_reglas', [NegocioController::class, 'guardarReglas']);
});
