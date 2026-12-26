<?php

// WCD-FIN-008 y 009 · Dinero entre sucursales (prórrogas pagadas en otra sede): pantalla y comprobante (150), entregar al
// mensajero, recibir y corregir (151). Pantalla nueva: no existe en CodeIgniter. Ficha: docs/modulos/4-cuentas-entre-sedes.md

use App\Http\Controllers\Movimientos\CuentasSedesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD'], 'cuentas_sedes', [CuentasSedesController::class, 'pantalla'])->middleware('ci.permiso:150');
    Route::match(['GET', 'HEAD'], 'traslado_comprobante', [CuentasSedesController::class, 'comprobante'])->middleware('ci.permiso:150');
    Route::post('traslado_entregar', [CuentasSedesController::class, 'entregar'])->middleware(['ci.permiso:151', 'ci.fecha_operacion:fechaTraslado']);
    Route::post('traslado_recibir', [CuentasSedesController::class, 'recibir'])->middleware(['ci.permiso:151', 'ci.fecha_operacion:fechaTraslado']);
    Route::post('traslado_completar', [CuentasSedesController::class, 'completar'])->middleware(['ci.permiso:151', 'ci.fecha_operacion:fechaTraslado']);
    // Solo administradores: lo revisa el controlador y otra vez la base (dipei.fn_traslado_sede_resolver)
    Route::post('traslado_resolver', [CuentasSedesController::class, 'resolver'])->middleware('ci.permiso:150');
    Route::post('traslado_deshacer', [CuentasSedesController::class, 'deshacer'])->middleware('ci.permiso:151');
});
