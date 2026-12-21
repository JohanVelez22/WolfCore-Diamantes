<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\GerenciaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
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

    /** GET gerencia_exportar: libro con todas las pestañas del período (resumen, frases, por clase, 12 meses, rankings y operacional). */
    public function exportar(Request $request): Response
    {
        $per = $this->gerencia->periodo($request);
        $neg = (int) $this->sesion->get('negocioId');
        $res = $this->resumen($neg, $per);
        $x = new XlsxSimple;
        $titulo = 'Herramientas Gerenciales · '.$per['desde'].' a '.$per['hasta'].' · WolfCore Diamantes';
        $bal = $res['actual']['balance'];
        $c = $res['cartera'];
        $x->hoja('Resumen', $titulo, ['Concepto', 'Valor'], [
            ['Capital prestado (contratos nuevos)', $bal['prestado']],
            ['Capital recuperado (retiros)', $bal['recuperado']],
            ['Capital que pasó al almacén (perdidos)', $bal['a_almacen']],
            ['Variación neta del capital', $bal['neto']],
            ['Ingresos (sobrecostos de retiros + prórrogas + utilidad de ventas)', $bal['ingresos']],
            ['Tasa de retiro (%)', $res['actual']['tasa_retiro'] === null ? '—' : (float) $res['actual']['tasa_retiro']],
            ['Tasa de pérdida (%)', $res['actual']['tasa_perdida'] === null ? '—' : (float) $res['actual']['tasa_perdida']],
            ['Calificación', $res['calificacion']['texto']],
            ['Contratos vigentes hoy', (int) $c['vigentes']], ['Capital vigente hoy', $c['capital']],
            ['Vencen en 0-7 días', (int) $c['d7']], ['Capital 0-7 días', $c['d7_valor']],
            ['Vencen en 8-15 días', (int) $c['d15']], ['Capital 8-15 días', $c['d15_valor']],
            ['Vencen en 16-30 días', (int) $c['d30']], ['Capital 16-30 días', $c['d30_valor']],
            ['Vencidos sin resolver', (int) $c['vencidos']], ['Capital vencido', $c['vencidos_valor']],
        ]);
        $x->hoja('Resumen automático', $titulo, ['Frase'], array_map(fn ($i) => [$i['texto']], $res['insights']));
        $filas = [];
        $nombres = ['contratos' => 'Contratos', 'retiros' => 'Retiros', 'perdidos' => 'Perdidos', 'ventas' => 'Ventas', 'prorrogas' => 'Prórrogas'];
        foreach ($nombres as $t => $nt) {
            foreach ($res['clases'] + ['TOTAL' => 'Total'] as $k => $nk) {
                $f = $k === 'TOTAL' ? $res['actual']['totales'][$t] : ($res['actual']['clases'][$t][$k] ?? []);
                $g = fn ($c) => $f[$c] ?? 0;
                $filas[] = [$nt, $nk, (int) $g('n'), (float) $g('valor'), (float) $g('capital'), (float) $g('utilidad'), (int) $g('meses'), (float) $g('peso')];
            }
        }
        $x->hoja('Por clase', $titulo, ['Tabla', 'Clase', 'Cantidad', 'Valor', 'Capital', 'Utilidad', 'Meses', 'Peso (g)'], $filas);
        $filas = [];
        foreach ($this->cifras->serieMensual($neg, $per['hasta']) as $m) {
            $filas[] = [$m['mes'], $m['contratos'], $m['capital'], $m['retiros'], $m['retiros_capital'], $m['utilidad'], $m['perdidos'],
                $m['tasa_retiro'] === null ? '—' : (float) $m['tasa_retiro'], $m['ventas'], $m['ventas_valor'], $m['prorrogas'], $m['prorrogas_valor']];
        }
        $x->hoja('12 meses', $titulo, ['Mes', 'Contratos', 'Capital', 'Retiros', 'Capital retirado', 'Utilidad retiros', 'Perdidos',
            'Tasa retiro %', 'Ventas', 'Valor ventas', 'Prórrogas', 'Valor prórrogas'], $filas);
        $rk = $this->cifras->rankings($neg, $per['desde'], $per['hasta']);
        $x->hoja('Rank clientes', $titulo, ['Cédula', 'Cliente', 'Contratos', 'Capital', 'Score', 'Riesgo'], array_map(fn ($f) => [(string) $f->cedula, $f->cliente,
            (int) $f->contratos, (float) $f->capital, $f->score === null ? '' : (int) $f->score, (string) $f->segmento], $rk['clientes']));
        $x->hoja('Rank avaluadores', $titulo, ['Avaluador', 'Contratos', 'Capital', 'Peso (g)', 'Retiros', 'Perdidos'], array_map(fn ($f) => [$f->avaluador,
            (int) $f->contratos, (float) $f->capital, (float) $f->peso, (int) $f->retiros, (int) $f->perdidos], $rk['avaluadores']));
        $x->hoja('Rank subgrupos', $titulo, ['Subgrupo', 'Artículos', 'Peso (g)', 'Valor'], array_map(fn ($f) => [$f->subgrupo, (int) $f->articulos,
            (float) $f->peso, (float) $f->valor], $rk['subgrupos']));
        $x->hoja('Operacional', $titulo, ['Usuario', 'Contratos', 'Valor contratos', 'Prórrogas', 'Valor prórrogas', 'Retiros', 'Valor retiros',
            'Ventas', 'Valor ventas', 'Movimientos caja', 'Ingresos caja', 'Egresos caja'], array_map(fn ($f) => [$f->usuario, (int) $f->contratos,
                (float) $f->contratos_valor, (int) $f->prorrogas, (float) $f->prorrogas_valor, (int) $f->retiros, (float) $f->retiros_valor, (int) $f->ventas,
                (float) $f->ventas_valor, (int) $f->caja_movimientos, (float) $f->caja_ingresos, (float) $f->caja_egresos],
                $this->cifras->operacional($neg, $per['desde'], $per['hasta'])));

        return $x->descargar('gerencia_'.$per['desde'].'_'.$per['hasta'].'.xlsx');
    }
}
