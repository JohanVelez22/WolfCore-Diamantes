<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\ScoreService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Score de Clientes (los permisos los exige el middleware de cada ruta). Solo lee. Migrado de
 * gerencia/C_Score (Proyectodiamantes 3.9.0):
 *   score_clientes (115)   resumen, reglas y ranking filtrable.
 *   score_lista (115)      ranking en JSON, 100 por página.
 *   score_cliente          chip del cliente para compras y consultas (115, 3-7 o 51-56).
 * Siguen en CodeIgniter: score_recalcular (escribe cliente_score) y score_exportar (Excel).
 */
class ScoreController extends Controller
{
    /** Pantallas desde las que se puede pedir el chip de un cliente (verificarAlgunPermiso) */
    public const PERMISOS_CHIP = [115, 3, 4, 5, 6, 7, 51, 52, 53, 54, 55, 56];

    public function __construct(private ScoreService $score, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET score_clientes */
    public function index(): Response
    {
        return response()->view('gerencia.score', [
            'resumen' => $this->score->resumen((int) $this->sesion->get('negocioId')),
            'segmentos' => ScoreService::SEGMENTOS,
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Score de Clientes',
            'linkActivo' => 115,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET score_lista (JSON): {ok, total, filas, pagina, por_pagina, ms} */
    public function lista(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $f = $this->filtros($request);
        $t = microtime(true);
        $r = $this->score->lista((int) $this->sesion->get('negocioId'), $f, 100);

        return Gerencia::json(['ok' => true, 'total' => $r['total'], 'filas' => $r['filas'], 'pagina' => $f['pagina'], 'por_pagina' => 100,
            'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /** POST score_recalcular (AJAX, 115): recalcula y guarda el score de los clientes del negocio a la fecha de trabajo. */
    public function recalcular(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(115)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $r = $this->score->recalcular((int) $this->sesion->get('negocioId'), $this->gerencia->fechaTrabajo());

        return Gerencia::json(['ok' => true, 'mensaje' => 'Score recalculado: '.number_format($r['clientes'], 0, ',', '.').' clientes en '
            .number_format($r['ms'] / 1000, 1, ',', '.').' s.'] + $r);
    }

    /** GET score_cliente (JSON): chip con el score del cliente por ?cedula= o ?persona=. */
    public function cliente(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $cedula = (string) preg_replace('/[^0-9A-Za-z-]/', '', $this->texto($request->query('cedula')));
        $persona = (int) $this->texto($request->query('persona'));
        if ($cedula === '' && $persona <= 0) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'Falta la cédula.'], 400);
        }
        $s = $this->score->cliente((int) $this->sesion->get('negocioId'), $cedula, $persona, $this->gerencia->fechaTrabajo());
        if (! $s) {
            return Gerencia::json(['ok' => true, 'encontrado' => false]);
        }
        $r = ['ok' => true, 'encontrado' => true, 'persona_id' => $s->persona_id, 'cedula' => $s->cedula, 'cliente' => $s->cliente,
            'score' => $s->score === null ? null : (int) $s->score];
        if ($s->score === null) {
            return Gerencia::json($r + ['texto' => 'Cliente sin historial', 'tono' => 'secondary', 'detalle' => 'Aún no tiene contratos ni separados en el negocio.']);
        }
        $seg = ScoreService::SEGMENTOS[$s->segmento];

        return Gerencia::json($r + ['segmento' => $s->segmento, 'texto' => 'Score '.(int) $s->score.' · '.$seg[0], 'tono' => $seg[1],
            'detalle' => (int) $s->contratos.' contratos: '.(int) $s->retiros_tiempo.' retirados a tiempo, '.(int) $s->retiros_tarde.' tarde, '
                .(int) $s->perdidos.' perdidos, '.(int) $s->vigentes.' vigentes ('.(int) $s->vencidos.' vencidos), '.(int) $s->prorrogas.' prórrogas. '
                .'Capital histórico $ '.number_format((float) $s->capital, 0, ',', '.').'. Calculado: '.$s->calculado.'.']);
    }

    /** GET score_exportar: Excel con todos los clientes del filtro (sin paginar). */
    public function exportar(Request $request): Response
    {
        $r = $this->score->lista((int) $this->sesion->get('negocioId'), $this->filtros($request), 0);
        $filas = [];
        foreach ($r['filas'] as $f) {
            $filas[] = [(string) $f->cedula, $f->cliente, (string) $f->telefono, (int) $f->score, ScoreService::SEGMENTOS[$f->segmento][0], (int) $f->contratos,
                (int) $f->retiros_tiempo, (int) $f->retiros_tarde, (int) $f->perdidos, (int) $f->vigentes, (int) $f->vencidos, (int) $f->prorrogas,
                (int) $f->separados_ok, (int) $f->separados_cancel, (float) $f->capital, (string) $f->primer_contrato, (string) $f->ultimo_contrato];
        }
        $fecha = $this->gerencia->fechaTrabajo();

        return (new XlsxSimple)->hoja('Score', 'Score de clientes · '.$fecha.' · WolfCore Diamantes', ['Cédula', 'Cliente', 'Teléfono', 'Score', 'Riesgo',
            'Contratos', 'Retiros a tiempo', 'Retiros tarde', 'Perdidos', 'Vigentes', 'Vencidos', 'Prórrogas', 'Separados cumplidos', 'Separados cancelados',
            'Capital', 'Primer contrato', 'Último contrato'], $filas)->descargar('score_clientes_'.$fecha.'.xlsx');
    }

    /**
     * Filtros de la lista (filtros() de C_Score).
     *
     * @return array{segmento: string, q: string, min_contratos: int, orden: string, pagina: int}
     */
    private function filtros(Request $request): array
    {
        return [
            'segmento' => strtoupper($this->texto($request->query('segmento'))),
            'q' => mb_substr(trim($this->texto($request->query('q'))), 0, 60),
            'min_contratos' => max(0, min(1000, (int) $this->texto($request->query('min_contratos')))),
            'orden' => $this->texto($request->query('orden')),
            'pagina' => max(1, (int) $this->texto($request->query('pagina'))),
        ];
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
