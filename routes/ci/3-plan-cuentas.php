<?php

// Ola 3 · Opciones › Plan de Cuentas (permiso 90). Ficha: docs/modulos/3-planos.md

use App\Http\Controllers\Planos\PlanCuentasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:90'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas', [PlanCuentasController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas_guardar', [PlanCuentasController::class, 'guardar']);
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas_estado', [PlanCuentasController::class, 'estado']);
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas_eliminar', [PlanCuentasController::class, 'eliminar']);
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas_usos', [PlanCuentasController::class, 'usos']);
    Route::match(['GET', 'HEAD', 'POST'], 'plan_cuentas_cuadre', [PlanCuentasController::class, 'cuadre']);
});
