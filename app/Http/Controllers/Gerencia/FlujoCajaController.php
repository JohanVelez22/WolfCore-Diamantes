<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CifrasTableroService;
use App\Services\Gerencia\FlujoCajaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Flujo de Caja (permiso 118, lo exige el middleware de las rutas): movimientos de caja por rango con
 * débitos, créditos, saldo acumulado y usuario, y resumen por día. Solo lee. Migrado de gerencia/C_FlujoCaja
 * (Proyectodiamantes 3.9.0). Sin el permiso 5 solo se incluyen los tipos de compra 1 y 2 (como el Informe de Caja).
 * La exportación a Excel (flujo_caja_exportar) sigue en CodeIgniter.
 */
class FlujoCajaController extends Controller
{
    public function __construct(private FlujoCajaService $flujo, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET flujo_caja */
    public function index(Request $request): Response
    {
        return response()->view('gerencia.flujo_caja', [
            'periodo' => $this->gerencia->periodo($request),
            'usuarios' => $this->flujo->usuarios((int) $this->sesion->get('negocioId'), $this->gerencia->fechaTrabajo()),
            'todosTipos' => $this->permisos->tiene(5),
            'tittle' => 'Flujo de Caja',
            'linkActivo' => 118,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET flujo_caja_datos (JSON): {ok, desde, hasta, usuario, inicial, filas, dias, totales, ms} */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        [$desde, $hasta, $tipos, $usuario] = $this->parametros($request);
        $per = ['desde' => $desde, 'hasta' => $hasta];
        $t = microtime(true);
        $r = $this->flujo->flujo((int) $this->sesion->get('negocioId'), $desde, $hasta, $tipos, $usuario);
        $deb = array_sum(array_map(fn ($f) => (float) $f->debito, $r['filas']));
        $cre = array_sum(array_map(fn ($f) => (float) $f->credito, $r['filas']));

        return Gerencia::json(['ok' => true, 'desde' => $per['desde'], 'hasta' => $per['hasta'], 'usuario' => $usuario] + $r
            + ['totales' => ['debitos' => $deb, 'creditos' => $cre, 'final' => round($r['inicial'] + $deb - $cre, 2)], 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /** GET flujo_caja_exportar: Excel con los movimientos y el resumen por día. */
    public function exportar(Request $request): Response
    {
        [$d, $h, $tipos, $usu] = $this->parametros($request);
        $r = $this->flujo->flujo((int) $this->sesion->get('negocioId'), $d, $h, $tipos, $usu);
        $titulo = 'Flujo de caja '.$d.' a '.$h.($usu ? ' (un usuario)' : '').' · WolfCore Diamantes';
        $filas = [['', 'SALDO INICIAL', '', '', '', '', '', $r['inicial'], '']];
        foreach ($r['filas'] as $f) {
            $filas[] = [(string) $f->fecha, (string) $f->operacion, (string) $f->descripcion, $f->contrato === null ? '' : (int) $f->contrato,
                (int) $f->tipo, (float) $f->debito, (float) $f->credito, (float) $f->saldo, (string) $f->usuario];
        }

        return (new XlsxSimple)
            ->hoja('Movimientos', $titulo, ['Fecha', 'Operación', 'Descripción', 'Contrato', 'Tipo', 'Débito (entra)', 'Crédito (sale)', 'Saldo', 'Usuario'], $filas)
            ->hoja('Por día', $titulo, ['Fecha', 'Movimientos', 'Débitos', 'Créditos', 'Saldo al cierre'],
                array_map(fn ($x) => [$x['fecha'], $x['movimientos'], $x['debitos'], $x['creditos'], $x['saldo']], $r['dias']))
            ->descargar('flujo_caja_'.$d.'_'.$h.'.xlsx');
    }

    /**
     * Período (hasta 92 días), tipos de compra (criterio único de caja) y usuario: parametros() de C_FlujoCaja.
     *
     * @return array{0: string, 1: string, 2: list<int>|null, 3: int}
     */
    private function parametros(Request $request): array
    {
        $per = $this->gerencia->periodo($request);
        if ($per['dias'] > 92) {
            $per['desde'] = date('Y-m-d', (int) strtotime($per['hasta'].' -91 day'));
        }
        $tipos = $this->permisos->tiene(5) ? null : CifrasTableroService::TIPOS_COMPRA_MENOR;

        return [$per['desde'], $per['hasta'], $tipos, max(0, (int) (is_scalar($u = $request->query('usuario')) ? $u : 0))];
    }
}
