<?php

// Ola 4 · Renovaciones: pantallas (9, 10, 11), botón Renovar de Consultas y guardar_renovacion.
// Ficha: docs/modulos/4-renovaciones.md

use App\Http\Controllers\Compras\DescuentoGraciaController;
use App\Http\Controllers\Compras\RenovacionesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach (['renovacion_compras' => [1, 9], 'renovacion_compras_mayores' => [3, 10], 'renovacion_compras_vehiculos' => [4, 11]] as $ruta => [$tipo, $permiso]) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [RenovacionesController::class, 'pantalla'])->defaults('tipo', $tipo)->middleware('ci.permiso:'.$permiso);
    }
    // WCD-REN-001: búsqueda, liquidación e historial para la pantalla (JSON, solo lectura)
    Route::get('renovacion_buscar', [RenovacionesController::class, 'buscar'])->middleware('ci.permiso:9,10,11');
    Route::get('renovacion_liquidar', [RenovacionesController::class, 'liquidar'])->middleware('ci.permiso:9,10,11');
    Route::get('renovacion_resultado', [RenovacionesController::class, 'resultado'])->middleware('ci.permiso:9,10,11'); // WCD-UX-026
    // WCD-FIN-019: descuento por días de gracia (no existe en CodeIgniter)
    Route::get('renovacion_gracia', [DescuentoGraciaController::class, 'estado'])->middleware('ci.permiso:9,10,11');
    Route::post('renovacion_gracia_pedir', [DescuentoGraciaController::class, 'pedir'])->middleware('ci.permiso:9,10,11');
    // El permiso depende del tipo de compra recibido (verificarPermisoBoton): lo revisa el controlador
    Route::match(['GET', 'HEAD', 'POST'], 'renovar_compras', [RenovacionesController::class, 'renovar']);
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_renovacion', [RenovacionesController::class, 'guardar'])->middleware('ci.permiso:9,10,11');
});
