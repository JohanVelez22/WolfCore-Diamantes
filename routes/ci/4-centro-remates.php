<?php

// WCD-REQ-011 · Centro de Remates (no existe en CodeIgniter). Ficha: docs/modulos/4-centro-remates.md

use App\Http\Controllers\Remates\CentroRematesController;
use App\Http\Controllers\Remates\SeguimientoRematesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['ci.sesion', 'ci.permiso:160'])->group(function () {
    Route::get('centro_remates', [CentroRematesController::class, 'pantalla']);
    Route::get('centro_remates_datos', [CentroRematesController::class, 'datos']);
    Route::get('centro_remates_contrato', [CentroRematesController::class, 'contrato']);
    Route::post('centro_remates_resumen', [CentroRematesController::class, 'resumen']);
    Route::post('centro_remates_preparar', [CentroRematesController::class, 'preparar']);
    Route::post('centro_remates_aplazar', [CentroRematesController::class, 'aplazar']);
    Route::post('centro_remates_incluir', [CentroRematesController::class, 'incluir']);
    Route::post('centro_remates_borrador', [CentroRematesController::class, 'borrador']);
});
Route::middleware(['ci.sesion', 'ci.permiso:168'])->group(function () {
    Route::post('centro_remates_confirmar', [CentroRematesController::class, 'confirmar']);
    Route::post('centro_remates_autorizar', [CentroRematesController::class, 'autorizar']);
    Route::post('centro_remates_cancelar', [CentroRematesController::class, 'cancelar']);
});
foreach (['remates_aplazamientos' => ['aplazamientos', 161], 'remates_promesas' => ['promesas', 162], 'remates_articulos' => ['articulos', 164], 'remates_historial' => ['historial', 165], 'remates_acta' => ['acta', '164,165,166,168'],
    'remates_informes' => ['informes', 166], 'remates_configuracion' => ['configuracion', 167]] as $ruta => [$metodo, $permiso]) {
    Route::get($ruta, [SeguimientoRematesController::class, $metodo])->middleware(['ci.sesion', 'ci.permiso:'.$permiso]);
}
Route::get('libro_remate_mayores', [SeguimientoRematesController::class, 'libro'])->middleware(['ci.sesion', 'ci.permiso:36,56']); // WCD-REQ-019
Route::get('remates_pendientes', [CentroRematesController::class, 'pendientes'])->middleware(['ci.sesion', 'ci.permiso:163']);
Route::post('remates_comprar', [SeguimientoRematesController::class, 'comprar'])->middleware(['ci.sesion', 'ci.permiso:35,170']); // 170: solo esta compra (WCD-REQ-015)
Route::middleware(['ci.sesion', 'ci.permiso:167'])->group(function () {
    Route::post('remates_motivo', [SeguimientoRematesController::class, 'motivo']);
    Route::post('remates_calendario', [SeguimientoRematesController::class, 'calendario']);
    Route::post('remates_regla', [SeguimientoRematesController::class, 'regla']);
});
