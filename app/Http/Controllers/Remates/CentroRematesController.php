<?php

namespace App\Http\Controllers\Remates;

use App\Http\Controllers\Controller;
use App\Services\Remates\CentroRematesService;
use App\Services\Remates\DocumentosRemateService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-011 · Remates › Preparar remate (160; no existe en CodeIgniter): revisar, aplazar las excepciones y confirmar en una
 * sola pantalla. Las acciones responden JSON; la confirmación exige el permiso 168 y aplazar varios, el 169.
 * Ficha: docs/modulos/4-centro-remates.md.
 */
class CentroRematesController extends Controller
{
    use DatosDeRemates;

    /** Contratos que se pueden aplazar de una vez. */
    private const MAXIMO = 1000;

    public function __construct(private CentroRematesService $remates, private SesionCi $sesion, private Permisos $permisos) {}

    /** Remates › Pendientes de revisión (163): la misma pantalla, filtrada por lo que falta resolver. */
    public function pendientes(): Response
    {
        return $this->pantalla(163, 'PENDIENTES');
    }

    public function pantalla(int $menu = CentroRematesService::PERMISO, string $filtro = ''): Response
    {
        if (! $this->remates->disponible()) {
            return $this->sinActualizar();
        }
        $negocio = $this->negocio();

        return response()->view('remates.centro', [
            'tittle' => 'Centro de Remates',
            'linkActivo' => $menu,
            'filtro' => $filtro,
            'sinMasScripts' => false,
            'datos' => $this->remates->datos($negocio, $this->usuario(), $this->hoy()),
            'plantillas' => $this->remates->plantillas(),
            'sede' => (string) ConsultaCi::fila('SELECT dipei.fn_sede_nombre(?) AS sede', [$negocio])?->sede,
            'cambiaSede' => $this->sesion->get('admin') === 't' || (bool) $this->sesion->get('cajeroInvitado'),
            'sedes' => $this->remates->sedes($negocio),
            'enlaces' => ['mayores' => $this->permisos->tiene(32) ? 'vencidos_compras_mayores' : null, 'vehiculos' => $this->permisos->tiene(33) ? 'vencidos_compras_vehiculos' : null],
            'puedeConfirmar' => $this->permisos->tiene(CentroRematesService::PERMISO_CONFIRMAR),
            'puedeVarios' => $this->permisos->tiene(CentroRematesService::PERMISO_VARIOS),
        ]);
    }

    /** GET ?fecha=: con otra fecha de evaluación solo se consulta. ?pagos=1: solo la marca que dice si alguien pagó mientras se prepara. */
    public function datos(Request $request): Response
    {
        if ($request->query('pagos') === '1') {
            return Respuestas::json(['pagos' => $this->remates->pagos($this->negocio())]);
        }
        $fecha = (string) $request->query('fecha');

        return Respuestas::json($this->remates->datos($this->negocio(), $this->usuario(), $this->hoy(), $this->fechaValida($fecha) ? $fecha : null));
    }

    public function contrato(Request $request): Response
    {
        $contrato = $this->remates->contrato($this->entero($request->query('id')), $this->negocio(), $this->hoy());

        return $contrato === null ? Respuestas::json(['error' => 'No se encontró el contrato en esta sucursal.'], 404) : Respuestas::json($contrato);
    }

    /** POST: fecha de evaluación, hoy o anterior. */
    public function preparar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $fecha = $this->texto($request, 'fecha');
            $lote = $this->remates->preparar($this->negocio(), $this->usuario(), $this->hoy(), $this->fechaValida($fecha) ? $fecha : $this->hoy());

