<?php

namespace App\Support\Pdf;

use Symfony\Component\HttpFoundation\Response;

/**
 * Carga la FPDF de CodeIgniter y las funciones de documentos_helper (app/Support/Pdf/Terceros) y entrega el PDF
 * como $pdf->Output('I', $nombre): en línea, con las mismas cabeceras que FPDF envía en CodeIgniter.
 */
class Documentos
{
    public static function cargar(): void
    {
        require_once __DIR__.'/Terceros/fpdf/fpdf.php';
        require_once __DIR__.'/Terceros/documentos.php';
    }

    /** FPDF, phpqrcode (configuración de Ciqrcode) y etiquetas_helper (Terceros/etiquetas.php) para las etiquetas de Vitrina. */
    public static function cargarEtiquetas(): void
    {
        self::cargar();
        Qr::cargarLibreria();
        require_once __DIR__.'/Terceros/etiquetas.php';
    }

    /** FPDF, documentos_helper y remates_helper (Terceros/remates.php) para el listado de decisión del remate. */
    public static function cargarRemates(): void
    {
        self::cargar();
        require_once __DIR__.'/Terceros/remates.php';
    }

    public static function cargarHtml(): void
    {
        self::cargar();
        require_once __DIR__.'/Terceros/fpdf/pdf_html.php';
    }

    /**
     * Output('I', $nombre) de FPDF como respuesta de Laravel: Content-Type application/pdf, inline con el nombre,
     * Cache-Control private, max-age=0, must-revalidate y Pragma public (las cabeceras de FPDF::_checkoutput/Output).
     */
    public static function enLinea(\FPDF $pdf, string $nombre): Response
    {
        $contenido = $pdf->Output('S', $nombre);

        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; '.self::nombreArchivo($nombre),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'Pragma' => 'public',
        ]);
    }

    /**
     * Output('D', $nombre) de FPDF: descarga con Content-Type application/x-download y Content-Disposition attachment,
     * con las mismas cabeceras de caché.
     */
    public static function descarga(\FPDF $pdf, string $nombre): Response
    {
        $contenido = $pdf->Output('S', $nombre);

        return response($contenido, 200, [
            'Content-Type' => 'application/x-download',
            'Content-Disposition' => 'attachment; '.self::nombreArchivo($nombre),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'Pragma' => 'public',
        ]);
    }

    /** FPDF::_httpencode('filename', $nombre, false): ASCII tal cual; si no, filename*=UTF-8''. */
    private static function nombreArchivo(string $nombre): string
    {
        return preg_match('/[^\x20-\x7E]/', $nombre) ? "filename*=UTF-8''".rawurlencode($nombre) : 'filename="'.$nombre.'"';
    }
}
