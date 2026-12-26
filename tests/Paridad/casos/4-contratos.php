<?php

/**
 * Ola 4 · Contratos (WCD-FEAT-042): formularios de compra (3–7, 35, 36), precontratos (compra_tmp), cliente por
 * AJAX y guardar_compras (dipei.fn_compra_nueva + artículos o vehículo + fotos). Con el administrador de prueba
 * (negocio 13). Las compras de prueba salen con id 990500 en adelante (la secuencia se pone ahí antes de cada
 * aplicación) y se borran después con sus artículos, vehículo y caja; los precontratos de prueba son 990600+.
 * Persona sintética 990301 (PARIDAD301); las personas nuevas PARIDAD420/421 se borran al final. Fotos sintéticas
 * de tests/Paridad/archivos/; la compra 20 del laboratorio recibe dos fotos sintéticas para probar que una compra
 * con contrato de origen las hereda.
 */
$hoy = date('Y-m-d');
$publica = rtrim((string) (getenv('CI_RUTA_PUBLICA') ?: '/home/user/proyectodiamantes/'), '/').'/public/imagen/13/compras/';
$archivos = __DIR__.'/../archivos/';
$origen = $publica.'20/';
if (! is_file($origen.'20_.jpg')) {
    @mkdir($origen, 0777, true);
    copy($archivos.'foto1.jpg', $origen.'20_.jpg');
    copy($archivos.'foto1.jpg', $origen.'20_1.jpg');
}
array_map('unlink', glob($publica.'990500/*.jpg') ?: []); // restos de una corrida anterior
$fotos = [$publica.'990500/990500_.jpg', $publica.'990500/990500_1.jpg', $publica.'990500/990500_2.jpg'];
$reiniciarPersona = "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
    ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
        persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1";
$limpiar = [
    'DELETE FROM dipei.deco WHERE fk_compra >= 990500',
    'DELETE FROM dipei.vehiculo WHERE fk_compra >= 990500',
    'UPDATE dipei.compra SET fk_caja = NULL WHERE compra_id >= 990500',
    'DELETE FROM dipei.caja WHERE fk_compra >= 990500',
    // WCD-FIN-015: la aprobación de un contrato de valor alto apunta al contrato
    "DO \$\$ BEGIN IF to_regclass('dipei.contrato_alto') IS NOT NULL THEN DELETE FROM dipei.contrato_alto WHERE fk_compra >= 990500; END IF; END \$\$",
    'DELETE FROM dipei.compra WHERE compra_id >= 990500',
    "DELETE FROM dipei.compra_tmp WHERE compra_tmp_id >= 990600 OR compra_obser LIKE 'PARIDAD%'",
    "DELETE FROM dipei.persona WHERE persona_cedula IN ('PARIDAD420', 'PARIDAD421')",
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "SELECT setval('dipei.vehiculo_vehiculo_id_seq', (SELECT max(vehiculo_id) FROM dipei.vehiculo))",
    "SELECT setval('dipei.compra_tmp_compra_tmp_id_seq', (SELECT max(compra_tmp_id) FROM dipei.compra_tmp))",
    "SELECT setval('dipei.persona_persona_id_seq', (SELECT max(persona_id) FROM dipei.persona WHERE persona_id < 990000))",
    $reiniciarPersona,
];
$preparar = array_merge($limpiar, [
    "SELECT setval('dipei.compra_compra_id_seq', 990500, false)",
    "SELECT setval('dipei.compra_tmp_compra_tmp_id_seq', 990600, false)",
]);
$precontrato = "INSERT INTO dipei.compra_tmp (compra_tmp_id, fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_fechaco, compra_plazo, compra_valactual,
    compra_obser, fk_tipo_compra, deco_tmp, compra_sobre_tmp) VALUES (990601, 13, 101, 990001, 990301, '{$hoy}', 4, 1250000, 'PARIDAD TMP GUARDADO', 1,
    '{\"Articulos\": [{\"item\": \"1\", \"valor\": \"1,250,000\", \"detalle\": \"anillo\", \"subgrupo\": \"47\"}]}', 7.5)";
