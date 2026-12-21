<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas › Compras: las cinco pantallas de consulta (permisos 52–56; los exigen los middleware de la ruta).
 * Migrado de compras/C_ConsultaCompras (Proyectodiamantes 3.9.0). Las consultas AJAX de la pantalla
 * (consultarCompras, detalle, renovaciones, retiros, separados, abonos) siguen en CodeIgniter: también las usan
 * las pantallas de operaciones y calculan lo que debe el cliente.
 */
class ConsultaComprasController extends Controller
{
    /**
     * Por tipo de compra: título, menú activo, color, vista y si acepta ?numero= (solo contratos).
     *
     * @var array<int, array{tittle: string, linkActivo: int, cardColor: string, vista: string, numero: bool}>
     */
    private const PANTALLAS = [
        1 => ['tittle' => 'Consulta de Compras', 'linkActivo' => 52, 'cardColor' => 'primary', 'vista' => 'vigentes', 'numero' => true],
        3 => ['tittle' => 'Consulta de Compras Mayores', 'linkActivo' => 53, 'cardColor' => 'info', 'vista' => 'vigentes', 'numero' => true],
        4 => ['tittle' => 'Consulta de Compras Vehículos', 'linkActivo' => 54, 'cardColor' => 'primary-dark', 'vista' => 'vigentes', 'numero' => true],
        2 => ['tittle' => 'Consulta de Compras Almacén', 'linkActivo' => 55, 'cardColor' => 'primary', 'vista' => 'almacen', 'numero' => false],
        5 => ['tittle' => 'Consulta de Compras Almacén Mayores', 'linkActivo' => 56, 'cardColor' => 'info', 'vista' => 'almacen', 'numero' => false],
    ];

    public function vigentes(Request $request): Response
    {
        return $this->pantalla($request, 1);
    }

    public function mayores(Request $request): Response
    {
        return $this->pantalla($request, 3);
    }

    public function vehiculos(Request $request): Response
    {
        return $this->pantalla($request, 4);
    }

    public function almacen(Request $request): Response
    {
        return $this->pantalla($request, 2);
    }

    public function almacenMayores(Request $request): Response
    {
        return $this->pantalla($request, 5);
    }

    private function pantalla(Request $request, int $tipoCompra): Response
    {
        $pantalla = self::PANTALLAS[$tipoCompra];
        $datos = [
            'tittle' => $pantalla['tittle'],
            'consultasCompras' => true,
            'linkActivo' => $pantalla['linkActivo'],
            'cardColor' => $pantalla['cardColor'],
            'tipo_compra' => $tipoCompra,
            'sinMasScripts' => false,
        ];
        if ($pantalla['numero']) {
            // ?numero= con valor abre la pantalla con ese contrato (get_post lee primero el GET)
            $numero = $request->query->all()['numero'] ?? null;
            $datos['numeroCompra'] = ! empty($numero) ? $numero : null;
        }

        return response()->view('compras.consultas.'.$pantalla['vista'], $datos);
    }
}
