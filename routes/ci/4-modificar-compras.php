<?php

// Ola 4 · Operaciones › Modificar compras y Corregir datos. Ficha: docs/modulos/4-modificar-compras.md

use App\Http\Controllers\Compras\ModificarComprasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach (['modificar_compras' => 43, 'modificar_compras_mayores' => 44, 'modificar_compras_vehiculos' => 45,
        'modificar_compras_almacen' => 46, 'modificar_compras_almacen_mayores' => 47] as $ruta => $permiso) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [ModificarComprasController::class, 'pantalla'])->defaults('ruta', $ruta)
            ->middleware(in_array($permiso, [43, 46], true) ? 'ci.permiso_revision:'.$permiso : 'ci.permiso:'.$permiso);
    }
    Route::match(['GET', 'HEAD', 'POST'], 'compras/C_ModificarCompras/consultarCompras', [ModificarComprasController::class, 'consultar']);
    Route::match(['GET', 'HEAD', 'POST'], 'actualizar_compras', [ModificarComprasController::class, 'guardar'])->middleware('ci.permiso_revision:43,44,45,46,47');
    // WCD-REQ-003: modificar_compras (43) y modificar_compras_almacen (46) admiten el modo revisión: porcentaje y valor mínimo
    Route::match(['GET', 'HEAD', 'POST'], 'modificar_compras_datos', [ModificarComprasController::class, 'datosCorreccion']);
    Route::match(['GET', 'HEAD', 'POST'], 'corregir_datos_compra', [ModificarComprasController::class, 'corregir']);
});
