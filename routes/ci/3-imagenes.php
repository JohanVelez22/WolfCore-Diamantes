<?php

// Ola 3 · Imágenes de las compras (imagenes/C_Imagenes): subir fotos, QR para subirlas desde el celular, contar y ver.
// Solo exigen sesión; subir y el QR, además, un permiso operativo. Ficha: docs/modulos/3-imagenes.md

use App\Http\Controllers\Imagenes\ImagenesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'subir_imagenes', [ImagenesController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes', [ImagenesController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes/index', [ImagenesController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes/contar', [ImagenesController::class, 'contar']);
    Route::match(['GET', 'HEAD'], 'foto_compra', [ImagenesController::class, 'foto']);
    Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes/foto', [ImagenesController::class, 'foto']);
    Route::middleware('ci.operativo')->group(function () {
        Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes/subirImagen', [ImagenesController::class, 'subir']);
        Route::match(['GET', 'HEAD', 'POST'], 'imagenes/C_Imagenes/qrImagen', [ImagenesController::class, 'qr']);
    });
});
