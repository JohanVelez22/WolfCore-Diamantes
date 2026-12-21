<?php

// Ola 1 · Consultas › Otras Compraventas (permiso 130). Ficha: docs/modulos/1-articulos-otras.md

use App\Http\Controllers\Compras\ArticulosOtrasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:130'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'articulos_otras_compraventas', [ArticulosOtrasController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'articulos_otras_buscar', [ArticulosOtrasController::class, 'buscar']);
});
