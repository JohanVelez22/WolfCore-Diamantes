<?php

/**
 * Ola 3 · Administración › Avaluadores (permiso 77). Primeros casos de ESCRITURA: cada caso deja la base de
 * prueba en el mismo punto antes de la petición a cada aplicación ('antes'), compara lo que quedó escrito
 * ('efecto', incluido el registro de auditoría en dipei.evento con usuario, negocio, IP y ruta) y limpia
 * ('despues'). Cada escritura usa su propia sesión para que la alerta (flashdata) no pase a otro caso.
 * El avaluador 990001 es sintético (solo existe en la base de prueba). El cajero de prueba también tiene el permiso 77.
 */
$reiniciar = "INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
    VALUES (990001, '2026-01-01', 13, 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true)
    ON CONFLICT (avaluador_id) DO UPDATE SET fk_negocio = 13, avaluador_nombre = 'AVALUADOR PARIDAD',
    avaluador_direccion = 'CALLE 1 # 2-3', avaluador_telefono = '3000000000', avaluador_estado = true";
$inactivo = 'UPDATE dipei.avaluador SET avaluador_estado = false WHERE avaluador_id = 990001';
$ultimoEvento = "(SELECT row_to_json(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion,
    evento_cambios #- '{despues,avaluador_id}' #- '{despues,avaluador_fecha_creacion}' AS cambios, evento_ip, evento_origen
    FROM dipei.evento WHERE evento_tabla = 'avaluador' AND evento_key = %s ORDER BY evento_id DESC LIMIT 1) e) AS evento";
$sintetico = 'SELECT fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado, '
    .sprintf($ultimoEvento, '990001').' FROM dipei.avaluador WHERE avaluador_id = 990001';
$nuevo = 'SELECT count(*) AS cuantos, max(fk_negocio) AS negocio, max(avaluador_direccion) AS direccion, max(avaluador_telefono) AS telefono,
    bool_and(avaluador_estado) AS activo, '.sprintf($ultimoEvento, 'max(avaluador_id)')."
    FROM dipei.avaluador WHERE avaluador_nombre = 'PARIDAD NUEVO AVALUADOR'";
$borrarNuevo = "DELETE FROM dipei.avaluador WHERE avaluador_nombre = 'PARIDAD NUEVO AVALUADOR'";
$datosNuevo = ['negocioAvaluador' => '13', 'nombresAvaluador' => 'PARIDAD NUEVO', 'apellidosAvaluador' => 'AVALUADOR', 'telefonoAvaluador' => '3111111111', 'direccionAvaluador' => 'CARRERA 9 # 8-7'];
$datosEditar = ['idAvaluador' => '990001', 'negocioAvaluador' => '13', 'nombresAvaluador' => 'AVALUADOR PARIDAD EDITADO', 'telefonoAvaluador' => '3222222222', 'direccionAvaluador' => 'AVENIDA 5 # 4-3'];

return [
    'listado' => ['ruta' => 'avaluadores', 'antes' => [$reiniciar]],
    'listado_cajero' => ['ruta' => 'avaluadores', 'usuario' => 'cajero_aval'],
    'editar' => ['ruta' => 'editar_avaluador', 'datos' => ['idAvaluador' => '990001'], 'antes' => [$reiniciar]],
    'editar_sin_id' => ['ruta' => 'editar_avaluador'],
    'editar_id_cero' => ['ruta' => 'editar_avaluador', 'datos' => ['idAvaluador' => '0']],
    'editar_inexistente' => ['ruta' => 'editar_avaluador', 'datos' => ['idAvaluador' => '999999']],
    'crear' => ['ruta' => 'crear_avaluador', 'metodo' => 'POST', 'datos' => $datosNuevo, 'usuario' => 'aval_crear',
        'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo]],
    'crear_incompleto' => ['ruta' => 'crear_avaluador', 'metodo' => 'POST', 'datos' => ['apellidosAvaluador' => ''] + $datosNuevo, 'usuario' => 'aval_crear_mal',
        'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo]],
    'crear_espacios' => ['ruta' => 'crear_avaluador', 'metodo' => 'POST', 'datos' => ['telefonoAvaluador' => '   '] + $datosNuevo, 'usuario' => 'aval_crear_esp',
        'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo]],
    'crear_por_get' => ['ruta' => 'crear_avaluador', 'datos' => $datosNuevo, 'usuario' => 'aval_crear_get',
        'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo]],
    'crear_cajero' => ['ruta' => 'crear_avaluador', 'metodo' => 'POST', 'datos' => $datosNuevo, 'usuario' => 'cajero_aval_crear',
        'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo]],
    'actualizar' => ['ruta' => 'actualizar_avaluador', 'metodo' => 'POST', 'datos' => $datosEditar, 'usuario' => 'aval_actualizar',
        'antes' => [$reiniciar], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
    'actualizar_incompleto' => ['ruta' => 'actualizar_avaluador', 'metodo' => 'POST', 'datos' => ['nombresAvaluador' => ''] + $datosEditar, 'usuario' => 'aval_actualizar_mal',
        'antes' => [$reiniciar], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
    'deshabilitar' => ['ruta' => 'deshabilitar_avaluador', 'metodo' => 'POST', 'datos' => ['idAvaluador' => '990001'], 'usuario' => 'aval_deshabilitar',
        'antes' => [$reiniciar], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
    'habilitar' => ['ruta' => 'habilitar_avaluador', 'metodo' => 'POST', 'datos' => ['idAvaluador' => '990001'], 'usuario' => 'aval_habilitar',
        'antes' => [$reiniciar, $inactivo], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
    'deshabilitar_por_get' => ['ruta' => 'deshabilitar_avaluador', 'datos' => ['idAvaluador' => '990001'], 'usuario' => 'aval_deshabilitar_get',
        'antes' => [$reiniciar], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
    'habilitar_id_no_numerico' => ['ruta' => 'habilitar_avaluador', 'metodo' => 'POST', 'datos' => ['idAvaluador' => '990001 OR 1=1'], 'usuario' => 'aval_habilitar_mal',
        'antes' => [$reiniciar, $inactivo], 'efecto' => $sintetico, 'despues' => [$reiniciar]],
];
