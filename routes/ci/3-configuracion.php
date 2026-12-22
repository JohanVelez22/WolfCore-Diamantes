<?php

// Ola 3 · Opciones › Centro de Configuración: pantalla, panel de estado y acciones AJAX (permiso 128; las que
// modifican, también 129). Ficha: docs/modulos/3-configuracion.md.

use App\Http\Controllers\Sistema\ConfiguracionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:128'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'centro_configuracion', [ConfiguracionController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'configuracion_estado', [ConfiguracionController::class, 'estado']);
    Route::post('configuracion_guardar', [ConfiguracionController::class, 'guardar']);
    Route::post('configuracion_vista_previa', [ConfiguracionController::class, 'vistaPrevia']);
    Route::post('configuracion_vencidos_guardar', [ConfiguracionController::class, 'vencidosGuardar']);
    Route::post('configuracion_vencidos_activo', [ConfiguracionController::class, 'vencidosActivo']);
    Route::post('configuracion_conceptos_guardar', [ConfiguracionController::class, 'conceptosGuardar']);
    Route::post('configuracion_conceptos_activo', [ConfiguracionController::class, 'conceptosActivo']);
});
