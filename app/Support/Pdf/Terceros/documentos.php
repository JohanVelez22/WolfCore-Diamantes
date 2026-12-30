<?php

/*
 * Port de application/helpers/imprimibles/documentos_helper.php (Proyectodiamantes 3.9.0): las funciones que
 * dibujan los PDF (contratos, comprobante de movimiento, contratos vencidos, etiquetas) con la misma FPDF
 * (app/Support/Pdf/Terceros). Cambios respecto al original, solo de plataforma:
 *   - logger()->error(…) → logger()->error(…).
 *   - doc_ruta_publica().'assets/…' → doc_ruta_publica().'assets/…' (carpeta pública de CodeIgniter, CI_RUTA_PUBLICA).
 *   - $ruta del QR → $ruta: Laravel pasa la ruta absoluta del PNG temporal.
 *   - $ci->get(…) → la sesión compartida (SesionCi).
 * Se carga con App\Support\Pdf\Documentos::cargar(). Las fórmulas y posiciones no cambian.
 */

if (! function_exists('texto_latin1')) {
    /** UTF-8 → ISO-8859-1 (compat_helper de CodeIgniter): FPDF con fuentes base usa Windows-1252. */
    function texto_latin1($texto)
    {
        return mb_convert_encoding((string) $texto, 'ISO-8859-1', 'UTF-8');
    }
}

if (! function_exists('show_error')) {
    /** show_error() de CodeIgniter: corta la petición con la página de error general. */
    function show_error($mensaje, $codigo = 500)
    {
        throw new \Illuminate\Http\Exceptions\HttpResponseException(\App\Support\Respuestas::errorGeneral((string) $mensaje, (int) $codigo));
    }
}

if (! function_exists('doc_ruta_publica')) {
    /** FCPATH de CodeIgniter: carpeta pública donde están assets/img (config wolfcore.ruta_publica_ci). */
    function doc_ruta_publica()
    {
        $ruta = (string) config('wolfcore.ruta_publica_ci', '');

        return $ruta === '' ? public_path().'/' : rtrim($ruta, '/\\').'/';
    }
}


if (!function_exists('imagenPdf')) {
	/*Dibuja una imagen en el PDF leyéndola del disco (antes se descargaba por HTTP
	desde la misma web). Si el archivo no existe se omite para no impedir la impresión.*/
	function imagenPdf($pdf, $archivo, $x = null, $y = null, $w = 0, $h = 0, $tipo = '', $link = ''){
		if (is_file($archivo)) {
			$pdf->Image($archivo, $x, $y, $w, $h, $tipo, $link);
		} else {
			logger()->error('Imagen para PDF no encontrada: ' . $archivo);
		}
	}
}
 
if(!function_exists('cabecera')){

	/**
	 * Encabezado centrado de los documentos PDF: grupo (opcional), nombre del negocio, NIT,
	 * dirección y teléfono. Lo usan detalladoVencidos() y listadoDecisionRemate().
	 *
	 * @param FPDF $pdf documento
	 * @param object $data datos del negocio (negocio, nit, direccion, telefono)
	 * @param string|null $grupo nombre del grupo; vacío para omitirlo
	 * @param int $tamFuente tamaño de letra
	 * @return float posición Y al terminar
	 */
	function cabecera($pdf, $data, $grupo= true, $tamFuente= 8){
		date_default_timezone_set('America/Bogota');
		$pdf->SetFont('Arial','B', $tamFuente);

		$pdf->SetY(23);
		if($grupo){
			$pdf->Cell(0,4,texto_latin1($grupo),0 , 0,'C');
			$pdf->SetY($pdf->GetY() + 3);
		}
		$pdf->MultiCell(0,4,texto_latin1($data->negocio), 0, 'C');
		$pdf->SetY($pdf->GetY() + 3);
		$pdf->Cell(0,4,'NIT '.texto_latin1($data->nit),0 , 0,'C');
		$pdf->SetY($pdf->GetY() + 3);
		$pdf->MultiCell(0,4,texto_latin1($data->direccion),0 , 'C');
		$pdf->SetY($pdf->GetY());
		$pdf->Cell(0,4,texto_latin1($data->telefono),0 , 0,'C');
		return $pdf->GetY();
	}
}

if (!function_exists('docTexto')) {
	/*
	 * Utilidades comunes de los documentos PDF (contratos, comprobante de movimiento).
	 * FPDF con fuentes base usa Windows-1252: docTexto() convierte desde UTF-8.
	 */
	function docTexto($texto){
		return texto_latin1((string) $texto);
	}
}

