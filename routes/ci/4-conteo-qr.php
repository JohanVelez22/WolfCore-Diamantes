<?php

// WCD-REQ-017 (no existe en CodeIgniter): contar el inventario con el QR de las etiquetas (171) y leer el QR en Venta y
// Separar. Ficha: docs/modulos/9-conteo-qr.md

use App\Http\Controllers\Informes\ConteoQrController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:171'])->group(function () {
    Route::get('conteo_qr', [ConteoQrController::class, 'pantalla']);
    Route::get('conteo_qr_lista', [ConteoQrController::class, 'lista']);
    Route::post('conteo_qr_abrir', [ConteoQrController::class, 'abrir']);
    Route::post('conteo_qr_leer', [ConteoQrController::class, 'leer']);
    Route::post('conteo_qr_terminar', [ConteoQrController::class, 'terminar']);
});
Route::post('qr_articulo', [ConteoQrController::class, 'articulo'])->middleware(['ci.sesion', 'ci.permiso:9,17,18,20,21']);
