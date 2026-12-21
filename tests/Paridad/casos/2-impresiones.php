<?php

// Ola 2 · Impresiones y QR (docs/modulos/2-impresiones.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 37 y 48; solo el administrador tiene 5 (Duplicados le muestra los tipos mayores y vehículos).
// Números tomados de la copia anonimizada (negocio 13).

return [
    'fechas_vencidos' => ['ruta' => 'contratos_vencidos_fechas'],
    'fechas_vencidos_cajero' => ['ruta' => 'contratos_vencidos_fechas', 'usuario' => 'cajero'],
    'fechas_vencidos_sin_sesion' => ['ruta' => 'contratos_vencidos_fechas', 'usuario' => 'ninguno'],
    'duplicados' => ['ruta' => 'duplicados'],
    'duplicados_cajero' => ['ruta' => 'duplicados', 'usuario' => 'cajero_dup'],
    'duplicados_sin_sesion' => ['ruta' => 'duplicados', 'usuario' => 'ninguno'],
    'dup_compra' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '181729', 'tipo' => '1', 'clase' => 'compra']],
    'dup_compra_vehiculo' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '401517', 'tipo' => '4', 'clase' => 'compra']],
    'dup_compra_no_existe' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '999999999', 'tipo' => '1', 'clase' => 'compra']],
    'dup_retroventa_mayor' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '11117', 'tipo' => '3', 'clase' => 'retroventa']],
    'dup_retroventa_vencida' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '103398', 'tipo' => '-1', 'clase' => 'retroventa']],
    'dup_venta_factura' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '849', 'tipo' => '2', 'clase' => 'venta', 'resolucion' => '187']],
    'dup_venta_sin_resolucion' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '849', 'tipo' => '2', 'clase' => 'venta', 'resolucion' => '0']],
    'dup_renovacion_factura' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '11351', 'tipo' => '1', 'clase' => 'renovacion', 'resolucion' => '188']],
    'dup_renovacion_mayor' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '171944', 'tipo' => '3', 'clase' => 'renovacion']],
    'dup_separado' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '1076', 'tipo' => '2', 'clase' => 'separado']],
    'dup_abono' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '2872', 'tipo' => '2', 'clase' => 'abono']],
    'dup_movimiento_ingreso_mayor' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '4372', 'tipo' => '3', 'clase' => 'movimiento']],
    'dup_movimiento_egreso_mayor' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '45653', 'tipo' => '4', 'clase' => 'movimiento']],
    'dup_clase_desconocida' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '1', 'tipo' => '1', 'clase' => 'otra']],
    'dup_sin_codigo' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['tipo' => '1', 'clase' => 'compra']],
    'dup_consulta_cajero' => ['ruta' => 'consultar_operacion_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['codigo' => '181729', 'tipo' => '1', 'clase' => 'compra'], 'usuario' => 'cajero_dup'],
    'gen_contrato' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '1', 'duplicadoNumero' => '181729']],
    'gen_contrato_vehiculo' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '3', 'duplicadoNumero' => '401517']],
    'gen_contrato_no_existe' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '2', 'duplicadoNumero' => '181729']],
    'gen_ingreso' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '4', 'duplicadoNumero' => '4372']],
    'gen_egreso' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '5', 'duplicadoNumero' => '45653']],
    'gen_factura_venta' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '6', 'duplicadoNumero' => '849', 'resolucion' => '187']],
    'gen_factura_sobrecosto' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '7', 'duplicadoNumero' => '11351', 'resolucion' => '188']],
    'gen_operacion_desconocida' => ['ruta' => 'generar_duplicado', 'metodo' => 'POST', 'ajax' => true, 'datos' => ['operacionTipo' => '9', 'duplicadoNumero' => '1']],
    'gen_sin_post' => ['ruta' => 'generar_duplicado', 'ajax' => true],
];
