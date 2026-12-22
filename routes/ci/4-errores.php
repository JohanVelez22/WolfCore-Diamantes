<?php

// Páginas de error y mantenimiento (C_Error), sin sesión. Ficha: docs/modulos/4-errores.md

use App\Http\Controllers\Sistema\ErrorController;
use Illuminate\Support\Facades\Route;

$metodos = ['GET', 'HEAD', 'POST'];
Route::match($metodos, 'error404', [ErrorController::class, 'error404']);
Route::match($metodos, 'error500', [ErrorController::class, 'error500']);
Route::match($metodos, 'mantenimiento', [ErrorController::class, 'mantenimiento']);
