<?php

// Ola 1 · Informes › Caja (docs/modulos/1-informe-caja.md). Formato de cada caso: tests/Paridad/paridad.php.
// 'informe' = administrador de prueba con perfil de mayores (permisos 5 y 58); 'cajero' = perfil estándar (58 sin 5).

$dia = '2026-12-18';
$desde = '2026-12-01';
$hasta = '2026-12-19';
$casos = [
    'formulario_admin' => ['ruta' => 'operaciones_diarias'],
    'formulario_cajero' => ['ruta' => 'operaciones_diarias', 'usuario' => 'cajero'],
    'formulario_sin_sesion' => ['ruta' => 'operaciones_diarias', 'usuario' => 'ninguno'],
    'cajero_pide_mayor_recibe_menor' => ['ruta' => 'informe_caja', 'metodo' => 'POST', 'usuario' => 'cajero', 'datos' => ['cajaDiaria' => 'acumulado', 'tipoInforme' => '5', 'fechaDesde' => $desde, 'fechaHasta' => $hasta]],
];
foreach (['1' => 'menor', '5' => 'mayor'] as $tipo => $nombre) {
    $casos["detallada_$nombre"] = ['ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => 'detallada', 'tipoInforme' => $tipo, 'fechaDesde' => $dia]];
    foreach (['acumulado', 'acumuladoFechas', 'detalladoGramo'] as $informe) {
        $casos["{$informe}_$nombre"] = ['ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => $informe, 'tipoInforme' => $tipo, 'fechaDesde' => $desde, 'fechaHasta' => $hasta]];
    }
    foreach ([1 => 'renovaciones', 2 => 'retroventas', 3 => 'ventas', 4 => 'recibidos', 5 => 'ingresos', 6 => 'egresos'] as $operacion => $etiqueta) {
        $casos["operacion_{$etiqueta}_$nombre"] = ['ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => 'cajaOperaciones', 'operacionTipo' => (string) $operacion, 'tipoInforme' => $tipo, 'fechaDesde' => $desde, 'fechaHasta' => $hasta]];
    }
}
// Al final y con una sesión aparte del cajero ('cajero_avisos_caja'): los rechazos dejan un aviso (flash) en la sesión, que la siguiente
// pantalla mostraría solo en la aplicación que la pida primero.
$casos += [
    'informe_por_get_vuelve' => ['usuario' => 'cajero_avisos_caja', 'ruta' => 'informe_caja'],
    'sin_tipo_vuelve' => ['usuario' => 'cajero_avisos_caja', 'ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['fechaDesde' => $dia]],
    'tipo_invalido_vuelve' => ['usuario' => 'cajero_avisos_caja', 'ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => 'otro', 'fechaDesde' => $dia]],
    'fecha_invalida_vuelve' => ['usuario' => 'cajero_avisos_caja', 'ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => 'acumulado', 'fechaDesde' => '2026-02-31', 'fechaHasta' => $hasta]],
    'operacion_invalida_vuelve' => ['usuario' => 'cajero_avisos_caja', 'ruta' => 'informe_caja', 'metodo' => 'POST', 'datos' => ['cajaDiaria' => 'cajaOperaciones', 'operacionTipo' => '9', 'fechaDesde' => $desde, 'fechaHasta' => $hasta]],
];

return $casos;