            return ['mensaje' => $lote === null ? 'No hay candidatos para el remate con esa fecha.' : 'Lista al día. Marque lo que se remata y aplace las excepciones.'];
        });
    }

    public function cancelar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $devueltos = $this->remates->cancelar($this->entero($request->post('lote')), $this->negocio(), $this->usuario());

            return ['mensaje' => "Preparación cancelada. $devueltos contratos volvieron a estar vigentes. Los aplazamientos y promesas se conservan."];
        });
    }

    /** POST: compras[], plantilla, fecha, observacion y sucursal. Sin permiso de gerencia queda propuesto, por autorizar. */
    public function aplazar(Request $request): Response
    {
        $compras = $this->enteros($request, 'compras');
        if (count($compras) > 1 && ! $this->permisos->tiene(CentroRematesService::PERMISO_VARIOS)) {
            return Respuestas::json(['error' => 'No tiene permiso para aplazar varios contratos a la vez.'], 403);
        } elseif (count($compras) > self::MAXIMO) {
            return Respuestas::json(['error' => 'Marque máximo '.self::MAXIMO.' contratos a la vez.'], 422);
        }
        $fecha = $this->texto($request, 'fecha');
        if ($fecha !== '' && ! $this->fechaValida($fecha)) {
            return Respuestas::json(['error' => 'La fecha no es válida.'], 422);
        }

        return $this->operar(function () use ($request, $compras, $fecha): array {
            $filas = $this->remates->aplazar($compras, $this->negocio(), $this->usuario(), $this->hoy(), $this->texto($request, 'plantilla'), $fecha === '' ? null : $fecha, $this->texto($request, 'observacion', 300), $this->entero($request->post('sucursal')) ?: null);
            $guardados = count(array_filter($filas, fn (object $f): bool => (bool) $f->guardado));

            $hecho = $this->permisos->tiene(CentroRematesService::PERMISO_CONFIRMAR) ? ($guardados === 1 ? ' contrato aplazado.' : ' contratos aplazados.') : ($guardados === 1 ? ' aplazamiento registrado. Falta' : ' aplazamientos registrados. Falta').' que la gerencia lo autorice.';

            return ['filas' => $filas, 'guardados' => $guardados, 'mensaje' => $guardados.$hecho
                .($guardados === count($filas) ? '' : ' '.(count($filas) - $guardados).' no se pudieron aplazar: vea el motivo de cada uno.')];
        });
    }

    /** POST: aplazamientos[], aprueba=1|0 y nota. Solo gerencia (la base lo vuelve a comprobar). */
    public function autorizar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $aprueba = $this->texto($request, 'aprueba') === '1';
            $hechos = $this->remates->autorizar($this->enteros($request, 'aplazamientos'), $this->negocio(), $this->usuario(), $aprueba, $this->texto($request, 'nota', 250));

            return ['mensaje' => $hechos.($hechos === 1 ? ' aplazamiento ' : ' aplazamientos ').($aprueba ? 'autorizados.' : 'no autorizados. Los contratos se vuelven a evaluar.')];
        });
    }

    /** POST: compra y nota. Cierra el aplazamiento (o la decisión anterior) y el contrato se vuelve a evaluar. */
    public function incluir(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $this->remates->incluir($this->entero($request->post('compra')), $this->negocio(), $this->usuario(), $this->hoy(), $this->texto($request, 'nota', 300));

            return ['mensaje' => 'Aplazamiento cerrado. El contrato se volvió a evaluar.'];
        });
    }

    public function borrador(Request $request): Response
    {
        $datos = json_decode($this->texto($request, 'datos', 50000), true);

        return $this->operar(fn (): array => ['guardado' => $this->remates->guardarBorrador($this->entero($request->post('lote')), $this->negocio(), $this->usuario(), is_array($datos) ? $datos : [])], false);
    }

    /** POST: compras[] marcadas y formato (pdf, excel o vacío = JSON con la huella para confirmar). Vuelve a evaluar todo; no registra nada. */
    public function resumen(Request $request, DocumentosRemateService $documentos): Response
    {
        $resumen = $this->remates->paraConfirmar($this->negocio(), $this->hoy(), $this->enteros($request, 'compras'));

        return match ($this->texto($request, 'formato')) {
            'pdf' => $documentos->resumenPdf($resumen, $this->negocio(), $this->hoy(), (string) $this->sesion->get('usuario')),
            'excel' => $documentos->resumenExcel($resumen, $this->hoy()),
            default => Respuestas::json($resumen),
        };
    }

    /** POST: lote, compras[], huella y observacion. */
    public function confirmar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $acta = $this->remates->confirmar($this->entero($request->post('lote')), $this->negocio(), $this->usuario(), $this->hoy(), $this->enteros($request, 'compras'), $this->texto($request, 'huella', 40), $this->texto($request, 'observacion', 300));

            return ['acta' => $acta, 'mensaje' => 'Remate confirmado.'];
        });
    }

    /**
     * Corre la operación y responde con el estado nuevo de la pantalla, para que nadie decida sobre datos viejos.
     *
     * @param  Closure(): array<string, mixed>  $operacion
     */
    private function operar(Closure $operacion, bool $conDatos = true): Response
    {
        try {
            $salida = $operacion();
        } catch (QueryException $e) {
            $mensaje = $this->rechazo($e);

            return Respuestas::json(['error' => $mensaje ?? 'No se pudo completar. No se registró ningún cambio.'], $mensaje === null ? 500 : 422);
        }

        return Respuestas::json($salida + ($conDatos ? ['datos' => $this->remates->datos($this->negocio(), $this->usuario(), $this->hoy())] : []));
    }
}
