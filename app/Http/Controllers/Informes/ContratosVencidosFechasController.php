<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vencidos › Imprimir contratos vencidos: pantalla con las fechas de remate del negocio (permiso 37, lo exige el
 * middleware). Migrado de informes/C_ImprimirContratosVencidos::cargarFechas (Proyectodiamantes 3.9.0). El PDF de
 * cada fecha (imprimir_contratos_vencidos) sigue en CodeIgniter.
 */
class ContratosVencidosFechasController extends Controller
{
    public function __construct(private SesionCi $sesion) {}

    /** GET contratos_vencidos_fechas: M_Vencidos::getFechas (500 fechas distintas de retiros tipo D, la más reciente primero). */
    public function __invoke(): Response
    {
        $fechas = ConsultaCi::filas("SELECT DISTINCT retiro_fecha FROM dipei.retiro WHERE fk_negocio = ? AND retiro_tipo = 'D'
            ORDER BY retiro_fecha DESC LIMIT 500", [(int) $this->sesion->get('negocioId')]);

        return response()->view('informes.vencidos.fechas', [
            'tittle' => 'Imprimir Contratos Vencidos',
            'linkActivo' => 37,
            'fechas' => $fechas,
            'conDatatables' => true,
            'sinMasScripts' => false,
        ]);
    }
}
