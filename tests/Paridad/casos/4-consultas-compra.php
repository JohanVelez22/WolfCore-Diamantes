<?php

/**
 * Ola 4 · Consultas AJAX de una compra (WCD-FEAT-053, compras/C_ConsultaCompras): consultarCompras (lo que debe a la
 * fecha de trabajo, con el contrato de origen del abono), obtenerMesesVencidos (a otra fecha), artículos, vehículo,
 * renovaciones, retiros, historial de abonos a capital, separados y abonos. Solo lectura sobre compras de la copia
 * anonimizada: negocio 13 con el administrador de prueba y negocio 22 (cadena de abonos a capital 643554 → 645676) con
 * una sesión propia que cambia de negocio en CodeIgniter.
 */
$sesiones['abono22'] = ingresar($urlCi, $usuarioInforme, $clave)[0];
pedir('POST', $urlCi.'cambiar_negocio', $sesiones['abono22'], ['negocio' => '22', $cookieCsrf => $sesiones['abono22'][$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);

$post = fn (string $ruta, array $datos, string $usuario = 'informe') => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario];
$ajax = fn (string $accion, array $datos, string $usuario = 'informe') => ['ruta' => 'compras/C_ConsultaCompras/'.$accion, 'metodo' => 'POST', 'ajax' => true,
    'datos' => $datos, 'usuario' => $usuario];

return [
    'compra_vigente' => $post('consultarCompras', ['compra' => '181572', 'tipo' => '1']),
    'compra_retirada' => $post('consultarCompras', ['compra' => '181711', 'tipo' => '1']),
    'compra_mayores' => $post('consultarCompras', ['compra' => '510276', 'tipo' => '3']),
    'compra_vehiculo' => $post('consultarCompras', ['compra' => '401515', 'tipo' => '4']),
    'compra_almacen' => $post('consultarCompras', ['compra' => '16668', 'tipo' => '2']),
    'compra_separada' => $post('consultarCompras', ['compra' => '5841', 'tipo' => '5']),
    'compra_sintetica_futura' => $post('consultarCompras', ['compra' => '99015001', 'tipo' => '1']),
    'compra_de_abono_otro_negocio' => $post('consultarCompras', ['compra' => '169078', 'tipo' => '1', 'negocio_id' => '22']),
    'compra_negocio_no_permitido' => $post('consultarCompras', ['compra' => '181572', 'tipo' => '1', 'negocio_id' => '999999'], 'consulta_negocio_mal'),
    'compra_no_encontrada' => $post('consultarCompras', ['compra' => '99999999', 'tipo' => '1']),
    'compra_sin_datos' => $post('consultarCompras', ['compra' => '', 'tipo' => '1']),
    'compra_cajero' => $post('consultarCompras', ['compra' => '181572', 'tipo' => '1'], 'cajero_consulta'),
    'compra_por_get' => ['ruta' => 'consultarCompras', 'usuario' => 'informe'],
    'meses_a_fecha' => $ajax('obtenerMesesVencidos', ['compra' => '181572', 'tipo' => '1', 'fecha' => '2027-03-15']),
    'meses_fecha_mal' => $ajax('obtenerMesesVencidos', ['compra' => '181572', 'tipo' => '1', 'fecha' => '15/03/2027']),
    'meses_otro_negocio' => $ajax('obtenerMesesVencidos', ['compra' => '169078', 'tipo' => '1', 'negocio_id' => '22', 'fecha' => '2026-12-31']),
    'meses_no_encontrada' => $ajax('obtenerMesesVencidos', ['compra' => '99999999', 'tipo' => '1']),
    'meses_sin_datos' => $ajax('obtenerMesesVencidos', ['compra' => '181572']),
    'detalles' => $ajax('consultarDetallesCompra', ['compra' => '665364']),
    'detalles_otro_negocio' => $ajax('consultarDetallesCompra', ['compra' => '645676', 'negocio_id' => '22']),
    'detalles_sin_compra' => $ajax('consultarDetallesCompra', []),
    'detalles_sin_ajax' => $post('compras/C_ConsultaCompras/consultarDetallesCompra', ['compra' => '665364']),
    'vehiculo' => $ajax('consultarDetallesCompraVehiculo', ['compra' => '649886']),
    'vehiculo_sin_compra' => $ajax('consultarDetallesCompraVehiculo', []),
    'renovaciones_contrato' => $ajax('consultarRenovacionesCompra', ['compra' => '665364', 'tipo' => '1']),
    'renovaciones_mayores' => $ajax('consultarRenovacionesCompra', ['compra' => '664747', 'tipo' => '3']),
    'renovaciones_sin_tipo' => $ajax('consultarRenovacionesCompra', ['compra' => '665364']),
    'retiros_contrato' => $ajax('consultarRetirosCompra', ['compra' => '666270', 'tipo' => '1']),
    'retiros_almacen' => $ajax('consultarRetirosCompra', ['compra' => '573732', 'tipo' => '5']),
    'retiros_sin_ajax' => $post('compras/C_ConsultaCompras/consultarRetirosCompra', ['compra' => '666270', 'tipo' => '1']),
    'historial_abono' => $ajax('consultarHistorialAbono', ['compra' => '645676', 'tipo' => '1'], 'abono22'),
    'historial_origen' => $ajax('consultarHistorialAbono', ['compra' => '643554', 'tipo' => '1'], 'abono22'),
    'historial_sin_cadena' => $ajax('consultarHistorialAbono', ['compra' => '665364', 'tipo' => '1']),
    'separados' => $ajax('consultarSeparadosCompra', ['compra' => '573732', 'tipo' => '5']),
    'abonos' => $ajax('consultarAbonosCompra', ['compra' => '573732', 'tipo' => '5']),
    'abonos_sin_tipo' => $ajax('consultarAbonosCompra', ['compra' => '573732']),
    'abonos_cajero' => $ajax('consultarAbonosCompra', ['compra' => '573732', 'tipo' => '5'], 'cajero_consulta_abonos'),
];
