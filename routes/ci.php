<?php

/*
|--------------------------------------------------------------------------
| Rutas migradas desde CodeIgniter
|--------------------------------------------------------------------------
| Mismas URL que application/config/routes.php. CodeIgniter acepta cualquier método en sus rutas, así que
| aquí se usa Route::any salvo donde el controlador original exige uno. Una ruta solo pasa a Laravel en
| Nginx cuando su paridad está verificada (docs/PARIDAD.md).
*/

use App\Http\Controllers\Acceso\IngresoController;
use App\Http\Controllers\Informes\AcumuladoUsuarioController;
use Illuminate\Support\Facades\Route;

// Ola 0: inicio y cierre de sesión (C_Login)
Route::any('iniciar_sesion', [IngresoController::class, 'ingresar']);
Route::any('misc/C_Login', [IngresoController::class, 'ingresar']);
Route::any('cerrar_sesion', [IngresoController::class, 'salir']);
Route::any('misc/C_Login/cerrarSesion', [IngresoController::class, 'salir']);

// Ola 1 (piloto): Informes › Acumulado por usuario, permiso 85
Route::middleware(['ci.sesion', 'ci.permiso:acumulado_usuario'])->group(function () {
    Route::any('acumulado_usuario', [AcumuladoUsuarioController::class, 'formulario']);
    Route::any('informe_usuarios', [AcumuladoUsuarioController::class, 'informe']);
});
