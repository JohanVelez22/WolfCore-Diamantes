<?php

// Campana de notificaciones de la barra superior (misc/C_Notificaciones). Antes de esto, Laravel solo daba 404 si se
// abría sin el proxy (auditoría 2026-12-22).

use App\Http\Controllers\Sistema\NotificacionesController;
use Illuminate\Support\Facades\Route;

// CodeIgniter: $route['notificaciones']['get']
Route::middleware('ci.sesion')->get('notificaciones', [NotificacionesController::class, 'index']);