if (!function_exists('docFecha')) {
	/*
	 * Fecha en español sin depender del locale del servidor (strftime está obsoleto desde
	 * PHP 8.1). Mismos formatos que imprimían los contratos con strftime:
	 *   'larga' → "05 de noviembre de 2026", 'dia' → "05", 'mes' → "noviembre", 'anio' → "2026".
	 */
	function docFecha($fecha, $parte = 'larga'){
		$t = strtotime((string) $fecha);
		if ( ! $t) {
			return '';
		}
		$meses = array(1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre');
		$mes = $meses[(int) date('n', $t)];
		switch ($parte) {
			case 'dia':  return date('d', $t);
			case 'mes':  return $mes;
			case 'anio': return date('Y', $t);
		}
		return date('d', $t).' de '.$mes.' de '.date('Y', $t);
	}
}

if (!function_exists('docNumeroLetras')) {
	/*
	 * Número entero en letras (mayúsculas, español de Colombia): 4800000 → "CUATRO MILLONES
	 * OCHOCIENTOS MIL". $apocope = TRUE cambia UNO por UN al final ("VEINTIÚN", "UN"), como se
	 * usa antes de un sustantivo (meses, pesos). Reemplaza el arreglo de 31 palabras que tenían
	 * los contratos (fallaba con plazos mayores a 30 y tenía "DECINUEVE"/"VEINITISIETE").
	 */
	function docNumeroLetras($numero, $apocope = FALSE){
		$n = (int) floor(abs((float) $numero));
		if ($n === 0) {
			return 'CERO';
		}
		$unidades = array('', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE',
			'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO',
			'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE');
		$decenas = array(3 => 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA');
		$centenas = array(1 => 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS');
		//0 a 999
		$tres = function ($x) use ($unidades, $decenas, $centenas) {
			if ($x === 100) {
				return 'CIEN';
			}
			$c = intdiv($x, 100);
			$r = $x % 100;
			$t = $c ? $centenas[$c] : '';
			if ($r < 30) {
				$d = $unidades[$r];
			} else {
				$d = $decenas[intdiv($r, 10)].($r % 10 ? ' Y '.$unidades[$r % 10] : '');
			}
			return trim($t.' '.$d);
		};
		$corto = function ($s) {
			return preg_replace(array('/VEINTIUNO$/', '/UNO$/'), array('VEINTIÚN', 'UN'), $s);
		};
		$partes   = array();
		$millones = intdiv($n, 1000000);
		$miles    = intdiv($n % 1000000, 1000);
		$resto    = $n % 1000;
		if ($millones) {
			$partes[] = $millones === 1 ? 'UN MILLÓN' : $corto(docNumeroLetras($millones)).' MILLONES';
		}
		if ($miles) {
			$partes[] = $miles === 1 ? 'MIL' : $corto($tres($miles)).' MIL';
		}
		if ($resto) {
			$partes[] = $tres($resto);
		}
		$texto = implode(' ', $partes);
		return $apocope ? $corto($texto) : $texto;
	}
}

if (!function_exists('docPesosLetras')) {
	/* Valor en letras para documentos: "CUATRO MILLONES OCHOCIENTOS MIL PESOS M/CTE". */
	function docPesosLetras($valor){
		$n = (int) round((float) $valor);
		$texto = docNumeroLetras($n, TRUE);
		$de = ($n >= 1000000 && $n % 1000000 === 0) ? ' DE' : '';
		return $texto.$de.' PESOS M/CTE';
	}
}

if (!function_exists('docEtiquetaValor')) {
	/* "Etiqueta: valor" en una línea: etiqueta en negrita y valor normal, en $w mm. */
	function docEtiquetaValor($pdf, $x, $y, $w, $etiqueta, $valor, $tam = 7.5, $h = 3.6){
		$pdf->SetXY($x, $y);
		$pdf->SetFont('Arial', 'B', $tam);
		$e = docTexto($etiqueta);
		$we = $pdf->GetStringWidth($e) + 1.2;
		$pdf->Cell($we, $h, $e, 0, 0, 'L');
		$pdf->SetFont('Arial', '', $tam);
		$pdf->Cell(max(1, $w - $we), $h, docTexto($valor), 'B', 0, 'L');
	}
}

if (!function_exists('docArticulos')) {
	/*
	 * Separa la descripción de artículos del contrato (string_agg de getContrato:
	 * "SUBGRUPO, DESCRIPCIÓN- PESO REAL: x GMS- PESO ESTIMADO: y GMS.- SIGUIENTE...") en filas
	 * para el contrato. Si el texto no tiene esa forma devuelve NULL (se imprime
	 * como texto corrido, igual que antes).
	 */
	function docArticulos($texto){
		$filas = array();
		foreach (explode('.- ', (string) $texto) as $item) {
			$item = trim($item);
			if ($item === '') {
				continue;
			}
			$pesoTotal = $pesoOro = '';
			if (preg_match('/- PESO ESTIMADO: ([0-9.,]+) GMS$/', $item, $m)) {
				$pesoOro = $m[1];
				$item = substr($item, 0, -strlen($m[0]));
			}
			if (preg_match('/- PESO REAL: ([0-9.,]+) GMS$/', $item, $m)) {
				$pesoTotal = $m[1];
				$item = substr($item, 0, -strlen($m[0]));
			}
			$coma = strpos($item, ', ');
			if ($coma === FALSE) {
				return NULL;
			}
			$filas[] = array(substr($item, 0, $coma), substr($item, $coma + 2), $pesoTotal, $pesoOro);
		}
		return $filas ?: NULL;
	}
}

if (!function_exists('docEncabezadoNegocio')) {
	/*
	 * Encabezado con logo (assets/img/<globus>/2.png) y datos del negocio, a la izquierda,
	 * desde ($x, $y), en $w mm. Devuelve la Y final.
	 */
	function docEncabezadoNegocio($pdf, $x, $y, $w, $globus, $nombre, $lineas){
		imagenPdf($pdf, doc_ruta_publica().'assets/img/'.$globus.'/2.png', $x, $y, 15, 15, 'PNG', '');
		$pdf->SetXY($x + 17, $y + 0.5);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->MultiCell($w - 17, 4.6, docTexto($nombre), 0, 'L');
		$pdf->SetFont('Arial', '', 7.2);
		foreach ($lineas as $l) {
			$pdf->SetX($x + 17);
			$pdf->MultiCell($w - 17, 3.1, docTexto($l), 0, 'L');
		}
		return max($pdf->GetY(), $y + 15);
	}
}

if(!function_exists('movimiento')){
	/*
	 * Comprobante de ingreso o egreso de caja (hoja carta), usado por C_Imprimibles::movimiento
	 * y los duplicados de movimiento.
	 * @param FPDF  $pdf
	 * @param array $data ['grupo' => propietario del negocio, 'movimiento' => M_GlobalMisc::getMovimiento]
	 * Ronda 6: encabezado con logo, título con número en recuadro, valor en número y letras y
	 * firma con cédula. Mismos datos que antes.
	 */
	function movimiento($pdf, $data){
		$m     = $data['movimiento'];
		$ci    = app(\App\Support\CodeIgniter\SesionCi::class);
		$azul = array(0, 45, 83);
		$pdf->SetAutoPageBreak(false);
		$pdf->SetMargins(15, 8, 15);
		$w = $pdf->GetPageWidth() - 30;
		date_default_timezone_set('America/Bogota');

		// ---- Encabezado ----
		$lineas = array('NIT '.$m->nit, $m->direccion, $m->telefono);
		if ($data['grupo']) {
			array_unshift($lineas, $data['grupo']);
		}
		$y = docEncabezadoNegocio($pdf, 15, 12, 110, $ci->get('negocioCodigo'), $m->negocio, $lineas);
		$tipo = $m->tipo == 1 ? 'INGRESO' : 'EGRESO';
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetLineWidth(0.4);
		$pdf->Rect(135, 12, 66, 18);
		$pdf->SetLineWidth(0.2);
		$pdf->SetTextColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetXY(135, 13.5);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(66, 5, docTexto('COMPROBANTE DE '.$tipo), 0, 2, 'C');
		$pdf->SetTextColor(0);
		$pdf->SetFont('Arial', 'B', 14);
		$pdf->Cell(66, 7, docTexto('No. '.$m->movimiento), 0, 0, 'C');
		$pdf->SetDrawColor(0);

		// ---- Datos ----
		$y = max($y, 32) + 6;
		$filas = array(
			array('Fecha:', $m->fecha),
			array('PAGADO A:', $m->persona.' CC/NIT '.$m->documento),
		);
		foreach ($filas as $f) {
			docEtiquetaValor($pdf, 15, $y, $w, $f[0], $f[1], 10, 6);
			$y += 8;
		}
		$pdf->SetXY(15, $y);
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->Cell(22, 7, 'VALOR:', 0, 0, 'L');
		$pdf->SetFont('Arial', 'B', 13);
		$pdf->Cell(50, 7, '$'.number_format($m->valor, 0), 0, 0, 'L');
		$pdf->SetFont('Arial', 'I', 8.5);
		$pdf->Cell($w - 72, 7, docTexto(docPesosLetras($m->valor)), 0, 0, 'L');
		$y += 10;
		$pdf->SetXY(15, $y);
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->Cell($w, 6, 'POR CONCEPTO DE:', 0, 2, 'L');
		$pdf->SetFont('Arial', '', 10);
		$pdf->MultiCell($w, 6, docTexto($m->descripcion), 'B', 'L');

		// ---- Firma ----
		$y = $pdf->GetY() + 22;
		$pdf->Line(15, $y, 95, $y);
		$pdf->SetXY(15, $y + 1);
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->Cell(80, 5, 'FIRMA', 0, 2, 'L');
		$pdf->SetFont('Arial', '', 9);
		$pdf->Cell(80, 5, docTexto('CC/ NIT: '.$m->documento), 0, 0, 'L');
	}
}

if (!function_exists('docContratoEncabezado')) {
	/**
	 * Contrato: encabezado de una copia (negocio, título y número con DUPLICADO y contrato de origen,
	 * QR con pagos en línea y ORIGINAL / COPIA).
	 *
	 * @param array $c medidas y textos calculados en contrato()
	 */
	function docContratoEncabezado($pdf, $ruta, $data, array $c, $tipoContrato, $duplicado) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$y0 = $c['y0'];
		$azul = $c['azul'];
		$numero = $c['numero'];
		$telPagos = $c['telPagos'];
		docEncabezadoNegocio($pdf, $x0, $y0, 86, $data->negocio_globus, $data->negocio_nombre, array(
			$data->negocio_direccion, 'TEL. '.$data->negocio_telefono, $data->ciudad.' - '.strtoupper($data->dpto)
		));
		$xt = $x0 + 88; $wt = 80;
		$pdf->SetTextColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetFont('Arial', 'B', 10.5);
		$pdf->SetXY($xt, $y0 + 0.5);
		$pdf->Cell($wt, 4.6, docTexto('CONTRATO DE COMPRAVENTA'), 0, 2, 'C');
		$pdf->Cell($wt, 4.6, docTexto('CON PACTO DE RETROVENTA'), 0, 2, 'C');
		$pdf->SetTextColor(0);
		$pdf->SetFont('Arial', 'I', 7);
		$pdf->Cell($wt, 3.2, docTexto('Artículo 1939 del Código Civil Colombiano'), 0, 2, 'C');
		//Recuadro del número
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetLineWidth(0.4);
		$pdf->Rect($xt + 18, $y0 + 13.6, $wt - 36, 7.4);
		$pdf->SetLineWidth(0.2);
		$pdf->SetDrawColor(0);
		$pdf->SetXY($xt + 18, $y0 + 13.6);
		$pdf->SetFont('Arial', '', 7);
		$pdf->Cell(10, 7.4, 'No.', 0, 0, 'R');
		$pdf->SetFont('Arial', 'B', 14);
		$pdf->Cell($wt - 46, 7.4, docTexto($numero), 0, 0, 'C');
		//A los lados del recuadro: DUPLICADO (izquierda) y contrato de origen del abono (derecha)
		if ($duplicado == 'true') {
			$pdf->SetXY($xt - 2, $y0 + 13.6);
			$pdf->SetTextColor(180, 35, 24);
			$pdf->SetFont('Arial', 'B', 8.5);
			$pdf->Cell(20, 7.4, 'DUPLICADO', 0, 0, 'C');
			$pdf->SetTextColor(0);
		}
		if (isset($data->retiro_compra) && $data->retiro_compra != '') {
			$pdf->SetXY($xt + $wt - 18, $y0 + 13.8);
			$pdf->SetFont('Arial', 'B', 6.8);
			$pdf->Cell(20, 3.4, docTexto('No. Origen:'), 0, 2, 'C');
			$pdf->SetFont('Arial', 'B', 8.5);
			$pdf->Cell(20, 3.6, docTexto($data->retiro_compra), 0, 0, 'C');
		}
		//QR, pagos en línea y ORIGINAL / COPIA
		$xq = $x0 + $w - 30;
		imagenPdf($pdf, $ruta, $xq + 3, $y0 - 0.5, 24, 24, 'PNG', '');
		$pdf->SetXY($xq - 2, $y0 + 23.6);
		$pdf->SetFont('Arial', 'B', 7.5);
		$pdf->Cell(34, 3.2, docTexto('Pagos en línea al'), 0, 2, 'C');
		$pdf->Cell(34, 3.2, $telPagos, 0, 2, 'C');
		$tipoContrato == 'ORIGINAL' ? $pdf->SetTextColor(0, 45, 83) : $pdf->SetTextColor(180, 35, 24);
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->Cell(34, 4.2, docTexto($tipoContrato), 0, 0, 'C');
		$pdf->SetTextColor(0);
	}
}

if (!function_exists('docContratoValores')) {
	/**
	 * Contrato: recuadro con fechas de iniciación y vencimiento, plazo y valores de compra y de
	 * retroventa (en número y en letras).
	 *
	 * @return float Y del recuadro (las partes van debajo)
	 */
	function docContratoValores($pdf, $data, array $c) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$y0 = $c['y0'];
		$azul = $c['azul'];
		$abono = $c['abono'];
		$fechaInicio = $c['fechaInicio'];
		$fechaOrigen = $c['fechaOrigen'];
		$fechaFin = $c['fechaFin'];
		$plazoLetras = $c['plazoLetras'];
		$moneda = $c['moneda'];
		$valorActual = $c['valorActual'];
		$wd = $w - 34;  //el recuadro termina antes del QR
		$yd = $y0 + 23;
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->Rect($x0, $yd, $wd, 14.4);
		$pdf->SetDrawColor(0);
		$tercio = $wd / 3;
		docEtiquetaValor($pdf, $x0 + 1.5, $yd + 1, $tercio - 3, 'Fecha de iniciación:', $abono ? $fechaOrigen : $fechaInicio, 7.2);
		docEtiquetaValor($pdf, $x0 + 1.5 + $tercio, $yd + 1, $tercio - 3, 'Fecha de Vencimiento:', $fechaFin, 7.2);
		docEtiquetaValor($pdf, $x0 + 1.5 + 2 * $tercio, $yd + 1, $tercio - 3, 'Plazo:', $plazoLetras.' ('.$data->plazo.') meses', 7.2);
		$mitad = $wd / 2;
		$pdf->SetXY($x0 + 1.5, $yd + 5.6);
		$pdf->SetFont('Arial', 'B', 8);
		$pdf->Cell(30, 4, 'VALOR COMPRA:', 0, 0, 'L');
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->Cell($mitad - 33, 4, $moneda($data->valor), 0, 0, 'L');
		$pdf->SetXY($x0 + 1.5 + $mitad, $yd + 5.6);
		$pdf->SetFont('Arial', 'B', 8);
		$pdf->Cell(34, 4, 'VALOR RETROVENTA:', 0, 0, 'L');
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->Cell($mitad - 37, 4, $moneda($valorActual), 0, 0, 'L');
		$pdf->SetFont('Arial', 'I', 6.2);
		$pdf->SetXY($x0 + 1.5, $yd + 9.8);
		$pdf->MultiCell($mitad - 3, 2.4, docTexto(docPesosLetras($data->valor)), 0, 'L');
		$pdf->SetXY($x0 + 1.5 + $mitad, $yd + 9.8);
		$pdf->MultiCell($mitad - 3, 2.4, docTexto(docPesosLetras($valorActual)), 0, 'L');
		return $yd;
	}
}

if (!function_exists('docContratoPartes')) {
	/**
	 * Contrato: vendedor (nombre, documento, teléfono, dirección) y comprador (negocio o GRUPO H&S).
	 *
	 * @return float Y donde empiezan las partes
	 */
	function docContratoPartes($pdf, $data, array $c, $yd) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$comprador = $c['comprador'];
		$y = $yd + 16;
		$pdf->SetXY($x0, $y);
		$pdf->SetFont('Arial', '', 7.5);
		$pdf->Cell(26, 3.6, docTexto('Entre los suscritos:'), 0, 0, 'L');
		$wv = 120; $xc = $x0 + $wv + 6; $wc = $w - $wv - 6;
		$pdf->SetFont('Arial', 'B', 8);
		$pdf->Cell($wv - 26, 3.6, 'VENDEDOR', 0, 0, 'L');
		docEtiquetaValor($pdf, $x0, $y + 3.8, $wv, 'NOMBRE:', $data->persona);
		docEtiquetaValor($pdf, $x0, $y + 7.6, 52, 'C.C:', $data->documento);
		docEtiquetaValor($pdf, $x0 + 56, $y + 7.6, $wv - 56, 'Tel:', $data->telefono);
		docEtiquetaValor($pdf, $x0, $y + 11.4, $wv, 'Dirección:', $data->direccion);
		$pdf->SetXY($xc, $y);
		$pdf->SetFont('Arial', 'B', 8);
		$pdf->Cell($wc, 3.6, 'COMPRADOR', 0, 2, 'L');
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->MultiCell($wc, 3.8, docTexto($comprador), 0, 'L');
		$pdf->SetFont('Arial', '', 7.2);
		$pdf->SetX($xc);
		$pdf->MultiCell($wc, 3.1, docTexto('NIT.'.$data->negocio_nit."\n".$data->negocio_direccion.' TEL.'.$data->negocio_telefono."\n".$data->ciudad), 0, 'L');
		return $y;
	}
}

