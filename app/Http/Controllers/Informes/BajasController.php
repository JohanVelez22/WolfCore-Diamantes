<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\BajasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informes › Bajas de Artículos (WCD-REQ-005, R-009, permiso 154; no existe en CodeIgniter): lo dado de baja en el rango,
 * en pantalla y en Excel para el contador. Ficha: docs/modulos/7-reglas-caja-bajas-permisos.md.
 */
class BajasController extends Controller
{
    public function __construct(private BajasService $bajas, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET informe_bajas?desde=&hasta=&sede= (sede: un id o "todas"; por defecto, la actual y el mes de trabajo). */
    public function pantalla(Request $request): Response
    {
        $filtro = $this->filtro($request);

        return response()->view('informes.bajas.index', $filtro + [
            'tittle' => 'Bajas de Artículos',
            'linkActivo' => 154,
            'sinMasScripts' => false,
            'filas' => $this->bajas->lista($filtro['sedes'], $filtro['desde'], $filtro['hasta']),
            'opciones' => $this->bajas->nombres($this->permitidas()),
        ]);
    }

    /** GET informe_bajas_exportar: lo mismo en Excel. */
    public function exportar(Request $request): Response
    {
        $filtro = $this->filtro($request);
        $filas = array_map(fn ($b): array => [$b->fecha, $b->sede, (int) $b->compra_compra, $b->tipo, (string) $b->articulos, (float) $b->costo, (float) $b->venta,
            (string) $b->motivo, (string) $b->solicito, (string) $b->aprobo, $b->peticion_id ? (int) $b->peticion_id : ''],
            $this->bajas->lista($filtro['sedes'], $filtro['desde'], $filtro['hasta']));
        $filas[] = ['TOTAL', '', count($filas), '', '', array_sum(array_column($filas, 5)), array_sum(array_column($filas, 6)), '', '', '', ''];

        return (new XlsxSimple)->hoja('Bajas', 'Bajas de artículos del '.$filtro['desde'].' al '.$filtro['hasta'].' · WolfCore Diamantes',
            ['Fecha', 'Sede', 'Compra', 'Tipo', 'Artículos', 'Costo', 'Valor de venta', 'Motivo', 'Solicitó', 'Aprobó o dio de baja', 'Petición N.º'], $filas)
            ->descargar('bajas_'.$filtro['desde'].'_'.$filtro['hasta'].'.xlsx');
    }

    /** @return array{desde: string, hasta: string, sede: string, sedes: list<int>} */
    private function filtro(Request $request): array
    {
        $periodo = $this->gerencia->periodo($request);
        $sede = $request->query('sede');
        $permitidas = $this->permitidas();
        if ($sede === 'todas') {
            $sedes = $permitidas;
        } else {
            $sede = is_string($sede) && ctype_digit($sede) && $this->permisos->negocioPermitido($sede) ? $sede : (string) $this->sesion->get('negocioId');
            $sedes = [(int) $sede];
        }

        return ['desde' => $periodo['desde'], 'hasta' => $periodo['hasta'], 'sede' => (string) $sede, 'sedes' => $sedes];
    }

    /** @return list<int> la sede actual y las demás de la sesión */
    private function permitidas(): array
    {
        return array_values(array_unique([(int) $this->sesion->get('negocioId'), ...array_map('intval', array_keys((array) $this->sesion->get('negocios', [])))]));
    }
}
