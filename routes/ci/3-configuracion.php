<?php

// Ola 3 · Opciones › Centro de Configuración: acciones AJAX (permiso 128; las que modifican, también 129).
// Ficha: docs/modulos/3-configuracion.md. La pantalla y configuracion_estado siguen en CodeIgniter.

use App\Http\Controllers\Sistema\ConfiguracionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:128'])->group(function () {
    Route::post('configuracion_guardar', [ConfiguracionController::class, 'guardar']);
    Route::post('configuracion_vista_previa', [ConfiguracionController::class, 'vistaPrevia']);
    Route::post('configuracion_vencidos_guardar', [ConfiguracionController::class, 'vencidosGuardar']);
    Route::post('configuracion_vencidos_activo', [ConfiguracionController::class, 'vencidosActivo']);
    Route::post('configuracion_conceptos_guardar', [ConfiguracionController::class, 'conceptosGuardar']);
    Route::post('configuracion_conceptos_activo', [ConfiguracionController::class, 'conceptosActivo']);
});
