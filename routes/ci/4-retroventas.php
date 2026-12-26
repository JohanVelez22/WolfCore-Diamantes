<?php

// Ola 4 · Retroventas: pantallas (13, 14, 15) y de vencidos (31, 32, 33), botón Retirar de Consultas,
// guardar_retroventa (con abono a capital) y guardar_retroventa_vencida. El retiro automático de vencidos
// (guardar_retroventa_vencida_auto) sigue en CodeIgniter con Imprimir vencidos. Ficha: docs/modulos/4-retroventas.md

use App\Http\Controllers\Compras\DescuentoRetiroController;
use App\Http\Controllers\Compras\RetroventasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach (['retroventa_compras' => 13, 'retroventa_compras_mayores' => 14, 'retroventa_compras_vehiculos' => 15,
        'vencidos_compras' => 31, 'vencidos_compras_mayores' => 32, 'vencidos_compras_vehiculos' => 33] as $ruta => $permiso) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [RetroventasController::class, 'pantalla'])->defaults('ruta', $ruta)->middleware('ci.permiso:'.$permiso);
    }
    // El permiso depende del tipo de compra recibido (verificarPermisoBoton): lo revisa el controlador
    Route::match(['GET', 'HEAD', 'POST'], 'retirar_compras', [RetroventasController::class, 'retirar']);
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_retroventa', [RetroventasController::class, 'guardar'])->middleware('ci.permiso:9,13,14,15');
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_retroventa_vencida', [RetroventasController::class, 'guardarVencida'])
        ->middleware(['ci.fecha_operacion:fechaRetiro', 'ci.permiso:31,32,33']); // gancho Fecha_operacion (corre antes del método en CI)
    // WCD-FIN-014: descuento que aprueba un administrador (no existe en CodeIgniter)
    Route::match(['GET', 'HEAD'], 'retiro_descuento', [DescuentoRetiroController::class, 'estado'])->middleware('ci.permiso:9,13,14,15');
    Route::post('retiro_descuento_pedir', [DescuentoRetiroController::class, 'pedir'])->middleware('ci.permiso:9,13,14,15');
    // Retiro automático de los vencidos marcados en Imprimir vencidos (permiso 37; CI no le aplica el gancho de fecha)
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_retroventa_vencida_auto', [RetroventasController::class, 'guardarVencidaAutomatica'])->middleware('ci.permiso:37');
});
