<?php

// Ola 3 · Administración › Usuarios (permiso 71). Ficha: docs/modulos/3-usuarios.md

use App\Http\Controllers\Parametrizacion\UsuariosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:71'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'usuarios', [UsuariosController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'crear_usuarios', [UsuariosController::class, 'crear']);
    Route::match(['GET', 'HEAD', 'POST'], 'editar_usuario', [UsuariosController::class, 'editar']);
    Route::match(['GET', 'HEAD', 'POST'], 'editar_password', [UsuariosController::class, 'editarPassword']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_usuario', [UsuariosController::class, 'actualizar']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_password', [UsuariosController::class, 'actualizarPassword']);
    Route::match(['GET', 'HEAD', 'POST'], 'habilitar_usuario', [UsuariosController::class, 'habilitar']);
    Route::match(['GET', 'HEAD', 'POST'], 'deshabilitar_usuario', [UsuariosController::class, 'deshabilitar']);
    Route::match(['GET', 'HEAD', 'POST'], 'codificar_password', [UsuariosController::class, 'codificarPassword']);
    Route::match(['GET', 'HEAD', 'POST'], 'desbloquear_usuario', [UsuariosController::class, 'desbloquear']);
});
