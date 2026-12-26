<?php

// Ola 4 · Contratos: formularios de compra (3–7, 35, 36), guardar_compras, precontratos y cliente por AJAX.
// Ficha: docs/modulos/4-contratos.md

use App\Http\Controllers\Compras\ComprasController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->group(function () {
    foreach ([
        'compras' => 3, 'compras_mayores' => 4, 'compras_vehiculos' => 5, 'compras_almacen' => 6, 'compras_almacen_mayores' => 7,
        'vencidas_compras_almacen' => 35, 'vencidas_compras_almacen_mayores' => 36,
    ] as $ruta => $permiso) {
        Route::match(['GET', 'HEAD', 'POST'], $ruta, [ComprasController::class, 'pantalla'])->defaults('ruta', $ruta)->middleware('ci.permiso:'.$permiso);
    }
    Route::match(['GET', 'HEAD', 'POST'], 'guardar_compras', [ComprasController::class, 'guardar'])->middleware('ci.permiso:3,4,5,6,7,35,36');
    // Mismos permisos que Compras (verificarAlgunPermiso 3–7)
    Route::middleware('ci.permiso:3,4,5,6,7')->group(function () {
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_Compras/compraTemporal', [ComprasController::class, 'compraTemporal']);
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_Compras/listarPreContrato', [ComprasController::class, 'listarPrecontrato']);
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_Compras/listadoPreContratos', [ComprasController::class, 'listadoPrecontratos']);
        // Solo de WolfCore: lista de precontratos y aprobación de contratos de valor alto (WCD-CON-002, WCD-FIN-015)
        Route::get('precontratos_lista', [ComprasController::class, 'listaPrecontratos']);
        Route::get('contrato_alto', [ComprasController::class, 'estadoAprobacion']);
        Route::post('contrato_alto_pedir', [ComprasController::class, 'pedirAprobacion']);
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_Compras/eliminarPreContrato', [ComprasController::class, 'eliminarPrecontrato']);
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_GuardarCompras/crearPersonaPreContrato', [ComprasController::class, 'crearPersona']);
        Route::match(['GET', 'HEAD', 'POST'], 'compras/C_GuardarCompras/actualizarDatosCliente', [ComprasController::class, 'actualizarCliente']);
    });
});