if (!function_exists('docContratoObjeto')) {
	/**
	 * Contrato: introducción, cláusula PRIMERA y artículos seguidos en horizontal ("1. CADENA, ...
	 * (peso real 12.5 g, estimado 11.8 g);  2. ANILLO, ...") con la observación del contrato, en
	 * letra $c['letra'].
	 *
	 * @param float $y Y de las partes
	 * @return float Y final del bloque
	 */
	function docContratoObjeto($pdf, $data, array $c, $y) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$y = max($y + 16, $pdf->GetY() + 0.6);
		$pdf->SetXY($x0, $y);
		$pdf->SetFont('Arial', '', 6.6);
		$pdf->MultiCell($w, 2.8, docTexto('Ambos mayores de edad aptos para contratar y obligarse, libremente celebran el presente contrato de compraventa con pacto de retroventa de bienes muebles de conformidad con el artículo 1939 del código civil que rige por las siguientes clausulas.'), 0, 'J');
		$pdf->SetX($x0);
		$pdf->SetFont('Arial', 'B', 6.6);
		$pdf->Cell(12, 2.8, docTexto('PRIMERA:'), 0, 0, 'L');
		$pdf->SetFont('Arial', '', 6.6);
		$pdf->MultiCell($w - 12, 2.8, docTexto('El vendedor transfiere a título de compraventa con pacto de retroventa al comprador,el derecho de dominio y posesión que tiene y ejerce sobre los siguientes bienes:'), 0, 'L');
		$y = $pdf->GetY() + 0.6;
		//Artículos seguidos, en horizontal (así ocupan lo mínimo y las dos copias caben en la hoja)
		$letra = $c['letra'];
		$alto = round($letra * 0.42, 2);
		$observacion = trim((string) $data->descripcion);
		$articulos = docArticulos($data->descripcion_deco);
		//Write() parte las líneas en los márgenes (los demás bloques usan posiciones fijas y no los miran)
		$pdf->SetLeftMargin($x0);
		$pdf->SetRightMargin($pdf->GetPageWidth() - $x0 - $w);
		$pdf->SetXY($x0, $y);
		if ($articulos) {
			foreach ($articulos as $i => $a) {
				$pesos = array();
				if ($a[2] !== '') {
					$pesos[] = 'peso real '.$a[2]."\u{A0}g";
				}
				if ($a[3] !== '') {
					$pesos[] = ($a[2] !== '' ? 'estimado ' : 'peso estimado ').$a[3]."\u{A0}g";
				}
				$pdf->SetFont('Arial', 'B', $letra);
				$pdf->Write($alto, docTexto(($i + 1).".\u{A0}".$a[0]));
				$pdf->SetFont('Arial', '', $letra);
				$pdf->Write($alto, docTexto(', '.$a[1].($pesos ? ' ('.implode(', ', $pesos).')' : '').($i < count($articulos) - 1 ? ';  ' : '.')));
			}
		} else {
			$pdf->SetFont('Arial', '', $letra);
			$pdf->Write($alto, docTexto(trim((string) $data->descripcion_deco)));
		}
		if ($observacion !== '') {
			$pdf->Write($alto, docTexto(' '.$observacion));
		}
		$y = $pdf->GetY() + $alto + 0.4;
		$pdf->Line($x0, $y, $x0 + $w, $y);
		return $y;
	}
}

if (!function_exists('docContratoLetra')) {
	/**
	 * Contrato: tamaño de letra de los artículos. El más grande con el que la copia mide como máximo
	 * media hoja 'letter2', para que ORIGINAL y COPIA salgan siempre en la misma hoja. Se mide
	 * dibujando los bloques en un duplicado del PDF que se descarta.
	 *
	 * @return float puntos (el menor de la lista si ni así cabe: la copia pasa a otra hoja)
	 */
	function docContratoLetra($pdf, $data, array $c) {
		$altoMaximo = 143;  //mm desde $posY: la segunda copia termina unos 6 mm antes del borde del papel
		foreach (array(8, 7.4, 6.8, 6.2, 5.6) as $letra) {
			$c['letra'] = $letra;
			$prueba = clone $pdf;
			$y = docContratoPartes($prueba, $data, $c, docContratoValores($prueba, $data, $c));
			docContratoClausulas($prueba, $data, $c, docContratoObjeto($prueba, $data, $c, $y));
			if (docContratoFirmas($prueba, $data, $c) - ($c['y0'] - 3.5) <= $altoMaximo) {
				break;
			}
		}
		return $letra;
	}
}

