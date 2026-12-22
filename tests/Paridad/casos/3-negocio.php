<?php

/**
 * Ola 3 · Información del Punto (negocio 13 del administrador de prueba, permiso 76). Las escrituras cambian
 * dipei.negocio y versionan dipei.info_factura; 'antes' y 'despues' devuelven el negocio 13 a su estado de la
 * copia (versión vigente 31) y borran las versiones creadas en la prueba. Se compara el negocio, cuántas
 * versiones hay, la vigente (sin su id) y los avisos.
 */
$restaurar = ["UPDATE dipei.negocio SET negocio_globus = 'D01', negocio_email = 'grupodiamantehys@gmail.com', fk_ciudad = 66001, impresora_pos = 'POS',
        negocio_plazo = 4, negocio_sobre = 10, negocio_manual = false, estado_iva = true WHERE negocio_id = 13",
    'DELETE FROM dipei.info_factura WHERE fk_negocio = 13 AND info_id > 31',
    'UPDATE dipei.info_factura SET info_estado = (info_id = 31) WHERE fk_negocio = 13 AND info_estado IS DISTINCT FROM (info_id = 31)'];
$efecto = "SELECT n.negocio_globus, n.negocio_email, n.fk_ciudad, n.impresora_pos, n.negocio_plazo, n.negocio_sobre, n.negocio_manual, n.estado_iva,
    (SELECT count(*) FROM dipei.info_factura WHERE fk_negocio = 13) AS versiones,
    (SELECT count(*) FROM dipei.info_factura WHERE fk_negocio = 13 AND info_estado) AS vigentes,
    (SELECT row_to_json(i)::jsonb - 'info_id' - 'info_fecha' FROM dipei.info_factura i WHERE fk_negocio = 13 AND info_estado LIMIT 1) AS vigente
    FROM dipei.negocio n WHERE n.negocio_id = 13";
$info = ['Codigo_Negocio' => 'D01', 'NIT_Negocio' => '900466069-2', 'Nombre_Negocio' => 'COMPRAVENTA PARIDAD', 'Punto_Negocio' => 'PEREIRA',
    'Propietario_Negocio' => 'GRUPO H&S S.A.S', 'Telefono_Negocio' => '6063469083', 'Direccion_Negocio' => 'CALLE 14 NO. 8-20',
    'Municipio_Negocio' => '66170', 'Email_Negocio' => 'paridad@prueba.local', 'Departamento_Negocio' => '66'];
$caso = fn (string $ruta, string $sesion, array $datos, string $metodo = 'POST') => ['ruta' => $ruta, 'metodo' => $metodo, 'datos' => $datos,
    'usuario' => $sesion, 'antes' => $restaurar, 'efecto' => $efecto, 'despues' => $restaurar, 'avisos' => true];

return [
    'pantalla' => ['ruta' => 'negocio', 'antes' => $restaurar],
    'pantalla_cajero' => ['ruta' => 'negocio', 'usuario' => 'cajero_negocio'],
    'info' => $caso('actualizar_negocio', 'neg_info', $info),
    'info_sin_cambios_en_factura' => $caso('actualizar_negocio', 'neg_info_igual', ['Email_Negocio' => 'otro@prueba.local'] + $info),
    'info_incompleta' => $caso('actualizar_negocio', 'neg_info_inc', ['NIT_Negocio' => ' '] + $info),
    'info_por_get' => $caso('actualizar_negocio', 'neg_info_get', $info, 'GET'),
    'impresion' => $caso('actualizar_impresion', 'neg_imp', ['No_Gravados_Negocio' => 'Pie no gravados de prueba', 'Gravados_Negocio' => 'Pie gravados de prueba',
        'Comercial_Negocio' => 'Gracias por su compra (prueba)', 'Impresora_Negocio' => 'POS2']),
    'impresion_incompleta' => $caso('actualizar_impresion', 'neg_imp_inc', ['No_Gravados_Negocio' => 'x', 'Gravados_Negocio' => 'y', 'Comercial_Negocio' => '', 'Impresora_Negocio' => 'POS2']),
    'reglas' => $caso('actualizar_reglas', 'neg_reglas', ['Meses_Plazo' => '5', 'Porcentaje_Compra' => '9', 'Consecutivo_Negocio' => 'true',
        'Regimen_Negocio' => 'REGIMEN COMUN', 'iva_Negocio_Activo' => 'false']),
    'reglas_mismo_regimen' => $caso('actualizar_reglas', 'neg_reglas_igual', ['Meses_Plazo' => '4', 'Porcentaje_Compra' => '10', 'Consecutivo_Negocio' => 'false',
        'Regimen_Negocio' => 'RESPONSABLES DE IVA', 'iva_Negocio_Activo' => 'true']),
    'reglas_incompletas' => $caso('actualizar_reglas', 'neg_reglas_inc', ['Meses_Plazo' => '5']),
    'reglas_cajero' => $caso('actualizar_reglas', 'cajero_neg_reglas', ['Meses_Plazo' => '5', 'Porcentaje_Compra' => '9', 'Consecutivo_Negocio' => 'true',
        'Regimen_Negocio' => 'REGIMEN COMUN', 'iva_Negocio_Activo' => 'false']),
];
