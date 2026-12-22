<?php

/**
 * Ola 3 · Administración › Usuarios (permiso 71). Casos de escritura como en 3-avaluadores.php, y además se
 * comparan los avisos (flashdata) que deja cada petición ('avisos'). Usuarios sintéticos (solo en la base de
 * prueba): 990201 paridad.uno (cajero del negocio 13, clave Clave123) y 990202 paridad.admin2 (administrador).
 * El "jefe" es prueba.jefe (990200, perfil ADMINISTRADOR, no administrador del sistema, rango 30 días).
 * Las claves se comparan por verificación (crypt), nunca por el hash.
 */
$reiniciar = "INSERT INTO dipei.usuario (usuario_id, usuario_usuario, usuario_password, usuario_estado, usuario_admin, fk_negocio_id, usuario_nombre,
        rango_fechas, fk_perfil, usuario_identificacion, usuario_telefono, usuario_email, usuario_direccion, usuario_fallos, usuario_bloqueo_hasta)
    VALUES (990201, 'paridad.uno', public.crypt('Clave123', public.gen_salt('bf', 4)), true, false, 13, 'USUARIO PARIDAD', 3, 6, '111', '311', 'uno@prueba.local', 'CALLE UNO', 0, NULL),
        (990202, 'paridad.admin2', public.crypt('Clave123', public.gen_salt('bf', 4)), true, true, 13, 'ADMIN PARIDAD', 3, 2, '222', '322', 'dos@prueba.local', 'CALLE DOS', 0, NULL)
    ON CONFLICT (usuario_id) DO UPDATE SET usuario_password = EXCLUDED.usuario_password, usuario_estado = EXCLUDED.usuario_estado,
        usuario_admin = EXCLUDED.usuario_admin, fk_negocio_id = EXCLUDED.fk_negocio_id, usuario_nombre = EXCLUDED.usuario_nombre,
        rango_fechas = EXCLUDED.rango_fechas, fk_perfil = EXCLUDED.fk_perfil, usuario_identificacion = EXCLUDED.usuario_identificacion,
        usuario_telefono = EXCLUDED.usuario_telefono, usuario_email = EXCLUDED.usuario_email, usuario_direccion = EXCLUDED.usuario_direccion,
        usuario_fallos = 0, usuario_bloqueo_hasta = NULL";
$cp = fn (array $datos, string $sesion) => ['ruta' => 'codificar_password', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $sesion, 'ajax' => true,
    'antes' => [$reiniciar]];
$propios = 'UPDATE dipei.usuario SET usuario_estado = true WHERE usuario_id IN (101, 990200)';
$bloqueado = "UPDATE dipei.usuario SET usuario_estado = false, usuario_fallos = 5, usuario_bloqueo_hasta = '2099-01-01 00:00:00+00' WHERE usuario_id = 990201";
$evento = "(SELECT row_to_json(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion,
    evento_cambios #- '{despues,usuario_id}' #- '{despues,usuario_fecha_creacion}' AS cambios, evento_ip, evento_origen
    FROM dipei.evento WHERE evento_tabla = 'usuario' AND evento_key = %s ORDER BY evento_id DESC LIMIT 1) e) AS evento";
$uno = "SELECT usuario_usuario, usuario_estado, usuario_fallos, usuario_bloqueo_hasta IS NULL AS sin_bloqueo, usuario_admin, fk_negocio_id,
    usuario_nombre, rango_fechas, fk_perfil, usuario_identificacion, usuario_telefono, usuario_email, usuario_direccion,
    usuario_password = public.crypt('Clave123', usuario_password) AS clave_vieja, usuario_password = public.crypt('Nueva123', usuario_password) AS clave_nueva,
    substr(usuario_password, 1, 7) AS tipo_hash, ".sprintf($evento, '990201').' FROM dipei.usuario WHERE usuario_id = 990201';
$admin2 = 'SELECT usuario_estado, fk_perfil, usuario_nombre, '.sprintf($evento, '990202').' FROM dipei.usuario WHERE usuario_id = 990202';
$propio = 'SELECT usuario_id, usuario_estado, fk_perfil FROM dipei.usuario WHERE usuario_id IN (101, 990200) ORDER BY 1';
$nuevo = "SELECT count(*) AS cuantos, max(usuario_nombre) AS nombre, max(fk_perfil) AS perfil, max(fk_negocio_id) AS negocio, max(rango_fechas) AS rango,
    bool_and(usuario_estado) AS activo, bool_or(usuario_admin) AS admin, bool_and(usuario_password = public.crypt('Nueva123', usuario_password)) AS clave,
    max(substr(usuario_password, 1, 7)) AS tipo_hash, ".sprintf($evento, 'max(usuario_id)')." FROM dipei.usuario WHERE usuario_usuario = 'paridad.nuevo'";
