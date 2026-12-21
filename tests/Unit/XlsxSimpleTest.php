<?php

namespace Tests\Unit;

use App\Support\Excel\XlsxSimple;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Libro de Excel de las exportaciones de Gerencia (docs/modulos/3-gerencia-excel.md): números con formato de miles,
 * texto escapado, fórmulas guardadas como texto y encabezados de descarga. La igualdad con Xlsx_simple de
 * CodeIgniter está en tests/Paridad/casos/3-gerencia-excel.php.
 */
class XlsxSimpleTest extends TestCase
{
    public function test_celdas_numeros_texto_y_formulas_como_texto(): void
    {
        $hoja = $this->hoja((new XlsxSimple)->hoja('Datos/[1]', 'Título', ['A', 'B'], [[1500, 2.5, '=HYPERLINK("x")', "a<b\x01", null, '']]), 1);
        $this->assertStringContainsString('<row r="1"><c r="A1" t="inlineStr" s="1"><is><t xml:space="preserve">Título</t></is></c></row>', $hoja);
        $this->assertStringContainsString('<c r="A4" s="2"><v>1500</v></c><c r="B4" s="3"><v>2.5</v></c>', $hoja);
        $this->assertStringContainsString('<c r="C4" t="inlineStr"><is><t xml:space="preserve">=HYPERLINK(&quot;x&quot;)</t></is></c>', $hoja);
        $this->assertStringContainsString('<t xml:space="preserve">a&lt;b</t>', $hoja);
        $this->assertStringNotContainsString('r="E4"', $hoja);
    }

    public function test_nombre_de_hoja_columnas_largas_y_descarga(): void
    {
        $x = (new XlsxSimple)->hoja('Datos/[1]', '', range(1, 28), []);
        $this->assertStringContainsString('<c r="AB1" t="inlineStr" s="1">', $this->hoja($x, 1));
        $zip = $this->abrir($x->contenido());
        $this->assertStringContainsString('<sheet name="Datos  1" sheetId="1" r:id="rId1"/>', (string) $zip->getFromName('xl/workbook.xml'));
        $r = $x->descargar('score clientes/2026.xlsx');
        $this->assertSame('attachment; filename="score_clientes_2026.xlsx"', $r->headers->get('Content-Disposition'));
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $r->headers->get('Content-Type'));
        $this->assertTrue($r->headers->hasCacheControlDirective('no-store') && $r->headers->hasCacheControlDirective('private'));
    }

    private function hoja(XlsxSimple $x, int $n): string
    {
        return (string) $this->abrir($x->contenido())->getFromName("xl/worksheets/sheet{$n}.xml");
    }

    private function abrir(string $bytes): ZipArchive
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'xlsxtest');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive;
        $zip->open($tmp);
        register_shutdown_function(fn () => @unlink($tmp));

        return $zip;
    }
}
