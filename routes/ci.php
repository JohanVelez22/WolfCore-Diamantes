<?php

/*
|--------------------------------------------------------------------------
| Rutas migradas desde CodeIgniter
|--------------------------------------------------------------------------
| Mismas URL que application/config/routes.php. CodeIgniter acepta cualquier método en sus rutas, así que
| aquí se aceptan GET, HEAD y POST (los únicos con los que CodeIgniter recibe datos de formulario: así un PUT
| con cuerpo no puede llegar sin la verificación CSRF, que solo aplica al POST real). Una ruta solo pasa a Laravel en
| Nginx cuando su paridad está verificada (docs/PARIDAD.md).
*/

use App\Http\Controllers\Acceso\IngresoController;
use App\Http\Controllers\Informes\AcumuladoUsuarioController;
use Illuminate\Support\Facades\Route;

// Ola 0: inicio y cierre de sesión (C_Login)
Route::match(['GET', 'HEAD', 'POST'], 'iniciar_sesion', [IngresoController::class, 'ingresar']);
Route::match(['GET', 'HEAD', 'POST'], 'misc/C_Login', [IngresoController::class, 'ingresar']);
Route::match(['GET', 'HEAD', 'POST'], 'cerrar_sesion', [IngresoController::class, 'salir']);
Route::match(['GET', 'HEAD', 'POST'], 'misc/C_Login/cerrarSesion', [IngresoController::class, 'salir']);

// Ola 1 (piloto): Informes › Acumulado por usuario, permiso 85
Route::middleware(['ci.sesion', 'ci.permiso:acumulado_usuario'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'acumulado_usuario', [AcumuladoUsuarioController::class, 'formulario']);
    Route::match(['GET', 'HEAD', 'POST'], 'informe_usuarios', [AcumuladoUsuarioController::class, 'informe']);
});
