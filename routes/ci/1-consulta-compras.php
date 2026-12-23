<?php

// Ola 1 · Consultas › Compras (permisos 52–56). Ficha: docs/modulos/1-consulta-compras.md

use App\Http\Controllers\Compras\ConsultaComprasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    $metodos = ['GET', 'HEAD', 'POST'];
    Route::match($metodos, 'consulta_compras', [ConsultaComprasController::class, 'vigentes'])->middleware('ci.permiso:52');
    Route::match($metodos, 'consulta_compras_mayores', [ConsultaComprasController::class, 'mayores'])->middleware('ci.permiso:53');
    Route::match($metodos, 'consulta_compras_vehiculos', [ConsultaComprasController::class, 'vehiculos'])->middleware('ci.permiso:54');
    // WCD-CON-001: búsqueda y ficha del contrato (JSON, solo lectura); el controlador revisa el tipo y la sede
    Route::get('contrato_buscar', [ConsultaComprasController::class, 'buscarContrato'])->middleware('ci.permiso:52,53,54');
    Route::get('contrato_ficha', [ConsultaComprasController::class, 'fichaContrato'])->middleware('ci.permiso:52,53,54');
    Route::match($metodos, 'consulta_compras_almacen', [ConsultaComprasController::class, 'almacen'])->middleware('ci.permiso:55');
    Route::match($metodos, 'consulta_compras_almacen_mayores', [ConsultaComprasController::class, 'almacenMayores'])->middleware('ci.permiso:56');
});
