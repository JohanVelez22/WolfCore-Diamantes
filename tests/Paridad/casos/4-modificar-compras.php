<?php

/**
 * Ola 4 · Operaciones › Modificar compras y Corregir datos (WCD-FEAT-052): pantallas (43–47), consulta AJAX, guardar la
 * modificación (actualizar_compras → dipei.fn_compra_modificar) y Corregir datos (modificar_compras_datos,
 * corregir_datos_compra). Con el administrador de prueba (negocio 13). Compras sintéticas fijas 990150–990153 (cliente
 * PARIDAD301, desde el 2026-12-01): 990150 contrato normal de $1.000.000 con dos artículos, 990151 compra directa de
 * $500.000, 990152 contrato de vehículo de $3.000.000 y 990153 contrato vendido (estado 4, para el rechazo de Corregir).
 * Se crean la primera vez y antes de cada aplicación vuelven a sus datos originales (compra, artículos, vehículo, caja,
 * cliente); el histórico que escribe fn_compra_modificar se borra. Modificar no cambia el estado, así que no deja filas en
 * dipei.historial_estado_compra. Los eventos no se pueden borrar: se comparan los nuevos de la secuencia (los de auditoría
 * de los disparadores usan ids propios muy altos y no se comparan).
 * Los rechazos de la base (contrato renovado, fecha mal escrita) dan error 500 en el CodeIgniter del laboratorio
 * (db_debug) y no se comparan aquí: están en tests/Feature/Compras/ModificarComprasTest.php.
 */
$rango = fn (string $columna) => "$columna BETWEEN 990150 AND 990199";
$contrato = fn (int $id, int $compra, int $tipo, int $persona, int $valor, int $porcentaje, int $estado) => "SELECT setval('dipei.compra_compra_id_seq', {$id}, false), dipei.fn_compra_nueva({$persona}, 13, 101, 990001, {$compra}, {$tipo}, '2026-12-01', 4, {$valor}, {$porcentaje}, 'PARIDAD MODIFICAR', '47', {$estado}, NULL, false, 0)
    WHERE NOT EXISTS (SELECT 1 FROM dipei.compra WHERE compra_id = {$id})";
