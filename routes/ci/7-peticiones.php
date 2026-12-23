<?php

// WCD-REQ-001 · Bandeja de peticiones con aprobación del administrador (no existe en CodeIgniter).
// Apagada con WOLFCORE_PETICIONES=0 (por defecto). Ficha: docs/modulos/7-avisos-peticiones.md

use App\Http\Controllers\Peticiones\PeticionesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::get('peticiones', [PeticionesController::class, 'pantalla']);
    Route::post('peticiones/crear', [PeticionesController::class, 'crear']);
    Route::post('peticiones/aprobar', [PeticionesController::class, 'aprobar']);
    Route::post('peticiones/rechazar', [PeticionesController::class, 'rechazar']);
});
