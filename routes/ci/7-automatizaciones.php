<?php

// WCD-AUT-001 · Centro de Automatizaciones (no existe en CodeIgniter). Solo administradores; las simulaciones son en seco.
// Ficha: docs/modulos/7-automatizaciones.md

use App\Http\Controllers\Automatizaciones\AutomatizacionesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::get('automatizaciones', [AutomatizacionesController::class, 'pantalla']);
    Route::post('automatizaciones/simular', [AutomatizacionesController::class, 'simular']);
});
