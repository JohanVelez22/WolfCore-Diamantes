<?php

namespace App\Support\Asistente;

use App\Support\Excel\XlsxSimple;
use App\Support\Pdf\Documentos;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-AI-004: las mismas tablas de la respuesta como Excel, PDF o TXT, con las herramientas que ya usa el programa
 * (XlsxSimple y FPDF).
 */
class ArchivoConsulta
{
    /** Renglones de detalle que caben en un PDF para imprimir; con más, el detalle va solo en Excel y TXT */
    private const DETALLE_PDF = 200;

    /**
     * @param  list<array<string, mixed>>  $secciones  las de ConsultaSedesService
     */
    public function descargar(string $formato, array $secciones, string $nombre, string $pie): Response
    {
        return match ($formato) {
            'xlsx' => $this->excel($secciones, $pie)->descargar($nombre.'.xlsx'),
            'pdf' => Documentos::descarga($this->pdf($secciones, $pie), $nombre.'.pdf'),
            'txt' => response($this->texto($secciones, $pie), 200, ['Content-Type' => 'text/plain; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'.txt"', 'Cache-Control' => 'private, no-store']),
        };
    }

    /** @param  list<array<string, mixed>>  $secciones */
    private function excel(array $secciones, string $pie): XlsxSimple
    {
        $libro = new XlsxSimple;
        foreach ($secciones as $s) {
            // Los números van como números, para poder sumarlos en Excel
            $filas = array_map(fn (array $f): array => array_map(fn (mixed $v, array $c): mixed => $c[1] === 'fecha' ? self::valor($v, 'fecha') : $v, $f, $s['columnas']),
                $s['total'] !== null ? [...$s['filas'], $s['total']] : $s['filas']);
            array_push($filas, [], ...array_map(fn (string $t): array => [$t], array_values(array_filter([$s['nota'], $pie]))));
            $libro->hoja(['caja' => 'Caja', 'caja_dias' => 'Caja por día', 'operaciones' => 'Operaciones', 'detalle' => 'Detalle', 'cartera' => 'Contratos vigentes',
                'almacen' => 'Almacén', 'deudas' => 'Entre sucursales'][$s['tema']], $s['titulo'], array_column($s['columnas'], 0), $filas);
        }

        return $libro;
    }

    /** @param  list<array<string, mixed>>  $secciones */
    private function texto(array $secciones, string $pie): string
    {
        $lineas = ['WOLFCORE DIAMANTES', ''];
        foreach ($secciones as $s) {
            $tabla = $this->tabla($s);
            $anchos = array_map(fn (int $i): int => max(array_map(fn (array $f): int => mb_strlen($f[$i]), $tabla)), array_keys($s['columnas']));
            $renglon = fn (array $fila): string => rtrim(implode('  ', array_map(fn (int $i): string => $this->alinear($fila[$i], $anchos[$i], $s['columnas'][$i][1]), array_keys($fila))));
            $raya = str_repeat('-', array_sum($anchos) + 2 * (count($anchos) - 1));
            array_push($lineas, mb_strtoupper($s['titulo']), $raya, $renglon(array_shift($tabla)), $raya);
            $total = $s['total'] !== null ? array_pop($tabla) : null;
            array_push($lineas, ...($tabla ? array_map($renglon, $tabla) : ['No hay registros.']), ...($total ? [$raya, $renglon($total)] : []));
            array_push($lineas, ...($s['nota'] !== '' ? ['', $s['nota']] : []), ...['', '']);
        }
        $lineas[] = $pie;

        // Marca UTF-8 y saltos de Windows: el Bloc de notas muestra bien las tildes
        return "\u{FEFF}".implode("\r\n", $lineas)."\r\n";
    }

    /** @param  list<array<string, mixed>>  $secciones */
    private function pdf(array $secciones, string $pie): \FPDF
    {
        Documentos::cargar();
        foreach ($secciones as $i => $s) {
            if ($s['tema'] === 'detalle' && count($s['filas']) > self::DETALLE_PDF) {
                unset($secciones[$i]);
                $pie = 'El detalle de '.number_format(count($s['filas']), 0, ',', '.').' registros va en el Excel y en el TXT. '.$pie;
            }
        }
        $t = fn (string $s): string => (string) iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        $ancha = max(array_map(fn (array $s): int => count($s['columnas']), $secciones)) > 5;
        $pdf = new \FPDF($ancha ? 'L' : 'P', 'mm', 'letter');
        $pdf->SetTitle('Diamantes AI', true);
        $pdf->SetAutoPageBreak(false);
        $util = $pdf->GetPageWidth() - 20;
        $limite = $pdf->GetPageHeight() - 15;
        // La cabecera de esta FPDF deja 20 mm en blanco
        $pagina = function () use ($pdf): void {
            $pdf->AddPage();
            $pdf->SetY(12);
        };
        $pagina();
        foreach ($secciones as $s) {
            $tabla = $this->tabla($s);
            $letra = 9.0;
            do {
                $pdf->SetFont('Arial', 'B', $letra);
                // La cabecera puede ir en dos renglones: cuenta su palabra más larga y la mitad del texto
                $ancho = fn (string $texto): float => $pdf->GetStringWidth($t($texto));
                $anchos = array_map(fn (int $i): float => 3 + max($ancho($tabla[0][$i]) / 2 + 3, ...array_map($ancho, explode(' ', $tabla[0][$i])),
                    ...array_map(fn (array $f): float => $ancho($f[$i]), array_slice($tabla, 1))), array_keys($s['columnas']));
                $letra -= .5;
            } while (array_sum($anchos) > $util && $letra >= 5.5);
            $letra += .5;
            $escala = min(1.0, $util / array_sum($anchos));
            $anchos = array_map(fn (float $a): float => $a * $escala, $anchos);

            $cabecera = array_shift($tabla);
            $pintarCabecera = function () use ($pdf, $s, $cabecera, $anchos, $letra, $t): void {
                $pdf->SetFont('Arial', 'B', $letra);
                $pdf->SetFillColor(16, 44, 70);
                $pdf->SetTextColor(255);
                [$x, $y] = [$pdf->GetX(), $pdf->GetY()];
                $pdf->Rect($x, $y, array_sum($anchos), 10, 'F');
                foreach ($cabecera as $i => $texto) {
                    $dos = $pdf->GetStringWidth($t($texto)) > $anchos[$i] - 2;
                    $pdf->SetXY($x, $y + ($dos ? 1 : 3));
                    $pdf->MultiCell($anchos[$i], 4, $t($texto), 0, $this->derecha($s['columnas'][$i][1]) ? 'R' : 'L');
                    $x += $anchos[$i];
                }
                $pdf->SetXY(10, $y + 10);
                $pdf->SetTextColor(0);
            };
            if ($pdf->GetY() + 40 > $limite) {
                $pagina();
            }
            $pdf->SetFont('Arial', 'B', 13);
            $pdf->Cell(0, 9, $t($s['titulo']), 0, 1);
            $pintarCabecera();
            $ultima = count($tabla) - 1;
            foreach ($tabla as $n => $fila) {
                if ($pdf->GetY() + 6 > $limite) {
                    $pagina();
                    $pintarCabecera();
                }
                $pdf->SetFont('Arial', $s['total'] !== null && $n === $ultima ? 'B' : '', $letra);
                foreach ($fila as $i => $valor) {
                    $pdf->Cell($anchos[$i], 6, $t($valor), 'B', 0, $this->derecha($s['columnas'][$i][1]) ? 'R' : 'L');
                }
                $pdf->Ln();
            }
            $pdf->SetFont('Arial', '', 9);
            if (! $tabla) {
                $pdf->Cell(0, 7, 'No hay registros.', 0, 1);
            }
            if ($s['nota'] !== '') {
                $pdf->Ln(1);
                $pdf->MultiCell(0, 5, $t($s['nota']));
            }
            $pdf->Ln(5);
        }
        if ($pdf->GetY() + 6 > $limite) {
            $pagina();
        }
        $pdf->SetFont('Arial', 'I', 8);
        $pdf->Cell(0, 5, $t($pie), 0, 1);

        return $pdf;
    }

    /**
     * Encabezados, filas y total ya escritos como texto.
     *
     * @param  array<string, mixed>  $s
     * @return list<list<string>>
     */
    private function tabla(array $s): array
    {
        $filas = $s['total'] !== null ? [...$s['filas'], $s['total']] : $s['filas'];

        return [array_column($s['columnas'], 0), ...array_map(fn (array $f): array => array_map(
            fn (mixed $v, array $c): string => self::valor($v, $c[1]), $f, $s['columnas']), $filas)];
    }

    /** Un valor como se lee: "$1.234.567", "1.234" o "19/12/2026". */
    public static function valor(mixed $valor, string $tipo): string
    {
        return match (true) {
            $valor === null || $valor === '' => '',
            $tipo === 'pesos' => ($valor < 0 ? '-' : '').'$'.number_format(abs((float) $valor), 0, ',', '.'),
            $tipo === 'numero' => number_format((float) $valor, 0, ',', '.'),
            $tipo === 'fecha' => Periodo::legible((string) $valor),
            default => (string) $valor,
        };
    }

    private function derecha(string $tipo): bool
    {
        return $tipo === 'pesos' || $tipo === 'numero';
    }

    private function alinear(string $texto, int $ancho, string $tipo): string
    {
        $relleno = str_repeat(' ', max(0, $ancho - mb_strlen($texto)));

        return $this->derecha($tipo) ? $relleno.$texto : $texto.$relleno;
    }
}
