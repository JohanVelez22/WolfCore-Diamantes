<?php

// Ola 1 · Gerencia › Oro en Desuso (permiso 119). Ficha: docs/modulos/1-oro-desuso.md
// oro_desuso_retirar (escritura) y oro_desuso_exportar siguen en CodeIgniter.

use App\Http\Controllers\Gerencia\OroDesusoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:119'])->group(function () {
    Route::match(['GET', 'HEAD', 'POST'], 'oro_desuso', [OroDesusoController::class, 'index']);
    Route::match(['GET', 'HEAD'], 'oro_desuso_datos', [OroDesusoController::class, 'datos']);
    Route::match(['GET', 'HEAD'], 'oro_desuso_exportar', [OroDesusoController::class, 'exportar']);
    Route::post('oro_desuso_retirar', [OroDesusoController::class, 'retirar']);
});
