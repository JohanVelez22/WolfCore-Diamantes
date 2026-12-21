<?php

/*
 * Port de application/helpers/planos/planos_helper.php (Proyectodiamantes 3.9.0): generadores de los archivos
 * planos contables (formato Mekano, CSV separado por comas). Los usa App\Services\Planos\PlanosService::generar
 * (Exportar a Plano y cuadre del Plan de Cuentas). Se copia sin cambios de lógica: cualquier diferencia cambia
 * los archivos que recibe contabilidad, y la paridad los compara byte a byte contra CodeIgniter.
 * Se carga con App\Support\Planos\Planos::cargar().
 */

if (! function_exists('texto_latin1')) {
    /** UTF-8 → ISO-8859-1 (compat_helper de CodeIgniter). */
    function texto_latin1($texto)
    {
        return mb_convert_encoding((string) $texto, 'ISO-8859-1', 'UTF-8');
    }
}

if (! function_exists('planos_cuentas_fijas')) {
    /*
     * Cuentas que el generador escribe o compara por su código (fijas en este archivo y en
     * M_Planos, para el negocio 18). Solo informativo: la pantalla Plan de Cuentas las muestra
     * como "uso fijo" y no deja eliminarlas ni cambiarles el código.
     * Retorna array(codigo => array(textos de uso)).
     */
    function planos_cuentas_fijas()
    {
        return [
            '11050505' => ['NIIF: cierres de caja por día (ingreso por retroventas, renovación y vencidas; egreso de contratos recibidos)', 'Menores: total de la factura de venta (débito)'],
            '13050501' => ['NIIF: cuenta de cierre; sus créditos de retroventa (op. 0) y vencidas (op. 1) y sus débitos de recibidos (op. 21) arman los cierres de caja'],
            '42355501' => ['NIIF: si un parámetro la usa en retroventa (op. 0) o renovación (op. 3), suma al cierre de caja'],
            '13451001' => ['NIIF: causación de intereses de los contratos (débito)'],
            '41359504' => ['NIIF: causación de intereses de los contratos (crédito)'],
            '11050501' => ['Mayores: caja que el generador agrega después de contratos recibidos y sobrecostos'],
            '14659501' => ['Mayores: con detalle RETROVENTAS, RETROVENTAS VENCIDAS o CONTRATOS RECIBIDOS alimenta las líneas de caja'],
            '41509501' => ['Mayores: con detalle SOBRECOSTOS, RENOVACIONES o SOBRECOSTOS VENCIDOS el generador agrega la caja'],
            '41359503' => ['Menores: subtotal de la factura de venta (crédito)'],
            '41359505' => ['Menores: reemplaza a 41359503 en las ventas con factura electrónica'],
            '24080104' => ['Menores: IVA de la factura de venta (crédito)'],
            '61359501' => ['Menores: costo de la venta (débito)'],
            '14359501' => ['Menores: contrapartida del costo de la venta (crédito)'],
        ];
    }
}

