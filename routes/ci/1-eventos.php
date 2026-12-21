<?php

// Ola 1 · Administración › Eventos (visor de la auditoría, permiso 84). Ficha: docs/modulos/1-eventos.md

use App\Http\Controllers\Admin\EventosController;
use App\Http\Controllers\Admin\SistemaDisenoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:84'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'eventos', [EventosController::class, 'index']);
});

// Página del sistema de diseño (mismo permiso que Eventos). Ficha: docs/modulos/1-eventos.md §7
Route::middleware(['ci.sesion', 'ci.permiso:84'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'sistema_diseno', SistemaDisenoController::class);
});
