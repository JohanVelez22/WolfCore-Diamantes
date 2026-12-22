<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\VencidosService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vencidos › Proceso de remate: pantallas para listar vencidos y ponerlos en remate (permisos 60, 61 y 62;
 * los exigen los middleware de la ruta). Migrado de informes/C_InformesComprasVencidas (Proyectodiamantes 3.9.0).
 * Los botones (listar_vencidas, rematar, retirar_vencidas, cancelar_remate) están en Compras\ComprasVencidasController.
 */
class ComprasVencidasController extends Controller
{
    /**
     * Por tipo de compra: título, opción de menú, color de la tarjeta y ruta que usa la pantalla.
     * Vehículos usa la ruta de compras normales, igual que el original.
     *
     * @var array<int, array{tittle: string, linkActivo: int, cardColor: string, ruta: string}>
     */
    private const PANTALLAS = [
        1 => ['tittle' => 'Informe Compras Vencidas Vigentes', 'linkActivo' => 66, 'cardColor' => 'primary', 'ruta' => 'compras_vencidas_restriccion'],
        3 => ['tittle' => 'Informe Compras Vencidas Mayores', 'linkActivo' => 67, 'cardColor' => 'info', 'ruta' => 'compras_vencidas_restriccion_mayor'],
        4 => ['tittle' => 'Informe Compras Vencidas Vehículos', 'linkActivo' => 68, 'cardColor' => 'primary', 'ruta' => 'compras_vencidas_restriccion'],
    ];

    public function __construct(private VencidosService $vencidos) {}

    public function vigentes(): Response
    {
        return $this->pantalla(1);
    }

    public function mayores(): Response
    {
        return $this->pantalla(3);
    }

    public function vehiculos(): Response
    {
        return $this->pantalla(4);
    }

    private function pantalla(int $tipoCompra): Response
    {
        return response()->view('informes.vencidos.formulario', self::PANTALLAS[$tipoCompra] + [
            'parametros' => $this->vencidos->parametros($tipoCompra),
            'tipoCompra' => $tipoCompra,
            'sinMasScripts' => false,
        ]);
    }
}
