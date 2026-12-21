<?php

// Ola 3 · Herramientas › Exportar a Plano (permiso 73) y Opciones › Parámetros Planos (permiso 81).
// Ficha: docs/modulos/3-planos.md

use App\Http\Controllers\Planos\PlanosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:73'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'exportar_plano', [PlanosController::class, 'exportar']);
    Route::match(['GET', 'HEAD', 'POST'], 'getPrefijoContable', [PlanosController::class, 'prefijoContable']);
    Route::match(['GET', 'HEAD', 'POST'], 'contables', [PlanosController::class, 'contables']);
    Route::match(['GET', 'HEAD', 'POST'], 'descargar_plano', [PlanosController::class, 'descargar']);
});

Route::middleware(['ci.sesion', 'ci.permiso:81'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'parametros', [PlanosController::class, 'parametros']);
    Route::match(['GET', 'HEAD', 'POST'], 'parametros_guardar', [PlanosController::class, 'guardarParametro']);
    Route::match(['GET', 'HEAD', 'POST'], 'parametros_eliminar', [PlanosController::class, 'eliminarParametro']);
});
