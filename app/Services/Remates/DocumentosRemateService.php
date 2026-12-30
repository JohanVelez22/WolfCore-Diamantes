<?php

namespace App\Services\Remates;

use App\Services\Imprimibles\TiquetesService;
use App\Support\Excel\XlsxSimple;
use App\Support\Pdf\Documentos;
use FPDF;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-011 · PDF (carta) y Excel del resumen, el acta y los informes del remate. Reciben los datos ya consultados: el PDF y el
 * Excel de un mismo documento salen de las mismas filas y por eso suman igual. Aquí no se registra nada.
 */
class DocumentosRemateService
{
    public function __construct(private TiquetesService $negocios) {}

    /** @param array<string, mixed> $resumen de CentroRematesService::paraConfirmar */
    public function resumenPdf(array $resumen, int $negocio, string $hoy, string $usuario): Response
    {
        $pdf = $this->hoja($negocio, 'Resumen del remate', ['Fecha: '.self::fecha($hoy), $resumen['lote'] === null ? 'Vista previa: el remate no se ha preparado' : 'Preparado por '.$resumen['lote']->responsable, 'Todavía no se ha confirmado. No es un acta.']);
        $this->tabla($pdf, 'Totales', ['Grupo' => 70, 'Contratos' => 25, 'Clientes' => 25, 'Artículos' => 25, 'Capital' => 45], self::filasTotales(['Se rematan' => $resumen['total']] + $resumen['resumen']));
        $this->tabla($pdf, 'Lo que se remata, por categoría', ['Categoría' => 95, 'Contratos' => 25, 'Artículos' => 25, 'Capital' => 45], array_map(fn (array $c): array => [$c['categoria'], $c['contratos'], $c['articulos'], self::pesos($c['capital'])], $resumen['categorias']));
        $porGrupo = fn (string $g): array => array_filter($resumen['filas'], fn (array $f): bool => $f['grupo'] === $g && ! in_array($f['id'], $resumen['elegidos'], true));
        foreach (['Se rematan' => $resumen['rematar'], 'Candidatos que no se marcaron' => $porGrupo('CANDIDATO'), 'Aplazados' => $porGrupo('APLAZADO'), 'Por revisar' => $porGrupo('REVISAR')] as $titulo => $filas) {
            $this->tabla($pdf, $titulo.' ('.count($filas).')', ['Contrato' => 17, 'Cliente' => 36, 'Artículos' => 42, 'Capital' => 20, 'Venció' => 20, 'Motivo' => 55],
                array_map(fn (array $f): array => [$f['numero'], $f['cliente'], self::articulos($f['articulos']), self::pesos($f['capital']), self::fecha($f['vence']), $f['explicacion']], $filas));
        }

        return $this->cerrar($pdf, 'ResumenRemate_'.$hoy.'.pdf', $usuario);
    }

    /** @param array<string, mixed> $resumen */
    public function resumenExcel(array $resumen, string $hoy): Response
    {
        return (new XlsxSimple)
            ->hoja('Totales', 'Resumen del remate al '.self::fecha($hoy), ['Grupo', 'Contratos', 'Clientes', 'Artículos', 'Capital'], array_map(fn (string $g, array $t): array => [self::grupo($g), ...array_values($t)], ['Se rematan', ...array_keys($resumen['resumen'])], [$resumen['total'], ...array_values($resumen['resumen'])]))
            ->hoja('Contratos', 'Contratos y su motivo', ['Contrato', 'Se remata', 'Cliente', 'Documento', 'Artículos', 'Capital', 'Venció', 'Días vencido', 'Meses sin pagar', 'Grupo', 'Estado', 'Motivo'], array_map(fn (array $f): array => [
                (string) $f['numero'], in_array($f['id'], $resumen['elegidos'], true) ? 'Sí' : 'No', $f['cliente'], $f['documento'], self::articulos($f['articulos']), $f['capital'], self::fecha($f['vence']), $f['dias'], $f['meses'], CentroRematesService::GRUPOS[$f['grupo']], CentroRematesService::CASOS[$f['codigo']], $f['explicacion']], $resumen['filas']))
            ->descargar('ResumenRemate_'.$hoy.'.xlsx');
    }