if (!function_exists('docContratoClausulas')) {
	/**
	 * Contrato: cláusulas (texto legal de siempre con los valores en su lugar; el del abono a capital
	 * cuenta los plazos desde la fecha de iniciación), autorización de datos y constancia.
	 */
	function docContratoClausulas($pdf, $data, array $c, $y) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$abono = $c['abono'];
		$fechaInicio = $c['fechaInicio'];
		$moneda = $c['moneda'];
		$valorActual = $c['valorActual'];
		$valorMes = $c['valorMes'];
		$p = $data->persona;
		if ($abono) {
			$clausulas = $p.' el vendedor manifiesta que los bienes son fungibles, de procedencia lícita, que es su legítimo propietario y que se encuentran libres de todo gravamen al disfrute de su propiedad, el vendedor saldrá al saneamiento en todos los casos de ley. PRIMERA: Como precio de venta hemos convenido la suma de '.$moneda($data->valor).'  dinero que el vendedor declara haber recibido a entera satisfacción. SEGUNDA: El vendedor se reserva la facultad de deshacer la venta haciendo uso del pacto de retroventa y readquirir los bienes en un plazo de '.$data->plazo.' Mes(es) a partir del '.$fechaInicio.', pagando la suma de '.$moneda($valorActual).'. TERCERA: Antes de la fecha de vencimiento, el vendedor podrá ampliar el plazo pactado inicialmente, en uno o varios meses más pagando la suma de '.$moneda($valorMes).' por mes o fracción a partir del '.$fechaInicio.'. CUARTA: Si el vendedor no hace uso de la facultad que le da el pacto de retroventa para readquirir los bienes en el plazo y el precio estipulado, la venta se convertirá en pura simple y los bienes pasaran a ser del comprador en forma definitiva. QUINTA: El vendedor no podrá ceder el derecho que nace del pacto de retroventa, por lo tanto, este contrato no es negociable. SEXTA: El comprador se exonera del pacto de retroventa en caso de daños ocasionados por fuerza mayor o caso fortuito como asonada, terrorismo, terremoto, incendio, inundación, hurto simple o agravado calificado.';
		} else {
			$clausulas = $p.' el vendedor manifiesta que los bienes son fungibles, de procedencia lícita, que es su legítimo propietario y que se encuentran libres de todo gravamen al disfrute de su propiedad, el vendedor saldrá al saneamiento en todos los casos de ley. PRIMERA: Como precio de venta hemos convenido la suma de '.$moneda($data->valor).',  dinero que el vendedor declara haber recibido a entera satisfacción. SEGUNDA: El vendedor se reserva la facultad de deshacer la venta haciendo uso del pacto de retroventa y readquirir los bienes en un plazo de '.$data->plazo.' Mes(es) a partir de la fecha, pagando la suma de '.$moneda($valorActual).'. TERCERA: Antes de la fecha de vencimiento, el vendedor podrá ampliar el plazo pactado inicialmente, en uno o varios meses más pagando la suma de '.$moneda($valorMes).' por mes o fracción. CUARTA: Si el vendedor no hace uso de la facultad que le da el pacto de retroventa para readquirir los bienes en el plazo y el precio estipulado, la venta se convertirá en pura simple y los bienes pasaran a ser del comprador en forma definitiva. QUINTA: El vendedor no podrá ceder el derecho que nace del pacto de retroventa, por lo tanto, este contrato no es negociable. SEXTA: El comprador se exonera del pacto de retroventa en caso de daños ocasionados por fuerza mayor o caso fortuito como asonada, terrorismo, terremoto, incendio, inundación, hurto simple o agravado calificado.';
		}
		$datos = 'con la firma de este contrato autorizo al '.$data->negocio_nombre.' para que haga uso de los datos suministrados en el mismo. en consideración con la ley estatutaria 1581 de 2012 y el decreto reglamentario 1377 de 2013.por las cuales se dictan disposiciones para la protección de datos personales, y en concordancia con la politica de tratamiento de datos establecida por '.$data->negocio_nombre.' las cuáles se utilizarán para las siguientes finalidades: 1- ejecutar contratos celebrados 2- verificación en centrales de riesgo y demás listas de verificación de antecedentes disciplinarios a fin de dar cumplimiento a las políticas para el control y prevención del lavado de activos. ';
		$constancia = 'En constancia de lo anterior lo firman las partes en '.$data->ciudad.' a los '.docFecha($data->fecha, 'dia').' días del mes de '.strtoupper(docFecha($data->fecha, 'mes')).' del año '.docFecha($data->fecha, 'anio');
		$pdf->SetFont('Arial', '', 6.6);
		$pdf->SetXY($x0, $y + 1);
		$pdf->MultiCell($w, 2.8, docTexto($clausulas), 0, 'J');
		$pdf->SetXY($x0, $pdf->GetY() + 0.8);
		$pdf->MultiCell($w, 2.8, docTexto($datos), 0, 'J');
		$pdf->SetXY($x0, $pdf->GetY() + 0.8);
		$pdf->SetFont('Arial', '', 7);
		$pdf->MultiCell($w, 3, docTexto($constancia), 0, 'L');
		docContratoAvisoMes($pdf, $data, $c);
	}
}

if (!function_exists('docContratoAvisoMes')) {
	/**
	 * Contrato: aviso resaltado de cómo se cuentan los meses (WCD-DOC-019). No cambia las cláusulas ni la regla de cobro
	 * (dipei.fn_compra_liquidacion): el día del contrato se cobra el mes cumplido y desde el siguiente empieza otro. Si el contrato
	 * ya tuvo abonos a capital, dice además cuánto capital queda.
	 */
	function docContratoAvisoMes($pdf, $data, array $c) {
		$dia = intval(date('j', strtotime($data->fecha)));
		$texto = 'LOS MESES SE CUENTAN DESDE EL DÍA '.$dia.($dia > 28 ? ' (o el último día del mes que no lo tenga)' : '').'. Si viene el mismo día '.$dia
			.', ese mes ya se cobra completo; desde el día siguiente empieza otro, que también se cobra completo. Valor de cada mes: '.$c['moneda']($c['valorMes']).'.';
		if (($c['letra'] ?? 8) <= 5.6) { //muchos artículos: en un renglón, para que ORIGINAL y COPIA sigan en la misma hoja
			$texto = 'LOS MESES SE CUENTAN DESDE EL DÍA '.$dia.': ese día el mes ya se cobra completo y desde el día siguiente empieza otro. Valor del mes: '.$c['moneda']($c['valorMes']).'.';
		}
		$capital = isset($data->capital_vigente) ? floatval($data->capital_vigente) : floatval($data->valor);
		if ($capital < floatval($data->valor)) {
			$texto .= ' ABONOS A CAPITAL: '.$c['moneda']($data->valor - $capital).'. Capital que queda: '.$c['moneda']($capital)
				.'. Valor de cada mes desde el abono: '.$c['moneda']($data->sobrecosto * $capital).'.';
		}
		$azul = $c['azul'];
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetLineWidth(0.4);
		$pdf->SetFont('Arial', 'B', 7.4);
		$arriba = $pdf->GetY() + 0.8;
		$pdf->SetXY($c['x0'] + 0.5, $arriba + 0.5);
		$pdf->MultiCell($c['w'] - 1, 3, docTexto($texto), 0, 'L');
		$pdf->Rect($c['x0'], $arriba, $c['w'], $pdf->GetY() + 0.5 - $arriba);
		$pdf->SetY($pdf->GetY() + 0.5);
		$pdf->SetLineWidth(0.2);
		$pdf->SetDrawColor(0);
	}
}

if (!function_exists('docContratoFirmas')) {
	/**
	 * Contrato: firmas de vendedor y comprador, huella y resumen para archivo (contrato, valor, avaluador).
	 *
	 * @return float Y final de la copia
	 */
	function docContratoFirmas($pdf, $data, array $c) {
		$x0 = $c['x0'];
		$w = $c['w'];
		$azul = $c['azul'];
		$moneda = $c['moneda'];
		$yf = $pdf->GetY() + 1.5;
		$pdf->SetFont('Arial', 'B', 8.5);
		$pdf->SetXY($x0, $yf);
		$pdf->Cell(58, 3.6, docTexto('EL VENDEDOR'), 0, 0, 'C');
		$pdf->SetXY($x0 + 80, $yf);
		$pdf->Cell(62, 3.6, docTexto('EL COMPRADOR'), 0, 0, 'C');
		$pdf->Rect($x0 + 61, $yf, 16, 16, 'D');                    //huella
		$pdf->SetFont('Arial', '', 6.5);
		$pdf->SetXY($x0 + 61, $yf + 16.2);
		$pdf->Cell(16, 3, 'HUELLA', 0, 0, 'C');
		$pdf->Line($x0 + 1, $yf + 15, $x0 + 57, $yf + 15);         //firma vendedor
		$pdf->Line($x0 + 81, $yf + 15, $x0 + 141, $yf + 15);       //firma comprador
		$pdf->SetXY($x0 + 1, $yf + 15.4);
		$pdf->SetFont('Arial', 'B', 7.5);
		$pdf->Cell(7, 3.4, 'C.C.', 0, 0, 'L');
		$pdf->SetFont('Arial', '', 7.5);
		$pdf->Cell(48, 3.4, docTexto($data->documento), 0, 0, 'L');
		$pdf->SetXY($x0 + 81, $yf + 15.4);
		$pdf->SetFont('Arial', 'B', 7.5);
		$pdf->Cell(7, 3.4, 'C.C.', 0, 0, 'L');
		$pdf->SetXY($x0 + 80, $yf + 4);
		$pdf->SetFont('Arial', 'I', 6.3);
		$pdf->MultiCell(62, 2.6, docTexto('Tanto comprador, como vendedor, han leído, comprendido y aceptado el texto de este contrato. '), 0, 'C');
		//Resumen para archivo (contrato, valor y avaluador)
		$xr = $x0 + 146; $wr = $w - 146;
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->Rect($xr, $yf, $wr, 17.5);
		$pdf->SetDrawColor(0);
		$pdf->SetXY($xr + 2, $yf + 0.6);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell($wr - 4, 5, docTexto('CONTRATO No.'.$data->compra), 0, 2, 'L');
		$pdf->SetFont('Arial', 'B', 13);
		$pdf->Cell($wr - 4, 5.6, $moneda($data->valor), 0, 2, 'L');
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->MultiCell($wr - 4, 3.6, docTexto('Ava '.$data->avaluador), 0, 'L');

		return max($pdf->GetY(), $yf + 19.2);
	}
}

