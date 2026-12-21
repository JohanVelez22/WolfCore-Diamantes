<?php

// Ola 1 · Gerencia › Indicadores y Metas (permiso 114). Ficha: docs/modulos/1-indicadores.md
// metas_guardar (escritura) sigue en CodeIgniter.

use App\Http\Controllers\Gerencia\IndicadoresController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:114'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'indicadores', [IndicadoresController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'indicadores_datos', [IndicadoresController::class, 'datos']);
});