    public function actaPdf(stdClass $acta, string $usuario): Response
    {
        $pdf = $this->hoja((int) $acta->fk_negocio, 'Acta de remate N.º '.$acta->numero, ['Fecha del remate: '.self::fecha($acta->fecha), 'Vencimientos revisados al '.self::fecha($acta->fecha_vencidos), 'Confirmado por '.$acta->usuario.' el '.$acta->hora,
            $acta->observacion === null ? '' : 'Nota: '.$acta->observacion]);
        $this->tabla($pdf, 'Totales', ['Concepto' => 95, 'Valor' => 95], [['Contratos rematados', $acta->contratos], ['Clientes', $acta->clientes], ['Artículos', $acta->articulos], ['Capital', self::pesos((float) $acta->capital)], ['Sobrecosto', self::pesos((float) $acta->sobrecosto)],
            ['Entrada a caja por el retiro', self::pesos((float) $acta->capital + (float) $acta->sobrecosto)], ['Aplazados / por revisar / renovados', $acta->aplazados.' / '.$acta->por_revisar.' / '.$acta->renovados]]);
        $listos = array_filter($acta->detalle, fn (stdClass $d): bool => $d->grupo === 'REMATADO');
        $this->tabla($pdf, 'Contratos rematados', ['Contrato' => 17, 'Cliente' => 42, 'Artículos' => 56, 'Meses' => 12, 'Capital' => 22, 'Sobrecosto' => 22, 'Retiro' => 19],
            array_map(fn (stdClass $d): array => [$d->numero, $d->cliente, $d->articulos, $d->meses_vencidos, self::pesos((float) $d->capital), self::pesos((float) $d->sobrecosto), $d->retiro], $listos));
        $resto = array_filter($acta->detalle, fn (stdClass $d): bool => in_array($d->grupo, ['APLAZADO', 'REVISAR', 'CANDIDATO'], true));
        $this->tabla($pdf, 'Quedaron por fuera', ['Contrato' => 17, 'Cliente' => 42, 'Capital' => 22, 'Estado' => 28, 'Motivo' => 81], array_map(fn (stdClass $d): array => [$d->numero, $d->cliente, self::pesos((float) $d->capital), CentroRematesService::CASOS[$d->codigo], $d->explicacion], $resto));
        $this->firmas($pdf, 'Quien confirma: '.$acta->usuario, 'Quien recibe y revisa');

        return $this->cerrar($pdf, 'ActaRemate_'.$acta->numero.'.pdf', $usuario);
    }

    /**
     * WCD-REQ-019 · Reemplaza el libro escrito a mano: se imprime, se firma y se archiva.
     *
     * @param  list<stdClass>  $filas  de ActasRemateService::libroMayores
     */
    public function libroPdf(array $filas, int $negocio, string $titulo, string $usuario): Response
    {
        $pdf = $this->hoja($negocio, 'Libro de remate mayores', [$titulo]);
        $si = fn (mixed $v): bool => $v === true || $v === 't';
        $validas = array_filter($filas, fn (stdClass $f): bool => ! $si($f->anulada));
        $tabla = array_map(fn (stdClass $f): array => [$f->numero, self::fecha($f->fecha), $f->contrato, $f->articulos.($si($f->anulada) ? ' - ANULADA, no suma' : ''), self::pesos((float) $f->compra), self::pesos((float) $f->venta)], $filas);
        if ($filas !== []) {
            $tabla[] = ['Total', '', '', count($validas).(count($validas) === 1 ? ' compra' : ' compras'), self::pesos(array_sum(array_map(fn (stdClass $f): float => (float) $f->compra, $validas))), self::pesos(array_sum(array_map(fn (stdClass $f): float => (float) $f->venta, $validas)))];
        }
        $this->tabla($pdf, 'Compras', ['Compra' => 20, 'Fecha' => 20, 'Contrato' => 20, 'Descripción' => 78, 'Valor compra' => 26, 'Valor venta' => 26], $tabla);
        $this->firmas($pdf, 'Quien compra', 'Quien recibe y revisa');

        return $this->cerrar($pdf, 'LibroRemateMayores.pdf', $usuario);
    }

    private function firmas(FPDF $pdf, string $izquierda, string $derecha): void
    {
        if ($pdf->GetY() > 235) {
            $pdf->AddPage();
        }
        $pdf->Ln(18);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(90, 5, texto_latin1($izquierda), 'T', 0, 'L');
        $pdf->Cell(10, 5, '', 0, 0);
        $pdf->Cell(90, 5, texto_latin1($derecha), 'T', 1, 'L');
    }

