<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\GerenciaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Pdf\Documentos;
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

    /** GET gerencia_pdf: resumen ejecutivo del período en PDF (FPDF, carta). */
    public function pdf(Request $request): Response
    {
        $per = $this->gerencia->periodo($request);
        $res = $this->resumen((int) $this->sesion->get('negocioId'), $per);
        Documentos::cargar();
        $pdf = new \FPDF('P', 'mm', 'letter');
        $pdf->SetTitle('Resumen ejecutivo', true);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $t = fn ($s) => iconv('UTF-8', 'windows-1252//TRANSLIT', (string) $s);
        $m = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 8, $t('Resumen ejecutivo · '.$this->sesion->get('negocio')), 0, 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 6, $t('Período '.$per['desde'].' a '.$per['hasta'].' (comparado con '.$per['ant_desde'].' a '.$per['ant_hasta'].') · fecha de trabajo '.$this->gerencia->fechaTrabajo()), 0, 1);
        $pdf->Ln(2);
        // Resumen automático
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $t('Resumen automático'), 0, 1);
        $pdf->SetFont('Arial', '', 9);
        foreach ($res['insights'] as $i) {
            $pdf->MultiCell(0, 5, $t('• '.$i['texto']));
        }
        $pdf->Ln(2);
        // Balance y tasas
        $bal = $res['actual']['balance'];
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $t('Balance de capital y tasas'), 0, 1);
        $pdf->SetFont('Arial', '', 9);
        foreach (['Prestado en contratos nuevos' => $m($bal['prestado']), 'Recuperado por retiros' => $m($bal['recuperado']),
            'Pasó al almacén (perdidos)' => $m($bal['a_almacen']), 'Variación neta' => $m($bal['neto']), 'Ingresos del período' => $m($bal['ingresos']),
            'Tasa de retiro' => ($res['actual']['tasa_retiro'] === null ? '—' : str_replace('.', ',', (string) $res['actual']['tasa_retiro']).' % ('.$res['calificacion']['texto'].')'),
            'Tasa de pérdida' => ($res['actual']['tasa_perdida'] === null ? '—' : str_replace('.', ',', (string) $res['actual']['tasa_perdida']).' %')] as $k => $v) {
            $pdf->Cell(80, 5, $t($k), 'B');
            $pdf->Cell(60, 5, $t($v), 'B', 1, 'R');
        }
        $pdf->Ln(3);
        // Próximos a vencer
        $c = $res['cartera'];
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $t('Contratos próximos a vencer (desde la fecha de trabajo)'), 0, 1);
        $pdf->SetFont('Arial', '', 9);
        foreach (['0 a 7 días' => [$c['d7'], $c['d7_valor']], '8 a 15 días' => [$c['d15'], $c['d15_valor']],
            '16 a 30 días' => [$c['d30'], $c['d30_valor']], 'Vencidos sin resolver' => [$c['vencidos'], $c['vencidos_valor']]] as $k => $v) {
            $pdf->Cell(60, 5, $t($k), 'B');
            $pdf->Cell(30, 5, number_format((float) $v[0], 0, ',', '.'), 'B', 0, 'R');
            $pdf->Cell(50, 5, $t($m($v[1])), 'B', 1, 'R');
        }
        $pdf->Ln(3);
        // Tablas por clase
        $nombres = ['contratos' => ['Contratos nuevos', 'valor'], 'retiros' => ['Retiros', 'total'], 'perdidos' => ['Perdidos', 'capital'],
            'ventas' => ['Ventas', 'valor'], 'prorrogas' => ['Prórrogas', 'valor']];
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $t('Por clase (cantidad · valor · peso)'), 0, 1);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(34, 5, $t('Tabla'), 1);
        foreach ($res['clases'] + ['TOTAL' => 'Total'] as $nk) {
            $pdf->Cell(32, 5, $t($nk), 1, 0, 'C');
        }
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 7);
        foreach ($nombres as $tb => $d) {
            $pdf->Cell(34, 5, $t($d[0]), 1);
            foreach ($res['clases'] + ['TOTAL' => 'Total'] as $k => $nk) {
                $f = $k === 'TOTAL' ? $res['actual']['totales'][$tb] : ($res['actual']['clases'][$tb][$k] ?? []);
                $v = $d[1] === 'total' ? ($f['valor'] ?? 0) : ($f[$d[1]] ?? 0);
                $pdf->Cell(32, 5, $t(($f['n'] ?? 0).' · '.$m($v).' · '.number_format((float) ($f['peso'] ?? 0), 1, ',', '.').' g'), 1, 0, 'R');
            }
            $pdf->Ln();
        }
        $pdf->SetFont('Arial', 'I', 7);
        $pdf->Ln(2);
        $pdf->Cell(0, 5, $t('Generado '.date('Y-m-d H:i').' por '.$this->sesion->get('usuario').' · WolfCore Diamantes'), 0, 1);

        return Documentos::enLinea($pdf, 'resumen_ejecutivo_'.$per['desde'].'_'.$per['hasta'].'.pdf');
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
