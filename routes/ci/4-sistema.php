<?php

// Herramientas › Copias de Seguridad (permiso 100) y Estado del Sistema (101), en solo lectura. Ficha:
// docs/modulos/4-sistema.md. Las acciones de respaldos (crear, verificar, descargar, eliminar, conservar, retención,
// restaurar en una base de verificación y borrarla) y las tareas programadas siguen en CodeIgniter.

use App\Http\Controllers\Sistema\EstadoSistemaController;
use App\Http\Controllers\Sistema\RespaldosController;
use Illuminate\Support\Facades\Route;

$metodos = ['GET', 'HEAD', 'POST'];
Route::middleware(['ci.sesion', 'ci.permiso:100'])->group(function () use ($metodos) {
    Route::match($metodos, 'respaldos', [RespaldosController::class, 'index']);
    Route::match($metodos, 'respaldos_lista', [RespaldosController::class, 'lista']);
});
Route::match($metodos, 'estado_sistema', [EstadoSistemaController::class, 'index'])->middleware(['ci.sesion', 'ci.permiso:101']);