if(!function_exists('contrato')){
	/*
	 * Contrato de compraventa con pacto de retroventa (normal y mayores), una copia.
	 * C_Imprimibles::contrato dibuja ORIGINAL y COPIA en la misma hoja 'letter2' (627×870 pt,
	 * la misma de antes) y C_ImprimirContratosVencidos dos contratos por hoja 'contrato'.
	 *
	 * @param FPDF   $pdf
	 * @param string $ruta         imagen PNG del código QR (consulta del cliente)
	 * @param object $data         M_GlobalMisc::getContrato (+ retiro_compra: contrato origen)
	 * @param float  $posY         Y donde empieza la copia (como antes: el contenido arranca 3.5 mm abajo)
	 * @param int    $negocio      negocio de la sesión (13, 17, 19, 22: comprador GRUPO H&S S.A.S)
	 * @param string $tipoContrato ORIGINAL | COPIA
	 * @param string $duplicado    'true' imprime la marca DUPLICADO
	 * @return float Y final de la copia (la siguiente copia empieza unos mm abajo)
	 *
	 * Rediseño de ronda 6 (presentación): antes cada valor se escribía encima de una raya
	 * "_______" con coordenadas fijas y se montaba con el texto cuando el nombre, la dirección
	 * o los artículos eran largos. Ahora los valores van dentro del texto en su lugar, los
	 * artículos seguidos en horizontal, los valores también en letras, y cada bloque se mide antes de
	 * dibujarlo. El texto legal de las cláusulas y los datos impresos son los mismos.
	 */
	function contrato($pdf, $ruta, $data, $posY= 4.6, $negocio=null, $tipoContrato=null	, $duplicado = 'false'){
		date_default_timezone_set('America/Bogota');
		if(!isset($data->fecha)){
			//Antes: var_dump($data) mostraba al usuario todos los datos del contrato y del cliente
			logger()->error('Documento sin datos de contrato: '.json_encode($data));
			show_error('No se encontraron los datos del contrato para imprimir.', 404);
		}
		$pdf->SetAutoPageBreak(false); //Posiciones fijas: dos copias por hoja
		$fechaInicio = docFecha($data->fecha);
		$fechaOrigen = docFecha($data->compra_fechaorig);
		$fechaFin    = docFecha($data->vence);
		$abono       = intval($data->sufijo) > 1; //Abono a capital: contrato nuevo por el saldo
		$valorActual = $data->valor + ($data->sobrecosto * $data->plazo * $data->valor);
		$valorMes    = ($data->sobrecosto * $data->valor);
		$plazoLetras = docNumeroLetras($data->plazo, TRUE);
		$moneda      = function ($v) { return '$'.number_format($v, 0); };
		//Negocios del GRUPO H&S S.A.S: ese nombre va como comprador
		$nPropietario = in_array((string) $negocio, array('13', '17', '22', '19'), TRUE);
		$comprador    = $nPropietario ? 'GRUPO H&S S.A.S' : $data->negocio_nombre;
		$telPagos     = $data->negocio_globus == 'D14' ? '3103702153' : '3112388491';
		$numero       = $abono ? $data->compra.'-'.$data->sufijo : $data->compra;

		$x0 = 6;                          //margen izquierdo
		$w  = $pdf->GetPageWidth() - 12;  //ancho útil
		$y0 = $posY + 3.5;
		$azul = array(0, 45, 83);         //azul marino de la marca El Diamante, #002d53 (legible en blanco y negro)

		//Marca de agua primero, para que todo el texto quede encima
		imagenPdf($pdf, doc_ruta_publica().'assets/img/'.$data->negocio_globus.'/3.png', $x0 + 62, $y0 + 34, 80, 80, 'PNG', '');

		$c = array(
			'x0' => $x0, 'w' => $w, 'y0' => $y0, 'azul' => $azul, 'numero' => $numero, 'telPagos' => $telPagos,
			'comprador' => $comprador, 'abono' => $abono, 'moneda' => $moneda, 'valorActual' => $valorActual,
			'valorMes' => $valorMes, 'plazoLetras' => $plazoLetras, 'fechaInicio' => $fechaInicio,
			'fechaOrigen' => $fechaOrigen, 'fechaFin' => $fechaFin,
		);
		$c['letra'] = docContratoLetra($pdf, $data, $c);
		//Bloques de arriba abajo; cada uno empieza donde terminó el anterior
		docContratoEncabezado($pdf, $ruta, $data, $c, $tipoContrato, $duplicado);
		$yd = docContratoValores($pdf, $data, $c);
		$y  = docContratoPartes($pdf, $data, $c, $yd);
		$y  = docContratoObjeto($pdf, $data, $c, $y);
		docContratoClausulas($pdf, $data, $c, $y);
		return docContratoFirmas($pdf, $data, $c);
	}
}

if (!function_exists('contratoOld')) {
	/**
	 * Contrato en el formato anterior (preimpreso): escribe los valores en coordenadas fijas.
	 * Se usa cuando el negocio tiene tipo_imprimible_contrato distinto de 1 y en la impresión masiva
	 * de contratos vencidos (C_ImprimirContratosVencidos).
	 *
	 * @param FPDF $pdf documento
	 * @param object $data datos del contrato (M_GlobalMisc::getContrato)
	 * @param float $posY posición inicial
	 * @return float posición Y al terminar
	 */
	function contratoOld($pdf, $data, $posY = 10){
		date_default_timezone_set('America/Bogota');
		setlocale(LC_ALL,"es_CO@COP","es_CO","esp");
		if(!isset($data->fecha)){
			//Antes: var_dump($data) mostraba al usuario todos los datos del contrato y del cliente
			logger()->error('Documento sin datos de contrato: '.json_encode($data));
			show_error('No se encontraron los datos del contrato para imprimir.', 404);
		}
		$fechaInicio 	= docFecha($data->fecha);
		$dia 			= docFecha($data->fecha, 'dia');
		$mes 			= docFecha($data->fecha, 'mes');
		$anio 			= docFecha($data->fecha, 'anio');
		$fechaFin 		= docFecha($data->vence);
		//Plazo en letras: hasta 30 meses con el arreglo de siempre (mismo texto impreso); con más, docNumeroLetras()
		//(antes un plazo mayor a 30 dejaba un aviso PHP dentro del PDF).
		$dias 			= array("CERO", "UN", "DOS", "TRES", "CUATRO", "CINCO", "SEIS", "SIETE", "OCHO", "NUEVE", "DIEZ", "ONCE", "DOCE", "TRECE", "CATORCE", "QUINCE", "DIECISEIS","DIECISIETE", "DIECIOCHO", "DECINUEVE", "VEINTE", "VEINTIUNO", "VEINTIDOS", "VEINTITRES", "VEINTICUATRO", "VEINTICINCO", "VEINTISEIS", "VEINITISIETE", "VEINTIOCHO", "VEINTINUEVE", "TREINTA");
		$valorActual 	= $data->valor + ($data->sobrecosto * $data->plazo * $data->valor);
		$valorMes 		= ($data->sobrecosto * $data->valor);

		$pdf->SetMargins(8, 8, 5, 0); 
		$pdf->SetFont('Arial','B', 14);
		$pdf->SetXY(185, $posY);
		$pdf->Cell(0,6,texto_latin1($data->compra),0 , 0,'L');
		$pdf->SetFont('Arial','B', 12);
		$posY += 20;
		$pdf->SetXY(25, $posY);
		$pdf->Cell(0,6,$fechaInicio ,0 , 0,'L');
		$pdf->SetX(90);
		$pdf->Cell(0,6,$fechaFin ,0 , 0,'L');
		$pdf->SetX(160);
		$pdf->Cell(0,6,isset($dias[$data->plazo]) ? $dias[$data->plazo] : texto_latin1(docNumeroLetras($data->plazo, TRUE)) ,0 , 0,'L');
		$pdf->SetX(200);
		$pdf->Cell(0,6,$data->plazo ,0 , 0,'L');
		$posY += 11;
		$pdf->SetXY(60, $posY);
		$pdf->Cell(0,6,'$'.number_format($data->valor, 0) ,0 , 0,'L');
		$pdf->SetX(140);
		$pdf->Cell(0,6,'$'.number_format($valorActual, 0) ,0 , 0,'L');
		$posY += 14;
		$pdf->SetXY(20, $posY);
		$pdf->Cell(0,6, texto_latin1($data->persona) ,0 , 0,'L');
		$posY += 6;
		$pdf->SetXY(14, $posY);
		$pdf->Cell(0,6,$data->documento ,0 , 0,'L');
		$pdf->SetX(60);
		$pdf->Cell(0,6, $data->telefono ,0 , 0,'L');
		$posY += 5;
		$pdf->SetXY(30, $posY);
		$pdf->Cell(0,6, texto_latin1($data->direccion) ,0 , 0,'L');
		$posY += 14;
		$pdf->SetXY(7, $posY);
		$pdf->MultiCell(0,6,texto_latin1($data->descripcion_deco).' '.texto_latin1($data->descripcion) , 0, 'L');
		$pdf->SetFont('Arial', 'B', 10);
		$posY += 15;
		$pdf->SetXY(87, $posY);
		$pdf->Cell(0,4,'$'.number_format($data->valor, 0) ,0 , 0,'L');
		$posY += 4;
		$pdf->SetXY(101, $posY);
		$pdf->Cell(0,4,$data->plazo ,0 , 0,'L');
		$pdf->SetX(148);
		$pdf->Cell(0,4,'$'.number_format($valorActual, 0), 0, 0,'L');
		$posY += 3;
		$pdf->SetXY(98, $posY);
		$pdf->Cell(0,4,'$'.number_format($valorMes, 0) ,0 , 0,'L');
		$posY += 24;
		$pdf->SetXY(56, $posY);
		$pdf->Cell(0,6,texto_latin1($data->ciudad) ,0 , 0,'L');
		$pdf->SetX(88);
		$pdf->Cell(0,6,$dia ,0 , 0,'L');
		$pdf->SetX(112);
		$pdf->Cell(0,6,strtoupper($mes) ,0 , 0,'L');
		$pdf->SetX(147);
		$pdf->Cell(0,6,$anio ,0 , 0,'L');
		$pdf->SetFont('Arial', 'B', 12);
		$posY += 28;
		$pdf->SetXY(20, $posY);
		$pdf->Cell(0,6,texto_latin1($data->documento) ,0 , 0,'L');
		$posY -= 15;
		$pdf->SetXY(180, $posY);
		$pdf->Cell(0,6,texto_latin1($data->compra) ,0 , 0,'L');
		$posY += 8;
		$pdf->SetXY(160, $posY);
		$pdf->Cell(0,6,'$'.number_format($data->valor, 0) ,0 , 0,'L');
		$posY += 8;
		$pdf->SetXY(150, $posY);
		$pdf->Cell(0,6,'Ava '.texto_latin1($data->avaluador) ,0 , 0,'L');

		return $pdf->getY();
	}
}

