<?php

// Ola 3 · Herramientas › Precios Almacén (permiso 91). Ficha: docs/modulos/3-precios-almacen.md

use App\Http\Controllers\Almacen\PreciosAlmacenController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:91'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'precios_almacen', [PreciosAlmacenController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'precios_almacen_vista', [PreciosAlmacenController::class, 'vista']);
    Route::match(['GET', 'HEAD', 'POST'], 'precios_almacen_aplicar', [PreciosAlmacenController::class, 'aplicar']);
    Route::match(['GET', 'HEAD', 'POST'], 'precios_almacen_reversar', [PreciosAlmacenController::class, 'reversar']);
});
