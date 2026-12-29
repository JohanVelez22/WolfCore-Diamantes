<?php
// Copia de application/helpers/etiquetas_helper.php (Proyectodiamantes 3.9.0). Cambios: sin la guarda BASEPATH y el QR lleva $a['qr'] si llega (WCD-REQ-017).

/*
 * Etiquetas de joyería en PDF (Gerencia > Vitrina, permiso 117): código de barras Code128 (B) o QR
 * dibujados con rectángulos de FPDF (sin imágenes temporales: nítidos al imprimir y sin archivos en disco),
 * descripción, peso, kilataje y precio. Plantillas por hoja carta en etiquetas_plantillas().
 * El QR usa la librería del proyecto (application/libraries/qrcode, la misma de los contratos).
 */

if ( ! function_exists('etiquetas_plantillas'))
{
	/* Plantillas: ancho y alto de la etiqueta (mm), columnas, filas, márgenes y separación (mm). */
	function etiquetas_plantillas()
	{
		return array(
			'carta_3x10' => array('nombre' => '66 × 25 mm · 3 × 10 por hoja carta', 'w' => 66.7, 'h' => 25.4, 'cols' => 3, 'filas' => 10,
				'izq' => 4.8, 'arr' => 12.7, 'sepx' => 3.2, 'sepy' => 0),
			'carta_4x13' => array('nombre' => '48 × 20 mm · 4 × 13 por hoja carta (joyería)', 'w' => 48, 'h' => 20, 'cols' => 4, 'filas' => 13,
				'izq' => 7.8, 'arr' => 9, 'sepx' => 2, 'sepy' => 0.5),
		);
	}
}

if ( ! function_exists('code128b_valores'))
{
	/*
	 * Valores Code128 de un texto en el juego B (ASCII 32-126): inicio B (104), los caracteres,
	 * el dígito de control (módulo 103) y la parada (106). Caracteres fuera del juego se omiten.
	 */
	function code128b_valores($texto)
	{
		$v = array(104);
		$suma = 104;
		$i = 1;
		foreach (str_split((string) $texto) as $c) {
			$o = ord($c);
			if ($o < 32 || $o > 126) {
				continue;
			}
			$v[] = $o - 32;
			$suma += ($o - 32) * $i++;
		}
		$v[] = $suma % 103;
		$v[] = 106;
		return $v;
	}
}

if ( ! function_exists('code128_patrones'))
{
	/* Anchos (barra, espacio, barra...) de cada valor Code128 0-106 (106 = parada, 7 elementos). */
	function code128_patrones()
	{
		return explode(' ', '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 '
			. '113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 '
			. '232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 '
			. '211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 '
			. '121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 '
			. '114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 '
			. '114131 311141 411131 211412 211214 211232 2331112');
	}
}

if ( ! function_exists('etiqueta_code128'))
{
	/* Dibuja un Code128 B en ($x, $y) con ancho total $w y alto $h (mm). Deja 2 módulos de margen a cada lado. */
	function etiqueta_code128($pdf, $texto, $x, $y, $w, $h)
	{
		$pat = code128_patrones();
		$secuencia = '';
		foreach (code128b_valores($texto) as $v) {
			$secuencia .= $pat[$v];
		}
		$modulos = array_sum(str_split($secuencia)) + 20; //zona de silencio: 10 módulos por lado
		$m = $w / $modulos;
		$cx = $x + 10 * $m;
		foreach (str_split($secuencia) as $i => $ancho) {
			if ($i % 2 === 0) {
				$pdf->Rect($cx, $y, $ancho * $m, $h, 'F');
			}
			$cx += $ancho * $m;
		}
	}
}

if ( ! function_exists('etiqueta_qr'))
{
	/* Dibuja un QR (nivel M) de lado $lado mm en ($x, $y). Requiere la librería ciqrcode ya cargada. */
	function etiqueta_qr($pdf, $texto, $x, $y, $lado)
	{
		$filas = QRcode::text((string) $texto, false, QR_ECLEVEL_M, 1, 0);
		$n = count($filas);
		if ( ! $n) {
			return;
		}
		$m = $lado / $n;
		foreach ($filas as $r => $fila) {
			$c = 0;
			$len = strlen($fila);
			while ($c < $len) {
				if ($fila[$c] === '1') {
					//Une los módulos negros seguidos de la fila en un solo rectángulo (PDF más liviano)
					$ini = $c;
					while ($c < $len && $fila[$c] === '1') {
						$c++;
					}
					$pdf->Rect($x + $ini * $m, $y + $r * $m, ($c - $ini) * $m, $m, 'F');
				} else {
					$c++;
				}
			}
		}
	}
}

