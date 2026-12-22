<?php

// Ola 4 · Movimientos de caja: Ingresos (26), Egresos (27), Movimientos M (28), guardar y catálogos AJAX.
// Ficha: docs/modulos/4-movimientos.md

use App\Http\Controllers\Movimientos\CierreCajaController;
use App\Http\Controllers\Movimientos\ModificarMovimientosController;
use App\Http\Controllers\Movimientos\MovimientosController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'ingresos', [MovimientosController::class, 'ingresos'])->middleware('ci.permiso:26');
    Route::match(['GET', 'HEAD', 'POST'], 'egresos', [MovimientosController::class, 'egresos'])->middleware('ci.permiso:27');
    Route::match(['GET', 'HEAD', 'POST'], 'movimientos_m', [MovimientosController::class, 'mayores'])->middleware('ci.permiso:28');
    // Fecha_operacion de CodeIgniter corre después del constructor (que exige uno de los tres permisos)
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_movimientos', [MovimientosController::class, 'guardar'])
        ->middleware(['ci.permiso:26,27,28', 'ci.fecha_operacion:Fecha_Movimiento']);
    Route::match(['GET', 'HEAD', 'POST'], 'obtener_movimientos', [MovimientosController::class, 'conceptos'])->middleware('ci.operativo');
    foreach (['obtener_negocios_ingreso', 'obtener_negocios_egreso', 'obtener_ingreso_mi_negocio', 'obtener_egreso_mi_negocio'] as $ruta) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [MovimientosController::class, 'negocios'])->middleware('ci.operativo');
    }
});

// Modificar > Movimientos (105; el constructor de CodeIgniter exige el permiso en todos los métodos)
Route::middleware(['ci.sesion', 'ci.permiso:105'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_movimientos', [ModificarMovimientosController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_movimientos_buscar', [ModificarMovimientosController::class, 'buscar']);
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_movimientos_detalle', [ModificarMovimientosController::class, 'detalle']);
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_movimientos_tercero', [ModificarMovimientosController::class, 'tercero']);
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_movimientos_guardar', [ModificarMovimientosController::class, 'guardar']);
});

// Cierre de Caja (106; reabrir y autorizar compras sin fotos: 108, se revisa en el controlador)
Route::middleware(['ci.sesion', 'ci.permiso:106'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'cierre_caja', [CierreCajaController::class, 'index']);
    Route::match(['GET', 'HEAD', 'POST'], 'cierre_caja_guardar', [CierreCajaController::class, 'guardar']);
    Route::match(['GET', 'HEAD', 'POST'], 'cierre_caja_reabrir', [CierreCajaController::class, 'reabrir']);
    Route::match(['GET', 'HEAD', 'POST'], 'cierre_caja_imprimir', [CierreCajaController::class, 'imprimir']);
});