$efecto = "SELECT (SELECT json_agg(x) FROM (SELECT c.compra_id, c.fk_negocio, c.fk_usuario, c.fk_avaluador, p.persona_cedula, c.compra_compra, c.compra_sobre,
        c.compra_fechaco, c.compra_plazo, c.compra_fecvenci, c.compra_valorico, c.compra_valactual, c.compra_valsal, c.compra_obser, c.compra_tipo,
        c.fk_tipo_compra, c.fk_estado_compra, c.fk_compra_origen, ca.caja_descripcion, ca.caja_egreso, ca.fk_caja_tipo, ca.caja_fecha, ca.cod_compra,
        (SELECT json_agg(d ORDER BY d.deco_conse) FROM (SELECT deco_conse, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven,
            deco_valor_min_admin, deco_estado FROM dipei.deco WHERE fk_compra = c.compra_id) d) AS articulos,
        (SELECT row_to_json(v) FROM (SELECT vehiculo_placa, vehiculo_modelo, vehiculo_clase, vehiculo_color, vehiculo_servicio, vehiculo_marca, vehiculo_chasis,
            vehiculo_motor, vehiculo_cilindraje, vehiculo_kilometraje, vehiculo_observacion, vehiculo_linea, vehiculo_importado, fk_negocio
            FROM dipei.vehiculo WHERE fk_compra = c.compra_id) v) AS vehiculo
        FROM dipei.compra c JOIN dipei.persona p ON p.persona_id = c.fk_persona LEFT JOIN dipei.caja ca ON ca.caja_id = c.fk_caja
        WHERE c.compra_id >= 990500 ORDER BY c.compra_id) x) AS compras,
    (SELECT json_agg(t) FROM (SELECT compra_tmp_id, fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_fechaco, compra_plazo, compra_valactual, compra_obser,
        fk_tipo_compra, deco_tmp, compra_sobre_tmp FROM dipei.compra_tmp WHERE compra_tmp_id >= 990600 OR compra_obser LIKE 'PARIDAD%' ORDER BY compra_tmp_id) t) AS precontratos,
    (SELECT json_agg(p) FROM (SELECT persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email, documento_tipo
        FROM dipei.persona WHERE persona_cedula IN ('PARIDAD301', 'PARIDAD420', 'PARIDAD421') ORDER BY persona_cedula) p) AS personas";
$contrato = ['idCliente' => '990301', 'Cedula_Cliente' => 'PARIDAD301', 'Telefono_Cliente' => '3015554200', 'Nombres_Cliente' => 'cliente contrato',
    'Apellidos_Cliente' => 'de paridad', 'Direccion_Cliente' => 'calle 42', 'Email_Cliente' => 'contrato@prueba.local', 'Departamento_Cliente' => '66',
    'Municipio_Cliente' => '66001', 'Fecha_Compra' => $hoy, 'Numero_Compra' => '181730', 'Avaluador_Articulo' => '990001', 'TotalFilas' => '2',
    'Grupo_Articulo1' => '3', 'Subgrupo_Articulo1' => '47', 'Detalle_Articulo1' => 'anillo oro 18k', 'Peso_Articulo1' => '3.5', 'Precioso_Oro1' => '3.2',
    'Valor_Articulo1' => '1.250.000', 'ValorMinimo_Articulo1' => '', 'Grupo_Articulo2' => '3', 'Subgrupo_Articulo2' => '47', 'Detalle_Articulo2' => 'cadena',
    'Peso_Articulo2' => '10', 'Precioso_Oro2' => '9.8', 'Valor_Articulo2' => '2,400,000', 'ValorMinimo_Articulo2' => '2.600.000', 'Meses_Plazo' => '4',
    'Porcentaje_Compra' => '10', 'Observacion_Compra' => 'paridad con contrato', 'tipo_compra' => '1', 'rutaCompras' => 'compras', 'PreContratoId' => '0'];
$vehiculo = ['tipo_compra' => '4', 'rutaCompras' => 'compras_vehiculos', 'Numero_Compra' => '401518', 'TotalFilas' => '1', 'Valor_Articulo1' => '15.000.000',
    'Subgrupo_Articulo1' => '', 'Placa_Vehiculo' => 'prb420', 'Clase_Vehiculo' => 'motocicleta', 'Marca_Vehiculo' => 'marca', 'Servicio_Vehiculo' => 'particular',
    'Modelo_Vehiculo' => '2020', 'Color_Vehiculo' => 'rojo', 'Linea_Vehiculo' => 'linea x', 'Ciudad_Vehiculo' => 'pereira', 'Cilindraje_Vehiculo' => '150',
    'Motor_Vehiculo' => 'm420', 'Chasis_Vehiculo' => 'c420', 'Kilometraje_Vehiculo' => '12000', 'observacion' => 'sin golpes',
    'Observacion_Compra' => 'paridad con vehiculo'] + $contrato;