    public function actaExcel(stdClass $acta): Response
    {
        return (new XlsxSimple)
            ->hoja('Acta', 'Acta de remate N.º '.$acta->numero.' · '.$acta->sede, ['Concepto', 'Valor'], [['Fecha del remate', self::fecha($acta->fecha)], ['Confirmado por', $acta->usuario.' el '.$acta->hora], ['Contratos rematados', (int) $acta->contratos], ['Clientes', (int) $acta->clientes], ['Artículos', (int) $acta->articulos],
                ['Capital', (float) $acta->capital], ['Sobrecosto', (float) $acta->sobrecosto], ['Entrada a caja por el retiro', (float) $acta->capital + (float) $acta->sobrecosto], ['Aplazados', (int) $acta->aplazados], ['Por revisar', (int) $acta->por_revisar], ['Renovados', (int) $acta->renovados]])
            ->hoja('Contratos', 'Contratos del acta', ['Contrato', 'Cliente', 'Documento', 'Artículos', 'Categoría', 'Capital', 'Sobrecosto', 'Meses vencidos', 'Retiro', 'Estado', 'Motivo'], array_map(fn (stdClass $d): array => [
                (string) $d->numero, $d->cliente, $d->documento, $d->articulos, $d->categoria, (float) $d->capital, $d->sobrecosto === null ? '' : (float) $d->sobrecosto, $d->meses_vencidos === null ? '' : (int) $d->meses_vencidos, (string) $d->retiro, $d->grupo === 'REMATADO' ? 'Rematado' : CentroRematesService::CASOS[$d->codigo], $d->explicacion], $acta->detalle))
            ->descargar('ActaRemate_'.$acta->numero.'.xlsx');
    }

    /** @param array<string, array<string, mixed>> $informe de ActasRemateService::informe */
    public function informePdf(array $informe, int $negocio, string $titulo, string $usuario): Response
    {
        $pdf = $this->hoja($negocio, 'Informe de remates', [$titulo]);
        foreach ($informe as $b) {
            $this->tabla($pdf, $b['titulo'], [$b['columnas'][0] => 100, $b['columnas'][1] => 40, $b['columnas'][2] => 50], self::filasInforme($b, true));
        }

        return $this->cerrar($pdf, 'InformeRemates.pdf', $usuario);
    }

    /** @param array<string, array<string, mixed>> $informe */
    public function informeExcel(array $informe, string $titulo): Response
    {
        $libro = new XlsxSimple;
        foreach ($informe as $b) {
            $libro->hoja($b['titulo'], $b['titulo'].' · '.$titulo, $b['columnas'], self::filasInforme($b, false));
        }

        return $libro->descargar('InformeRemates.xlsx');
    }

    /**
     * Filas del bloque con su total al final.
     *
     * @param  array<string, mixed>  $bloque
     * @return list<list<mixed>>
     */
    private static function filasInforme(array $bloque, bool $texto): array
    {
        $filas = $bloque['filas'];
        if ($filas !== []) {
            $filas[] = ['Total', array_sum(array_column($filas, 1)), (float) array_sum(array_column($filas, 2))];
        }

        return $texto ? array_map(fn (array $f): array => [$f[0], number_format($f[1], 0, ',', '.'), self::pesos((float) $f[2])], $filas) : $filas;
    }

    /**
     * @param  array<string, array<string, mixed>>  $resumen
     * @return list<list<mixed>>
     */
    private static function filasTotales(array $resumen): array
    {
        return array_map(fn (string $g): array => [self::grupo($g), $resumen[$g]['contratos'], $resumen[$g]['clientes'], $resumen[$g]['articulos'], self::pesos($resumen[$g]['capital'])], array_keys($resumen));
    }

    /** @param list<string> $lineas */
    private function hoja(int $negocio, string $titulo, array $lineas): FPDF
    {
        Documentos::cargar();
        $pdf = new FPDF('P', 'mm', 'letter');
        $pdf->SetMargins(13, 10, 13);
        $pdf->SetAutoPageBreak(true, 14);
        $pdf->AddPage();
        $datos = $this->negocios->negocio($negocio);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 5, texto_latin1($datos?->negocio ?? ''), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 5, texto_latin1($datos === null ? '' : 'NIT '.$datos->nit.' - '.$datos->direccion), 0, 1, 'C');
        $pdf->Ln(2);
        $pdf->SetFont('Arial', 'B', 15);
        $pdf->Cell(0, 8, texto_latin1($titulo), 0, 1, 'L');
        $pdf->SetFont('Arial', '', 9);
        foreach (array_filter($lineas) as $linea) {
            $pdf->MultiCell(0, 4.5, texto_latin1($linea), 0, 'L');
        }

