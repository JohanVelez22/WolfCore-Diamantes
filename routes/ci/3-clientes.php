<?php

// Ola 3 · Clientes: consulta (51), resumen de contrato, buscador por nombre y Actualizar Clientes (86).
// Ficha: docs/modulos/3-clientes.md

use App\Http\Controllers\Clientes\ClientesController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'consulta_clientes', [ClientesController::class, 'consulta'])->middleware('ci.permiso:51');
    Route::match(['GET', 'HEAD', 'POST'], 'clientes/C_Clientes/consultaClientes', [ClientesController::class, 'consulta'])->middleware('ci.permiso:51'); // la usa diamond.js
    Route::match(['GET', 'HEAD'], 'contrato_resumen', [ClientesController::class, 'resumenContrato'])->middleware('ci.permiso:51');
    Route::match(['GET', 'HEAD', 'POST'], 'clientes/C_Clientes/consultaInfoCliente', [ClientesController::class, 'documentosPorNombre'])->middleware('ci.operativo');
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_clientes', [ClientesController::class, 'actualizar'])->middleware('ci.permiso_revision:86'); // WCD-REQ-003
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_clientes', [ClientesController::class, 'guardar'])->middleware('ci.permiso_revision:86');
});