if (! function_exists('mekNiif')) {
    /*
     * Plano NIIF (CDNIF): una línea por movimiento de caja y parámetro con el tercero (cédula),
     * las causaciones de intereses (cuenta CXS -> 13451001 / 41359504) y, por cada fecha,
     * las líneas de cierre en caja 11050505 (cuentaFinal1..4).
     * $data: filas de M_Planos::getNIIF; $path: archivo de salida (se sobrescribe).
     */
    function mekNiif($data, $negocioNit, $negocioPropietario, $negocioId, $path)
    {
        $file = fopen($path, 'w');
        // Cierres de caja que se acumulan por fecha y operación (indice_padre 0, 2, 3 y 1)
        $cuentaFinal1 = planos_niif_cierre('INGRESO POR RETROVENTAS');
        $cuentaFinal2 = planos_niif_cierre('INGRESO POR RENOVACION');
        $cuentaFinal3 = planos_niif_cierre('EGRESO DE CTOS RECIBIDOS');
        $cuentaFinal4 = planos_niif_cierre('INGRESO RETROVENTAS VENCIDAS');
        $tipo = '';
        $usuario = '';
        $ctaFinales = planos_niif_cuenta_cierre($negocioId);
        foreach ($data as $row) {
            $tipo = $row->tipo;
            $usuario = $row->usuario;
            if ($row->cuenta != 'CXS') {
                if (isset($row->cuenta) && $row->cuenta[0] !== '4') {
                    // Al cambiar de fecha o de operación se escriben los cierres acumulados (siempre en este orden)
                    planos_niif_escribir_cierre_si_cambia($file, $cuentaFinal1, '0', $row, $negocioNit, $negocioPropietario, false);
                    planos_niif_escribir_cierre_si_cambia($file, $cuentaFinal4, '1', $row, $negocioNit, $negocioPropietario, false);
                    planos_niif_escribir_cierre_si_cambia($file, $cuentaFinal2, '2', $row, $negocioNit, $negocioPropietario, false);
                    planos_niif_escribir_cierre_si_cambia($file, $cuentaFinal3, '3', $row, $negocioNit, $negocioPropietario, true);
                    // Acumula en el cierre que corresponde a la cuenta y la operación de la fila
                    if (($row->cuenta == $ctaFinales && $row->caja_operacion == '0') || ($row->cuenta == '42355501' && $row->caja_operacion == '0')) {
                        planos_niif_acumular($cuentaFinal1, $row, $row->credito);
                    }
                    if ($row->cuenta == '42355501' && $row->caja_operacion == '3') {
                        planos_niif_acumular($cuentaFinal2, $row, $row->credito);
                    }
                    if ($row->cuenta == $ctaFinales && $row->caja_operacion == '21') {
                        planos_niif_acumular($cuentaFinal3, $row, $row->debito);
                    }
                    if ($row->cuenta == $ctaFinales && $row->caja_operacion == '1') {
                        planos_niif_acumular($cuentaFinal4, $row, $row->credito);
                    }
                    fwrite($file, planos_niif_linea_movimiento($row));
                }
            } else {
                // ESTAS DOS LINEAS SON PARA LAS CAUSACIONES DE INTERESES VIENE LA CUENTA CXS
                fwrite($file, planos_niif_linea_causacion($row, '13451001', false));
                fwrite($file, planos_niif_linea_causacion($row, '41359504', true));
            }
        }
        // Cierres pendientes del último día (orden 1, 2, 3, 4), con el tipo y el usuario de la última fila
        $pendientes = [[$cuentaFinal1, false], [$cuentaFinal2, false], [$cuentaFinal3, true], [$cuentaFinal4, false]];
        foreach ($pendientes as $pendiente) {
            [$cierre, $credito] = $pendiente;
            if (isset($cierre['fecha']) && $cierre['fecha'] != null && $cierre['fecha'] != '') {
                fwrite($file, planos_niif_linea_cierre($tipo, $cierre, $negocioNit, $usuario, $negocioPropietario, $credito));
            }
        }
        fclose($file);
    }

    /*
     * NIIF: acumulador vacío de una línea de cierre de caja (cuenta 11050505) con su descripción.
     */
    function planos_niif_cierre($descripcion)
    {
        return [
            'fecha' => '',
            'indice_padre' => '',
            'prefijo' => '',
            'numero' => '',
            'cuenta' => '11050505',
            'descripcion' => $descripcion,
            'total' => 0,
        ];
    }

    /*
     * NIIF: cuenta de cierre del negocio (13050501 la de la sede 18; las demás por compatibilidad).
     * ¿Se debería pasar a base de datos?
     */
    function planos_niif_cuenta_cierre($negocioId)
    {
        switch ($negocioId) {
            case '22':
                return '13050504';
            case '17':
                return '13050507';
            case '14':
                return '13050511';
            case '19':
                return '13050515';
            case '20':
                return '13050514';
            case '29':
                return '13050516';
        }

        return '13050501';
    }

    /*
     * NIIF: línea CSV de un cierre de caja; el total va en el débito o, con $credito, en el crédito
     * (egreso de contratos recibidos). Usuario y tipo: los de la fila que lo dispara.
     */
    function planos_niif_linea_cierre($tipo, $cierre, $negocioNit, $usuario, $negocioPropietario, $credito)
    {
        $valores = $credito ? '0,'.$cierre['total'] : $cierre['total'].',0';

        return $tipo.','.$cierre['prefijo'].','.$cierre['numero'].','.$cierre['fecha'].','.$cierre['cuenta'].','.$negocioNit.',,'.$cierre['descripcion'].','.$valores.',,'.$usuario.','.texto_latin1($negocioPropietario).','."\n";
    }

    /*
     * NIIF: escribe y reinicia el cierre si la fila es de otra fecha o si el cierre era de la
     * operación $codigo (indice_padre) y la fila es de otra; solo si el cierre tiene datos.
     */
    function planos_niif_escribir_cierre_si_cambia($file, &$cierre, $codigo, $row, $negocioNit, $negocioPropietario, $credito)
    {
        if (($cierre['fecha'] != $row->fecha && $cierre['indice_padre'] != '') || ($cierre['indice_padre'] == $codigo && $cierre['indice_padre'] != $row->indice_padre)) {
            if ($cierre['indice_padre'] != '') {
                fwrite($file, planos_niif_linea_cierre($row->tipo, $cierre, $negocioNit, $row->usuario, $negocioPropietario, $credito));
                $cierre['fecha'] = '';
                $cierre['indice_padre'] = '';
                $cierre['total'] = 0;
            }
        }
    }

    /*
     * NIIF: suma $valor al cierre y toma la fecha, prefijo, número e indice_padre de la fila.
     */
    function planos_niif_acumular(&$cierre, $row, $valor)
    {
        $cierre['total'] += $valor;
        $cierre['fecha'] = $row->fecha;
        $cierre['prefijo'] = $row->prefijo;
        $cierre['numero'] = $row->numero;
        $cierre['indice_padre'] = $row->indice_padre;
    }

    /*
     * NIIF: línea CSV de un movimiento (débito y crédito sin separador de miles; 0 si no hay).
     */
    function planos_niif_linea_movimiento($row)
    {
        $debito = '';
        if ($row->debito != '0') {
            $debito = str_replace(',', '', number_format($row->debito, 0));
        }
        $credito = '';
        if ($row->credito != '0') {
            $credito = str_replace(',', '', number_format($row->credito, 0));
        }

        return $row->tipo.','.$row->prefijo.','.$row->numero.','.$row->fecha.','.$row->cuenta.','.$row->tercero.','.$row->centro.','.$row->detalle.','.($debito != '' ? $debito : '0').','.($credito != '' ? $credito : '0').',,'.$row->usuario.','.texto_latin1(str_replace(',', '', $row->nombretercero)).','."\n";
    }

    /*
     * NIIF: línea de causación de intereses (fila CXS) en la cuenta dada: el valor del débito de
     * la fila va en el débito (13451001) o en el crédito (41359504).
     */
    function planos_niif_linea_causacion($row, $cuenta, $credito)
    {
        $debito = str_replace(',', '', number_format($row->debito, 0));
        $valores = $credito ? '0,'.$debito : $debito.',0';

        return $row->tipo.','.$row->prefijo.','.$row->numero.','.$row->fecha.','.$cuenta.','.$row->tercero.','.$row->centro.',CAUSACION INTERESES,'.$valores.',,'.$row->usuario.','.texto_latin1(str_replace(',', '', $row->nombretercero)).','."\n";
    }

    /*
     * Plano de Menores: solo escribe las líneas de inventario (cuentas 1435...) y el costo de
     * venta (61359501 con su contrapartida 14359501 del negocio); las filas de tipo CD1, las
     * COMPRAS VENCIDAS en cuentas 14 y las líneas de factura (41359503, 24080104, 11050505)
     * llegan en $data pero no se escriben.
     * $data: filas de M_Planos::getMenores; $path: archivo de salida (se agrega al final).
     */
    function mekMenores($data, $negocioNit, $negocioPropietario, $negocioId, $path, $negocioFactura = 't')
    {
        $file = fopen($path, 'a');
        $detalleAnterior = '';
        foreach ($data as $row) {
            $tipo = $row->tipo;
            $debito = '0';
            if ($row->debito != '0') {
                $debito = str_replace(',', '', number_format($row->debito, 0));
            }
            $credito = '0';
            if ($row->credito != '0') {
                $credito = str_replace(',', '', number_format($row->credito, 0));
            }
            if ($negocioId == '18' && $row->centro != '') {
                $row->centro = 'DOLAR';
            }
            $detalle = $row->detalle;
            $cuenta = $row->cuenta;
            if ($detalle == 'VENTA SEG FACTURA') {
                $detalle .= ' '.$row->cod_compra;
            }

            $tercero = $row->tercero;
            $nombreTercero = $row->nombretercero;

            /* Modificación 24-03-2021 */
            if ($row->cuenta == '11050505') {
                $tercero = $negocioNit;
                $nombreTercero = $negocioPropietario;
            }
            if ($negocioId == '23' && $row->cuenta == '41359503') {
                $tercero = '222222222';
                $nombreTercero = 'CUANTIAS MENORES';
            }
            // Para Factura Electrónica
            if ($negocioFactura == 't') {
                if (strpos($detalle, 'VENTA F.E.') !== false && $cuenta == '41359503') {
                    $cuenta = '41359505';
                }
                if (strpos($detalleAnterior, 'VENTA F.E.') !== false && ($row->cuenta == '61359501' || strpos($row->cuenta, '1435') === 0)) {
                    $detalle = $detalleAnterior;
                } else {
                    $detalleAnterior = $detalle;
                }
            }

            // Escribir solo para cuentas que comienzan con '1435' o son '61359501', no son 'CD1',
            // no son 'COMPRAS VENCIDAS' y no tienen detalle 'AUTORETENCION RENTA 0.55%'
            if ((strpos($cuenta, '1435') === 0 || $cuenta == '61359501') && $tipo != 'CD1' && trim($detalle) != 'AUTORETENCION RENTA 0.55%' && ! (strpos($cuenta, '14') === 0 && trim($detalle) == 'COMPRAS VENCIDAS')) {
                // Manejo especial para '61359501' y 'VENTA SEG FACTURA'
                if ($cuenta == '61359501' && strpos($detalle, 'VENTA SEG FACTURA') === 0) {
                    // Escribir la línea de la cuenta 61359501
                    $cad_61 = $row->tipo.','.$row->prefijo.','.$row->numero.','.$row->fecha.','.$cuenta.','.$tercero.','.$row->centro.','.$detalle.','.($debito != '' ? $debito : '0').','.($credito != '' ? $credito : '0').',,'.$row->usuario.','.$nombreTercero.','."\n";
                    fwrite($file, $cad_61);

                    // mapa de cuentas por negocio
                    $cuentasPorNegocio = [
                        '13' => '14359501', // Dt01
                        '22' => '14359504', // Dt04
                        '19' => '14359515', // DtGrd
                        '17' => '14359507', // Dt07
                        '29' => '14359516', // DtCuba
                        '16' => '14359501', // Cinco
                        '18' => '14359501', // Dollar
                    ];

                    // obtener la cuenta según el negocio
                    $cuentaAux = isset($cuentasPorNegocio[$negocioId])
                        ? $cuentasPorNegocio[$negocioId]
                        : '14359501'; // valor por defecto si no coincide

                    // Escribir la línea de contrapartida en la cuenta 14359501 (invirtiendo débito y crédito)
                    $cad_14 = $row->tipo.','.$row->prefijo.','.$row->numero.','.$row->fecha.','.$cuentaAux.','.$tercero.','.$row->centro.','.$detalle.','.($credito != '' ? $credito : '0').','.($debito != '' ? $debito : '0').',,'.$row->usuario.','.$nombreTercero.','."\n";
                    fwrite($file, $cad_14);
                } else {
                    // Escribir la línea para las cuentas que comienzan con '1435'
                    $cad_otras = $row->tipo.','.$row->prefijo.','.$row->numero.','.$row->fecha.','.$cuenta.','.$tercero.','.$row->centro.','.$detalle.','.($debito != '' ? $debito : '0').','.($credito != '' ? $credito : '0').',,'.$row->usuario.','.$nombreTercero.','."\n";
                    fwrite($file, $cad_otras);
                }
            }
        }

        fclose($file);
    }

    /*
     * Plano de Mayores (CD): movimientos de caja sumados por fecha, operación y cuenta, sin
     * tercero; después de ciertas cuentas/detalles agrega la línea de caja (11050501).
     * El prefijo es el año en curso (o el fijo de algunos negocios).
     * $data: filas de M_Planos::getMayores; $path: archivo de salida (se sobrescribe).
     */
    function mekMayores($data, $negocioNit, $negocioPropietario, $negocioId, $path)
    {
        $file = fopen($path, 'w');
        $acumulado = ['RETROVENTAS' => 0, 'RETROVENTAS VENCIDAS' => 0];
        $prefijo = date('Y');
        foreach ($data as $row) {
            $debito = mekMayoresValor($row->debito);
            $credito = mekMayoresValor($row->credito);
            // Retroventas (normales y vencidas) se acumulan hasta su línea de sobrecostos
            if (in_array($row->cuenta, ['14659501', '14659502', '14659511']) && isset($acumulado[$row->detalle])) {
                $acumulado[$row->detalle] += $credito;
            }
            [$centro, $cuenta, $prefijo] = mekMayoresAjusteNegocio($row, $negocioId, $prefijo);
            fwrite($file, $row->tipo.','.$prefijo.','.$row->numero.','.$row->fecha.','.$cuenta.','.$row->tercero.','.$centro.','.$row->detalle.','.($debito != '' ? $debito : '0').','.($credito != '' ? $credito : '0').',,'.$row->usuario.','.texto_latin1(str_replace(',', '', $row->nombretercero)).','."\n");
            fwrite($file, mekMayoresCuadre($row, $negocioId, $prefijo, $debito, $credito, $acumulado));
        }
        fclose($file);
    }

    /** Valor del plano de Mayores: entero sin separador de miles ('0' si es cero). */
    function mekMayoresValor($valor)
    {
        return $valor != '0' ? str_replace(',', '', number_format($valor, 0)) : '0';
    }

    /**
     * Ajustes de cada negocio al plano de Mayores: centro de costo, cuenta y prefijo; en 19 y 20 además
     * el usuario CAROLINA (cambia $row->usuario, que usan también las líneas de cuadre).
     *
     * @return array [centro, cuenta, prefijo]
     */
    function mekMayoresAjusteNegocio($row, $negocioId, $prefijo)
    {
        $centro = $row->centro;
        $cuenta = $row->cuenta;
        $ingreso = in_array($row->cuenta, ['41509501', '61359501', '41359501']);
        switch ($negocioId) {
            case '13':
                if ($ingreso) {
                    $centro = 'DT01';
                }
                break;
            case '14':
                $prefijo = '2111';
                if ($ingreso) {
                    $centro = 'DT11';
                }
                break;
            case '19':
            case '20':
                $centro = $negocioId == '19' ? '01' : '02';
                $prefijo = $negocioId == '19' ? '2017' : '2018';
                $row->usuario = 'CAROLINA';
                if ($row->cuenta == ($negocioId == '19' ? '14659501' : '14659502')) {
                    $centro = '';
                }
                if ($row->cuenta == '41509501' && $row->detalle == 'RENOVACIONES') {
                    $cuenta = '41509502';
                }
                if ($negocioId == '19' && $row->cuenta == '11050511' && $row->detalle == 'INGRESO COMPRAS VENCIDAS') {
                    $centro = '';
                }
                break;
        }

        return [$centro, $cuenta, $prefijo];
    }

    /**
     * Líneas de cuadre de caja (11050501; 11050511 en el negocio 14) que siguen a ciertas filas del plano
     * de Mayores: sobrecostos (con las retroventas acumuladas), renovaciones, contratos recibidos y
     * sobrecostos vencidos (con las retroventas vencidas). Vacía si la fila no lleva cuadre.
     *
     * @param  array  $acumulado  retroventas acumuladas por detalle; se vacía al escribir su cuadre
     * @return string
     */
    function mekMayoresCuadre($row, $negocioId, $prefijo, $debito, $credito, array &$acumulado)
    {
        $caja = $negocioId == 14 ? '11050511' : '11050501';
        $inicio = $row->tipo.','.$prefijo.','.$row->numero.','.$row->fecha.','.$caja.',,,';
        $retroventa = in_array($row->cuenta, ['14659501', '14659502', '14659511']);
        if ($row->cuenta == '41509501' && $row->detalle == 'SOBRECOSTOS') {
            $total = $acumulado['RETROVENTAS'] + $credito;
            $acumulado['RETROVENTAS'] = 0;

            return $inicio.'INGRESOS POR RETROVENTAS,'.$total.',0,,'.$row->usuario.','."\n";
        }
        if ($row->cuenta == '41509501' && $row->detalle == 'RENOVACIONES') {
            return $inicio.'RENOVACIONES,'.$credito.',0,,'.$row->usuario.',,'."\n";
        }
        if ($retroventa && $row->detalle == 'CONTRATOS RECIBIDOS') {
            return $inicio.'EGRESO CONTRATOS RECIBIDOS,0,'.$debito.',,'.$row->usuario.',,'."\n";
        }
        if ($row->cuenta == '41509501' && $row->detalle == 'SOBRECOSTOS VENCIDOS') {
            $total = $acumulado['RETROVENTAS VENCIDAS'] + $credito;
            $acumulado['RETROVENTAS VENCIDAS'] = 0;

            return $inicio.'INGRESO POR RETROVENTAS V,'.$total.',0,,'.$row->usuario.',,'."\n";
        }

        return '';
    }
}
