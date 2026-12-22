<?php

// Ola 1 · Consultas › Ficha del Cliente (permiso 107). Ficha: docs/modulos/1-ficha-cliente.md

use App\Http\Controllers\Clientes\FichaClienteController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'ficha_cliente', FichaClienteController::class)->middleware('ci.permiso:107');
});
