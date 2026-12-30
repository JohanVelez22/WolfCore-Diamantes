<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\TrasladoArticulosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Respuestas;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-007 (R-018) · Inventario › Traslado de Artículos (157; no existe en CodeIgniter): la sede que tiene los artículos
 * registra la entrega y la otra marca lo que llegó. Cada sede solo hace su parte. Ficha: docs/modulos/8-traslados-y-faltantes.md.
 */
class TrasladoArticulosController extends Controller
{
    private const SECCIONES = ['entregar', 'recibir', 'camino', 'aqui', 'historial'];

    public function __construct(private TrasladoArticulosService $traslados, private SesionCi $sesion) {}

    /** GET traslado_articulos?ver=. Sin sección abre lo que haya por recibir. */
    public function pantalla(Request $request): Response
    {
        if (! $this->traslados->disponible()) {
            $this->sesion->flash('error', 'Falta actualizar la base: aplique database/sql/2026-12_inventario_traslados_faltantes.sql.');

            return Respuestas::redirigir('dashboard');
        }
        $negocio = $this->negocio();
        $resumen = $this->traslados->resumen($negocio);
        if (array_sum($resumen) === 0 && ! $this->traslados->activo()) {
            $this->sesion->flash('error', 'El traslado de artículos está apagado: cada sede vende lo que ella misma compró.');

            return Respuestas::redirigir('dashboard');
        }
        $ver = $request->query('ver');
        if (! in_array($ver, self::SECCIONES, true)) {
            $ver = $resumen['llegan'] > 0 ? 'recibir' : 'entregar';
        }

        return response()->view('informes.traslados.pantalla', [
            'tittle' => 'Traslado de Artículos',
            'linkActivo' => TrasladoArticulosService::PERMISO,
            'sinMasScripts' => false,
            'ver' => $ver,
            'resumen' => $resumen,
            'negocioId' => $negocio,
        ] + match ($ver) {
            'entregar' => ['articulos' => $this->traslados->paraEntregar($negocio), 'sedes' => $this->traslados->sedes($negocio)],
            'aqui' => ['articulos' => $this->traslados->aqui($negocio)],
            default => ['traslados' => $this->traslados->traslados($negocio, $ver)],
        });
    }

    /** GET traslado_articulos_comprobante?id=: tiquete de 80 mm para firmar. */
    public function comprobante(Request $request): Response
    {
        $id = $this->entero($request->query('id'));
        $traslado = $id > 0 && $this->traslados->disponible() ? ($this->traslados->traslados($this->negocio(), 'historial', $id)[0] ?? null) : null;

        return $traslado === null ? response('No se encuentran registros.', 404) : response()->view('imprimibles.tiquetes.trasladoArticulos', ['traslado' => $traslado]);
    }

    /** POST traslado_articulos_entregar: articulos[], sede, mensajero y observacion. */
    public function entregar(Request $request): Response
    {
        return $this->operar('entregar', 'camino', function () use ($request): string {
            $articulos = $this->articulos($request);
            $id = $this->traslados->entregar($articulos, $this->negocio(), $this->entero($request->post('sede')), $this->usuario(), $this->texto($request, 'mensajero'), $this->texto($request, 'observacion'));

            return "Entrega registrada: traslado N.º $id con ".TrasladoArticulosService::cuantos(count($articulos)).'. Falta que la otra sede confirme que llegaron. Imprima el comprobante para que firmen.';
        }, 'No se pudo registrar la entrega. No se guardó ningún cambio.');
    }

    /** POST traslado_articulos_recibir: traslado, articulos[] (los que llegaron) y nota (obligatoria si falta alguno). */
    public function recibir(Request $request): Response
    {
        return $this->operar('recibir', 'aqui', function () use ($request): string {
            $articulos = $this->articulos($request);
            $faltan = $this->traslados->recibir($this->entero($request->post('traslado')), $this->negocio(), $this->usuario(), $articulos, $this->texto($request, 'nota'));

            return ($articulos === [] ? 'Quedó anotado que no llegó ninguno.' : 'Recibió '.TrasladoArticulosService::cuantos(count($articulos)).'. Ya se '.(count($articulos) === 1 ? 'puede' : 'pueden').' vender en esta sede.')
                .($faltan === 0 ? '' : ' '.TrasladoArticulosService::cuantos($faltan).' sigue'.($faltan === 1 ? '' : 'n').' en camino, con su novedad.');
        }, 'No se pudo confirmar la recepción. No se guardó ningún cambio.');
    }

    /** POST traslado_articulos_anular: traslado y motivo. Lo que sigue en camino vuelve a la sede que entregó. */
    public function anular(Request $request): Response
    {
        return $this->operar('camino', 'historial', function () use ($request): string {
            $vuelven = $this->traslados->anular($this->entero($request->post('traslado')), $this->negocio(), $this->usuario(), $this->texto($request, 'motivo'));

            return TrasladoArticulosService::cuantos($vuelven).($vuelven === 1 ? ' vuelve a estar' : ' vuelven a estar').' en esta sede.';
        }, 'No se pudo anular la entrega. No se guardó ningún cambio.');
    }

    /** @param Closure(): string $operacion */
    private function operar(string $desde, string $listo, Closure $operacion, string $error): Response
    {
        try {
            $this->sesion->flash('ok', $operacion());
            $ver = $listo;
        } catch (QueryException $e) {
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, $error));
            $ver = $desde;
        }

        return Respuestas::redirigir('traslado_articulos?ver='.$ver);
    }

    /** @return list<int> */
    private function articulos(Request $request): array
    {
        return array_values(array_unique(array_filter(array_map($this->entero(...), (array) ($request->request->all()['articulos'] ?? [])))));
    }

    private function entero(mixed $valor): int
    {
        return is_scalar($valor) && ctype_digit((string) $valor) && strlen((string) $valor) < 10 ? (int) $valor : 0;
    }

    private function texto(Request $request, string $campo): string
    {
        $valor = $request->request->all()[$campo] ?? null;

        return is_scalar($valor) ? mb_substr(trim((string) $valor), 0, 200) : '';
    }

    private function negocio(): int
    {
        return (int) $this->sesion->get('negocioId');
    }

    private function usuario(): int
    {
        return (int) $this->sesion->get('usuarioId');
    }
}
