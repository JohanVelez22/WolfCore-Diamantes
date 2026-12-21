<?php

// Ola 1 · Informes › Inventario (docs/modulos/1-inventario.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 60–64; el cajero 60 y 63. Los casos que dejan un aviso en la sesión
// (rangos, fechas o tipo inválidos) van al final con una sesión aparte del cajero ('cajero_avisos'), y los
// accesos negados con 'cajero_negado': el aviso saldría en la página siguiente. Cada caso pide primero a
// CodeIgniter y luego a Laravel con la misma sesión, así que la página que muestra el aviso no se puede comparar
// aquí: el aviso de cada uno se prueba en tests/Feature/Informes/InventarioTest.php.

$post = fn (array $datos, string $usuario = 'informe') => ['ruta' => 'inventario_detallado', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario];
// Compra directa por contrato: la vista original lee columnas que no existen (H-06). CodeIgniter en desarrollo pinta
// un aviso de PHP por fila; en producción no se ven. Se quitan esos avisos antes de comparar.
$sinAvisosPhp = ['normalizar' => ['#<div style="border:1px solid \#990000;.*?</div>#s' => '']];
$contratos = ['tipoInventario' => '1', 'tipoCompras' => '1'];
$almacen = ['tipoInventario' => '2', 'tipoCompras' => '2'];

$casos = [];
foreach (['inventario_con_restriccion', 'inventario_con_restriccion_mayor', 'inventario_con_restriccion_vehiculos', 'inventario_directa', 'inventario_directa_mayor'] as $ruta) {
    $casos["form_{$ruta}"] = ['ruta' => $ruta];
}
$casos['form_vigente_cajero'] = ['ruta' => 'inventario_con_restriccion', 'usuario' => 'cajero'];
$casos['form_almacen_cajero'] = ['ruta' => 'inventario_directa', 'usuario' => 'cajero'];
$casos['form_mayor_cajero_negado'] = ['ruta' => 'inventario_con_restriccion_mayor', 'usuario' => 'cajero_negado'];
$casos['form_sin_sesion'] = ['ruta' => 'inventario_con_restriccion', 'usuario' => 'ninguno'];

$casos += [
    'oro_por_contrato' => $post($contratos + ['opcionInventario' => 'oro']),
    'oro_por_articulo_fecha_gramos' => $post($contratos + ['opcionInventario' => 'oro', 'opcionDescripcion' => '1', 'opcionFechas' => '2', 'fechaLimite' => '2026-12-19', 'grMayor' => '10']),
    'joye_por_articulo_precio_minimo' => $post($contratos + ['opcionInventario' => 'joye', 'opcionDescripcion' => '1', 'prMenor' => '100000']),
    'tecno_global' => $post($contratos + ['opcionInventario' => 'tecno', 'informeGlobal' => '3']),
    'electro_rango_fechas' => $post($contratos + ['opcionInventario' => 'electro', 'opcionFechas' => '1', 'fechaDesde' => '2026-12-01', 'fechaHasta' => '2026-12-19']),
    'tools_plazo' => $post($contratos + ['opcionInventario' => 'tools', 'opcionPlazo' => '1', 'Plazo' => '4']),
    'bici_sobrecosto' => $post($contratos + ['opcionInventario' => 'bici', 'sobrecosto' => '1']),
    'otros_por_articulo_venta' => $post($contratos + ['opcionInventario' => 'otros', 'opcionDescripcion' => '1', 'prMayor1' => '300000']),
    'grupo_subgrupo' => $post($contratos + ['opcionInventario' => 'grupo', 'Subgrupo_Articulo' => '5']),
    'mayores_todo' => $post(['tipoInventario' => '1', 'tipoCompras' => '3', 'opcionInventario' => 'todo']),
    'vehiculos_por_articulo' => $post(['tipoInventario' => '1', 'tipoCompras' => '4', 'opcionInventario' => 'vehiculos', 'opcionDescripcion' => '1']),
    'vehiculos_por_contrato_global' => $post(['tipoInventario' => '1', 'tipoCompras' => '4', 'opcionInventario' => 'vehiculos', 'informeGlobal' => '3']),
    'almacen_todo' => $post($almacen + ['opcionInventario' => 'todo']) + $sinAvisosPhp,
    'almacen_separados' => $post($almacen + ['opcionInventario' => 'todo', 'estadoArticulos' => '5']),
    'almacen_para_venta_articulo' => $post($almacen + ['opcionInventario' => 'oro', 'estadoArticulos' => '3', 'opcionDescripcion' => '1', 'opcionFechas' => '2', 'fechaLimite' => '2026-11-30']),
    'almacen_mayor_global' => $post(['tipoInventario' => '2', 'tipoCompras' => '5', 'opcionInventario' => 'todo', 'informeGlobal' => '3']) + $sinAvisosPhp,
    'cajero_almacen' => $post($almacen + ['opcionInventario' => 'electro'], 'cajero'),
    'sin_datos' => $post([]),
    'acumulado_vigentes' => ['ruta' => 'inventario_acumulado', 'metodo' => 'POST', 'datos' => ['tipoInventario' => '1', 'tipoAcumulado' => '1']],
    'acumulado_mayores_fecha' => ['ruta' => 'inventario_acumulado', 'metodo' => 'POST', 'datos' => ['tipoInventario' => '1', 'tipoAcumulado' => '3', 'fechaAcumulado' => '2026-10-31']],
    'acumulado_almacen_global' => ['ruta' => 'inventario_acumulado', 'metodo' => 'POST', 'datos' => ['tipoInventario' => '2', 'tipoAcumulado' => '2', 'informeGlobal' => '3']],
    'acumulado_sin_tipo' => ['ruta' => 'inventario_acumulado', 'metodo' => 'POST', 'datos' => ['tipoInventario' => '1']],
    'detallado_sin_sesion' => ['ruta' => 'inventario_detallado', 'metodo' => 'POST', 'datos' => $contratos + ['opcionInventario' => 'oro'], 'usuario' => 'ninguno'],
    // Con aviso en la sesión (al final, sesión aparte)
    'mayores_negado_cajero' => $post(['tipoInventario' => '1', 'tipoCompras' => '3', 'opcionInventario' => 'oro'], 'cajero_negado'),
    'rango_valido_deja_aviso' => $post($contratos + ['opcionInventario' => 'oro', 'opcionDescripcion' => '1', 'prMenor' => '100000', 'prMayor' => '900000'], 'cajero_avisos'),
    'rango_invertido' => $post($contratos + ['opcionInventario' => 'oro', 'opcionDescripcion' => '1', 'prMenor' => '900000', 'prMayor' => '100000'], 'cajero_avisos'),
    'fecha_invalida' => $post($contratos + ['opcionInventario' => 'oro', 'opcionFechas' => '2', 'fechaLimite' => '2026-02-31'], 'cajero_avisos'),
    'tipo_invalido' => $post(['tipoInventario' => '1', 'tipoCompras' => '9', 'opcionInventario' => 'oro'], 'cajero_avisos'),
];

return $casos;
