<?php

// Ola 1 · Gerencia › Vitrina y Etiquetas (permiso 117). Ficha: docs/modulos/1-vitrina.md
// vitrina_exportar (Excel) y vitrina_etiquetas (PDF) siguen en CodeIgniter.

use App\Http\Controllers\Gerencia\VitrinaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:117'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'vitrina', [VitrinaController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'vitrina_datos', [VitrinaController::class, 'datos']);
    Route::match(['GET', 'HEAD'], 'vitrina_exportar', [VitrinaController::class, 'exportar']);
    Route::post('vitrina_etiquetas', [VitrinaController::class, 'etiquetas']);
});
