<?php

// Ola 0 · inicio y cierre de sesión (C_Login). Ficha: docs/modulos/0-base.md

use App\Http\Controllers\Acceso\IngresoController;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'HEAD', 'POST'], 'iniciar_sesion', [IngresoController::class, 'ingresar']);
Route::match(['GET', 'HEAD', 'POST'], 'misc/C_Login', [IngresoController::class, 'ingresar']);
Route::match(['GET', 'HEAD', 'POST'], 'cerrar_sesion', [IngresoController::class, 'salir']);
Route::match(['GET', 'HEAD', 'POST'], 'misc/C_Login/cerrarSesion', [IngresoController::class, 'salir']);
