<?php

// Ola 1 · Tablero (dashboard/C_Dashboard). Ficha: docs/modulos/1-dashboard.md

use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\InterfazController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'dashboard', [DashboardController::class, 'pagina']);
    // CodeIgniter: $route['dashboard/estadisticas']['get'] (otro método no encuentra la ruta: 404)
    Route::get('dashboard/estadisticas', [DashboardController::class, 'estadisticas']);
    // WCD-UI-002: vista previa del diseño nuevo (solo Laravel)
    Route::get('interfaz_nueva', [InterfazController::class, 'activar']);
    Route::get('interfaz_actual', [InterfazController::class, 'desactivar']);
});
