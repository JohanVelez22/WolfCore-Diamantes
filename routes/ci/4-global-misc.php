<?php

// Ola 4 · Consultas AJAX compartidas y cambio de negocio y de fecha (misc/C_GlobalMisc). Todas piden sesión; las de datos
// de clientes y contratos, además, un permiso operativo (V-17). Ficha: docs/modulos/4-global-misc.md

use App\Http\Controllers\Misc\GlobalMiscController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    $metodos = ['GET', 'HEAD', 'POST'];
    Route::match($metodos, 'consultar_estado_cliente', [GlobalMiscController::class, 'estados']);
    Route::match($metodos, 'consultar_ciudad_cliente', [GlobalMiscController::class, 'ciudadesCliente']);
    Route::match($metodos, 'consultar_ciudad', [GlobalMiscController::class, 'ciudades']);
    Route::match($metodos, 'consultar_grupo', [GlobalMiscController::class, 'grupos']);
    Route::match($metodos, 'consultar_subgrupo', [GlobalMiscController::class, 'subgrupos']);
    Route::match($metodos, 'cambiar_negocio', [GlobalMiscController::class, 'cambiarNegocio']);
    Route::match($metodos, 'misc/C_GlobalMisc/cambiarFecha', [GlobalMiscController::class, 'cambiarFecha']);
    // WCD-UX-040: interruptor «M» de la barra superior (solo Laravel)
    Route::post('ver_mayores', [GlobalMiscController::class, 'verMayores']);
    Route::middleware('ci.operativo')->group(function () use ($metodos) {
        Route::match($metodos, 'consultarCliente', [GlobalMiscController::class, 'cliente']);
        Route::match($metodos, 'consultarInformacionCompras', [GlobalMiscController::class, 'comprasCliente']);
        Route::match($metodos, 'consultarInformacionRetiros', [GlobalMiscController::class, 'retirosCliente']);
        Route::match($metodos, 'misc/C_GlobalMisc/consultarNumeroCompra', [GlobalMiscController::class, 'numeroCompra']);
    });
});
