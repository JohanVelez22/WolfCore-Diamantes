<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Controller;
use App\Services\Almacen\PreciosAlmacenService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Herramientas › Precios Almacén (permiso 91, lo exige el middleware): migrado de almacen/C_PreciosAlmacen
 * (Proyectodiamantes 3.9.0). Cambia el valor de venta de lo que es del negocio y está PARA VENTA por porcentaje
 * o por valor del gramo, con vista previa, aplicación en una transacción, historial y reversa del último ajuste.
 * Las acciones son AJAX (si no, 404) y responden JSON {ok, mensaje, ...}.
 */
class PreciosAlmacenController extends Controller
{
    public function __construct(private SesionCi $sesion, private PreciosAlmacenService $precios) {}

    /** GET precios_almacen: filtros, criterio, vista previa (por AJAX) e historial. */
    public function index(): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');

        return response()->view('almacen.precios', [
            'opciones' => $this->precios->opcionesFiltro($negocio),
            'historial' => $this->precios->historial($negocio),
            'ultimo' => $this->precios->ultimoAplicado($negocio),
            'tittle' => 'Precios Almacén',
            'linkActivo' => 91,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** POST precios_almacen_vista (AJAX): vista previa sin escribir. */
    public function vista(Request $request): Response
    {
        $this->soloAjax($request);
        $p = $this->leerParametros($request);
        if (isset($p['error'])) {
            return Respuestas::json(['ok' => false, 'mensaje' => $p['error']]);
        }
        $calc = $this->precios->calcular($this->precios->articulos($this->sesion->get('negocioId'), $p['filtros']),
            $p['modo'], $p['valor'], $p['redondeo'], $p['minimo']);

        return Respuestas::json(['ok' => true, 'mensaje' => '', 'criterio' => $p['criterio']] + $calc);
    }

    /**
     * POST precios_almacen_aplicar (AJAX): aplica el ajuste de la vista previa. Además de los campos de la vista:
     * firma (de la vista previa) y bajoCosto (1 = confirma precios por debajo del costo).
     */
    public function aplicar(Request $request): Response
    {
        $this->soloAjax($request);
        $p = $this->leerParametros($request);
        if (isset($p['error'])) {
            return Respuestas::json(['ok' => false, 'mensaje' => $p['error']]);
        }
        $p['bajo_costo'] = $request->post('bajoCosto') === '1';

        return Respuestas::json($this->precios->aplicar($this->sesion->get('negocioId'), $this->sesion->get('usuarioId'),
            $p, (string) $request->post('firma')));
    }

    /** POST precios_almacen_reversar (AJAX): reversa el último ajuste aplicado. Campo: id. */
    public function reversar(Request $request): Response
    {
        $this->soloAjax($request);

        return Respuestas::json($this->precios->reversar($this->sesion->get('negocioId'), $this->sesion->get('usuarioId'),
            (int) $request->post('id')));
    }

    /**
     * Lee y valida el criterio y los filtros. modo PORCENTAJE (-50 a 100, distinto de 0) o GRAMO (1 a 10.000.000);
     * redondeo 1, 100, 500 o 1000 (si no, 1000); minimo '0' = mantener, otro = misma proporción; filtros tipo
     * (2, 5), origen (directa, remate), grupo, subgrupo, kilataje (1-24), desde y hasta (AAAA-MM-DD).
     *
     * @return array<string, mixed> los parámetros listos o ['error' => texto]
     */
    private function leerParametros(Request $request): array
    {
        $modo = (string) $request->post('modo');
        $valorTexto = str_replace([' ', '$'], '', (string) $request->post('valor'));
        if ($modo === 'GRAMO') {
            $valorTexto = str_replace(['.', ','], '', $valorTexto);
        } else {
            $valorTexto = str_replace(',', '.', $valorTexto);
        }
        if (! in_array($modo, ['PORCENTAJE', 'GRAMO'], true) || ! is_numeric($valorTexto)) {
            return ['error' => 'Elija el criterio y escriba el valor.'];
        }
        $valor = (float) $valorTexto;
        if ($modo === 'PORCENTAJE' && ($valor < -50 || $valor > 100 || $valor == 0)) {
            return ['error' => 'El porcentaje debe estar entre -50 y 100 y ser distinto de 0.'];
        }
        if ($modo === 'GRAMO' && ($valor < 1 || $valor > 10000000)) {
            return ['error' => 'El valor por gramo debe estar entre $1 y $10.000.000.'];
        }
        $redondeo = (int) $request->post('redondeo');
        if (! in_array($redondeo, PreciosAlmacenService::REDONDEOS, true)) {
            $redondeo = 1000;
        }
        $fecha = function (string $campo) use ($request): string {
            $v = (string) $request->post($campo);

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
        };
        $kilataje = (int) $request->post('kilataje');
        $filtros = [
            'tipo' => in_array((int) $request->post('tipo'), [2, 5], true) ? (int) $request->post('tipo') : 0,
            'origen' => in_array($request->post('origen'), ['directa', 'remate'], true) ? $request->post('origen') : '',
            'grupo' => max(0, (int) $request->post('grupo')),
            'subgrupo' => max(0, (int) $request->post('subgrupo')),
            'kilataje' => ($kilataje >= 1 && $kilataje <= 24) ? $kilataje : 0,
            'desde' => $fecha('desde'),
            'hasta' => $fecha('hasta'),
        ];
        if ($filtros['desde'] && $filtros['hasta'] && $filtros['hasta'] < $filtros['desde']) {
            return ['error' => 'La fecha final no puede ser anterior a la inicial.'];
        }
        $minimo = $request->post('minimo') !== '0';

        return ['modo' => $modo, 'valor' => $valor, 'redondeo' => $redondeo, 'minimo' => $minimo,
            'filtros' => $filtros, 'criterio' => $this->criterio($modo, $valor, $redondeo, $minimo, $filtros)];
    }

    /**
     * Texto legible del criterio (se guarda en el historial).
     *
     * @param  array<string, int|string>  $f
     */
    private function criterio(string $modo, float $valor, int $redondeo, bool $minimo, array $f): string
    {
        $t = $modo === 'GRAMO' ? 'Valor por gramo $'.number_format($valor, 0, ',', '.')
            : 'Porcentaje '.($valor > 0 ? '+' : '').rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',').'%';
        $t .= '; redondeo a $'.number_format($redondeo, 0, ',', '.').'; mínimo de venta '.($minimo ? 'en la misma proporción' : 'sin cambio');
        $partes = [];
        if ($f['tipo']) {
            $partes[] = PreciosAlmacenService::TIPOS[$f['tipo']];
        }
        if ($f['origen']) {
            $partes[] = $f['origen'] === 'remate' ? 'rematados' : 'compras directas (sin remate)';
        }
        if ($f['grupo'] || $f['subgrupo']) {
            $op = $this->precios->opcionesFiltro($this->sesion->get('negocioId'));
            if ($f['grupo']) {
                $partes[] = 'grupo '.($op['grupos'][$f['grupo']] ?? $f['grupo']);
            }
            if ($f['subgrupo']) {
                $nombre = $f['subgrupo'];
                foreach ($op['subgrupos'] as $s) {
                    $nombre = $s->subgrupo_id == $f['subgrupo'] ? $s->subgrupo_nombre : $nombre;
                }
                $partes[] = 'subgrupo '.$nombre;
            }
        }
        if ($f['kilataje']) {
            $partes[] = $f['kilataje'].'K';
        }
        if ($f['desde'] || $f['hasta']) {
            $partes[] = 'compra '.($f['desde'] ?: '...').' a '.($f['hasta'] ?: '...');
        }

        return $t.'. Filtros: '.($partes ? implode(', ', $partes) : 'todo el almacén');
    }

    /** Las acciones solo se llaman por AJAX (si no, la página 404 de CodeIgniter). */
    private function soloAjax(Request $request): void
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
    }
}
