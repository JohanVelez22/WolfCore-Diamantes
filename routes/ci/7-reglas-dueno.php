<?php

// Reglas del dueño R-004 y R-009 (no existen en CodeIgniter): sedes de solo consulta (155) e informe de bajas (154).
// Ficha: docs/modulos/7-reglas-caja-bajas-permisos.md

use App\Http\Controllers\Informes\BajasController;
use App\Http\Controllers\Parametrizacion\SedesConsultaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:155'])->group(function () {
    Route::get('sedes_consulta', [SedesConsultaController::class, 'pantalla']);
    Route::post('sedes_consulta_cambiar', [SedesConsultaController::class, 'cambiar']);
});
Route::middleware(['ci.sesion', 'ci.permiso:154'])->group(function () {
    Route::get('informe_bajas', [BajasController::class, 'pantalla']);
    Route::get('informe_bajas_exportar', [BajasController::class, 'exportar']);
});