$preparar = [
    "INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES (990301, 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01')
        ON CONFLICT (persona_id) DO UPDATE SET fk_ciudad = 66001, persona_cedula = 'PARIDAD301', persona_nombre = 'CLIENTE', persona_apellido = 'DE PARIDAD',
            persona_direccion = 'CALLE 301', persona_telefono = '3010000000', persona_email = 'cliente@prueba.local', documento_tipo = 1",
    $contrato(990150, 99015001, 1, 990301, 1000000, 10, 1),
    $contrato(990151, 99015002, 2, 305, 500000, 0, 3),
    $contrato(990152, 99015003, 4, 990301, 3000000, 5, 1),
    $contrato(990153, 99015004, 1, 990301, 700000, 10, 1),
    "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
    "UPDATE dipei.compra SET compra_sobre = CASE compra_id WHEN 990151 THEN 0 WHEN 990152 THEN 0.05 ELSE 0.1 END, compra_fechaco = '2026-12-01',
        compra_plazo = 4, compra_fecvenci = dipei.fn_vencimiento('2026-12-01', 4), compra_feculpago = '2026-12-01',
        compra_valorico = CASE compra_id WHEN 990150 THEN 1000000 WHEN 990151 THEN 500000 WHEN 990152 THEN 3000000 ELSE 700000 END,
        compra_valactual = CASE compra_id WHEN 990150 THEN 1000000 WHEN 990151 THEN 500000 WHEN 990152 THEN 3000000 ELSE 700000 END,
        fk_avaluador = 990001, compra_obser = 'PARIDAD MODIFICAR', fk_persona = CASE compra_id WHEN 990151 THEN 305 ELSE 990301 END,
        compra_valpro = 0, compra_valabon = 0 WHERE ".$rango('compra_id'),
    'UPDATE dipei.compra SET fk_estado_compra = 4 WHERE compra_id = 990153 AND fk_estado_compra <> 4',
    "UPDATE dipei.caja SET caja_egreso = c.compra_valorico, caja_fecha = '2026-12-01', fk_persona = c.fk_persona, caja_activa = true
        FROM dipei.compra c WHERE c.fk_caja = caja_id AND ".$rango('c.compra_id'),
    'DELETE FROM dipei.historico WHERE '.$rango('compra_id'),
    "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    'DELETE FROM dipei.deco WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
    "INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin) VALUES
        (1, 990150, 47, 'ANILLO DE PARIDAD', 3, 2.5, 600000, 600000, true, 600000), (2, 990150, 47, 'CADENA DE PARIDAD', 2, 1.5, 400000, 400000, true, 400000),
        (1, 990151, 10, 'EQUIPO DE SONIDO DE PARIDAD', 0, 0, 500000, 550000, true, 550000), (1, 990153, 47, 'PULSO DE PARIDAD', 2, 2, 700000, 700000, true, 700000)",
    'DELETE FROM dipei.vehiculo WHERE '.$rango('fk_compra'),
    "SELECT setval('dipei.vehiculo_vehiculo_id_seq', (SELECT max(vehiculo_id) FROM dipei.vehiculo))",
    "INSERT INTO dipei.vehiculo (fk_compra, fk_negocio, vehiculo_placa, vehiculo_modelo, vehiculo_clase, vehiculo_color, vehiculo_servicio, vehiculo_marca, vehiculo_linea, vehiculo_estado, vehiculo_importado)
        VALUES (990152, 13, 'PAR152', '2020', 'MOTOCICLETA', 'NEGRO', 'PARTICULAR', 'MARCA PARIDAD', 'LINEA 152', true, true)",
    'CREATE TEMP TABLE IF NOT EXISTS par_mod_evento (umbral bigint)',
    'DELETE FROM par_mod_evento',
    'INSERT INTO par_mod_evento SELECT last_value FROM dipei.evento_evento_id_seq',
];
$efecto = 'SELECT (SELECT json_agg(x) FROM (SELECT compra_id, compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_feculpago, compra_valorico,
        compra_valactual, fk_avaluador, compra_obser, fk_persona, fk_estado_compra FROM dipei.compra WHERE '.$rango('compra_id').' ORDER BY compra_id) x) AS compras,
    (SELECT json_agg(d) FROM (SELECT fk_compra, deco_conse, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin
        FROM dipei.deco WHERE '.$rango('fk_compra').' ORDER BY fk_compra, deco_estado DESC, deco_conse) d) AS articulos,
    (SELECT json_agg(v) FROM (SELECT vehiculo_placa, vehiculo_modelo, vehiculo_clase, vehiculo_color, vehiculo_servicio, vehiculo_marca, vehiculo_linea, vehiculo_chasis,
        vehiculo_motor, vehiculo_cilindraje, vehiculo_kilometraje, vehiculo_observacion, vehiculo_estado FROM dipei.vehiculo WHERE '.$rango('fk_compra').' ORDER BY vehiculo_id) v) AS vehiculos,
    (SELECT json_agg(c) FROM (SELECT c.fk_compra, c.caja_egreso, c.caja_fecha, c.fk_persona, c.caja_activa FROM dipei.caja c WHERE '.$rango('c.fk_compra').' ORDER BY c.caja_id) c) AS caja,
    (SELECT json_agg(p) FROM (SELECT persona_cedula, persona_nombre, persona_apellido, fk_ciudad, persona_direccion, persona_telefono, persona_email, documento_tipo
        FROM dipei.persona WHERE persona_id = 990301) p) AS cliente,
    (SELECT count(*) FROM dipei.historico WHERE '.$rango('compra_id').') AS historico,
    (SELECT json_agg(e) FROM (SELECT evento_tabla, evento_operacion, evento_descripcion, evento_observacion, evento_cambios FROM dipei.evento
        WHERE evento_id > (SELECT umbral FROM par_mod_evento) AND evento_id < 1000000000 AND fk_negocio = 13 ORDER BY evento_id) e) AS eventos';
