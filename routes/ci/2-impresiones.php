<?php

// Ola 2 · Impresiones y QR. Ficha: docs/modulos/2-impresiones.md
// Los PDF usan la misma FPDF de CodeIgniter (aprobado por el dueño el 2026-12-21; app/Support/Pdf/Terceros).

use App\Http\Controllers\ConsultaQr\InfoContratoController;
use App\Http\Controllers\Imprimibles\DocumentosController;
use App\Http\Controllers\Imprimibles\DuplicadosController;
use App\Http\Controllers\Imprimibles\TiquetesController;
use App\Http\Controllers\Informes\ContratosVencidosFechasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'contratos_vencidos_fechas', ContratosVencidosFechasController::class)->middleware('ci.permiso:37');
    Route::match(['GET', 'HEAD', 'POST'], 'imprimir_contratos_vencidos', [DocumentosController::class, 'contratosVencidos'])->middleware('ci.permiso:37,80');
    Route::middleware('ci.permiso:48')->group(function () {
        Route::match(['GET', 'HEAD', 'POST'], 'duplicados', [DuplicadosController::class, 'index']);
        Route::match(['GET', 'HEAD', 'POST'], 'generar_duplicado', [DuplicadosController::class, 'generar']);
        Route::match(['GET', 'HEAD', 'POST'], 'consultar_operacion_duplicado', [DuplicadosController::class, 'consultar']);
    });
    // Tiquetes POS: solo sesión y un permiso operativo (los abren muchas pantallas por id)
    Route::middleware('ci.operativo')->group(function () {
        Route::match(['GET', 'HEAD', 'POST'], 'facturaPOS', [TiquetesController::class, 'factura']);
        Route::match(['GET', 'HEAD', 'POST'], 'comprobantePOS', [TiquetesController::class, 'comprobante']);
        Route::match(['GET', 'HEAD', 'POST'], 'historialPOS', [TiquetesController::class, 'historial']);
        Route::match(['GET', 'HEAD', 'POST'], 'zeta', [TiquetesController::class, 'zeta']);
        Route::match(['GET', 'HEAD', 'POST'], 'comprobante_ventas', [TiquetesController::class, 'diario']);
        // PDF con la misma FPDF de CodeIgniter
        Route::match(['GET', 'HEAD', 'POST'], 'movimiento', [DocumentosController::class, 'movimiento']);
        Route::match(['GET', 'HEAD', 'POST'], 'imprimir_movimientos', [DocumentosController::class, 'movimiento']);
        Route::match(['GET', 'HEAD', 'POST'], 'contrato', [DocumentosController::class, 'contrato']);
        Route::match(['GET', 'HEAD', 'POST'], 'contrato_vehiculo', [DocumentosController::class, 'contratoVehiculo']);
        Route::match(['GET', 'HEAD', 'POST'], 'estiquer', [DocumentosController::class, 'etiqueta']);
    });
});

// Consulta pública del contrato por QR: sin sesión obligatoria (la sesión compartida guarda compra_id).
Route::match(['GET', 'HEAD', 'POST'], 'consulta_vista_cliente', [InfoContratoController::class, 'vistaCliente']);
Route::match(['GET', 'HEAD', 'POST'], 'consulta_vista_cedula', [InfoContratoController::class, 'vistaCedula']);
Route::match(['GET', 'HEAD', 'POST'], 'i', [InfoContratoController::class, 'etiqueta']);
