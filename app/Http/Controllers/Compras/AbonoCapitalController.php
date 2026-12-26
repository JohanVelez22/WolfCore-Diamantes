<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Compras\AbonoCapitalService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FIN-007 · Abono a capital en el mismo contrato: vista previa para Retroventas (donde se registra, guardar_retroventa),
 * lista de abonos de la sede, tiquete y anulación. Ficha: docs/modulos/4-retroventas.md.
 */
class AbonoCapitalController extends Controller
{
    private const PERMISO_ANULAR = 49;

    public function __construct(private AbonoCapitalService $abonos, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET abono_capital_previo?compra=&abono=&fecha= (AJAX): lo que se cobraría y cómo queda el contrato. Sin abono, lo que debe y los mínimos. */
    public function previo(Request $request): Response
    {
        $compra = AbonoCapitalService::pesosEnteros($request->query('compra'));
        $fecha = FechaOperacion::validar($request->query('fecha'), $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'));
        if ($compra < 1 || $compra > 2147483647 || $fecha === null) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Revise el contrato y la fecha.']);
        }
        try {
            if (! $request->query->has('abono')) {
                $deuda = $this->abonos->deuda($compra, (int) $this->sesion->get('negocioId'), $fecha);

                return Respuestas::json($deuda === null ? ['ok' => false, 'mensaje' => 'El contrato no existe en esta sede.'] : ['ok' => true] + (array) $deuda);
            }
            $calculo = $this->abonos->calcular($compra, (int) $this->sesion->get('negocioId'), $fecha, AbonoCapitalService::pesosEnteros($request->query('abono')));
        } catch (QueryException $e) {
            return Respuestas::json(['ok' => false, 'mensaje' => ErrorOperacion::mensaje($e, 'No se pudo calcular el abono.')]);
        }

        return Respuestas::json(['ok' => true] + (array) $calculo);
    }

    /** GET abonos_capital?contrato=: abonos de la sede (los del contrato si se da su número). */
    public function lista(Request $request): Response
    {
        if (! $this->abonos->mismoContrato()) {
            $this->sesion->flash('error', 'El abono a capital en el mismo contrato está apagado en Configuración.');

            return Respuestas::redirigir('dashboard');
        }
        $contrato = AbonoCapitalService::pesosEnteros($request->query('contrato'));
        $contrato = $contrato <= 2147483647 ? $contrato : 0;

        return response()->view('compras.abonos_capital.lista', [
            'tittle' => 'Abonos a capital',
            'linkActivo' => 13,
            'abonos' => $this->abonos->lista((int) $this->sesion->get('negocioId'), $contrato),
            'contrato' => $contrato,
            'puedeAnular' => $this->permisos->tiene(self::PERMISO_ANULAR),
            'sinMasScripts' => false,
        ]);
    }

    /** GET abono_capital_tiquete?id=: tiquete de 80 mm. */
    public function tiquete(Request $request): Response
    {
        $id = AbonoCapitalService::pesosEnteros($request->query('id'));
        $abono = $id <= 2147483647 ? $this->abonos->abono($id, (int) $this->sesion->get('negocioId')) : null;

        return $abono === null ? response('No se encuentran registros.', 404) : response()->view('imprimibles.tiquetes.abonoCapital', ['abono' => $abono]);
    }

    /** POST abono_capital_anular (49): id y motivo. Solo el último abono del contrato y sin renovaciones posteriores. */
    public function anular(Request $request): Response
    {
        $motivo = trim(is_scalar($request->request->get('motivo')) ? (string) $request->request->get('motivo') : '');
        if (mb_strlen($motivo) < 10) {
            $this->sesion->flash('error', 'Escriba el motivo (mínimo 10 caracteres).');

            return Respuestas::redirigir('abonos_capital');
        }
        try {
            DB::transaction(fn () => $this->abonos->anular((int) $request->request->get('id'), (int) $this->sesion->get('usuarioId'), (int) $this->sesion->get('negocioId'), mb_substr($motivo, 0, 200)));
            $this->sesion->flash('ok', 'Abono anulado: el contrato volvió a su capital anterior. Devuelva al cliente el valor del abono.');
        } catch (QueryException $e) {
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo anular el abono. No se guardó ningún cambio.'));
        }

        return Respuestas::redirigir('abonos_capital');
    }
}
