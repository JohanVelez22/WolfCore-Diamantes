<?php

// Pantalla de inicio de sesión (C_Index), sin sesión. Ficha: docs/modulos/1-inicio.md

use App\Http\Controllers\Acceso\InicioController;
use Illuminate\Support\Facades\Route;

$metodos = ['GET', 'HEAD', 'POST'];
Route::match($metodos, '/', [InicioController::class, 'index']);
Route::match($metodos, 'inicio', [InicioController::class, 'index']);
