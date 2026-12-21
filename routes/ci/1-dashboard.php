<?php

// Ola 1 · Tablero (dashboard/C_Dashboard). Ficha: docs/modulos/1-dashboard.md

use App\Http\Controllers\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'dashboard', [DashboardController::class, 'pagina']);
    // CodeIgniter: $route['dashboard/estadisticas']['get'] (otro método no encuentra la ruta: 404)
    Route::get('dashboard/estadisticas', [DashboardController::class, 'estadisticas']);
});
