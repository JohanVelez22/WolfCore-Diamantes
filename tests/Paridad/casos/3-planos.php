<?php

/**
 * Ola 3 · Exportar a Plano (permiso 73), Parámetros Planos (81) y Plan de Cuentas (90), con el administrador de
 * prueba (negocio 13). Los planos se comparan byte a byte: las dos aplicaciones escriben el mismo archivo
 * public/planos/<negocio>.csv de la carpeta de CodeIgniter ('archivo' lo borra antes de cada una). Las escrituras
 * (plano_exportacion, caja_parametros, cuenta_contable) se devuelven al estado inicial: la primera vez se copia
 * el estado en tablas temporales de la conexión de la prueba y 'antes'/'despues' lo restauran.
 */
$carpeta = rtrim((string) (getenv('CI_RUTA_PUBLICA') ?: '/home/user/proyectodiamantes/'), '/').'/public/planos/';
$exportaciones = ['DELETE FROM dipei.plano_exportacion', "SELECT setval('dipei.plano_exportacion_exportacion_id_seq', 1, false)"];
$efectoExportacion = "SELECT COALESCE(json_agg(row_to_json(e)::jsonb - 'exportacion_fecha' ORDER BY exportacion_id), '[]') FROM dipei.plano_exportacion e";
$restaurar = [
    'CREATE TEMP TABLE IF NOT EXISTS par_cp AS SELECT * FROM dipei.caja_parametros',
    'CREATE TEMP TABLE IF NOT EXISTS par_cc AS SELECT * FROM dipei.cuenta_contable',
    'INSERT INTO dipei.cuenta_contable SELECT * FROM par_cc b WHERE NOT EXISTS (SELECT 1 FROM dipei.cuenta_contable c WHERE c.cuenta_contable_id = b.cuenta_contable_id)',
    'DELETE FROM dipei.caja_parametros WHERE caja_parametros_id NOT IN (SELECT caja_parametros_id FROM par_cp)',
    'INSERT INTO dipei.caja_parametros SELECT * FROM par_cp b WHERE NOT EXISTS (SELECT 1 FROM dipei.caja_parametros p WHERE p.caja_parametros_id = b.caja_parametros_id)',
    'UPDATE dipei.caja_parametros p SET descripcion = b.descripcion, cuenta = b.cuenta, cuenta_tipo = b.cuenta_tipo, caja_operacion = b.caja_operacion,
        debito = b.debito, porcentaje = b.porcentaje, fk_negocio = b.fk_negocio, campo_caja = b.campo_caja, indice = b.indice,
        indice_padre = b.indice_padre, tipo = b.tipo, fk_cuenta_contable = b.fk_cuenta_contable
        FROM par_cp b WHERE p.caja_parametros_id = b.caja_parametros_id AND row(p.*) IS DISTINCT FROM row(b.*)',
    'DELETE FROM dipei.cuenta_contable WHERE cuenta_contable_id NOT IN (SELECT cuenta_contable_id FROM par_cc)',
    'UPDATE dipei.cuenta_contable c SET cuenta_codigo = b.cuenta_codigo, cuenta_nombre = b.cuenta_nombre, cuenta_naturaleza = b.cuenta_naturaleza,
        cuenta_estado = b.cuenta_estado, cuenta_observacion = b.cuenta_observacion, cuenta_fecha = b.cuenta_fecha, fk_usuario = b.fk_usuario
        FROM par_cc b WHERE c.cuenta_contable_id = b.cuenta_contable_id AND row(c.*) IS DISTINCT FROM row(b.*)',
    "SELECT setval('dipei.caja_parametros_caja_parametros_id_seq', (SELECT max(caja_parametros_id) FROM par_cp)),
        setval('dipei.cuenta_contable_cuenta_contable_id_seq', (SELECT max(cuenta_contable_id) FROM par_cc))",
];
// Parámetros y cuentas que cambiaron frente a la copia inicial, más el último evento de cada tabla.
$efectoCatalogo = "SELECT json_build_object(
    'parametros', (SELECT json_agg(row_to_json(p) ORDER BY caja_parametros_id) FROM dipei.caja_parametros p
        WHERE NOT EXISTS (SELECT 1 FROM par_cp b WHERE row(b.*) IS NOT DISTINCT FROM row(p.*))),
    'parametros_borrados', (SELECT json_agg(caja_parametros_id) FROM par_cp b WHERE NOT EXISTS (SELECT 1 FROM dipei.caja_parametros p WHERE p.caja_parametros_id = b.caja_parametros_id)),
    'cuentas', (SELECT json_agg(row_to_json(c)::jsonb - 'cuenta_fecha' ORDER BY cuenta_contable_id) FROM dipei.cuenta_contable c
        WHERE NOT EXISTS (SELECT 1 FROM par_cc b WHERE row(b.*) IS NOT DISTINCT FROM row(c.*))),
    'cuentas_borradas', (SELECT json_agg(cuenta_contable_id) FROM par_cc b WHERE NOT EXISTS (SELECT 1 FROM dipei.cuenta_contable c WHERE c.cuenta_contable_id = b.cuenta_contable_id)),
    'evento', (SELECT json_agg(e) FROM (SELECT evento_tabla, evento_operacion, evento_cambios #- '{antes,cuenta_fecha}' #- '{despues,cuenta_fecha}' AS cambios,
        fk_usuario, evento_ip, evento_origen FROM dipei.evento WHERE evento_tabla IN ('caja_parametros', 'cuenta_contable')
        AND evento_origen IS NOT NULL ORDER BY evento_id DESC LIMIT 1) e))";
