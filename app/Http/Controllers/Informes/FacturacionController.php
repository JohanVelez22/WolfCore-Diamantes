<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informes › Facturación (permiso 69, lo exige el middleware de la ruta). Migrado de informes/C_Facturacion
 * (Proyectodiamantes 3.9.0). Los botones abren zeta y comprobante_ventas, que siguen en CodeIgniter.
 */
class FacturacionController extends Controller
{
    public function __invoke(): Response
    {
        return response()->view('informes.facturacion.formulario', [
            'tittle' => 'Informe Facturación',
            'linkActivo' => 69,
            'sinMasScripts' => false,
        ]);
    }
}
