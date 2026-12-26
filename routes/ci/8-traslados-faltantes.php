<?php

// Reglas del dueño R-017 y R-018 (no existen en CodeIgniter): traslado de artículos entre sedes (157) y artículos que
// faltaron en el conteo (158). Ficha: docs/modulos/8-traslados-y-faltantes.md

use App\Http\Controllers\Informes\FaltantesInventarioController;
use App\Http\Controllers\Informes\TrasladoArticulosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:157'])->group(function () {
    Route::get('traslado_articulos', [TrasladoArticulosController::class, 'pantalla']);
    Route::get('traslado_articulos_comprobante', [TrasladoArticulosController::class, 'comprobante']);
    Route::post('traslado_articulos_entregar', [TrasladoArticulosController::class, 'entregar']);
    Route::post('traslado_articulos_recibir', [TrasladoArticulosController::class, 'recibir']);
    Route::post('traslado_articulos_anular', [TrasladoArticulosController::class, 'anular']);
});
Route::middleware(['ci.sesion', 'ci.permiso:158'])->group(function () {
    Route::get('faltantes_inventario', [FaltantesInventarioController::class, 'pantalla']);
    Route::post('faltante_registrar', [FaltantesInventarioController::class, 'registrar']);
});
