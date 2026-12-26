<?php

// Herramientas › Copias de Seguridad (permiso 100) y Estado del Sistema (101), en solo lectura. Ficha:
// docs/modulos/4-sistema.md. Pantalla, lista, conservar, descargar, crear, verificar, eliminar, retención, restaurar en
// una base de verificación y borrarla están en Laravel (WCD-FEAT-064); las tareas programadas siguen en CodeIgniter.

use App\Http\Controllers\Sistema\EstadoSistemaController;
use App\Http\Controllers\Sistema\RespaldosController;
use Illuminate\Support\Facades\Route;

$metodos = ['GET', 'HEAD', 'POST'];
Route::middleware(['ci.sesion', 'ci.permiso:100'])->group(function () use ($metodos) {
    Route::match($metodos, 'respaldos', [RespaldosController::class, 'index']);
    Route::match($metodos, 'respaldos_lista', [RespaldosController::class, 'lista']);
    Route::match($metodos, 'respaldos_conservar', [RespaldosController::class, 'conservar']);
    Route::match($metodos, 'respaldos_descargar', [RespaldosController::class, 'descargar']);
    // R-010 (no existen en CodeIgniter): el dueño da y quita el permiso de descargar
    Route::post('respaldos_autorizar', [RespaldosController::class, 'autorizar']);
    Route::post('respaldos_desautorizar', [RespaldosController::class, 'desautorizar']);
    Route::match($metodos, 'respaldos_crear', [RespaldosController::class, 'crear']);
    Route::match($metodos, 'respaldos_verificar', [RespaldosController::class, 'verificar']);
    Route::match($metodos, 'respaldos_eliminar', [RespaldosController::class, 'eliminar']);
    Route::match($metodos, 'respaldos_retencion', [RespaldosController::class, 'retencion']);
    Route::match($metodos, 'respaldos_restaurar', [RespaldosController::class, 'restaurar']);
    Route::match($metodos, 'respaldos_borrar_base', [RespaldosController::class, 'borrarBase']);
});
Route::match($metodos, 'estado_sistema', [EstadoSistemaController::class, 'index'])->middleware(['ci.sesion', 'ci.permiso:101']);
