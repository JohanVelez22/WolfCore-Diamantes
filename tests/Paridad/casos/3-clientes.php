<?php

/**
 * Ola 3 · Clientes: Consulta de Clientes (51), resumen de contrato, buscador por nombre (permiso operativo) y
 * Actualizar Clientes (86). La persona 990301 (cédula PARIDAD301) es sintética; al guardar se compara la fila,
 * el registro del disparador de auditoría y el registro manual con lo anterior y lo nuevo (dipei.evento).
 */
$reiniciar = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local'";
$efecto = "SELECT fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email,
    (SELECT json_agg(e) FROM (SELECT fk_usuario, fk_negocio, evento_tabla, evento_descripcion, evento_operacion, evento_cambios, evento_ip, evento_origen
        FROM dipei.evento WHERE evento_tabla = 'persona' AND evento_key = 990301 AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e) AS auditoria,
    (SELECT json_agg(e) FROM (SELECT fk_usuario, fk_negocio, evento_descripcion FROM dipei.evento WHERE evento_tabla = 'persona' AND evento_key = 990301
        AND evento_descripcion LIKE '%Modificacion de Cliente%' ORDER BY evento_id DESC LIMIT 1) e) AS manual
    FROM dipei.persona WHERE persona_id = 990301";
$datos = ['idCliente' => '990301', 'Cedula_Cliente' => 'PARIDAD301', 'Telefono_Cliente' => '3019999999', 'Nombres_Cliente' => 'CLIENTE EDITADO',
    'Apellidos_Cliente' => 'DE PARIDAD', 'Direccion_Cliente' => 'CARRERA 301', 'Email_Cliente' => 'editado@prueba.local',
    'Departamento_Cliente' => '66', 'Municipio_Cliente' => '66170', 'Observacion_Modifiacion' => 'Cambio de prueba de paridad'];
$ajax = ['ajax' => true, 'metodo' => 'POST'];

$envio = '7d1e0c55-1a2b-4c3d-8e9f-0a1b2c3d4e5f';
$borrarEnvio = "DELETE FROM dipei.envio_formulario WHERE envio_token = '$envio'";

return [
    'consulta' => ['ruta' => 'consulta_clientes'],
    'consulta_con_cedula' => ['ruta' => 'consulta_clientes', 'datos' => ['cedula' => 'PARIDAD301'], 'antes' => [$reiniciar]],
    'consulta_cajero' => ['ruta' => 'consulta_clientes', 'usuario' => 'cajero_clientes'],
    'consulta_ruta_de_diamond_js' => ['ruta' => 'clientes/C_Clientes/consultaClientes', 'datos' => ['cedula' => 'PARIDAD301'], 'antes' => [$reiniciar]],
    'resumen' => ['ruta' => 'contrato_resumen', 'datos' => ['compra' => '666390']],
    'resumen_vehiculo' => ['ruta' => 'contrato_resumen', 'datos' => ['compra' => '318179']],
    'resumen_con_renovaciones' => ['ruta' => 'contrato_resumen', 'datos' => ['compra' => '664747']],
    'resumen_otro_negocio' => ['ruta' => 'contrato_resumen', 'datos' => ['compra' => '662688']],
    'resumen_no_numerico' => ['ruta' => 'contrato_resumen', 'datos' => ['compra' => '66x']],
    'resumen_por_post' => ['ruta' => 'contrato_resumen', 'metodo' => 'POST', 'datos' => ['compra' => '666390']],
    'buscador' => ['ruta' => 'clientes/C_Clientes/consultaInfoCliente', 'datos' => ['nombreCliente' => ' maría ']] + $ajax,
    'buscador_comodin' => ['ruta' => 'clientes/C_Clientes/consultaInfoCliente', 'datos' => ['nombreCliente' => '%_']] + $ajax,
    'buscador_vacio' => ['ruta' => 'clientes/C_Clientes/consultaInfoCliente', 'datos' => ['nombreCliente' => '']] + $ajax,
    'buscador_sin_ajax' => ['ruta' => 'clientes/C_Clientes/consultaInfoCliente', 'metodo' => 'POST', 'datos' => ['nombreCliente' => 'maria']],
    'buscador_cajero' => ['ruta' => 'clientes/C_Clientes/consultaInfoCliente', 'datos' => ['nombreCliente' => 'PARIDAD'], 'usuario' => 'cajero_clientes'] + $ajax,
    'actualizar' => ['ruta' => 'actualizar_clientes'],
    'actualizar_exito' => ['ruta' => 'actualizar_clientes', 'datos' => ['estado' => 'true']],
    'actualizar_cajero' => ['ruta' => 'actualizar_clientes', 'usuario' => 'cajero_clientes'],
    'guardar' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => 'cli_guardar',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    'guardar_inexistente' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['Cedula_Cliente' => 'NO-EXISTE-301'] + $datos, 'usuario' => 'cli_guardar_inex',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    'guardar_sin_cedula' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['Telefono_Cliente' => '1'], 'usuario' => 'cli_guardar_sin',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    'guardar_cajero' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => 'cajero_cli_guardar',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    // WCD-FIX-002: gancho Validar_documento (documento nuevo limpio o rechazado antes del controlador)
    'guardar_documento_invalido' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['Cedula_Cliente' => '<b>1</b>'] + $datos, 'usuario' => 'cli_doc_inv',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    'guardar_documento_espacios' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['Cedula_Cliente' => '  NO   EXISTE-302 '] + $datos, 'usuario' => 'cli_doc_esp',
        'antes' => [$reiniciar], 'efecto' => $efecto, 'despues' => [$reiniciar], 'avisos' => true],
    // WCD-FEAT-037: envío único (dl_envio) en la tabla compartida dipei.envio_formulario
    'envio_unico_nuevo' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['dl_envio' => $envio] + $datos, 'usuario' => 'cli_envio_nuevo',
        'antes' => [$reiniciar, $borrarEnvio], 'efecto' => "SELECT envio_ruta, fk_usuario FROM dipei.envio_formulario WHERE envio_token = '$envio'",
        'despues' => [$reiniciar, $borrarEnvio], 'avisos' => true],
    'envio_unico_repetido' => ['ruta' => 'modificar_clientes', 'metodo' => 'POST', 'datos' => ['dl_envio' => strtoupper($envio)] + $datos, 'usuario' => 'cli_envio_rep',
        'antes' => [$reiniciar, $borrarEnvio, "INSERT INTO dipei.envio_formulario (envio_token, fk_usuario, envio_ruta) VALUES ('$envio', 101, 'paridad')"],
        'efecto' => $efecto, 'despues' => [$reiniciar, $borrarEnvio], 'avisos' => true],
];
