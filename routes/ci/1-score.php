<?php

// Ola 1 · Gerencia › Score de Clientes (permiso 115; el chip también con 3-7 o 51-56). Ficha: docs/modulos/1-score.md
// score_exportar (Excel) sigue en CodeIgniter.

use App\Http\Controllers\Gerencia\ScoreController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'score_clientes', [ScoreController::class, 'index'])->middleware('ci.permiso:115');
    Route::match(['GET', 'HEAD'], 'score_lista', [ScoreController::class, 'lista'])->middleware('ci.permiso:115');
    Route::match(['GET', 'HEAD'], 'score_exportar', [ScoreController::class, 'exportar'])->middleware('ci.permiso:115');
    // El permiso lo revisa el controlador después de exigir AJAX (mismo orden que CodeIgniter)
    Route::post('score_recalcular', [ScoreController::class, 'recalcular']);
    Route::match(['GET', 'HEAD'], 'score_cliente', [ScoreController::class, 'cliente'])->middleware('ci.permiso:'.implode(',', ScoreController::PERMISOS_CHIP));
});
