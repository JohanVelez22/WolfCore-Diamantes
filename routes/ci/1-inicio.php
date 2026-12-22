<?php

// Pantalla de inicio de sesión (C_Index), sin sesión. Ficha: docs/modulos/1-inicio.md

use App\Http\Controllers\Acceso\ActividadController;
use App\Http\Controllers\Acceso\InicioController;
use Illuminate\Support\Facades\Route;

$metodos = ['GET', 'HEAD', 'POST'];
Route::match($metodos, '/', [InicioController::class, 'index']);
Route::match($metodos, 'inicio', [InicioController::class, 'index']);

// Aviso de actividad para el cierre por inactividad (misc/C_Sesion): solo POST y con sesión
Route::post('sesion_actividad', [ActividadController::class, 'actividad'])->middleware('ci.sesion');
