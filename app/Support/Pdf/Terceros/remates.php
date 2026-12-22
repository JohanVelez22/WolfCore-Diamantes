<?php
// Copia de application/helpers/imprimibles/remates_helper.php (Proyectodiamantes 3.9.0). Único cambio: sin la guarda BASEPATH.

/*Listado de decisión del remate (reemplaza la hoja de papel donde se marcaba a quién SÍ y a quién NO se le remata).
  Usa cabecera() de imprimibles/documentos_helper.*/
if (!function_exists('listadoDecisionRemate')) {
	/**
	 * Dibuja en el PDF la hoja de decisión de un lote de remate (C_Remates::imprimirDecision):
	 * resumen por decisión, tabla de contratos con su decisión y motivo, y firmas.
	 *
	 * @param FPDF $pdf documento
	 * @param object $dataNegocio datos del negocio (para cabecera())
	 * @param object $lote fila de dipei.remate_lote con usuario_nombre
	 * @param object[] $filas contratos del lote (M_Remates::getListadoDecision)
	 * @param string $usuario nombre de quien imprime
	 */
	function listadoDecisionRemate($pdf, $dataNegocio, $lote, $filas, $usuario) {
		date_default_timezone_set('America/Bogota');
		$estados = array('A' => 'ABIERTO', 'R' => 'RETIRADO', 'C' => 'CANCELADO');
		$pdf->SetMargins(12, 8, 12);
		$pdf->SetAutoPageBreak(true, 12);
		$pos = cabecera($pdf, $dataNegocio, null, 10) + 6;
		$pdf->SetY($pos);
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->Cell(0, 5, texto_latin1('Decisión de Remate - Lote No. '.$lote->lote_id.' ('.$estados[$lote->lote_estado].')'), 'B', 1, 'C');
		$pdf->SetFont('Arial', '', 7);
		$pdf->Cell(95, 4, texto_latin1('Proceso de remate: '.($lote->lote_fecha_vencidos ?: substr($lote->lote_creado, 0, 10)).'  por '.$lote->usuario_nombre), 0, 0, 'L');
		$pdf->Cell(0, 4, texto_latin1('Impreso: '.date('Y-m-d H:i').'  por '.$usuario), 0, 1, 'R');

		//Resumen por decisión
		$resumen = array('SI' => 0, 'NO' => 0, 'APLAZAR' => 0, 'PENDIENTE' => 0);
		$valores = array('SI' => 0, 'NO' => 0, 'APLAZAR' => 0, 'PENDIENTE' => 0);
		foreach ($filas as $row) {
			$resumen[$row->decision]++;
			$valores[$row->decision] += $row->compra_valactual;
		}
		$pdf->SetFont('Arial', 'B', 7);
		$pdf->Cell(0, 4, texto_latin1('SÍ se rematan: '.$resumen['SI'].' ($'.number_format($valores['SI']).')    NO se rematan: '.$resumen['NO'].
			'    Aplazados: '.$resumen['APLAZAR'].'    Pendientes: '.$resumen['PENDIENTE'].'    Total: '.count($filas)), 0, 1, 'L');
		$pdf->Ln(1);

		//Encabezado de la tabla
		$encabezado = function() use ($pdf) {
			$pdf->SetFont('Arial', 'B', 7);
			$pdf->Cell(7, 4, 'No.', 'TB', 0, 'L');
			$pdf->Cell(15, 4, 'Compra', 'TB', 0, 'L');
			$pdf->Cell(52, 4, texto_latin1('Descripción'), 'TB', 0, 'L');
			$pdf->Cell(17, 4, 'Vence', 'TB', 0, 'L');
			$pdf->Cell(18, 4, 'Valor', 'TB', 0, 'R');
			$pdf->Cell(17, 4, texto_latin1('Decisión'), 'TB', 0, 'C');
			$pdf->Cell(0, 4, 'Motivo / Usuario', 'TB', 1, 'L');
			$pdf->SetFont('Arial', '', 7);
		};
		$encabezado();
		$nombres = array('SI' => 'SÍ', 'NO' => 'NO', 'APLAZAR' => 'APLAZAR', 'PENDIENTE' => '___');
		//Recorta el texto para que quepa en la celda
		$ajustar = function($texto, $ancho) use ($pdf) {
			$texto = texto_latin1((string) $texto);
			while ($texto !== '' && $pdf->GetStringWidth($texto) > $ancho - 1) {
				$texto = substr($texto, 0, -1);
			}
			return $texto;
		};
		$i = 1;
		foreach ($filas as $row) {
			if ($pdf->GetY() > 255) {
				$pdf->AddPage();
				$encabezado();
			}
			$motivo = trim((string) $row->decision_motivo);
			if ($row->decision_fecha_aplazamiento) {
				$motivo .= ' (hasta '.$row->decision_fecha_aplazamiento.')';
			}
			if ($row->usuario_nombre) {
				$motivo .= ' - '.$row->usuario_nombre.' '.$row->decision_fecha;
			}
			$pdf->Cell(7, 4, $i++, 0, 0, 'L');
			$pdf->Cell(15, 4, $row->compra_compra, 0, 0, 'L');
			$pdf->Cell(52, 4, $ajustar($row->deco_descrip, 52), 0, 0, 'L');
			$pdf->Cell(17, 4, $row->compra_fecvenci, 0, 0, 'L');
			$pdf->Cell(18, 4, number_format($row->compra_valactual), 0, 0, 'R');
			$pdf->SetFont('Arial', 'B', 7);
			$pdf->Cell(17, 4, texto_latin1($nombres[$row->decision]), 0, 0, 'C');
			$pdf->SetFont('Arial', '', 6);
			$pdf->Cell(0, 4, $ajustar($motivo, 66), 'B', 1, 'L');
			$pdf->SetFont('Arial', '', 7);
		}

		//Firmas
		if ($pdf->GetY() > 235) {
			$pdf->AddPage();
		}
		$pdf->SetY($pdf->GetY() + 18);
		$pdf->Cell(80, 4, texto_latin1('Revisó'), 'T', 0, 'C');
		$pdf->Cell(20, 4, '', 0, 0);
		$pdf->Cell(80, 4, texto_latin1('Aprobó'), 'T', 1, 'C');
	}
}

/* End of file remates_helper.php */
/* Location: ./application/helpers/imprimibles/remates_helper.php */
