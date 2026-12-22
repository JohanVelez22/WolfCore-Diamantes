<?php

// Ola 1 · Informes › Caja (Operaciones Diarias, permiso 58). Ficha: docs/modulos/1-informe-caja.md

use App\Http\Controllers\Informes\CajaDiarioController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:58'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'operaciones_diarias', [CajaDiarioController::class, 'formulario']);
    Route::match(['GET', 'HEAD', 'POST'], 'informe_caja', [CajaDiarioController::class, 'informe']);
});
