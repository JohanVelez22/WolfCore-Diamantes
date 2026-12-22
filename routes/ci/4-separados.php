<?php

// Ola 4 · Separados y abonos de compra directa (compras/C_SepararCompras): pantallas de separar (20, 21) y abonar
// (23, 24), botones Separar y Abonar de Consultas, guardar_separado, guardar_abono y la cancelación AJAX del botón de
// Consulta Compra Directa (55, 56). Ficha: docs/modulos/4-separados.md

use App\Http\Controllers\Compras\SeparadosController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach (['separar_compras_almacen' => 20, 'separar_compras_almacen_mayores' => 21, 'abonar_compras_almacen' => 23,
        'abono_compras_almacen' => 23, 'abonar_compras_almacen_mayores' => 24] as $ruta => $permiso) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [SeparadosController::class, 'pantalla'])->defaults('ruta', $ruta)->middleware('ci.permiso:'.$permiso);
    }
    // El permiso depende del tipo de compra recibido (verificarPermisoBoton): lo revisa el controlador
    Route::match(['GET', 'HEAD', 'POST'], 'separar_compras', [SeparadosController::class, 'desdeConsulta'])->defaults('operacion', 'separar');
    Route::match(['GET', 'HEAD', 'POST'], 'abonar_compras', [SeparadosController::class, 'desdeConsulta'])->defaults('operacion', 'abonar');
    // El gancho Fecha_operacion de CodeIgniter corre antes del método (y de su revisión de permisos)
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_separado', [SeparadosController::class, 'separar'])
        ->middleware(['ci.fecha_operacion:fechaSeparado', 'ci.permiso:9,20,21']);
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_abono', [SeparadosController::class, 'abonar'])
        ->middleware(['ci.fecha_operacion:fechaAbono', 'ci.permiso:9,23,24']);
    Route::match(['GET', 'HEAD', 'POST'], 'compras/C_SepararCompras/cancelarSeparados', [SeparadosController::class, 'cancelar'])
        ->middleware('ci.permiso:55,56');
});
