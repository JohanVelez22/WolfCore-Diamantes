<?php

// Ola 1 · Gerencia › Avalúo de Joyas, partes de lectura (pantalla 111; precios vigentes 111, 112, 91 o 3-7).
// Ficha: docs/modulos/1-avaluo.md. Escrituras (112): precios_oro_guardar y precios_oro_subgrupo (ola 3).

use App\Http\Controllers\Gerencia\AvaluoController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'avaluo_joyas', [AvaluoController::class, 'index'])->middleware('ci.permiso:111');
    // El permiso lo revisa el controlador después de exigir AJAX (mismo orden que CodeIgniter)
    Route::match(['GET', 'HEAD'], 'precios_oro_vigentes', [AvaluoController::class, 'vigentes']);
    Route::post('precios_oro_guardar', [AvaluoController::class, 'guardar']);
    Route::post('precios_oro_subgrupo', [AvaluoController::class, 'subgrupo']);
});