$escritura = fn (string $ruta, array $datos, string $usuario, array $extra = []) => ['ruta' => $ruta, 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario,
    'antes' => $preparar, 'efecto' => $efecto] + $extra;
$ajax = fn (string $ruta, array $datos, string $usuario = 'informe') => ['ruta' => $ruta, 'metodo' => 'POST', 'ajax' => true, 'datos' => $datos, 'usuario' => $usuario, 'antes' => $preparar];
$corregir = fn (array $datos, string $usuario = 'mod_cor') => $escritura('corregir_datos_compra', $datos, $usuario, ['ajax' => true]);
$contratoBase = ['idCompra' => '990150', 'tipo_compra' => '1', 'Avaluador_Articulo' => '166', 'Fecha_Compra' => '2026-12-05', 'Meses_Plazo' => '6',
    'Porcentaje_Compra' => '8', 'Valor_Compra' => '800.000', 'Observacion_Modifiacion' => 'cambio de paridad', 'idCliente' => '990301',
    'Cedula_Cliente' => 'PARIDAD301', 'Nombres_Cliente' => 'Cliente', 'Apellidos_Cliente' => 'De Paridad', 'Municipio_Cliente' => '66001', 'Direccion_Cliente' => 'calle 301 b',
    'Telefono_Cliente' => '3019999999', 'Email_Cliente' => 'cliente@prueba.local', 'valorMinimo' => '0'];
$sinAvisoPhp = ['#<div style="border:1px solid \#990000;.*?</div>#s' => ''];

