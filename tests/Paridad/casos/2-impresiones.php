<?php

// Ola 2 · Impresiones y QR (docs/modulos/2-impresiones.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 37 y 48; solo el administrador tiene 5 (Duplicados le muestra los tipos mayores y vehículos).
// Números tomados de la copia anonimizada (negocio 13).

// Consulta pública por QR: el parámetro se arma como Metodos::encriptar() con la llave de CodeIgniter
// (PARIDAD_QR_LLAVE en .env.paridad, igual a APP_ENCRYPTION_KEY de las dos aplicaciones). El orden importa: la
// sesión del administrador (negocio D01) guarda compra_id entre un caso y otro.
$llaveQr = (string) ($env['PARIDAD_QR_LLAVE'] ?? '');
$qr = function (int $compra, ?string $firma = null) use ($llaveQr): string {
    $parametros = 'CompraId='.$compra;
    $firma ??= substr(hash_hmac('sha256', 'qr|'.$parametros, $llaveQr), 0, 16);

    return base64_encode('semillada=7089&di=456&'.$parametros.($firma === '' ? '' : '&f='.$firma).'semilla');
};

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
    // QR del contrato (D01 = negocio del administrador; D14 = otro negocio, con su WhatsApp)
    'qr_mismo_negocio_restriccion' => ['ruta' => 'consulta_vista_cliente?'.$qr(666390)],
    'qr_mismo_negocio_mayor' => ['ruta' => 'consulta_vista_cliente?'.$qr(664747)],
    'qr_compra_id_sin_ofuscar' => ['ruta' => 'consulta_vista_cliente?CompraId=666390'],
    'qr_otro_negocio' => ['ruta' => 'consulta_vista_cliente?'.$qr(662688)],
    'cedula_restriccion' => ['ruta' => 'consulta_vista_cedula', 'metodo' => 'POST', 'datos' => ['Cedula' => '15907975']],
    'qr_otro_negocio_mayor' => ['ruta' => 'consulta_vista_cliente?'.$qr(663476)],
    'cedula_mayor' => ['ruta' => 'consulta_vista_cedula', 'metodo' => 'POST', 'datos' => ['Cedula' => '17337766']],
    'qr_otro_negocio_vehiculo' => ['ruta' => 'consulta_vista_cliente?'.$qr(333702)],
    'cedula_vehiculo' => ['ruta' => 'consulta_vista_cedula', 'metodo' => 'POST', 'datos' => ['Cedula' => '15435300']],
    'cedula_errada' => ['ruta' => 'consulta_vista_cedula', 'metodo' => 'POST', 'datos' => ['Cedula' => '1']],
    'cedula_por_get' => ['ruta' => 'consulta_vista_cedula'],
    'qr_sin_parametro_usa_la_sesion' => ['ruta' => 'consulta_vista_cliente'],
    'qr_firma_errada_no_se_acepta' => ['ruta' => 'consulta_vista_cliente?'.$qr(662688, '0000000000000000'), 'usuario' => 'cajero_qr'],
    'qr_sin_firma_se_acepta' => ['ruta' => 'consulta_vista_cliente?'.$qr(663476, ''), 'usuario' => 'cajero_qr2'],
    'qr_anonimo' => ['ruta' => 'consulta_vista_cliente?'.$qr(662688), 'usuario' => 'ninguno'],
    'cedula_anonimo_sin_qr' => ['ruta' => 'consulta_vista_cedula', 'metodo' => 'POST', 'datos' => ['Cedula' => '15907975'], 'usuario' => 'ninguno'],
    // Etiqueta (i?c=compra_id)
    'etiqueta_mismo_negocio' => ['ruta' => 'i', 'datos' => ['c' => '665020']],
    'etiqueta_otro_negocio' => ['ruta' => 'i', 'datos' => ['c' => '662688']],
    'etiqueta_no_numerica' => ['ruta' => 'i', 'datos' => ['c' => '12a']],
    'etiqueta_anonimo' => ['ruta' => 'i', 'datos' => ['c' => '665020'], 'usuario' => 'ninguno'],
];