if(!function_exists('contratoVehiculo')){
	/*
	 * Contrato de compraventa de vehículo con pacto de retroventa (hoja carta, PDF_HTML).
	 * @param PDF_HTML $pdf
	 * @param object   $data M_GlobalMisc::getContratoVehiculo
	 * @param string   $ruta imagen PNG del código QR
	 * Ronda 6: encabezado con logo y datos del negocio (de la sesión), resumen de valores en
	 * número y letras, firmas con cédula y huella. Mismas cláusulas; se corrigió "pasto de
	 * retroventa" (pacto) y la CUARTA usa el plazo real del contrato (antes decía siempre
	 * "4 meses" aunque el contrato fuera de 1).
	 */
	function contratoVehiculo($pdf, $data, $ruta){
		date_default_timezone_set('America/Bogota');
		$ci          = app(\App\Support\CodeIgniter\SesionCi::class);
		$fechaInicio = docFecha($data->fecha);
		$fechaFin    = docFecha($data->vence);
		$fechaVenta  = docFecha(date('Y-m-d', strtotime('+1 day', strtotime($data->vence))));
		$valorActual = $data->valor + ($data->sobrecosto * $data->plazo * $data->valor);
		$moneda      = function ($v) { return '$'.number_format($v, 0); };
		$azul       = array(0, 45, 83);
		$pdf->SetAutoPageBreak(false);
		$pdf->SetMargins(20, 25, 15);

		// ---- Encabezado: negocio | título y número | QR ----
		docEncabezadoNegocio($pdf, 15, 11, 70, $ci->get('negocioCodigo'), $data->negocio, array(
			'NIT '.$data->nit, (string) $ci->get('negocioDireccion'), 'TEL. '.$ci->get('negocioTelefono').'  '.$data->ciudad
		));
		imagenPdf($pdf, $ruta, 172, 9, 34, 34, 'PNG', '');
		$pdf->SetTextColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->SetXY(88, 12);
		$pdf->MultiCell(82, 4.6, docTexto('CONTRATO DE COMPRAVENTA DE VEHÍCULO CON PACTO DE RETROVENTA'), 0, 'C');
		$pdf->SetTextColor(0);
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->SetLineWidth(0.4);
		$pdf->Rect(104, 23, 50, 8);
		$pdf->SetLineWidth(0.2);
		$pdf->SetDrawColor(0);
		$pdf->SetXY(104, 23);
		$pdf->SetFont('Arial', 'B', 12);
		$pdf->Cell(50, 8, docTexto('No. '.$data->compra), 0, 0, 'C');
		$pdf->SetXY(88, 32.5);
		$pdf->SetFont('Arial', '', 8.5);
		$pdf->Cell(82, 4, docTexto('FECHA DEL CONTRATO: ').$fechaInicio, 0, 0, 'C');

		// ---- Resumen de valores (número y letras) ----
		$pdf->SetDrawColor($azul[0], $azul[1], $azul[2]);
		$pdf->Rect(20, 45, 181, 15);
		$pdf->SetDrawColor(0);
		$col = array(array('Valor de la compraventa', $data->valor), array('Valor de la retroventa', $valorActual));
		foreach ($col as $i => $c) {
			$x = 22 + $i * 62;
			$pdf->SetXY($x, 46.5);
			$pdf->SetFont('Arial', '', 7.5);
			$pdf->Cell(60, 3.5, docTexto($c[0]), 0, 2, 'L');
			$pdf->SetFont('Arial', 'B', 11);
			$pdf->Cell(60, 5, $moneda($c[1]), 0, 2, 'L');
			$pdf->SetFont('Arial', 'I', 6.5);
			$pdf->MultiCell(60, 2.6, docTexto(docPesosLetras($c[1])), 0, 'L');
		}
		$pdf->SetXY(146, 46.5);
		$pdf->SetFont('Arial', '', 7.5);
		$pdf->Cell(54, 3.5, docTexto('Plazo / vencimiento'), 0, 2, 'L');
		$pdf->SetFont('Arial', 'B', 9.5);
		$pdf->Cell(54, 5, docTexto(docNumeroLetras($data->plazo, TRUE).' ('.$data->plazo.') meses'), 0, 2, 'L');
		$pdf->SetFont('Arial', '', 8);
		$pdf->Cell(54, 3.5, $fechaFin, 0, 2, 'L');

		// ---- Cláusulas ----
		$pdf->SetFont('Arial', '', 9);
		$pdf->SetY(64);
		$pdf->WriteHTML(docTexto('Entre las partes a saber: <b>'.$data->persona.'</b> identificado(a) con <b>C.C. No.'.$data->documento.'</b> quien se llamara el cliente VENDEDOR, y el representante legal del establecimiento '.$data->negocio.' con NIT No. '.$data->nit.' quien en el texto de este contrato se llamara establecimiento COMPRADOR, mayores de edad identificados como aparecen al pie de sus respectivas firmas, aptos para contratar y obligarse entre sí, en forma libre y espontanea celebramos este CONTRATO DE COMPRAVENTA CON PACTO DE RETROVENTA de acuerdo con el artículo 1939 del Código Civil Colombiano y nos regiremos de acuerdo a las siguientes clausulas:'));
		$pdf->SetY($pdf->GetY() + 6);
		$pdf->WriteHTML(docTexto('<b>PRIMERA. - </b>El cliente VENDEDOR manifiesta que entrega la propiedad y posesión al establecimiento COMPRADOR del vehículo distinguido con las siguientes características:'));
		//Características del vehículo en tabla de 3 columnas (etiqueta / valor)
		$campos = array(
			array('Placa:', $data->placa), array('Marca:', $data->marca), array('Servicio:', $data->servicio),
			array('Modelo:', $data->modelo), array('Cilindraje:', $data->cilindraje), array('Kilometraje:', $data->kilometraje),
			array('Color:', $data->color), array('Chasis No.:', $data->chasis), array('Clase:', $data->clase),
			array('Motor No.:', $data->motor),
		);
		$yv = $pdf->GetY() + 5.5;
		$pdf->SetFillColor(230, 238, 246);
		foreach ($campos as $i => $c) {
			$fila = intdiv($i, 3);
			$x = 22 + ($i % 3) * 60;
			$pdf->SetXY($x, $yv + $fila * 5.4);
			$pdf->SetFont('Arial', '', 8.5);
			$pdf->Cell(21, 5, docTexto($c[0]), 'B', 0, 'L', true);
			$pdf->SetFont('Arial', 'B', 8.5);
			$pdf->Cell(37, 5, docTexto($c[1]), 'B', 0, 'L');
		}
		$pdf->SetY($yv + 4 * 5.4 + 3);
		$pdf->SetFont('Arial', '', 9);
		$pdf->WriteHTML(docTexto('<b>SEGUNDA. -</b> El valor inicial de la compraventa acordado por las partes es la suma de: <b>$'.number_format($data->valor, 0).'</b> que el cliente VENDEDOR recibe del establecimiento COMPRADOR en el momento de la entrega del vehículo a su entera satisfacción.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('<b>TERCERA. -</b> El cliente VENDEDOR manifiesta que el vehículo que entrega en venta con pacto de retroventa es de su exclusiva propiedad y se encuentra a paz y salvo por todo concepto tanto civil como penal y si se presentase algún problema el cliente VENDEDOR saldrá al saneamiento y asumir la responsabilidad que le corresponde.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('<b>CUARTA.-</b> El establecimiento COMPRADOR manifiesta que se compromete a vender el vehículo materia de este contrato nuevamente al cliente VENDEDOR inicial, en un plazo de '.$data->plazo.' meses contados a partir de la fecha de este contrato, con vencimiento el <b>'.$fechaFin.'</b> por la suma de <b>$'.number_format($valorActual, 0).'</b> vencido dicho término si el cliente VENDEDOR no hace uso de la retroventa se entendería una venta pura y simple a partir del día <b>'.$fechaVenta.'</b> fecha en la cual el vehículo pasara legalmente a ser propiedad y posesión plena del establecimiento COMPRADOR sin ninguna limitación.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('<b>QUINTA. -</b> Las partes contratantes de común acuerdo podrán prorrogar este contrato antes de su vencimiento estipulado en la anterior clausula cuarta, para lo cual el cliente VENDEDOR notificará al establecimiento COMPRADOR con quince (15) días antes de su vencimiento según el artículo 1943 del C.C.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('<b>SEXTA. -</b> El establecimiento COMPRADOR manifiesta que no se hace responsable por los daños causados al vehículo del cliente VENDEDOR o a terceros en caso de fuerza mayor o de hechos fortuitos, igualmente por hurto, incendio, terremoto o cualquier otro hecho improvisto supra humano.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('<b>SÉPTIMA. -</b> De acuerdo con el artículo 1942 del C.C. el derecho que nace del contrato con pacto de retroventa no puede cederse y por lo tanto el vehículo solamente puede ser retirado por el cliente VENDEDOR.'));
		$pdf->SetY($pdf->GetY() + 7);
		$pdf->WriteHTML(docTexto('Observaciones: <b>'.$data->observacion.'</b>'));

		// ---- Firmas y huella ----
		$yf = max($pdf->GetY() + 22, 236);
		$pdf->Line(22, $yf, 92, $yf);
		$pdf->Line(128, $yf, 198, $yf);
		$pdf->Rect(98, $yf - 20, 22, 24, 'D');
		$pdf->SetXY(98, $yf + 4.5);
		$pdf->SetFont('Arial', '', 7.5);
		$pdf->Cell(22, 4, 'HUELLA', 0, 0, 'C');
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->SetXY(22, $yf + 1);
		$pdf->Cell(70, 4.5, docTexto('Firma del Cliente VENDEDOR'), 0, 2, 'C');
		$pdf->SetFont('Arial', '', 8.5);
		$pdf->Cell(70, 4.5, docTexto('C.C. '.$data->documento), 0, 0, 'C');
		$pdf->SetXY(128, $yf + 1);
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->Cell(70, 4.5, docTexto('Firma del representante del Establecimiento'), 0, 2, 'C');
		$pdf->SetFont('Arial', '', 8.5);
		$pdf->Cell(70, 4.5, docTexto('C.C.'), 0, 0, 'C');
	}
}

if(!function_exists('detalladoVencidos')){
	/**
	 * Listado de contratos vencidos (C_ComprasVencidas): por grupo de prórrogas pagas, cada
	 * contrato con valor, sobrecosto (valor × porcentaje × meses vencidos), total a pagar, meses y
	 * sus artículos; al final el total de gramos y de valores.
	 *
	 * @param FPDF $pdf documento
	 * @param object $dataNegocio datos del negocio
	 * @param array $cabeceras filas: ['index', meses, desde, hasta] para el título de cada grupo, o
	 *        [compra_id, fecha, valor, sobrecosto, última prórroga, vence, meses, pagas, ..., número, prórrogas]
	 * @param object[] $detalles artículos (deco) de los contratos
	 * @param string $tiposCompras '3' o '5' agrega "Mayor" al título
	 */
	function detalladoVencidos($pdf, $dataNegocio, $cabeceras, $detalles, $tiposCompras=''){
		date_default_timezone_set('America/Bogota');
		setlocale(LC_ALL,"es_CO@COP","es_CO","esp");
		$date = date('Y/m/d');
		$pdf->SetMargins(15, 8, 15, 10); 
		$pos = cabecera($pdf, $dataNegocio, null, 10) + 6;
		$pdf->SetFont('Arial','B', 8);
		$pdf->SetY($pos);
		$pdf->Cell(0, 4, texto_latin1('Contratos Vencidos (Detallado)'.(($tiposCompras=='3'||$tiposCompras=='5')?' Mayor':'')),'', 0,'C');
		$pdf->Cell(0, 4, texto_latin1('Fecha de Impresión: '.$date),'T', 0,'R');
		$pdf->SetY($pdf->GetY() + 6);
		$pdf->Cell(6, 4, texto_latin1('No.'), 'TB', 0,'L');
		$pdf->Cell(18, 4, texto_latin1('Compra'), 'TB', 0,'L');
		$pdf->Cell(12, 4, texto_latin1('Fecha'), 'TB', 0,'L');
		$pdf->Cell(10, 4, texto_latin1('Peso'), 'TB', 0,'L');
		$pdf->Cell(20, 4, texto_latin1('Vlr Compra'), 'TB', 0,'L');
		$pdf->Cell(20, 4, texto_latin1('Sobrecosto'), 'TB', 0,'L');
		$pdf->Cell(20, 4, texto_latin1('Últ. Pro.'), 'TB', 0,'L');
		$pdf->Cell(18, 4, texto_latin1('Pagar'), 'TB', 0,'L');
		$pdf->Cell(18, 4, texto_latin1('Vence'), 'TB', 0,'L');
		$pdf->Cell(8, 4, texto_latin1('Mes'), 'TB', 0,'L');
		$pdf->Cell(8, 4, texto_latin1('Pg'), 'TB', 0,'L');
		$pdf->Cell(8, 4, texto_latin1('P'), 'TB', 0,'L');
		$pdf->Cell(0, 4, texto_latin1('Línea'), 'TB', 0,'L');
		$pdf->SetFont('Arial','', 7);
		$pdf->SetY($pdf->GetY() + 4);
		$subtotal = 0;
		$total = 0;
		$granSubtotal = 0;
		$granTotal = 0;
		$i = 1;
		$pesoTotal = 0;
		foreach ($cabeceras as $row) {
			$peso = 0;
			if($row[0] == 'index'){
				$pdf->SetFont('Arial','B', 8);
				if($subtotal > 0){
					$subtotal = 0;
					$total = 0;
				}
				$pdf->Cell(0, 4, texto_latin1('Prorrogas pagas de '.$row[2].' a '.(($row[3]==1000)?'100+':$row[3]).' con más de '.$row[1].' meses vencidos '), 'B', 0,'L');
				$pdf->SetFont('Arial','', 7);
			}else{
				$miTotal = $row[2] + ($row[2] * $row[3] * $row[6]);
				$subtotal += $row[2];
				$total  += $miTotal;
				$granSubtotal  += $row[2];
				$granTotal  += $miTotal;
				$pdf->SetFont('Arial','B', 8);
				$pdf->Cell(6, 4, $i.'-', 0, 0,'L');
				$pdf->SetFont('Arial','', 7);
				$i++;
				$pdf->Cell(16, 4, texto_latin1($row[9]), 0, 0,'L');
				$pdf->Cell(20, 4, texto_latin1($row[1]), 0, 0,'L');
				$pdf->Cell(20, 4, number_format($row[2], 0), 0, 0,'R');
				$pdf->Cell(20, 4, number_format($row[2] * $row[3] * $row[6], 0), 0, 0,'R');
				$pdf->Cell(20, 4, texto_latin1($row[4]), 0, 0,'C');
				$pdf->Cell(18, 4, number_format($miTotal, 0), 0, 0,'R');
				$pdf->Cell(18, 4, texto_latin1($row[5]), 0, 0,'L');
				$pdf->Cell(8, 4, $row[6], 0, 0,'R');
				$pdf->Cell(8, 4, $row[7], 0, 0,'R');
				$pdf->Cell(8, 4, $row[10]!=4?$row[10]:'', 0, 0,'R');
				$conse = 0;
				foreach ($detalles as $rowDet) {
					if($row[0] == $rowDet->fk_compra){
						$conse++;
						$peso += $rowDet->deco_peso;
						$pesoTotal+= $rowDet->deco_peso;
						$pdf->SetY($pdf->GetY() + 4);
						$pdf->Cell(7, 4, texto_latin1($rowDet->deco_conse), 'B', 0,'R');
						$pdf->Cell(26, 4, texto_latin1($rowDet->subgrupo_nombre), 'B', 0,'L');
						$pdf->Cell(10, 4, ($rowDet->deco_peso > 0?(number_format($rowDet->deco_peso, 1)):''), 'B', 0,'R');
						$pdf->Cell(20, 4, number_format($rowDet->deco_valor, 0), 'B', 0,'R');
						$pdf->Cell(0, 4, texto_latin1($rowDet->deco_descrip), 'B', 0,'L');
						if($conse == 1){
							$pdf->SetXY($pdf->GetX()-20, $pdf->GetY()-4);
							$pdf->Cell(0, 4, texto_latin1($rowDet->subgrupo_nombre), 0, 0,'L');
							$pdf->SetY($pdf->getY()+4);
						}
					}
				}
				if($peso > 0){
					$pdf->SetFont('Arial','B', 8);
					$pdf->SetXY($pdf->GetX()-178, $pdf->GetY()-(4 * $conse));
					$pdf->Cell(0, 4, number_format($peso, 1), 0, 0,'L');
					$pdf->SetFont('Arial','', 7);
					$pdf->SetY($pdf->GetY()+(4 * $conse));
				}
			}
			$pdf->SetY($pdf->GetY() + 4);
		}
		$pdf->SetFont('Arial','B', 8);
		if($subtotal > 0){
			$subtotal = 0;
			$total = 0;
		}
		if($granSubtotal > 0){
			$pdf->SetFont('Arial','B', 8);
			$pdf->Cell(18, 4, '', 'TB', 0,'L');
			$pdf->Cell(20, 4, 'TOTAL', 'TB', 0,'L');
			$pdf->Cell(15, 4, 'Grs: '.number_format($pesoTotal, 2), 'TB', 0,'R');
			$pdf->Cell(25, 4, '$'.number_format($granSubtotal, 0), 'TB', 0,'R');
			$pdf->Cell(40, 4, texto_latin1(''), 'TB', 0,'L');
			$pdf->Cell(18, 4, '$'.number_format($granTotal), 'TB', 0,'R');
			$pdf->Cell(0, 4, texto_latin1(''), 'TB', 0,'L');
			$pdf->SetY($pdf->GetY() + 6);
			$subtotal = 0;
			$total = 0;
		}
	}
}

if (!function_exists('docEstiquerDias')) {
	/**
	 * Plazo en letras para la etiqueta (índice = meses), como se ha impreso siempre.
	 */
	function docEstiquerDias() {
		return array("CERO", "UN", "DOS", "TRES", "CUATRO", "CINCO", "SEIS", "SIETE", "OCHO", "NUEVE", "DIEZ", "ONCE", "DOCE", "TRECE", "CATORCE", "QUINCE", "DIECISEIS","DIECISIETE", "DIECIOCHO", "DECINUEVE", "VEINTE", "VEINTIUNO", "VEINTIDOS", "VEINTITRES", "VEINTICUATRO", "VEINTICINCO", "VEINTISEIS", "VEINITISIETE", "VEINTIOCHO", "VEINTINUEVE", "TREINTA");
	}
}

if (!function_exists('docEstiquerCabeceraContrato')) {
	/**
	 * Etiqueta de contrato (tipos 1, 3 y 4): QR, recuadro, contrato e interés, fecha, plazo y
	 * porcentaje, valor, nombre, documento y teléfono.
	 */
	function docEstiquerCabeceraContrato($pdf, $rutaQr, $data, $posX, $posY, $fechaInicio) {
		imagenPdf($pdf, $rutaQr,$posX-9 , $posY-3.5, 30 , 30, "PNG" ,"");

		$tamañoLetra = 12;
		$dias        = docEstiquerDias();

		$pdf->SetXY($posX+20, $posY);
		$pdf->SetLineWidth(0.4);
		$pdf->rect($posX-13, $posY-5, 130, 70);

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20, $posY);
		$pdf->Cell(0,0,texto_latin1('Contrato:') ,0 , 0,'L');
		$pdf->SetXY($posX+40, $posY);
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->Cell(0,0, texto_latin1($data->compra).' -' ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+60, $posY);
		$pdf->Cell(0,0, texto_latin1('Interes:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+76, $posY);
		$valorMes 		= ($data->sobrecosto * $data->valor);
		$pdf->Cell(0,0, '$'.number_format($valorMes,0) ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20, $posY+4.5);
		$pdf->Cell(0,0,texto_latin1('Fecha de iniciación:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+61, $posY+4.5);
		$pdf->Cell(0,0,$fechaInicio , 0, 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+9);
		$pdf->Cell(0,0,texto_latin1('Plazo:                 (     )meses -') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+34, $posY+9);
		$pdf->Cell(0,0, isset($dias[$data->plazo]) ? $dias[$data->plazo] : texto_latin1(docNumeroLetras($data->plazo, TRUE)), 0, 0, 'L'); 
		$pdf->SetXY($posX+55.5, $posY+9);
		$pdf->Cell(0,0, $data->plazo, 0, 0, 'L');

		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+80.5,$posY+9);
		$pdf->Cell(0,0, ($data->sobrecosto*100).'%' ,0 , 0,'L');


		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+13.3);
		$pdf->Cell(0,0,texto_latin1('Valor compra:') ,0 , 0,'L');
		$pdf->SetXY($posX+50,$posY+13.3);
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->Cell(0,0, '$'.number_format($data->valor, 0) ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+17.9);
		$pdf->Cell(0,0, 'Nombre:' ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+38,$posY+17.9);
		$pdf->Cell(0,0, texto_latin1($data->persona) ,0 , 0,'L');
		
		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+22.5);
		$pdf->Cell(0,0, 'C.C:' ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+29,$posY+22.5);
		$pdf->Cell(0,0, $data->documento ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+56,$posY+22.5);
		$pdf->Cell(0,0, 'Tel:' ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+64,$posY+22.5);
		$pdf->Cell(0,0, $data->telefono ,0 , 0,'L');
	}
}

if (!function_exists('docEstiquerPie')) {
	/**
	 * Pie de la etiqueta de contrato y de compra directa: total de artículos, avaluador y descripción.
	 *
	 * @param float $posX X ya corrida (posX - 9)
	 * @param float $posY Y ya corrida (posY + 7)
	 * @param float $yDescripcion desplazamiento de la descripción (27.5 contrato, 29.5 compra directa)
	 */
	function docEstiquerPie($pdf, $data, $posX, $posY, $yDescripcion) {
		$tamañoLetra = 12;


		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+20.5);
		$pdf->Cell(0,0, texto_latin1('Total Items:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+25.5,$posY+20.5);
		$totalItems = explode('.-', $data->descripcion_deco);
		$pdf->Cell(0,0, count($totalItems) ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+24.5);
		$pdf->Cell(0,0, texto_latin1('Ava:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+9,$posY+24.5);
		$pdf->Cell(0,0, texto_latin1($data->avaluador) ,0 , 0,'L');

		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+$yDescripcion);
		$pdf->MultiCell(120,4,texto_latin1($data->descripcion_deco).' '.texto_latin1($data->descripcion),'','L');
	}
}

if (!function_exists('docEstiquerPieVehiculo')) {
	/**
	 * Pie de la etiqueta de vehículo: dirección, avaluador y datos del vehículo.
	 *
	 * @param float $posX X ya corrida (posX - 9)
	 * @param float $posY Y ya corrida (posY + 7)
	 */
	function docEstiquerPieVehiculo($pdf, $data, $posX, $posY) {
		$tamañoLetra = 12;


		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+20.5);
		$pdf->Cell(0,0, texto_latin1('Dirección:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+22,$posY+20.5);
		$pdf->Cell(0,0, texto_latin1($data->direccion) ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+24.5);
		$pdf->Cell(0,0, texto_latin1('Ava:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+9,$posY+24.5);
		$pdf->Cell(0,0, texto_latin1($data->avaluador) ,0 , 0,'L');

		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+1,$posY+27.5);
		$pdf->MultiCell(120,4,'Placa:'.texto_latin1($data->placa).' Modelo:'.texto_latin1($data->modelo).' Clase:'.texto_latin1($data->clase).' Color:'.texto_latin1($data->color).' Servicio:'.texto_latin1($data->servicio).' Marca:'.texto_latin1($data->marca).' Chasis:'.texto_latin1($data->chasis).' Motor:'.texto_latin1($data->motor).' Cilindraje:'.texto_latin1($data->cilindraje).' kilometraje:'.texto_latin1($data->kilometraje).' Observacion:'.texto_latin1($data->observacion),'','L');
	}
}

if (!function_exists('docEstiquerJoya')) {
	/**
	 * Etiqueta pequeña de joyería de compra directa: QR, ícono, negocio y número, subgrupo y peso.
	 */
	function docEstiquerJoya($pdf, $rutaQr, $data, $posX, $posY, $subGrupo, $peso) {
		imagenPdf($pdf, $rutaQr,$posX-12 , $posY-7.0, 22 , 22, "PNG" ,"");
		imagenPdf($pdf, doc_ruta_publica().'assets/img/icono_etiqueta.png',$posX+45,$posY-6.5, 10 ,10 , "PNG" ,"");
		$tamañoLetra = 12;
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+18, $posY-4.5);
		$pdf->MultiCell(50,2,texto_latin1( $data->negocio_globus).' - '.$data->compra, '','L');
		$pdf->SetXY($posX+17, $posY+4.5 );
		$pdf->MultiCell(90,3.5,texto_latin1($subGrupo),'','L');
		$pdf->SetXY($posX+17, $posY-0.5);
		isset($peso[1])?$pdf->MultiCell(90,3.5,texto_latin1($peso[1]),'','L'):$pdf->MultiCell(90,3.5,texto_latin1(' N/A GMS'),'','L');
	}
}

if (!function_exists('docEstiquerCompraDirecta')) {
	/**
	 * Etiqueta de compra directa (no joyería): QR, recuadro, compra y contrato de origen, fecha,
	 * negocio, NIT y teléfono.
	 */
	function docEstiquerCompraDirecta($pdf, $rutaQr, $data, $posX, $posY, $fechaInicio) {
		imagenPdf($pdf, $rutaQr,$posX-9 , $posY-3.5, 30 , 30, "PNG" ,"");

		$tamañoLetra = 12;

		$pdf->SetXY($posX+20, $posY);
		$pdf->SetLineWidth(0.4);
		$pdf->rect($posX-13, $posY-5, 130, 70);

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20, $posY);
		$pdf->Cell(0,0,texto_latin1('Compra:') ,0 , 0,'L');
		$pdf->SetXY($posX+40, $posY);
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->Cell(0,0, texto_latin1($data->compra).' -' ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+60, $posY);
		$pdf->Cell(0,0, texto_latin1('Contrato:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+79.5, $posY);
		$data->origen? $pdf->Cell(0,0, $data->origen ,0 , 0,'L'): $pdf->Cell(0,0, 'N/A' ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20, $posY+4.5);
		$pdf->Cell(0,0,texto_latin1('Fecha de compra:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+57, $posY+4.5);
		$pdf->Cell(0,0,$fechaInicio , 0, 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+9);
		$pdf->Cell(0,0,texto_latin1('Negocio:') ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+38.5, $posY+7.5);
		$pdf->MultiCell(70,3.5,texto_latin1($data->negocio_nombre).' '.texto_latin1($data->descripcion),'','L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+17);
		$pdf->Cell(0,0, 'NIT:' ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+29,$posY+17);
		$pdf->Cell(0,0, $data->negocio_nit ,0 , 0,'L');

		$pdf->SetFont('Arial','B', $tamañoLetra);
		$pdf->SetXY($posX+20,$posY+22.5);
		$pdf->Cell(0,0, 'Tel:' ,0 , 0,'L');
		$pdf->SetFont('Arial','', $tamañoLetra);
		$pdf->SetXY($posX+29,$posY+22.5);
		$pdf->Cell(0,0, $data->negocio_telefono ,0 , 0,'L');
		
	}
}

if (!function_exists('estiquerContrato1')) {
	/**
	 * Etiqueta (stiker) del contrato con su QR para pegar en la bolsa de la prenda (C_Imprimibles::estiquerContrato).
	 * El contenido cambia por tipo de compra: 1 y 3 con restricción, 4 vehículo, 2 y 5 compra directa.
	 *
	 * @param string $tipoCompra tipo_compra_id
	 * @param FPDF $pdf documento
	 * @param string $rutaQr ruta relativa a FCPATH de la imagen PNG del QR
	 * @param object $data datos del contrato
	 * @param float $posX posición X
	 * @param float $posY posición Y
	 */
	function estiquerContrato1($tipoCompra,$pdf, $rutaQr, $data, $posX, $posY)
	{
		date_default_timezone_set('America/Bogota');
		setlocale(LC_ALL,"es_CO@COP","es_CO","esp");
		if(!isset($data->fecha)){
			//Antes: var_dump($data) mostraba al usuario todos los datos del contrato y del cliente
			logger()->error('Documento sin datos de contrato: '.json_encode($data));
			show_error('No se encontraron los datos del contrato para imprimir.', 404);
		}
		$fechaInicio 	= docFecha($data->fecha);
		//Las posiciones del pie se corren 7 mm abajo y 9 mm a la izquierda respecto del encabezado
		switch ($tipoCompra) {
			case '1': 
			case '3':
				docEstiquerCabeceraContrato($pdf, $rutaQr, $data, $posX, $posY, $fechaInicio);
				docEstiquerPie($pdf, $data, $posX - 9, $posY + 7, 27.5);
				break;
			case '4': //vehiculos
				docEstiquerCabeceraContrato($pdf, $rutaQr, $data, $posX, $posY, $fechaInicio);
				docEstiquerPieVehiculo($pdf, $data, $posX - 9, $posY + 7);
				break;
			case '2': 
			case '5':
				$tipoArticulo = $data->descripcion_deco;
				$subGrupo = explode(',', $tipoArticulo);
				$subGrupo = $subGrupo[0];
				$peso = explode(':', $tipoArticulo);
				//Joyería (etiqueta pequeña) según el primer subgrupo de la descripción
				$joyeria = array(" ORO 18K NAL", " ORO BLANCO 18K", " ORO", " RELOJERIA", " JOYAS", " ORO 18K 750", " ORO 18K BUC", " ORO 14K LEY", " ORO 14K NAL", " ORO 10K", " ORO BLANCO 14K", " PLATERIA");
				if (in_array($subGrupo, $joyeria, TRUE)) {
					docEstiquerJoya($pdf, $rutaQr, $data, $posX, $posY, $subGrupo, $peso);
				} else {
					docEstiquerCompraDirecta($pdf, $rutaQr, $data, $posX, $posY, $fechaInicio);
					docEstiquerPie($pdf, $data, $posX - 9, $posY + 7, 29.5);
				}
				break;
			default:
		}
	}
}
