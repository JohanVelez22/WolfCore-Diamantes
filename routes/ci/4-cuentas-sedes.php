<?php

// WCD-FIN-008 · Cuentas entre sedes (prórrogas pagadas en otra sede): pantalla (150), confirmar y deshacer (151).
// Pantalla nueva: no existe en CodeIgniter. Ficha: docs/modulos/4-cuentas-entre-sedes.md

use App\Http\Controllers\Movimientos\CuentasSedesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD'], 'cuentas_sedes', [CuentasSedesController::class, 'pantalla'])->middleware('ci.permiso:150');
    Route::post('cuentas_sedes_confirmar', [CuentasSedesController::class, 'confirmar'])->middleware(['ci.permiso:151', 'ci.fecha_operacion:fechaEntrega']);
    Route::post('cuentas_sedes_deshacer', [CuentasSedesController::class, 'deshacer'])->middleware('ci.permiso:151');
});
