<?php

// Ola 2 · Impresiones y QR. Ficha: docs/modulos/2-impresiones.md
// Los PDF (FPDF) siguen en CodeIgniter mientras no se apruebe la librería en Laravel.

use App\Http\Controllers\Informes\ContratosVencidosFechasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'contratos_vencidos_fechas', ContratosVencidosFechasController::class)->middleware('ci.permiso:37');
});
