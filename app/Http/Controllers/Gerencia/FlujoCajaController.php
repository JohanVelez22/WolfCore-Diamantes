<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CifrasTableroService;
use App\Services\Gerencia\FlujoCajaService;
use App\Support\CodeIgniter\SesionCi;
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
        $per = $this->gerencia->periodo($request);
        if ($per['dias'] > 92) {
            $per['desde'] = date('Y-m-d', (int) strtotime($per['hasta'].' -91 day'));
        }
        $tipos = $this->permisos->tiene(5) ? null : CifrasTableroService::TIPOS_COMPRA_MENOR;
        $usuario = max(0, (int) (is_scalar($u = $request->query('usuario')) ? $u : 0));
        $t = microtime(true);
        $r = $this->flujo->flujo((int) $this->sesion->get('negocioId'), $per['desde'], $per['hasta'], $tipos, $usuario);
        $deb = array_sum(array_map(fn ($f) => (float) $f->debito, $r['filas']));
        $cre = array_sum(array_map(fn ($f) => (float) $f->credito, $r['filas']));

        return Gerencia::json(['ok' => true, 'desde' => $per['desde'], 'hasta' => $per['hasta'], 'usuario' => $usuario] + $r
            + ['totales' => ['debitos' => $deb, 'creditos' => $cre, 'final' => round($r['inicial'] + $deb - $cre, 2)], 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }
}
