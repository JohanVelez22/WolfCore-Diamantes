<?php

/**
 * Ola 3 · Centro de Configuración, acciones AJAX (permisos 128 y 129; el administrador y el jefe de prueba los
 * tienen, el cajero no). 'antes' y 'despues' devuelven dipei.configuracion, parametros_vencidos y
 * remate_concepto a los valores de la copia, marcan dónde empieza el historial nuevo y reinician las secuencias para que los ids
 * nuevos sean iguales en las dos aplicaciones. Se compara lo escrito (sin fechas) y el evento de auditoría.
 */
$restaurar = [
    "UPDATE dipei.configuracion c SET valor = v.valor, fk_usuario = NULL FROM (VALUES ('panel_oro_dias', '3'), ('fotos_minimas', '1'),
        ('aviso_dias_previos', '3,0'), ('aviso_canal', 'sms'), ('aviso_ciclo_activo', '0'),
        ('aviso_texto', 'Hola {cliente}, le recordamos que su contrato No. {contrato} en {negocio} {cuando}. Puede renovarlo pagando {valor} por mes o retirarlo. {remate}{informes}'))
        AS v(clave, valor) WHERE c.clave = v.clave AND (c.valor IS DISTINCT FROM v.valor OR c.fk_usuario IS NOT NULL)",
    // El historial es de solo inserción (sin DELETE para la aplicación): se compara lo agregado después de esta marca.
    "SELECT set_config('paridad.historial', (SELECT COALESCE(max(historial_id), 0)::text FROM dipei.configuracion_historial), false)",
    'DELETE FROM dipei.parametros_vencidos WHERE parametro_id > 15',
    'UPDATE dipei.parametros_vencidos p SET tipo_compra = v.tipo, parametro_desde = v.desde, parametro_hasta = v.hasta, parametro_meses = 5, parametro_activo = true
        FROM (SELECT id, (ARRAY[3, 1, 4])[(id - 1) / 5 + 1] AS tipo, (ARRAY[0, 1, 6, 11, 16])[(id - 1) % 5 + 1] AS desde,
            (ARRAY[0, 5, 10, 15, 1000])[(id - 1) % 5 + 1] AS hasta FROM generate_series(1, 15) id) v
        WHERE p.parametro_id = v.id AND (p.tipo_compra, p.parametro_desde, p.parametro_hasta, p.parametro_meses, p.parametro_activo)
            IS DISTINCT FROM (v.tipo, v.desde, v.hasta, 5, true)',
    "SELECT setval('dipei.parametros_vencidos_parametro_id_seq', 15, true)",
    'DELETE FROM dipei.remate_concepto WHERE concepto_id > 6',
    "UPDATE dipei.remate_concepto c SET nombre = v.nombre, orden = v.orden, activo = true FROM (VALUES (1, 'Otro', 99), (2, 'Cliente no responde', 1),
        (3, 'Cliente pidió plazo', 2), (4, 'Cliente abonó', 3), (5, 'Artículo dañado', 4), (6, 'Decisión de gerencia', 5)) AS v(id, nombre, orden)
        WHERE c.concepto_id = v.id AND (c.nombre, c.orden, c.activo) IS DISTINCT FROM (v.nombre, v.orden, true)",
    "SELECT setval('dipei.remate_concepto_concepto_id_seq', 6, true)",
];
$efectoAjustes = "SELECT (SELECT json_agg(json_build_object('clave', clave, 'valor', valor, 'usuario', fk_usuario) ORDER BY clave) FROM dipei.configuracion
        WHERE clave IN ('panel_oro_dias', 'fotos_minimas', 'aviso_dias_previos', 'aviso_texto', 'aviso_canal', 'aviso_ciclo_activo')) AS ajustes,
    (SELECT json_agg(row_to_json(h)::jsonb - 'fecha' - 'historial_id' ORDER BY historial_id) FROM dipei.configuracion_historial h
        WHERE historial_id > current_setting('paridad.historial')::int) AS historial,
    (SELECT row_to_json(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion, evento_cambios #- '{antes,actualizado}' #- '{despues,actualizado}' AS cambios, evento_ip, evento_origen
        FROM dipei.evento WHERE evento_tabla = 'configuracion' AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e) AS evento";
$efectoVencidos = "SELECT (SELECT json_agg(row_to_json(p) ORDER BY parametro_id) FROM dipei.parametros_vencidos p WHERE parametro_id > 10) AS reglas,
    (SELECT row_to_json(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion, evento_cambios, evento_ip, evento_origen FROM dipei.evento
        WHERE evento_tabla = 'parametros_vencidos' AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e) AS evento";
$efectoConceptos = "SELECT (SELECT json_agg(row_to_json(c)::jsonb - 'creado' ORDER BY concepto_id) FROM dipei.remate_concepto c) AS conceptos,
    (SELECT row_to_json(e) FROM (SELECT fk_usuario, fk_negocio, evento_operacion, evento_cambios #- '{antes,creado}' #- '{despues,creado}' AS cambios, evento_ip, evento_origen
        FROM dipei.evento WHERE evento_tabla = 'remate_concepto' AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e) AS evento";
$caso = fn (string $ruta, string $sesion, array $datos, string $efecto, array $extra = []) => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true,
    'datos' => $datos, 'usuario' => $sesion, 'antes' => array_merge($restaurar, $extra), 'efecto' => $efecto, 'despues' => $restaurar];
$ajax = fn (string $ruta, array $datos, string $sesion = 'admin') => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $sesion];
$plantilla = 'Sr(a) {cliente}: su contrato {contrato} de {negocio} {cuando}. Prórroga {valor}. {remate}{informes}';

return [
    // Pantalla y panel de estado (WCD-FEAT-041). El panel lee respaldos, resoluciones, precios del oro, metas, la
    // revisión contable, la versión de PHP y las migraciones de sql/ de la instalación de CodeIgniter.
    'pantalla' => ['ruta' => 'centro_configuracion', 'antes' => $restaurar],
    'pantalla_jefe' => ['ruta' => 'centro_configuracion', 'usuario' => 'jefe_cfg_pantalla', 'antes' => $restaurar],
    'pantalla_cajero_negado' => ['ruta' => 'centro_configuracion', 'usuario' => 'cajero_cfg_pantalla'],
    'pantalla_sin_sesion' => ['ruta' => 'centro_configuracion', 'usuario' => 'ninguno'],
    'pantalla_reglas_incompletas' => ['ruta' => 'centro_configuracion', 'usuario' => 'cfg_reglas',
        'antes' => array_merge($restaurar, ['UPDATE dipei.parametros_vencidos SET parametro_activo = false WHERE tipo_compra = 4']), 'despues' => $restaurar],
    'pantalla_sin_reglas' => ['ruta' => 'centro_configuracion', 'usuario' => 'cfg_sin_reglas',
        'antes' => array_merge($restaurar, ['UPDATE dipei.parametros_vencidos SET parametro_activo = false']), 'despues' => $restaurar],
    'estado' => ['ruta' => 'configuracion_estado', 'ajax' => true, 'normalizar' => ['#"hora":"[0-9:]+"#' => '"hora":"H"']],
    'estado_jefe' => ['ruta' => 'configuracion_estado', 'ajax' => true, 'usuario' => 'jefe_cfg_estado', 'normalizar' => ['#"hora":"[0-9:]+"#' => '"hora":"H"']],
    'estado_sin_ajax' => ['ruta' => 'configuracion_estado'],
    'estado_por_post' => ['ruta' => 'configuracion_estado', 'ajax' => true, 'metodo' => 'POST'],
    // Ajustes
    'guardar_sin_ajax' => ['ruta' => 'configuracion_guardar', 'metodo' => 'POST', 'datos' => ['ajuste' => ['panel_oro_dias' => '5']], 'usuario' => 'cfg_sin_ajax'],
    'guardar_por_get' => ['ruta' => 'configuracion_guardar', 'ajax' => true, 'usuario' => 'cfg_get'],
    'guardar_vacio' => $caso('configuracion_guardar', 'cfg_vacio', ['motivo' => 'x'], $efectoAjustes),
    'guardar_invalido' => $caso('configuracion_guardar', 'cfg_invalido', ['ajuste' => ['panel_oro_dias' => '90', 'fotos_minimas' => '2', 'no_existe' => '1']], $efectoAjustes),
    'guardar' => $caso('configuracion_guardar', 'cfg_guardar', ['ajuste' => ['panel_oro_dias' => ' 7', 'fotos_minimas' => '1', 'aviso_dias_previos' => '0; 7;3,3',
        'aviso_canal' => 'whatsapp', 'aviso_ciclo_activo' => 'sí'], 'motivo' => "  Cambio   de\nprueba "], $efectoAjustes),
    'guardar_uno_jefe' => $caso('configuracion_guardar', 'jefe_cfg_guardar', ['ajuste' => ['aviso_texto' => $plantilla]], $efectoAjustes),
    'guardar_sin_cambios' => $caso('configuracion_guardar', 'cfg_igual', ['ajuste' => ['panel_oro_dias' => '3']], $efectoAjustes),
    'guardar_cajero' => $caso('configuracion_guardar', 'cajero_cfg_guardar', ['ajuste' => ['panel_oro_dias' => '5']], $efectoAjustes),
    // Vista previa del aviso
    'vista_previa' => $ajax('configuracion_vista_previa', ['plantilla' => $plantilla]),
    'vista_previa_vacia' => $ajax('configuracion_vista_previa', ['plantilla' => '']),
    'vista_previa_corta' => $ajax('configuracion_vista_previa', ['plantilla' => 'Hola']),
    'vista_previa_cajero' => $ajax('configuracion_vista_previa', ['plantilla' => $plantilla], 'cajero_cfg_vista'),
    // Reglas de vencidos
    'vencidos_nueva' => $caso('configuracion_vencidos_guardar', 'cfg_venc_nueva', ['id' => '0', 'tipo' => '3', 'desde' => '1001', 'hasta' => '0'], $efectoVencidos),
    'vencidos_nueva_valida' => $caso('configuracion_vencidos_guardar', 'cfg_venc_ok', ['id' => '0', 'tipo' => '4', 'desde' => '1', 'hasta' => '5', 'meses' => '1'],
        $efectoVencidos, ['UPDATE dipei.parametros_vencidos SET parametro_activo = false WHERE parametro_id = 12']),
    'vencidos_solape' => $caso('configuracion_vencidos_guardar', 'cfg_venc_solape', ['id' => '0', 'tipo' => '4', 'desde' => '3', 'hasta' => '7', 'meses' => '2'], $efectoVencidos),
    'vencidos_editar' => $caso('configuracion_vencidos_guardar', 'cfg_venc_editar', ['id' => '15', 'tipo' => '4', 'desde' => '16', 'hasta' => '999', 'meses' => '6'], $efectoVencidos),
    'vencidos_no_existe' => $caso('configuracion_vencidos_guardar', 'cfg_venc_no', ['id' => '999', 'tipo' => '1', 'desde' => '1', 'hasta' => '2', 'meses' => '3'], $efectoVencidos),
    'vencidos_tipo_malo' => $ajax('configuracion_vencidos_guardar', ['id' => '0', 'tipo' => '2', 'desde' => '1', 'hasta' => '2', 'meses' => '3']),
    'vencidos_hasta_menor' => $ajax('configuracion_vencidos_guardar', ['id' => '0', 'tipo' => '1', 'desde' => '5', 'hasta' => '2', 'meses' => '3']),
    'vencidos_meses_fuera' => $ajax('configuracion_vencidos_guardar', ['id' => '0', 'tipo' => '1', 'desde' => '1', 'hasta' => '2', 'meses' => '121']),
    'vencidos_desactivar' => $caso('configuracion_vencidos_activo', 'cfg_venc_off', ['id' => '14', 'activo' => '0'], $efectoVencidos),
    'vencidos_activar_solape' => $caso('configuracion_vencidos_activo', 'cfg_venc_on', ['id' => '14', 'activo' => '1'], $efectoVencidos,
        ['UPDATE dipei.parametros_vencidos SET parametro_activo = false, parametro_desde = 10 WHERE parametro_id = 14']),
    'vencidos_activar_sin_hasta' => $caso('configuracion_vencidos_activo', 'cfg_venc_null', ['id' => '13', 'activo' => '1'], $efectoVencidos,
        ['UPDATE dipei.parametros_vencidos SET parametro_activo = false, parametro_hasta = NULL WHERE parametro_id = 13']),
    'vencidos_activo_no_existe' => $ajax('configuracion_vencidos_activo', ['id' => '999', 'activo' => '0']),
    'vencidos_cajero' => $caso('configuracion_vencidos_activo', 'cajero_cfg_venc', ['id' => '14', 'activo' => '0'], $efectoVencidos),
    // Conceptos de remate
    'concepto_nuevo' => $caso('configuracion_conceptos_guardar', 'cfg_conc_nuevo', ['id' => '0', 'nombre' => '  Cliente   viajó ', 'orden' => '1500'], $efectoConceptos),
    'concepto_repetido' => $caso('configuracion_conceptos_guardar', 'cfg_conc_rep', ['id' => '0', 'nombre' => 'cliente abonó', 'orden' => '3'], $efectoConceptos),
    'concepto_corto' => $ajax('configuracion_conceptos_guardar', ['id' => '0', 'nombre' => 'ab', 'orden' => '3']),
    'concepto_renombrar' => $caso('configuracion_conceptos_guardar', 'cfg_conc_ren', ['id' => '5', 'nombre' => 'Artículo con daño', 'orden' => '-4'], $efectoConceptos),
    'concepto_no_existe' => $caso('configuracion_conceptos_guardar', 'cfg_conc_no', ['id' => '99', 'nombre' => 'Inexistente', 'orden' => '3'], $efectoConceptos),
    'concepto_desactivar' => $caso('configuracion_conceptos_activo', 'cfg_conc_off', ['id' => '2', 'activo' => '0'], $efectoConceptos),
    'concepto_activar' => $caso('configuracion_conceptos_activo', 'cfg_conc_on', ['id' => '2', 'activo' => '1'], $efectoConceptos,
        ['UPDATE dipei.remate_concepto SET activo = false WHERE concepto_id = 2']),
    'concepto_activo_no_existe' => $ajax('configuracion_conceptos_activo', ['id' => '99', 'activo' => '1']),
];