        return $pdf;
    }

    /**
     * Tabla con el encabezado repetido en cada hoja. El texto largo baja de renglón: no se corta.
     *
     * @param  array<string, int>  $columnas  nombre => ancho en mm
     * @param  array<int, list<mixed>>  $filas
     */
    private function tabla(FPDF $pdf, string $titulo, array $columnas, array $filas): void
    {
        $numericas = ['Capital', 'Sobrecosto', 'Contratos', 'Clientes', 'Artículos', 'Valor', 'Valor compra', 'Valor venta', 'Meses', 'Veces', 'Promesas'];
        $anchos = array_values($columnas);
        $derecha = array_map(fn (string $c): bool => in_array($c, $numericas, true), array_keys($columnas));
        if (isset($columnas['Cliente'])) {
            $derecha[array_search('Artículos', array_keys($columnas), true) ?: 999] = false; // aquí es la descripción
        }
        $encabezado = function () use ($pdf, $columnas, $anchos, $derecha): void {
            $pdf->SetFont('Arial', 'B', 8);
            foreach (array_keys($columnas) as $i => $c) {
                $pdf->Cell($anchos[$i], 6, texto_latin1($c), 'B', 0, $derecha[$i] ? 'R' : 'L');
            }
            $pdf->Ln(7);
            $pdf->SetFont('Arial', '', 8);
        };
        if ($pdf->GetY() > 245) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, texto_latin1($titulo), 0, 1, 'L');
        if ($filas === []) {
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(0, 5, 'No hay registros.', 0, 1, 'L');

            return;
        }
        $encabezado();
        foreach ($filas as $fila) {
            $celdas = array_map(fn (mixed $v, int $a): array => self::renglones($pdf, texto_latin1((string) $v), $a - 2), array_values($fila), $anchos);
            $alto = max(array_map('count', $celdas)) * 3.8 + 1.4;
            if ($pdf->GetY() + $alto > 262) {
                $pdf->AddPage();
                $encabezado();
            }
            $x = 13;
            $y = $pdf->GetY();
            foreach ($celdas as $i => $textos) {
                foreach ($textos as $n => $t) {
                    $pdf->SetXY($x, $y + $n * 3.8);
                    $pdf->Cell($anchos[$i] - ($derecha[$i] ? 0 : 2), 3.8, $t, 0, 0, $derecha[$i] ? 'R' : 'L');
                }
                $x += $anchos[$i];
            }
            $pdf->Line(13, $y + $alto - 0.7, 13 + array_sum($anchos), $y + $alto - 0.7);
            $pdf->SetXY(13, $y + $alto);
        }
    }

    /** @return list<string> */
    private static function renglones(FPDF $pdf, string $texto, float $ancho): array
    {
        $salida = [''];
        foreach (explode(' ', $texto) as $palabra) {
            while ($pdf->GetStringWidth($palabra) > $ancho) { // palabra más larga que la columna
                $n = strlen($palabra);
                while ($pdf->GetStringWidth(substr($palabra, 0, $n)) > $ancho) {
                    $n--;
                }
                $salida[] = substr($palabra, 0, $n);
                $salida[] = '';
                $palabra = substr($palabra, $n);
            }
            $ultimo = array_key_last($salida);
            $junto = $salida[$ultimo] === '' ? $palabra : $salida[$ultimo].' '.$palabra;
            if ($pdf->GetStringWidth($junto) > $ancho) {
                $salida[] = $palabra;
            } else {
                $salida[$ultimo] = $junto;
            }
        }

        return array_values(array_filter($salida, fn (string $r): bool => $r !== '')) ?: [''];
    }

    private function cerrar(FPDF $pdf, string $nombre, string $usuario): Response
    {
        $pdf->Ln(6);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(0, 4, texto_latin1('Impreso el '.now('America/Bogota')->format('d/m/Y h:i a').' por '.$usuario.'. Imprimir de nuevo no registra ningún movimiento.'), 0, 1, 'L');

        return Documentos::enLinea($pdf, $nombre);
    }

    private static function grupo(string $grupo): string
    {
        return $grupo === 'TOTAL' ? 'Evaluados' : CentroRematesService::GRUPOS[$grupo] ?? $grupo;
    }

    /** @param list<array<string, mixed>> $articulos */
    private static function articulos(array $articulos): string
    {
        return implode(' + ', array_column($articulos, 'texto'));
    }

    private static function pesos(float $valor): string
    {
        return '$'.number_format($valor, 0, ',', '.');
    }

    private static function fecha(?string $fecha): string
    {
        return $fecha === null || $fecha === '' ? '' : date('d/m/Y', (int) strtotime($fecha));
    }
}
