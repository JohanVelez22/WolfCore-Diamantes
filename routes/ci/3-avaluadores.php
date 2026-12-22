<?php

// Ola 3 · Administración › Avaluadores (permiso 77). Ficha: docs/modulos/3-avaluadores.md

use App\Http\Controllers\Parametrizacion\AvaluadoresController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:77'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'avaluadores', [AvaluadoresController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'editar_avaluador', [AvaluadoresController::class, 'editar']);
    Route::match(['GET', 'HEAD', 'POST'], 'crear_avaluador', [AvaluadoresController::class, 'crear']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_avaluador', [AvaluadoresController::class, 'actualizar']);
    Route::match(['GET', 'HEAD', 'POST'], 'habilitar_avaluador', [AvaluadoresController::class, 'habilitar']);
    Route::match(['GET', 'HEAD', 'POST'], 'deshabilitar_avaluador', [AvaluadoresController::class, 'deshabilitar']);
});