$borrarNuevo = "DELETE FROM dipei.usuario WHERE usuario_usuario = 'paridad.nuevo'";
$datosNuevo = ['negocioUsuario' => '13', 'cedulaUsuario' => '333', 'nombresUsuario' => 'NUEVO PARIDAD', 'logUsuario' => ' Paridad.Nuevo ',
    'direccionUsuario' => 'CALLE TRES', 'telefonoUsuario' => '333', 'emailUsuario' => 'tres@prueba.local', 'fechasUsuario' => '3',
    'tipoUsuario' => '6', 'passwordUsuario' => 'Nueva123', 'verificacionUsuario' => 'Nueva123'];
$datosEditar = ['idUsuario' => '990201', 'negocioUsuario' => '13', 'cedulaUsuario' => '444', 'nombresUsuario' => 'USUARIO EDITADO',
    'direccionUsuario' => 'CALLE CUATRO', 'telefonoUsuario' => '344', 'emailUsuario' => 'cuatro@prueba.local', 'fechasUsuario' => '10', 'tipoUsuario' => '4'];
$datosClave = ['idUsuario' => '990201', 'verificacionPassword' => 'Clave123', 'passwordUsuario' => 'Nueva123', 'verificacionUsuario' => 'Nueva123'];

$crear = fn (string $sesion, array $datos) => ['ruta' => 'crear_usuarios', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $sesion,
    'antes' => [$borrarNuevo], 'efecto' => $nuevo, 'despues' => [$borrarNuevo], 'avisos' => true];
$escribir = fn (string $ruta, string $sesion, array $datos, string $efecto, array $antes = []) => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos,
    'usuario' => $sesion, 'antes' => [$reiniciar, ...$antes], 'efecto' => $efecto, 'despues' => [$reiniciar, $propios], 'avisos' => true];

