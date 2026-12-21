<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\GerenciaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Gerencia\Gerencia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Herramientas Gerenciales / Análisis Gerencial (permiso 113, lo exige el middleware de la ruta). Solo lee.
 * Migrado de gerencia/C_Gerencia (Proyectodiamantes 3.9.0):
 *   herramientas_gerenciales (GET)  pantalla con filtro de período y pestañas.
 *   gerencia_datos (GET JSON)       ?pestana=resumen|temporal|rankings|operacional&desde&hasta; trae "tiempos" (ms por consulta).
 * Siguen en CodeIgniter: gerencia_exportar (Excel) y gerencia_pdf (PDF).
 */
class HerramientasGerencialesController extends Controller
{
    /** Pestañas que entiende gerencia_datos */
    public const PESTANAS = ['resumen', 'temporal', 'rankings', 'operacional'];

    public function __construct(private GerenciaService $cifras, private Gerencia $gerencia, private SesionCi $sesion) {}

    /** GET herramientas_gerenciales */
    public function index(Request $request): Response
    {
        return response()->view('gerencia.herramientas', [
            'periodo' => $this->gerencia->periodo($request),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Herramientas Gerenciales',
            'linkActivo' => 113,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET gerencia_datos (JSON): datos de una pestaña del período. */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $pestana = $request->query('pestana');
        if (! is_string($pestana) || ! in_array($pestana, self::PESTANAS, true)) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'Pestaña desconocida.'], 400);
        }
        $per = $this->gerencia->periodo($request);
        $t0 = microtime(true);
        $neg = (int) $this->sesion->get('negocioId');
        $r = ['ok' => true, 'periodo' => $per] + match ($pestana) {
            'resumen' => $this->resumen($neg, $per),
            'temporal' => ['serie' => $this->cifras->serieMensual($neg, $per['hasta'])],
            'rankings' => $this->cifras->rankings($neg, $per['desde'], $per['hasta']),
            'operacional' => ['usuarios' => $this->cifras->operacional($neg, $per['desde'], $per['hasta'])],
        };
        $r['tiempos'] = $this->cifras->tiempos;
        $r['tiempos']['total'] = round((microtime(true) - $t0) * 1000, 1);

        return Gerencia::json($r);
    }

    /**
     * Resumen ejecutivo: período actual y anterior, cartera, calificación y frases automáticas.
     *
     * @param  array{desde: string, hasta: string, ant_desde: string, ant_hasta: string, dias: int}  $per
     * @return array<string, mixed>
     */
    private function resumen(int $neg, array $per): array
    {
        $a = $this->cifras->resumenPeriodo($neg, $per['desde'], $per['hasta']);
        $b = $this->cifras->resumenPeriodo($neg, $per['ant_desde'], $per['ant_hasta']);
        $c = $this->cifras->cartera($neg, $this->gerencia->fechaTrabajo());
        $cal = GerenciaService::calificacion($a['tasa_retiro']);

        return ['actual' => $a, 'anterior' => $b, 'cartera' => $c, 'clases' => Gerencia::CLASES,
            'calificacion' => ['texto' => $cal[0], 'tono' => $cal[1]],
            'insights' => $this->cifras->insights($a, $b, $c)];
    }
}
