<?php

namespace App\Support\Excel;

use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Libro de Excel (.xlsx, Office Open XML) sin librerías externas, con la extensión zip de PHP. Port literal de
 * application/libraries/Xlsx_simple.php (Proyectodiamantes 3.9.0), usado por las exportaciones de Gerencia.
 *
 * Tipos de celda: números PHP (int/float) van como número con formato de miles (#,##0 o #,##0.00); el resto como
 * texto en línea (escapado). La fila 1 lleva el título en negrita y la 3 los encabezados. Las fórmulas no se
 * interpretan: un texto que empiece por "=" se guarda como texto (evita inyección de fórmulas).
 */
class XlsxSimple
{
    /** @var list<array{0: string, 1: string, 2: list<mixed>, 3: array<int, mixed>}> */
    private array $hojas = [];

    /**
     * Agrega una hoja. $nombre: pestaña (máx. 31 caracteres, sin []:*?/\); $titulo: fila 1; $encabezados: nombres de
     * columna; $filas: arreglo de filas (arreglos de valores).
     *
     * @param  array<int, mixed>  $encabezados
     * @param  array<int, mixed>  $filas
     */
    public function hoja(string $nombre, string $titulo, array $encabezados, array $filas): static
    {
        $nombre = trim((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $nombre));
        $nombre = mb_substr($nombre !== '' ? $nombre : 'Hoja'.(count($this->hojas) + 1), 0, 31);
        $this->hojas[] = [$nombre, $titulo, array_values($encabezados), $filas];

        return $this;
    }

    /** Arma el libro y devuelve los bytes del .xlsx. */
    public function contenido(): string
    {
        if (! $this->hojas) {
            $this->hoja('Hoja1', '', [], []);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $n = count($this->hojas);
        $tipos = '';
        $rels = '';
        $libro = '';
        foreach ($this->hojas as $i => $h) {
            $k = $i + 1;
            $tipos .= '<Override PartName="/xl/worksheets/sheet'.$k.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels .= '<Relationship Id="rId'.$k.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$k.'.xml"/>';
            $libro .= '<sheet name="'.$this->x($h[0]).'" sheetId="'.$k.'" r:id="rId'.$k.'"/>';
            $zip->addFromString('xl/worksheets/sheet'.$k.'.xml', $this->xmlHoja($h[1], $h[2], $h[3]));
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$tipos.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$libro.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels
            .'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        // Estilos: 0 normal, 1 negrita (títulos y encabezados), 2 miles sin decimales, 3 miles con 2 decimales
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'</styleSheet>');
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /** Respuesta de descarga del libro (los mismos encabezados que descargar() de CodeIgniter). */
    public function descargar(string $archivo): Response
    {
        $bytes = $this->contenido();
        $archivo = (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $archivo);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$archivo.'"',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * XML de una hoja: título (fila 1), encabezados (fila 3) y datos desde la fila 4.
     *
     * @param  list<mixed>  $encabezados
     * @param  array<int, mixed>  $filas
     */
    private function xmlHoja(string $titulo, array $encabezados, array $filas): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $r = 1;
        if ($titulo !== '') {
            $xml .= '<row r="1">'.$this->celda('A1', $titulo, 1).'</row>';
            $r = 3;
        }
        if ($encabezados) {
            $xml .= '<row r="'.$r.'">';
            foreach ($encabezados as $i => $e) {
                $xml .= $this->celda($this->col($i).$r, (string) $e, 1);
            }
            $xml .= '</row>';
            $r++;
        }
        foreach ($filas as $fila) {
            $xml .= '<row r="'.$r.'">';
            foreach (array_values((array) $fila) as $i => $v) {
                $xml .= $this->celda($this->col($i).$r, $v);
            }
            $xml .= '</row>';
            $r++;
        }

        return $xml.'</sheetData></worksheet>';
    }

    /** Una celda: número o texto en línea. $estilo fuerza el estilo (1 = negrita). */
    private function celda(string $ref, mixed $v, ?int $estilo = null): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if ((is_int($v) || is_float($v)) && is_finite($v)) {
            $s = $estilo !== null ? $estilo : (floor($v) == $v ? 2 : 3);

            return '<c r="'.$ref.'" s="'.$s.'"><v>'.$v.'</v></c>';
        }

        return '<c r="'.$ref.'" t="inlineStr"'.($estilo ? ' s="'.$estilo.'"' : '').'><is><t xml:space="preserve">'
            .$this->x((string) $v).'</t></is></c>';
    }

    /** Letra de columna (0 -> A, 26 -> AA). */
    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    /** Escape XML (y quita caracteres de control que invalidan el archivo). */
    private function x(string $t): string
    {
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $t);

        return htmlspecialchars($t, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