return [
    'pantalla_vigentes' => ['ruta' => 'modificar_compras'],
    'pantalla_mayores' => ['ruta' => 'modificar_compras_mayores'],
    'pantalla_vehiculos' => ['ruta' => 'modificar_compras_vehiculos', 'normalizar' => $sinAvisoPhp],
    'pantalla_almacen' => ['ruta' => 'modificar_compras_almacen'],
    'pantalla_almacen_mayores' => ['ruta' => 'modificar_compras_almacen_mayores'],
    'pantalla_sin_permiso' => ['ruta' => 'modificar_compras', 'usuario' => 'cajero_modificar'],
    'consulta_contrato' => $ajax('compras/C_ModificarCompras/consultarCompras', ['compra' => '99015001', 'tipo' => '1']),
    'consulta_almacen' => $ajax('compras/C_ModificarCompras/consultarCompras', ['compra' => '99015002', 'tipo' => '2']),
    'consulta_vehiculo' => $ajax('compras/C_ModificarCompras/consultarCompras', ['compra' => '99015003', 'tipo' => '4']),
    'consulta_no_encontrada' => $ajax('compras/C_ModificarCompras/consultarCompras', ['compra' => '99015099', 'tipo' => '1']),
    'consulta_sin_datos' => $ajax('compras/C_ModificarCompras/consultarCompras', ['compra' => '', 'tipo' => '1']),
    'modificar_contrato' => $escritura('actualizar_compras', $contratoBase + ['cantidadDetalles' => '2', 'inactivarDetalles2' => '2', 'TotalFilas' => '3',
        'Valor_Articulo3' => '200.000', 'Subgrupo_Articulo3' => '47', 'Detalle_Articulo3' => 'aretes de paridad', 'Peso_Articulo3' => '1', 'Precioso_Oro3' => '0.8'], 'mod_1'),
    // WCD-FIX-015: el valor no coincide con la suma de los artículos o un valor no es válido: no cambia nada
    'modificar_total_distinto' => $escritura('actualizar_compras', array_merge($contratoBase, ['cantidadDetalles' => '2', 'inactivarDetalles2' => '2', 'TotalFilas' => '3',
        'Valor_Compra' => '1.200.000', 'Valor_Articulo3' => '200.000', 'Subgrupo_Articulo3' => '47', 'Detalle_Articulo3' => 'aretes de paridad', 'Peso_Articulo3' => '1', 'Precioso_Oro3' => '0.8']), 'mod_6'),
    'modificar_valor_no_valido' => $escritura('actualizar_compras', array_merge($contratoBase, ['cantidadDetalles' => '2', 'inactivarDetalles2' => '2', 'TotalFilas' => '2',
        'Valor_Articulo2' => '200.5x', 'Subgrupo_Articulo2' => '47', 'Detalle_Articulo2' => 'aretes']), 'mod_7'),
    'modificar_contrato_cliente_nuevo' => $escritura('actualizar_compras', array_merge($contratoBase, ['idCliente' => '', 'cantidadDetalles' => '0', 'Valor_Compra' => '1.000.000']), 'mod_3'),
    'modificar_almacen_con_minimo' => $escritura('actualizar_compras', ['idCompra' => '990151', 'tipo_compra' => '2', 'Avaluador_Articulo' => '990001', 'Fecha_Compra' => '2026-12-02',
        'Valor_Compra' => '500,000', 'Observacion_Modifiacion' => 'ajuste', 'cantidadDetalles' => '0', 'valorMinimo' => '600,000'], 'mod_4', ['avisos' => true]),
    'modificar_vehiculo' => $escritura('actualizar_compras', array_merge($contratoBase, ['idCompra' => '990152', 'tipo_compra' => '4', 'Valor_Compra' => '3.100.000',
        'cantidadDetalles' => '1', 'inactivarDetalles1' => '1', 'Placa_Vehiculo' => 'par153', 'Modelo_Vehiculo' => '2021', 'Clase_Vehiculo' => 'motocicleta',
        'Color_Vehiculo' => 'rojo', 'Servicio_Vehiculo' => 'particular', 'Marca_Vehiculo' => 'marca', 'Chasis_Vehiculo' => 'ch1', 'Motor_Vehiculo' => 'mo1',
        'Cilindraje_Vehiculo' => '150', 'Kilometraje_Vehiculo' => '1000', 'observacion' => 'cambio', 'Linea_Vehiculo' => 'LINEA 153']), 'mod_5'),
    'modificar_porcentaje_decimal' => $escritura('actualizar_compras', array_merge($contratoBase, ['cantidadDetalles' => '0', 'Porcentaje_Compra' => '7.5']), 'mod_4'),
    'modificar_porcentaje_menor' => $escritura('actualizar_compras', array_merge($contratoBase, ['cantidadDetalles' => '0', 'Porcentaje_Compra' => '3']), 'mod_4'),
    // WCD-FIX-022: un contrato antiguo al 3 % se corrige sin tener que cambiarle el porcentaje
    'modificar_antiguo_con_su_porcentaje' => ['antes' => array_merge($preparar, ['UPDATE dipei.compra SET compra_sobre = 0.03 WHERE compra_id = 990150'])]
        + $escritura('actualizar_compras', array_merge($contratoBase, ['cantidadDetalles' => '0', 'Valor_Compra' => '1.000.000', 'Porcentaje_Compra' => '3']), 'mod_4'),
    'modificar_sin_permiso' => $escritura('actualizar_compras', $contratoBase + ['cantidadDetalles' => '0'], 'cajero_modificar'),
    'datos_correccion_contrato' => $ajax('modificar_compras_datos', ['compra' => '99015001', 'tipo' => '1']),
    'datos_correccion_almacen' => $ajax('modificar_compras_datos', ['compra' => '99015002', 'tipo' => '2']),
    'datos_correccion_vehiculo' => $ajax('modificar_compras_datos', ['compra' => '99015003', 'tipo' => '4']),
    'datos_correccion_vendida' => $ajax('modificar_compras_datos', ['compra' => '99015004', 'tipo' => '1']),
    'datos_correccion_inexistente' => $ajax('modificar_compras_datos', ['compra' => '99015099', 'tipo' => '1']),
    'datos_correccion_numero_mal' => $ajax('modificar_compras_datos', ['compra' => '9901-5001', 'tipo' => '1']),
    'datos_correccion_tipo_mal' => $ajax('modificar_compras_datos', ['compra' => '99015001', 'tipo' => '7']),
    'datos_correccion_sin_ajax' => ['ruta' => 'modificar_compras_datos', 'metodo' => 'POST', 'datos' => ['compra' => '99015001', 'tipo' => '1']],
    'datos_correccion_sin_permiso' => $ajax('modificar_compras_datos', ['compra' => '99015001', 'tipo' => '1'], 'cajero_modificar'),
    'corregir_contrato' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'teléfono  mal   escrito', 'avaluador' => '990001', 'observacion' => 'paridad modificar',
        'telefono' => '301-222 3333', 'direccion' => 'calle  301   b', 'email' => 'otro@prueba.local', 'ciudad' => '66001',
        'descrip' => ['ANILLO DE PARIDAD 18K'], 'subgrupo' => ['48'], 'peso' => ['3,5'], 'pesoOro' => ['']]),
    'corregir_sin_cambios' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'revisión sin cambios', 'avaluador' => '990001', 'observacion' => 'paridad  modificar',
        'telefono' => '3010000000', 'direccion' => 'calle 301', 'email' => 'cliente@prueba.local', 'ciudad' => '66001']),
    'corregir_subgrupo_de_otro_grupo' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'cambio de subgrupo', 'avaluador' => '166', 'observacion' => 'nueva observacion',
        'telefono' => '3010000000', 'direccion' => 'calle 301', 'email' => '', 'ciudad' => '66001', 'descrip' => ['ANILLO DE PARIDAD'], 'subgrupo' => ['10']]),
    'corregir_almacen' => $corregir(['compra' => '99015002', 'tipo' => '2', 'motivo' => 'descripción corregida', 'avaluador' => '990001', 'observacion' => 'PARIDAD MODIFICAR',
        'descrip' => ['EQUIPO DE SONIDO MARCA PARIDAD'], 'subgrupo' => ['10'], 'peso' => [''], 'pesoOro' => ['']]),
    'corregir_vehiculo' => $corregir(['compra' => '99015003', 'tipo' => '4', 'motivo' => 'placa mal escrita', 'avaluador' => '990001', 'observacion' => 'PARIDAD MODIFICAR',
        'telefono' => '3010000000', 'direccion' => 'CALLE 301', 'email' => 'cliente@prueba.local', 'ciudad' => '66001', 'vehiculo_placa' => 'par 152', 'vehiculo_clase' => 'motocicleta',
        'vehiculo_marca' => 'MARCA PARIDAD', 'vehiculo_linea' => 'LINEA 152', 'vehiculo_modelo' => '2020', 'vehiculo_color' => 'negro mate', 'vehiculo_servicio' => 'PARTICULAR']),
    'corregir_vehiculo_sin_placa' => $corregir(['compra' => '99015003', 'tipo' => '4', 'motivo' => 'placa mal escrita', 'avaluador' => '990001',
        'telefono' => '3010000000', 'ciudad' => '66001', 'vehiculo_placa' => ' ']),
    'corregir_motivo_corto' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'corto', 'avaluador' => '990001']),
    'corregir_avaluador_de_otro_punto' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'cambio de avaluador', 'avaluador' => '1']),
    'corregir_telefono_corto' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'teléfono corregido', 'avaluador' => '990001', 'telefono' => '12-34']),
    'corregir_email_mal' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'email corregido', 'avaluador' => '990001', 'telefono' => '3010000000', 'email' => 'no-es-email']),
    'corregir_ciudad_inexistente' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'ciudad corregida', 'avaluador' => '990001', 'telefono' => '3010000000', 'ciudad' => '1']),
    'corregir_peso_negativo' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'peso corregido', 'avaluador' => '990001', 'telefono' => '3010000000', 'ciudad' => '66001',
        'descrip' => ['ANILLO'], 'peso' => ['-1']]),
    'corregir_descripcion_vacia' => $corregir(['compra' => '99015001', 'tipo' => '1', 'motivo' => 'descripción corregida', 'avaluador' => '990001', 'telefono' => '3010000000', 'ciudad' => '66001',
        'descrip' => ['   ']]),
    'corregir_vendida' => $corregir(['compra' => '99015004', 'tipo' => '1', 'motivo' => 'teléfono corregido', 'avaluador' => '990001']),
];