$almacen = ['tipo_compra' => '2', 'rutaCompras' => 'compras_almacen', 'Numero_Compra' => '16669', 'TotalFilas' => '1', 'Valor_Articulo1' => '800.000',
    'ValorMinimo_Articulo1' => '950.000', 'Venta_Compra' => '1.100.000', 'Observacion_Compra' => 'paridad con almacen', 'Meses_Plazo' => '', 'Porcentaje_Compra' => '',
    'idCliente' => '', 'Cedula_Cliente' => ''] + $contrato;
$escritura = fn (string $usuario, array $datos, array $extra = []) => $extra + ['ruta' => 'guardar_compras', 'metodo' => 'POST', 'datos' => $datos,
    'usuario' => $usuario, 'antes' => $preparar, 'efecto' => $efecto, 'despues' => $limpiar, 'avisos' => true];
$ajax = ['ajax' => true, 'metodo' => 'POST'];
$ajaxEscritura = fn (string $ruta, string $usuario, array $datos, array $antes = []) => ['ruta' => $ruta, 'datos' => $datos, 'usuario' => $usuario,
    'antes' => array_merge($preparar, $antes), 'efecto' => $efecto, 'despues' => $limpiar] + $ajax;

return [
    'compras' => ['ruta' => 'compras'],
    'compras_mayores' => ['ruta' => 'compras_mayores'],
    'compras_vehiculos' => ['ruta' => 'compras_vehiculos'],
    'compras_almacen' => ['ruta' => 'compras_almacen'],
    'compras_almacen_mayores' => ['ruta' => 'compras_almacen_mayores'],
    'vencidas_compras_almacen' => ['ruta' => 'vencidas_compras_almacen'],
    'vencidas_compras_almacen_mayores' => ['ruta' => 'vencidas_compras_almacen_mayores'],
    'compras_cajero' => ['ruta' => 'compras', 'usuario' => 'cajero_con_c'],
    'compras_jefe' => ['ruta' => 'compras_almacen', 'usuario' => 'jefe_con_a'],
    'compras_sin_sesion' => ['ruta' => 'compras', 'usuario' => 'ninguno'],
    'compras_con_impresion' => ['ruta' => 'compras', 'datos' => ['print' => 'contrato', 'idCompra' => '990500']],
    'compras_almacen_con_qr' => ['ruta' => 'compras_almacen', 'datos' => ['print' => 'qr', 'idCompra' => '990500']],
    'compras_con_precontrato' => ['ruta' => 'compras', 'antes' => array_merge($preparar, [$precontrato]), 'despues' => $limpiar],
    'listado_precontratos' => ['ruta' => 'compras/C_Compras/listadoPreContratos', 'datos' => ['tipoCompra' => '1'],
        'antes' => array_merge($preparar, [$precontrato]), 'despues' => $limpiar] + $ajax,
    'listado_otro_tipo' => ['ruta' => 'compras/C_Compras/listadoPreContratos', 'datos' => ['tipoCompra' => '3']] + $ajax,
    'listar_precontrato' => ['ruta' => 'compras/C_Compras/listarPreContrato', 'datos' => ['tipoCompra' => '1', 'compraTmpId' => '990601'],
        'antes' => array_merge($preparar, [$precontrato]), 'despues' => $limpiar] + $ajax,
    'listar_precontrato_vacio' => ['ruta' => 'compras/C_Compras/listarPreContrato', 'datos' => ['tipoCompra' => '1', 'compraTmpId' => '']] + $ajax,
    'listado_sin_ajax' => ['ruta' => 'compras/C_Compras/listadoPreContratos', 'metodo' => 'POST', 'datos' => ['tipoCompra' => '1']],
    'listado_sin_sesion' => ['ruta' => 'compras/C_Compras/listadoPreContratos', 'usuario' => 'ninguno', 'datos' => ['tipoCompra' => '1']] + $ajax,
    'guardar_precontrato' => $ajaxEscritura('compras/C_Compras/compraTemporal', 'con_tmp1', ['tipoCompra' => '1', 'valorArticulos' => ['1,250,000', '300,000'],
        'totalFilas' => '2', 'avaluador' => '990001', 'idCliente' => '990301', 'fechaContrato' => $hoy, 'plazo' => '3', 'observacion' => 'PARIDAD TMP NUEVO',
        'articulos' => [['item' => '1', 'valor' => '1,250,000', 'detalle' => 'anillo'], ['item' => '2', 'valor' => '300,000', 'detalle' => 'aretes']], 'porcentaje' => '8']),
    'guardar_precontrato_sin_ajax' => ['ajax' => false] + $ajaxEscritura('compras/C_Compras/compraTemporal', 'con_tmp2', ['tipoCompra' => '1', 'totalFilas' => '0',
        'avaluador' => '990001', 'idCliente' => '990301', 'fechaContrato' => $hoy, 'plazo' => '3', 'observacion' => 'PARIDAD TMP SIN AJAX', 'porcentaje' => '8']),
    'eliminar_precontrato' => $ajaxEscritura('compras/C_Compras/eliminarPreContrato', 'con_tmp3', ['preContratoEliminar' => '990601', 'tipoCompra' => '1'], [$precontrato]),
    'eliminar_precontrato_otro_tipo' => $ajaxEscritura('compras/C_Compras/eliminarPreContrato', 'con_tmp4', ['preContratoEliminar' => '990601', 'tipoCompra' => '3'], [$precontrato]),
    'eliminar_precontrato_cero' => $ajaxEscritura('compras/C_Compras/eliminarPreContrato', 'con_tmp5', ['preContratoEliminar' => '0', 'tipoCompra' => '1'], [$precontrato]),
    'eliminar_precontrato_cajero' => ['usuario' => 'cajero_con_tmp'] + $ajaxEscritura('compras/C_Compras/eliminarPreContrato', 'x', ['preContratoEliminar' => '990601', 'tipoCompra' => '1'], [$precontrato]),
    'crear_persona' => $ajaxEscritura('compras/C_GuardarCompras/crearPersonaPreContrato', 'con_per1', ['cedula' => 'PARIDAD421', 'nombres' => 'nueva ñandú',
        'apellidos' => 'persona', 'idCiudad' => '66001', 'direccion' => 'calle 421', 'telefono' => '3004210000', 'email' => 'nueva@prueba.local'], ),
    'actualizar_cliente' => $ajaxEscritura('compras/C_GuardarCompras/actualizarDatosCliente', 'con_per2', ['idCliente' => '990301', 'idCiudad' => '66001',
        'nombre' => 'Nombre Sin Mayúsculas', 'apellido' => 'apellido', 'direccion' => 'calle 9', 'telefono' => '3009990000', 'email' => 'otro@prueba.local']),
    'guardar_contrato' => $escritura('con_g1', $contrato),
    'guardar_contrato_con_precontrato' => $escritura('con_g2', ['PreContratoId' => '990601'] + $contrato, ['antes' => array_merge($preparar, [$precontrato])]),
    'guardar_contrato_cliente_nuevo' => $escritura('con_g3', ['idCliente' => '', 'Cedula_Cliente' => 'PARIDAD420', 'Nombres_Cliente' => 'nuevo',
        'Apellidos_Cliente' => 'cliente', 'Direccion_Cliente' => '', 'Telefono_Cliente' => '', 'Email_Cliente' => ''] + $contrato),
    'guardar_contrato_por_documento' => $escritura('con_g4', ['idCliente' => '', 'Porcentaje_Compra' => '7'] + $contrato),
    'guardar_contrato_porcentaje_decimal' => $escritura('con_g4', ['Porcentaje_Compra' => '7.5'] + $contrato),
    'guardar_contrato_porcentaje_con_coma' => $escritura('con_g4', ['Porcentaje_Compra' => '7,5'] + $contrato),
    'guardar_contrato_porcentaje_minimo' => $escritura('con_g4', ['Porcentaje_Compra' => '4'] + $contrato),
    'guardar_contrato_porcentaje_menor' => $escritura('con_g4', ['Porcentaje_Compra' => '3'] + $contrato),
    'guardar_contrato_porcentaje_mayor' => $escritura('con_g4', ['Porcentaje_Compra' => '11'] + $contrato),
    'guardar_contrato_con_fotos' => $escritura('con_g5', $contrato, ['archivo' => $fotos,
        'subidas' => ['foto_1' => $archivos.'foto1.jpg', 'foto_2' => $archivos.'falsa.jpg', 'foto_3' => $archivos.'foto2.png']]),
    'guardar_mayores' => $escritura('con_g6', ['tipo_compra' => '3', 'rutaCompras' => 'compras_mayores', 'Numero_Compra' => '1'] + $contrato),
    'guardar_vehiculo' => $escritura('con_g7', $vehiculo),
    'guardar_almacen' => $escritura('con_g8', $almacen, ['archivo' => $fotos, 'subidas' => ['foto_1' => $archivos.'foto2.png']]),
    'guardar_almacen_mayores' => $escritura('con_g9', ['tipo_compra' => '5', 'rutaCompras' => 'compras_almacen_mayores', 'Numero_Compra' => '1'] + $almacen),
    'guardar_vencida_almacen_con_origen' => $escritura('con_g10', ['rutaCompras' => 'vencidas_compras_almacen', 'compraVencida' => '1', 'Compra_Origen' => '20',
        'Fecha_Compra' => '2025-03-15'] + $almacen, ['archivo' => $fotos]),
    'guardar_fecha_fuera_de_rango' => $escritura('con_e1', ['Fecha_Compra' => '2020-01-01'] + $contrato),
    'guardar_valor_negativo' => $escritura('con_e2', ['Valor_Articulo2' => '-5000'] + $contrato),
    'guardar_valor_con_decimales' => $escritura('con_e3', ['ValorMinimo_Articulo1' => '1000.50'] + $contrato),
    'guardar_sin_valor' => $escritura('con_e4', ['Valor_Articulo1' => '0', 'Valor_Articulo2' => ''] + $contrato),
    // WCD-FIX-015 y WCD-UX-015: hueco en la numeración, artículo sin valor y conteo distinto del de la pantalla
    'guardar_con_hueco' => $escritura('con_g11', array_diff_key(['Subgrupo_Articulo3' => '47', 'Detalle_Articulo3' => 'cadena', 'Peso_Articulo3' => '7',
        'Precioso_Oro3' => '7', 'Valor_Articulo3' => '300.000'] + $contrato, array_flip(['Grupo_Articulo2', 'Subgrupo_Articulo2', 'Detalle_Articulo2', 'Peso_Articulo2', 'Precioso_Oro2', 'Valor_Articulo2', 'ValorMinimo_Articulo2']))),
    'guardar_articulo_sin_valor' => $escritura('con_e9', ['Valor_Articulo2' => '', 'PreContratoId' => '990601'] + $contrato, ['antes' => array_merge($preparar, [$precontrato])]),
    'guardar_fila_repetida' => $escritura('con_e10', ['TotalFilas' => '3'] + $contrato),
    'guardar_total_distinto' => $escritura('con_e11', ['Conteo_Articulos' => '2', 'Conteo_Total' => '1'] + $contrato),
    'guardar_precontrato_incompleto' => $ajaxEscritura('compras/C_Compras/compraTemporal', 'con_tmp6', ['tipoCompra' => '1', 'valorArticulos' => ['100,000', ''],
        'totalFilas' => '2', 'avaluador' => '990001', 'idCliente' => '990301', 'fechaContrato' => $hoy, 'plazo' => '3', 'observacion' => 'PARIDAD TMP INCOMPLETO',
        'articulos' => [['item' => '1', 'valor' => '100,000'], ['item' => '2', 'valor' => '']], 'porcentaje' => '8']),
    'guardar_porcentaje_alto' => $escritura('con_e5', ['Porcentaje_Compra' => '101'] + $contrato),
    'guardar_plazo_invalido' => $escritura('con_e6', ['Meses_Plazo' => '4.5'] + $contrato),
    'guardar_tipo_invalido' => $escritura('con_e7', ['tipo_compra' => '9'] + $contrato),
    'guardar_sin_datos' => ['ruta' => 'guardar_compras', 'usuario' => 'con_e8'],
    'guardar_cajero' => $escritura('cajero_con_g', $contrato),
    'guardar_sin_sesion' => $escritura('ninguno', $contrato),
];
