<?php

// Ola 4 · Anular (compras/C_AnularCompras): pantalla, consulta AJAX de la operación y anulación, permiso 49.
// Ficha: docs/modulos/4-anular.md

use App\Http\Controllers\Compras\AnularController;
use Illuminate\Support\Facades\Route;

// WCD-REQ-003: sin el permiso, en el diseño nuevo y con la bandeja prendida, la anulación se envía a revisión
Route::middleware(['ci.sesion', 'ci.permiso_revision:49'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'anular', [AnularController::class, 'pantalla']);
    Route::match(['GET', 'HEAD', 'POST'], 'consultar_operacion', [AnularController::class, 'consultar']);
    Route::match(['GET', 'HEAD', 'POST'], 'anular_operacion', [AnularController::class, 'anular']);
});