return [
    'listado' => ['ruta' => 'usuarios', 'antes' => [$reiniciar]],
    'listado_jefe' => ['ruta' => 'usuarios', 'usuario' => 'jefe_lista'],
    'listado_cajero_sin_permiso' => ['ruta' => 'usuarios', 'usuario' => 'cajero_usuarios'],
    'editar' => ['ruta' => 'editar_usuario', 'datos' => ['idUsuario' => '990201']],
    'editar_propio' => ['ruta' => 'editar_usuario'],
    'editar_id_no_numerico' => ['ruta' => 'editar_usuario', 'datos' => ['idUsuario' => '99x']],
    'editar_inexistente' => ['ruta' => 'editar_usuario', 'datos' => ['idUsuario' => '999999']],
    'editar_jefe' => ['ruta' => 'editar_usuario', 'datos' => ['idUsuario' => '990201'], 'usuario' => 'jefe_lista'],
    'editar_password' => ['ruta' => 'editar_password', 'datos' => ['idUsuario' => '990201']],
    'editar_password_inexistente' => ['ruta' => 'editar_password', 'datos' => ['idUsuario' => '999999']],

    'crear' => $crear('u_crear', $datosNuevo),
    'crear_incompleto' => $crear('u_crear_inc', ['emailUsuario' => ' '] + $datosNuevo),
    'crear_login_invalido' => $crear('u_crear_login', ['logUsuario' => 'con espacio'] + $datosNuevo),
    'crear_login_existente' => $crear('u_crear_existe', ['logUsuario' => 'PRUEBA.ADMIN'] + $datosNuevo),
    'crear_rol_invalido' => $crear('u_crear_rol', ['tipoUsuario' => '99'] + $datosNuevo),
    'crear_jefe_rol_admin' => $crear('jefe_crear_admin', ['tipoUsuario' => '2'] + $datosNuevo),
    'crear_jefe_rol_no_asignable' => $crear('jefe_crear_rol', ['tipoUsuario' => '1'] + $datosNuevo),
    'crear_jefe_negocio_ajeno' => $crear('jefe_crear_negocio', ['negocioUsuario' => '999'] + $datosNuevo),
    'crear_jefe_rango_mayor' => $crear('jefe_crear_rango', ['fechasUsuario' => '31'] + $datosNuevo),
    'crear_jefe' => $crear('jefe_crear', ['fechasUsuario' => '30'] + $datosNuevo),
    'crear_rango_invalido' => $crear('u_crear_rango', ['fechasUsuario' => '-1'] + $datosNuevo),
    'crear_clave_debil' => $crear('u_crear_debil', ['passwordUsuario' => 'nueva123', 'verificacionUsuario' => 'nueva123'] + $datosNuevo),
    'crear_clave_espacio' => $crear('u_crear_espacio', ['passwordUsuario' => 'Nueva 123', 'verificacionUsuario' => 'Nueva 123'] + $datosNuevo),
    'crear_claves_distintas' => $crear('u_crear_distintas', ['verificacionUsuario' => 'Nueva124'] + $datosNuevo),

    'actualizar' => $escribir('actualizar_usuario', 'u_act', $datosEditar, $uno),
    'actualizar_sin_rol' => $escribir('actualizar_usuario', 'u_act_sin_rol', ['tipoUsuario' => ''] + $datosEditar, $uno),
    'actualizar_rol_invalido' => $escribir('actualizar_usuario', 'u_act_rol', ['tipoUsuario' => '99'] + $datosEditar, $uno),
    'actualizar_propio_no_cambia_rol' => $escribir('actualizar_usuario', 'jefe_act_propio', ['idUsuario' => '990200', 'fechasUsuario' => '30',
        'nombresUsuario' => 'JEFE DE PRUEBA', 'cedulaUsuario' => '1000', 'telefonoUsuario' => '300', 'emailUsuario' => 'jefe@prueba.local',
        'direccionUsuario' => 'CALLE PRUEBA'] + $datosEditar, $propio),
    'actualizar_inexistente' => $escribir('actualizar_usuario', 'u_act_inex', ['idUsuario' => '999999'] + $datosEditar, $uno),
    'actualizar_negocio_invalido' => $escribir('actualizar_usuario', 'u_act_neg', ['negocioUsuario' => '13a'] + $datosEditar, $uno),
    'actualizar_rango_invalido' => $escribir('actualizar_usuario', 'u_act_rango', ['fechasUsuario' => '36501'] + $datosEditar, $uno),
    'actualizar_jefe' => $escribir('actualizar_usuario', 'jefe_act', $datosEditar, $uno),
    'actualizar_jefe_rango_mayor' => $escribir('actualizar_usuario', 'jefe_act_rango', ['fechasUsuario' => '31'] + $datosEditar, $uno),
    'actualizar_jefe_a_un_administrador' => $escribir('actualizar_usuario', 'jefe_act_admin', ['idUsuario' => '990202'] + $datosEditar, $admin2),
    'actualizar_incompleto' => $escribir('actualizar_usuario', 'u_act_inc', ['cedulaUsuario' => ''] + $datosEditar, $uno),

    'clave' => $escribir('actualizar_password', 'u_clave', $datosClave, $uno),
    'clave_anterior_errada' => $escribir('actualizar_password', 'u_clave_errada', ['verificacionPassword' => 'Otra999'] + $datosClave, $uno),
    'clave_debil' => $escribir('actualizar_password', 'u_clave_debil', ['passwordUsuario' => 'corta', 'verificacionUsuario' => 'corta'] + $datosClave, $uno),
    'clave_distintas' => $escribir('actualizar_password', 'u_clave_dist', ['verificacionUsuario' => 'Nueva124'] + $datosClave, $uno),
    'clave_jefe_a_un_administrador' => $escribir('actualizar_password', 'jefe_clave_admin', ['idUsuario' => '990202'] + $datosClave, $admin2),

    'habilitar' => $escribir('habilitar_usuario', 'u_hab', ['idUsuario' => '990201'], $uno, [$bloqueado]),
    'deshabilitar' => $escribir('deshabilitar_usuario', 'u_deshab', ['idUsuario' => '990201'], $uno),
    'deshabilitar_propio' => $escribir('deshabilitar_usuario', 'u_deshab_propio', ['idUsuario' => '101'], $propio),
    'desbloquear' => $escribir('desbloquear_usuario', 'u_desbloq', ['idUsuario' => '990201'], $uno, [$bloqueado]),
    'habilitar_id_no_numerico' => $escribir('habilitar_usuario', 'u_hab_mal', ['idUsuario' => '990201 OR 1=1'], $uno, [$bloqueado]),
    'deshabilitar_jefe_a_un_administrador' => $escribir('deshabilitar_usuario', 'jefe_deshab_admin', ['idUsuario' => '990202'], $admin2),
    'deshabilitar_por_get' => ['ruta' => 'deshabilitar_usuario', 'datos' => ['idUsuario' => '990201'], 'usuario' => 'u_deshab_get',
        'antes' => [$reiniciar], 'efecto' => $uno, 'despues' => [$reiniciar], 'avisos' => true],

    // codificar_password (AJAX de Editar Password): true/false. El contador de intentos es de la sesión y CI y
    // Laravel comparten la sesión: cada caso cuenta dos intentos (uno por aplicación).
    'codificar_correcta' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Clave123'], 'cp_ok'),
    'codificar_errada' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Otra123'], 'cp_mal'),
    'codificar_bloqueo_1' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Otra123'], 'cp_bloq'),
    'codificar_bloqueo_2' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Otra123'], 'cp_bloq'),
    'codificar_bloqueo_3' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Otra123'], 'cp_bloq'),
    'codificar_bloqueada_aun_correcta' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Clave123'], 'cp_bloq'),
    'codificar_usuario_inexistente' => $cp(['idUsuario' => '999999', 'passwordUsuario' => 'Clave123'], 'cp_inex'),
    'codificar_por_get' => ['ruta' => 'codificar_password', 'usuario' => 'cp_get', 'ajax' => true],
    'codificar_sin_sesion' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Clave123'], 'ninguno'),
    'codificar_cajero_sin_permiso' => $cp(['idUsuario' => '990201', 'passwordUsuario' => 'Clave123'], 'cajero_cp'),
];