// Cuenta sintética sin uso (para modificar y eliminar).
$conCuentaLibre = array_merge($restaurar, [
    "INSERT INTO dipei.cuenta_contable (cuenta_contable_id, cuenta_codigo, cuenta_nombre, cuenta_naturaleza) VALUES (90001, '51959901', 'CUENTA DE PRUEBA PARIDAD', 'D')",
]);
$plano = fn (string $tipo, string $negocio, string $desde, string $hasta, string $prefijo = 'DTE1', string $consecutivo = '100') => [
    'ruta' => 'contables', 'metodo' => 'POST', 'usuario' => 'plano_'.$tipo.'_'.$negocio.'_'.$desde, 'avisos' => true,
    'datos' => ['fechaInicial' => $desde, 'fechaFinal' => $hasta, 'tipo' => $tipo, 'prefijo' => $prefijo, 'consecutivoInicial' => $consecutivo, 'negocioId' => $negocio],
    'archivo' => $carpeta.((int) $negocio ?: 13).'.csv', 'antes' => $exportaciones, 'efecto' => $efectoExportacion, 'despues' => $exportaciones,
];
$ajax = fn (string $ruta, array $datos, string $sesion = 'admin') => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $sesion];
$escritura = fn (string $ruta, string $sesion, array $datos, ?array $antes = null) => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos,
    'usuario' => $sesion, 'antes' => $antes ?? $restaurar, 'efecto' => $efectoCatalogo, 'despues' => $restaurar];
$parametro = ['id' => '', 'operacion' => '3', 'descripcion' => '  prueba   paridad ', 'cuentaId' => '9', 'tipoCuenta' => '2', 'debito' => '0', 'cajaCampo' => '1', 'negocio' => '13'];
$cuenta = ['id' => '', 'codigo' => '5195 9902', 'nombre' => '  gastos   de prueba ', 'naturaleza' => 'd', 'observacion' => ' creada por la paridad '];

