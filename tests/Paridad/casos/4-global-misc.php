<?php

/**
 * Ola 4 · Consultas AJAX compartidas y cambio de negocio y de fecha (WCD-FEAT-054, misc/C_GlobalMisc): departamentos,
 * ciudades, grupos, subgrupos, cliente por cédula, sus contratos y retiros, número de compra, cambiar_negocio y
 * cambiarFecha. Solo lectura sobre la copia anonimizada (negocio 13), salvo la sesión: cada cambio de negocio o de fecha
 * usa su propia sesión. Como CodeIgniter y Laravel comparten la sesión, el efecto de cambiar_negocio se compara aparte:
 * dos sesiones nuevas, una cambia en CodeIgniter y otra en Laravel, y deben quedar con las mismas claves y valores
 * (salvo los de control de la sesión, el nonce de CSP y la hora de la última verificación del usuario).
 */
$sinAvisoPhp = ['#<div style="border:1px solid \#990000;.*?</div>#s' => ''];
$sesionTras = function (string $base) use ($urlCi, $usuarioInforme, $clave, $cookieCsrf, $cookieSesion): array {
    $s = ingresar($urlCi, $usuarioInforme, $clave)[0];
    pedir('POST', $base.'cambiar_negocio', $s, ['negocio' => '22', $cookieCsrf => $s[$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);
    $datos = sesionArchivo($s[$cookieSesion] ?? '') ?? [];
    unset($datos['__ci_last_regenerate'], $datos['__ci_vars'], $datos['dl_csp_nonce'], $datos['usuarioVerificado'], $datos['ultimaActividad']); // por sesión o por hora (ultimaActividad es time() de la petición)
    ksort($datos);

    return $datos;
};
[$trasCi, $trasLv] = [$sesionTras($urlCi), $sesionTras($urlLv)];
$distintas = array_keys(array_diff_assoc(array_map('serialize', $trasCi), array_map('serialize', $trasLv)) + array_diff_assoc(array_map('serialize', $trasLv), array_map('serialize', $trasCi)));
verificar('4-global-misc.cambiar_negocio_sesion', $trasCi !== [] && ($trasCi['negocioId'] ?? null) === '22' && serialize($trasCi) === serialize($trasLv), // serialize: el menú guarda objetos
    ($trasCi['negocioId'] ?? '?').' / '.($trasLv['negocioId'] ?? '?').'; '.count($trasCi).' claves'.(serialize($trasCi) === serialize($trasLv) ? ' idénticas' : ': '.json_encode($distintas)));

$ajax = fn (string $ruta, array $datos, string $usuario = 'informe') => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $usuario,
    'normalizar' => $sinAvisoPhp];
$post = fn (string $ruta, array $datos, string $usuario = 'informe') => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario,
    'normalizar' => $sinAvisoPhp];

return [
    'estados' => $ajax('consultar_estado_cliente', ['estado_id' => '5']),
    'estados_sin_dato' => $ajax('consultar_estado_cliente', []),
    'estados_sin_ajax' => $post('consultar_estado_cliente', ['estado_id' => '5']),
    'ciudades_cliente' => $ajax('consultar_ciudad_cliente', ['estado_id' => '66', 'ciudad_id' => '66170']),
    'ciudades_cliente_sin_ciudad' => $ajax('consultar_ciudad_cliente', ['estado_id' => '5']),
    'ciudades' => $ajax('consultar_ciudad', ['estado_id' => '66']),
    'ciudades_departamento_inexistente' => $ajax('consultar_ciudad', ['estado_id' => '999']),
    'grupos' => $ajax('consultar_grupo', []),
    'subgrupos' => $ajax('consultar_subgrupo', ['grupo_id' => '3']),
    'subgrupos_varios' => $ajax('consultar_subgrupo', ['grupo_id' => '', 'gruposId' => '[3,1]']),
    'subgrupos_sin_ajax' => $post('consultar_subgrupo', ['grupo_id' => '3']),
    'cliente' => $post('consultarCliente', ['cedula' => '18543633']),
    'cliente_inexistente' => $post('consultarCliente', ['cedula' => 'NOEXISTE990']),
    'cliente_sin_cedula' => $post('consultarCliente', []),
    'cliente_cajero' => $post('consultarCliente', ['cedula' => '18543633'], 'cajero_global'),
    'contratos_cliente' => $post('consultarInformacionCompras', ['idCliente' => '230909', 'tipo' => '1']),
    'contratos_cliente_mayores' => $post('consultarInformacionCompras', ['idCliente' => '188629', 'tipo' => '3']),
    'contratos_cliente_vehiculo' => $post('consultarInformacionCompras', ['idCliente' => '185956', 'tipo' => '4']),
    'contratos_cliente_almacen' => $post('consultarInformacionCompras', ['idCliente' => '305', 'tipo' => '2']),
    'contratos_cliente_sin_contratos' => $post('consultarInformacionCompras', ['idCliente' => '990301', 'tipo' => '3']),
    'contratos_sin_cliente' => $post('consultarInformacionCompras', ['tipo' => '1']),
    'retiros_cliente' => $post('consultarInformacionRetiros', ['idCliente' => '190287', 'tipo' => '1']),
    'retiros_cliente_sin_retiros' => $post('consultarInformacionRetiros', ['idCliente' => '990301', 'tipo' => '4']),
    'retiros_sin_cliente' => $post('consultarInformacionRetiros', ['tipo' => '1']),
    'numero_compra' => $ajax('misc/C_GlobalMisc/consultarNumeroCompra', ['compra' => '181572', 'tipo' => '1']),
    'numero_compra_inexistente' => $ajax('misc/C_GlobalMisc/consultarNumeroCompra', ['compra' => '99999999', 'tipo' => '1']),
    'numero_compra_sin_ajax' => $post('misc/C_GlobalMisc/consultarNumeroCompra', ['compra' => '181572', 'tipo' => '1']),
    'cambiar_negocio' => $ajax('cambiar_negocio', ['negocio' => '22'], 'negocio_cambio'),
    'cambiar_negocio_no_permitido' => $ajax('cambiar_negocio', ['negocio' => '999999'], 'negocio_mal'),
    'cambiar_negocio_cajero' => $ajax('cambiar_negocio', ['negocio' => '22'], 'cajero_negocio'),
    'cambiar_negocio_sin_ajax' => $post('cambiar_negocio', ['negocio' => '22'], 'negocio_sin_ajax'),
    'consulta_tras_cambio' => $post('consultarCompras', ['compra' => '169078', 'tipo' => '1'], 'negocio_cambio'),
    'cambiar_fecha_hoy' => $ajax('misc/C_GlobalMisc/cambiarFecha', ['fechaUsuario' => (new DateTime('now', new DateTimeZone('America/Bogota')))->format('Y-m-d')], 'fecha_hoy'),
    'cambiar_fecha_fuera_de_rango' => $ajax('misc/C_GlobalMisc/cambiarFecha', ['fechaUsuario' => '2000-01-01'], 'fecha_cambio'),
    'cambiar_fecha_mal_escrita' => $ajax('misc/C_GlobalMisc/cambiarFecha', ['fechaUsuario' => '2026-02-30'], 'fecha_cambio'),
    'cambiar_fecha_sin_ajax' => $post('misc/C_GlobalMisc/cambiarFecha', ['fechaUsuario' => '2026-12-22'], 'fecha_cambio'),
    'sin_sesion' => ['ruta' => 'consultar_grupo', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'ninguno'],
];
