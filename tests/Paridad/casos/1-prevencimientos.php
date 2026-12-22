<?php

// Ola 1 · Gerencia › Pre-vencimientos (docs/modulos/1-prevencimientos.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 116 y los tres tipos; el cajero no tiene 116 (sesión aparte). "ms" cambia en cada petición.

$sinTiempo = ['normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];
$datos = fn (array $q): array => ['ruta' => 'prevencimientos_datos', 'ajax' => true, 'datos' => $q] + $sinTiempo;

$aviso = fn (mixed $compra, array $extra = []): array => ['ruta' => 'prevencimientos_aviso', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['compra' => $compra]] + $extra;

return [
    // prevencimientos_aviso (WCD-FEAT-062): solo arma el texto; no envía nada
    'aviso_vencido' => $aviso('649655'),
    'aviso_mayores' => $aviso('643933'),
    'aviso_vence_hoy' => $aviso('647967'),
    'aviso_vencio_ayer' => $aviso('617933'),
    'aviso_alerta' => $aviso('652347'),
    'aviso_preventivo' => $aviso('654112'),
    'aviso_no_vigente' => $aviso('504984'),
    'aviso_tipo_no_permitido' => $aviso('95506'),
    'aviso_otro_negocio' => $aviso('499785'),
    'aviso_sin_compra' => ['ruta' => 'prevencimientos_aviso', 'metodo' => 'POST', 'ajax' => true],
    'aviso_compra_texto' => $aviso('abc'),
    'aviso_sin_ajax' => $aviso('649655', ['ajax' => false]),
    'aviso_por_get' => ['ruta' => 'prevencimientos_aviso', 'ajax' => true, 'datos' => ['compra' => '649655']],
    'aviso_cajero_negado' => $aviso('649655', ['usuario' => 'cajero_prevencimientos']),
    'aviso_sin_sesion' => $aviso('649655', ['usuario' => 'ninguno']),
    'pantalla' => ['ruta' => 'prevencimientos'],
    'pantalla_cajero_negado' => ['ruta' => 'prevencimientos', 'usuario' => 'cajero_prevencimientos'],
    'pantalla_sin_sesion' => ['ruta' => 'prevencimientos', 'usuario' => 'ninguno'],
    'datos_por_defecto' => $datos([]),
    'datos_sin_vencidos' => $datos(['vencidos' => '0']),
    'datos_un_anio' => $datos(['vencidos' => '365']),
    'datos_tope' => $datos(['vencidos' => '99999']),
    'datos_negativo' => $datos(['vencidos' => '-5']),
    'datos_texto' => $datos(['vencidos' => 'abc']),
    'datos_sin_ajax' => ['ruta' => 'prevencimientos_datos'],
    'datos_cajero_negado' => ['ruta' => 'prevencimientos_datos', 'ajax' => true, 'usuario' => 'cajero_prevencimientos'],
];