if ( ! function_exists('etiquetas_pdf'))
{
	/*
	 * Arma el PDF de etiquetas. $articulos: arreglo de array(codigo, descripcion, peso, kilataje, precio).
	 * $plantilla: clave de etiquetas_plantillas(); $formato 'code128' o 'qr'; $saltar: etiquetas ya usadas
	 * al inicio de la primera hoja; $negocio: nombre corto que va arriba. Devuelve el objeto FPDF listo.
	 */
	function etiquetas_pdf($articulos, $plantilla, $formato, $saltar, $negocio)
	{
		$pl = etiquetas_plantillas();
		$p = isset($pl[$plantilla]) ? $pl[$plantilla] : $pl['carta_3x10'];
		$t = function ($s) { return iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string) $s); };
		$pdf = new FPDF('P', 'mm', 'letter');
		$pdf->SetTitle('Etiquetas de vitrina', true);
		$pdf->SetAutoPageBreak(false);
		$pdf->SetMargins(0, 0);
		$porHoja = $p['cols'] * $p['filas'];
		$saltar = max(0, min($porHoja - 1, (int) $saltar));
		$pdf->AddPage();
		$pos = $saltar;
		$pdf->SetFillColor(0, 0, 0);
		foreach ($articulos as $a) {
			if ($pos >= $porHoja) {
				$pdf->AddPage();
				$pos = 0;
			}
			$x = $p['izq'] + ($pos % $p['cols']) * ($p['w'] + $p['sepx']);
			$y = $p['arr'] + intdiv($pos, $p['cols']) * ($p['h'] + $p['sepy']);
			$pdf->SetDrawColor(210, 210, 210);
			$pdf->Rect($x, $y, $p['w'], $p['h'], 'D'); //guía de corte tenue
			$pad = 1.6;
			$chico = $p['w'] < 55;
			//Código: QR a la izquierda o barras abajo
			if ($formato === 'qr') {
				$lado = $p['h'] - 2 * $pad;
				etiqueta_qr($pdf, $a['qr'] ?? $a['codigo'], $x + $pad, $y + $pad, $lado);
				$tx = $x + $pad + $lado + 1.5;
				$tw = $p['w'] - ($tx - $x) - $pad;
			} else {
				$tx = $x + $pad;
				$tw = $p['w'] - 2 * $pad;
				$alto = $p['h'] * ($chico ? 0.24 : 0.26);
				etiqueta_code128($pdf, $a['codigo'], $x + $pad, $y + $p['h'] - $pad - $alto - 2.6, $tw, $alto);
				$pdf->SetFont('Arial', '', 6);
				$pdf->SetXY($x + $pad, $y + $p['h'] - $pad - 2.6);
				$pdf->Cell($tw, 2.6, $t($a['codigo']), 0, 0, 'C');
			}
			//Textos: negocio, descripción, peso y kilataje, precio
			$pdf->SetXY($tx, $y + $pad);
			if ( ! ($chico && $formato !== 'qr')) { //en la etiqueta chica con barras no cabe el nombre del negocio
				$pdf->SetFont('Arial', 'B', $chico ? 5 : 6);
				$pdf->Cell($tw, 2.4, $t(mb_strimwidth($negocio, 0, $chico ? 30 : 40, '…')), 0, 2, 'L');
			}
			$pdf->SetFont('Arial', '', $chico ? 6 : 7);
			$pdf->Cell($tw, 2.8, $t(mb_strimwidth($a['descripcion'], 0, $chico ? 28 : 40, '…')), 0, 2, 'L');
			$pdf->Cell($tw, 2.8, $t(trim(($a['peso'] > 0 ? number_format($a['peso'], 2, ',', '.') . ' g' : '') . ($a['kilataje'] ? ' · ' . $a['kilataje'] : ''))), 0, 2, 'L');
			$pdf->SetFont('Arial', 'B', $chico ? 8 : 10);
			$pdf->Cell($tw, $chico ? 3.6 : 4.4, $t('$ ' . number_format($a['precio'], 0, ',', '.')), 0, 2, $formato === 'qr' ? 'L' : 'R');
			if ($formato === 'qr') {
				$pdf->SetFont('Arial', '', 6);
				$pdf->Cell($tw, 2.6, $t('Cód. ' . $a['codigo']), 0, 2, 'L');
			}
			$pos++;
		}
		return $pdf;
	}
}

/* End of file etiquetas_helper.php */
/* Location: ./application/helpers/etiquetas_helper.php */
