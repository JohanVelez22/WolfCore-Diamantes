<?php

// Ola 1 · Informes › Acumulado por usuario (permiso 85). Ficha: docs/modulos/1-acumulado-usuario.md

use App\Http\Controllers\Informes\AcumuladoUsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:acumulado_usuario'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'acumulado_usuario', [AcumuladoUsuarioController::class, 'formulario']);
    Route::match(['GET', 'HEAD', 'POST'], 'informe_usuarios', [AcumuladoUsuarioController::class, 'informe']);
});
