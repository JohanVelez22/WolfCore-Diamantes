<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vencidos › Imprimir vencidos (permiso 37, lo exige el middleware de la ruta). Migrado de
 * informes/C_ImprimirComprasVencidas (Proyectodiamantes 3.9.0). La búsqueda y el botón Imprimir siguen en
 * CodeIgniter (AJAX de vencidos y guardar_retroventa_vencida_auto).
 */
class ImprimirVencidosController extends Controller
{
    public function __invoke(): Response
    {
        return response()->view('informes.vencidos.imprimir', [
            'tittle' => 'Imprimir Compras Vencidas Vigentes',
            'linkActivo' => 37,
            'tipoCompras' => 1,
            'cardColor' => 'primary',
            'ruta' => 'consulta_compras',
            'conDatatables' => true,
            'sinMasScripts' => false,
        ]);
    }
}
