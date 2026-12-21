<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\GerenciaService;
use App\Services\Gerencia\IndicadoresService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Gerencia\Gerencia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Indicadores y Metas (permiso 114, lo exige el middleware de la ruta). Solo lee. Migrado de
 * gerencia/C_Indicadores (Proyectodiamantes 3.9.0):
 *   indicadores (GET)             pantalla: cumplimiento del mes contra la meta, mes anterior, vencimientos, gráficos y metas.
 *   indicadores_datos (GET JSON)  ?mes=AAAA-MM (por defecto el de la fecha de trabajo); ?serie=0 omite la serie de 12 meses.
 * Sigue en CodeIgniter: metas_guardar (escribe gerencia_meta).
 */
class IndicadoresController extends Controller
{
    public function __construct(private IndicadoresService $indicadores, private GerenciaService $cifras, private Gerencia $gerencia, private SesionCi $sesion) {}

    /** GET indicadores */
    public function index(Request $request): Response
    {
        $neg = (int) $this->sesion->get('negocioId');
        $mes = $this->mes($request);

        return response()->view('gerencia.indicadores', [
            'mes' => substr($mes, 0, 7),
            'metas' => $this->indicadores->metas($neg, $mes),
            'nombres' => IndicadoresService::INDICADORES,
            'historial' => $this->indicadores->historialMetas($neg),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Indicadores y Metas',
            'linkActivo' => 114,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET indicadores_datos (JSON) */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $t0 = microtime(true);
        $neg = (int) $this->sesion->get('negocioId');
        $mes = $this->mes($request);
        $r = ['ok' => true] + $this->indicadores->indicadores($neg, $mes, $this->gerencia->fechaTrabajo());
        if ($request->query('serie') !== '0') {
            $r['serie'] = array_map(fn (array $m): array => ['mes' => $m['mes'], 'contratos' => $m['contratos'], 'capital' => $m['capital'],
                'ventas' => $m['ventas'], 'ventas_valor' => $m['ventas_valor']], $this->cifras->serieMensual($neg, date('Y-m-t', (int) strtotime($mes))));
        }
        $r['ms'] = round((microtime(true) - $t0) * 1000, 1);

        return Gerencia::json($r);
    }

    /**
     * POST metas_guardar (AJAX): metas del mes (meta[clave]; vacío borra la meta). Pesos y cantidades sin decimales
     * (puntos de miles); porcentajes con coma o punto decimal.
     */
    public function guardarMetas(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $mes = $this->mes($request);
        $entrada = $request->request->all()['meta'] ?? null;
        if (! is_array($entrada)) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'No llegaron metas.']);
        }
        $metas = [];
        foreach (IndicadoresService::INDICADORES as $clave => $d) {
            if (! array_key_exists($clave, $entrada)) {
                continue;
            }
            $t = str_replace([' ', '$', '%'], '', is_array($entrada[$clave]) ? 'Array' : (string) $entrada[$clave]);
            if ($t === '') {
                $metas[$clave] = null;

                continue;
            }
            $t = $d[1] === 'pct' ? str_replace(',', '.', $t) : str_replace(['.', ','], '', $t);
            if (! is_numeric($t) || (float) $t < 0 || ($d[1] === 'pct' && (float) $t > 1000) || (float) $t > 1e13) {
                return Gerencia::json(['ok' => false, 'mensaje' => 'Revise la meta de '.$d[0].'.']);
            }
            $metas[$clave] = round((float) $t, 2);
        }
        $ok = $this->indicadores->guardarMetas((int) $this->sesion->get('negocioId'), (int) $this->sesion->get('usuarioId'), $mes, $metas);

        return Gerencia::json(['ok' => $ok, 'mensaje' => $ok ? 'Metas de '.substr($mes, 0, 7).' guardadas.' : 'No se pudieron guardar las metas.']);
    }

    /** Mes pedido (AAAA-MM, GET y luego POST) como 'AAAA-MM-01'; por defecto el de la fecha de trabajo. */
    private function mes(Request $request): string
    {
        $valor = $request->query->has('mes') ? $request->query->all()['mes'] : $request->request->all()['mes'] ?? null;
        $m = is_scalar($valor) ? (string) $valor : '';
        if (preg_match('/^(\d{4})-(\d{2})$/', $m, $x) && (int) $x[2] >= 1 && (int) $x[2] <= 12 && (int) $x[1] >= 2000 && (int) $x[1] <= 2100) {
            return $m.'-01';
        }

        return date('Y-m-01', (int) strtotime($this->gerencia->fechaTrabajo()));
    }
}