return [
    // Exportar a Plano
    'exportar' => ['ruta' => 'exportar_plano'],
    'exportar_generados' => ['ruta' => 'exportar_plano', 'datos' => ['generados' => '1']],
    'exportar_cajero' => ['ruta' => 'exportar_plano', 'usuario' => 'cajero_planos'],
    'prefijo_13' => $ajax('getPrefijoContable', ['negocio_id' => '13']),
    'prefijo_18' => $ajax('getPrefijoContable', ['negocio_id' => '18']),
    'prefijo_sin_prefijo' => $ajax('getPrefijoContable', ['negocio_id' => '15']),
    'prefijo_no_existe' => $ajax('getPrefijoContable', ['negocio_id' => '99999']),
    'prefijo_sin_id' => $ajax('getPrefijoContable', []),
    'contables_get' => ['ruta' => 'contables'],
    'contables_sin_prefijo' => ['ruta' => 'contables', 'metodo' => 'POST', 'usuario' => 'plano_sin_prefijo', 'avisos' => true,
        'datos' => ['fechaInicial' => '2026-12-01', 'fechaFinal' => '2026-12-19', 'tipo' => '1', 'prefijo' => '  ', 'consecutivoInicial' => '1', 'negocioId' => '13']],
    'contables_negocio_ajeno' => ['ruta' => 'contables', 'metodo' => 'POST', 'usuario' => 'cajero_plano_ajeno',
        'datos' => ['fechaInicial' => '2026-12-01', 'fechaFinal' => '2026-12-19', 'tipo' => '1', 'prefijo' => 'X', 'consecutivoInicial' => '1', 'negocioId' => '999']],
    'menores_13' => $plano('1', '13', '2026-12-01', '2026-12-19'),
    'menores_13_sin_consecutivo' => $plano('1', '13', '2026-11-01', '2026-11-30', 'dte1', ''),
    'mayores_13' => $plano('2', '13', '2026-12-01', '2026-12-19'),
    'mayores_13_sin_consecutivo' => $plano('2', '13', '2026-11-01', '2026-11-30', 'DTE1', ''),
    'niif_13' => $plano('3', '13', '2026-12-01', '2026-12-19'),
    'niif_todos_13' => $plano('4', '13', '2026-11-01', '2026-12-19', 'DTE1', '7'),
    'niif_negocio_sesion' => $plano('3', '', '2026-12-10', '2026-12-19'),
    'descargar' => ['ruta' => 'descargar_plano', 'usuario' => 'plano_descarga'],
    'menores_18' => $plano('1', '18', '2026-10-01', '2026-10-30', 'DOLAR'),
    'mayores_18' => $plano('2', '18', '2026-10-01', '2026-10-30', 'DOLAR'),
    'niif_18' => $plano('3', '18', '2026-10-01', '2026-10-30', 'DOLAR'),
    'mayores_16' => $plano('2', '16', '2026-12-01', '2026-12-19', 'INVC'),
    'niif_19' => $plano('3', '19', '2026-12-01', '2026-12-19', 'DTEG'),
    'menores_22' => $plano('1', '22', '2026-12-01', '2026-12-19', 'DTE4'),
    'sin_registros' => ['sin_archivo' => true] + $plano('3', '13', '2030-01-01', '2030-01-31'),
    'descargar_sin_archivo' => ['ruta' => 'descargar_plano', 'usuario' => 'plano_descarga'],

    // Parámetros Planos
    'parametros' => ['ruta' => 'parametros', 'antes' => $restaurar],
    'parametros_cajero' => ['ruta' => 'parametros', 'usuario' => 'cajero_parametros'],
    'parametro_sin_ajax' => ['ruta' => 'parametros_guardar', 'metodo' => 'POST', 'datos' => $parametro],
    'parametro_vacio' => $escritura('parametros_guardar', 'par_vacio', ['id' => '']),
    'parametro_no_existe' => $escritura('parametros_guardar', 'par_no_existe', ['id' => '999999'] + $parametro),
    'parametro_cuenta_titulo' => $escritura('parametros_guardar', 'par_titulo', ['cuentaId' => '999999'] + $parametro),
    'parametro_otro_negocio' => $escritura('parametros_guardar', 'par_otro', ['negocio' => '18'] + $parametro),
    'parametro_cuenta_inactiva' => $escritura('parametros_guardar', 'par_inactiva', ['cuentaId' => '10'] + $parametro,
        array_merge($restaurar, ['UPDATE dipei.cuenta_contable SET cuenta_estado = FALSE WHERE cuenta_contable_id = 10'])),
    'parametro_crear' => $escritura('parametros_guardar', 'par_crear', $parametro),
    'parametro_crear_todos' => $escritura('parametros_guardar', 'par_todos', ['negocio' => '', 'debito' => '1', 'cajaCampo' => '3'] + $parametro),
    'parametro_duplicado' => $escritura('parametros_guardar', 'par_dup', ['operacion' => '0', 'descripcion' => 'X', 'cuentaId' => '48', 'tipoCuenta' => '3',
        'debito' => '0', 'cajaCampo' => '3', 'negocio' => ''] + $parametro),
    'parametro_modificar' => $escritura('parametros_guardar', 'par_mod', ['id' => '12', 'descripcion' => 'retiro cliente modificado', 'cuentaId' => '47',
        'tipoCuenta' => '3', 'debito' => '1', 'cajaCampo' => '2', 'operacion' => '9', 'negocio' => '18']),
    'parametro_eliminar_sin_ajax' => ['ruta' => 'parametros_eliminar', 'metodo' => 'POST', 'datos' => ['id' => '12']],
    'parametro_eliminar_no_existe' => $escritura('parametros_eliminar', 'par_elim_no', ['id' => '999999']),
    'parametro_eliminar' => $escritura('parametros_eliminar', 'par_elim', ['id' => '12']),

    // Plan de Cuentas
    'plan_cuentas' => ['ruta' => 'plan_cuentas', 'antes' => $restaurar],
    'plan_cuentas_cajero' => ['ruta' => 'plan_cuentas', 'usuario' => 'cajero_plan'],
    'plan_cuentas_cajero_ajax' => ['ruta' => 'plan_cuentas_usos', 'metodo' => 'POST', 'ajax' => true, 'usuario' => 'cajero_plan_ajax', 'datos' => ['id' => '1']],
    'cuenta_sin_ajax' => ['ruta' => 'plan_cuentas_guardar', 'metodo' => 'POST', 'datos' => $cuenta],
    'cuenta_vacia' => $escritura('plan_cuentas_guardar', 'cc_vacia', ['id' => '']),
    'cuenta_codigo_malo' => $escritura('plan_cuentas_guardar', 'cc_malo', ['codigo' => '051', 'nombre' => str_repeat('n', 121), 'observacion' => str_repeat('o', 251)] + $cuenta),
    'cuenta_largo_malo' => $escritura('plan_cuentas_guardar', 'cc_largo', ['codigo' => '519'] + $cuenta),
    'cuenta_duplicada' => $escritura('plan_cuentas_guardar', 'cc_dup', ['codigo' => '11050501'] + $cuenta),
    'cuenta_naturaleza_aviso' => $escritura('plan_cuentas_guardar', 'cc_aviso', ['naturaleza' => 'C'] + $cuenta),
    'cuenta_crear' => $escritura('plan_cuentas_guardar', 'cc_crear', $cuenta),
    'cuenta_crear_confirmada' => $escritura('plan_cuentas_guardar', 'cc_conf', ['naturaleza' => 'C', 'confirmar' => '1', 'observacion' => ''] + $cuenta),
    'cuenta_no_existe' => $escritura('plan_cuentas_guardar', 'cc_no', ['id' => '999999'] + $cuenta),
    'cuenta_codigo_en_uso' => $escritura('plan_cuentas_guardar', 'cc_uso', ['id' => '13', 'codigo' => '42355502', 'nombre' => 'X', 'naturaleza' => 'C']),
    'cuenta_codigo_fija' => $escritura('plan_cuentas_guardar', 'cc_fija', ['id' => '4', 'codigo' => '13451002', 'nombre' => 'X', 'naturaleza' => 'D']),
    'cuenta_modificar' => $escritura('plan_cuentas_guardar', 'cc_mod', ['codigo' => '51959903', 'nombre' => 'renombrada', 'naturaleza' => 'D',
        'observacion' => 'x', 'id' => '90001'] + $cuenta, $conCuentaLibre),
    'cuenta_eliminar' => $escritura('plan_cuentas_eliminar', 'cc_el', ['id' => '90001'], $conCuentaLibre),
    'cuenta_estado_no_existe' => $escritura('plan_cuentas_estado', 'cc_est_no', ['id' => '999999', 'activa' => '0']),
    'cuenta_inactivar_en_uso' => $escritura('plan_cuentas_estado', 'cc_inact', ['id' => '13', 'activa' => '0']),
    'cuenta_activar' => $escritura('plan_cuentas_estado', 'cc_act', ['id' => '10', 'activa' => '1'],
        array_merge($restaurar, ['UPDATE dipei.cuenta_contable SET cuenta_estado = FALSE WHERE cuenta_contable_id = 10'])),
    'cuenta_eliminar_en_uso' => $escritura('plan_cuentas_eliminar', 'cc_el_uso', ['id' => '13']),
    'cuenta_eliminar_fija' => $escritura('plan_cuentas_eliminar', 'cc_el_fija', ['id' => '4']),
    'cuenta_eliminar_no_existe' => $escritura('plan_cuentas_eliminar', 'cc_el_no', ['id' => '999999']),
    'cuenta_usos' => $ajax('plan_cuentas_usos', ['id' => '13']),
    'cuenta_usos_fija_sin_uso' => $ajax('plan_cuentas_usos', ['id' => '8']),
    'cuenta_usos_no_existe' => $ajax('plan_cuentas_usos', ['id' => 'abc']),
    'cuadre_sin_fechas' => $ajax('plan_cuentas_cuadre', ['fechaInicial' => '', 'fechaFinal' => '2026-12-19']),
    'cuadre_rango_largo' => $ajax('plan_cuentas_cuadre', ['fechaInicial' => '2026-01-01', 'fechaFinal' => '2026-12-19']),
    'cuadre_invertido' => $ajax('plan_cuentas_cuadre', ['fechaInicial' => '2026-12-19', 'fechaFinal' => '2026-12-01']),
    'cuadre_diciembre' => $ajax('plan_cuentas_cuadre', ['fechaInicial' => '2026-12-01', 'fechaFinal' => '2026-12-19']),
    'cuadre_vacio' => $ajax('plan_cuentas_cuadre', ['fechaInicial' => '2030-01-01', 'fechaFinal' => '2030-01-31']),
];
