<?php

// WCD-FIN-007 · Abono a capital en el mismo contrato: vista previa, lista, tiquete y anulación (49). El abono se registra
// en guardar_retroventa. Pantallas nuevas: no existen en CodeIgniter. Ficha: docs/modulos/4-retroventas.md

use App\Http\Controllers\Compras\AbonoCapitalController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD'], 'abono_capital_previo', [AbonoCapitalController::class, 'previo'])->middleware('ci.permiso:9,13,14');
    Route::match(['GET', 'HEAD'], 'abonos_capital', [AbonoCapitalController::class, 'lista'])->middleware('ci.permiso:9,13,14,49');
    Route::match(['GET', 'HEAD'], 'abono_capital_tiquete', [AbonoCapitalController::class, 'tiquete'])->middleware('ci.permiso:9,13,14,49');
    Route::post('abono_capital_anular', [AbonoCapitalController::class, 'anular'])->middleware('ci.permiso:49');
});
