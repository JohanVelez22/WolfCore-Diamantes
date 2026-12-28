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
            'sedes' => $this->remates->sedes($negocio),
            'puedeConfirmar' => $this->permisos->tiene(CentroRematesService::PERMISO_CONFIRMAR),
            'puedeVarios' => $this->permisos->tiene(CentroRematesService::PERMISO_VARIOS),
        ]);
    }

    public function datos(): Response
    {
        return Respuestas::json($this->remates->datos($this->negocio(), $this->usuario(), $this->hoy()));
    }

    public function contrato(Request $request): Response
    {
        $contrato = $this->remates->contrato($this->entero($request->query('id')), $this->negocio(), $this->hoy());

        return $contrato === null ? Respuestas::json(['error' => 'No se encontró el contrato en esta sucursal.'], 404) : Respuestas::json($contrato);
    }

    public function preparar(): Response
    {
        return $this->operar(function (): array {
            $lote = $this->remates->preparar($this->negocio(), $this->usuario(), $this->hoy());

            return ['mensaje' => $lote === null ? 'Hoy no hay contratos que cumplan la regla para el remate.' : 'Lista al día. Revise las excepciones y después confirme.'];
        });
    }

    public function cancelar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $devueltos = $this->remates->cancelar($this->entero($request->post('lote')), $this->negocio(), $this->usuario());

            return ['mensaje' => "Preparación cancelada. $devueltos contratos volvieron a estar vigentes. Los aplazamientos y promesas se conservan."];
        });
    }

    /** POST: compras[], plantilla, fecha, observacion, sucursal, responsable y probar=1 para solo revisar. */
    public function aplazar(Request $request): Response
    {
        $compras = array_values(array_unique(array_filter(array_map($this->entero(...), (array) ($request->request->all()['compras'] ?? [])))));
        if (count($compras) > 1 && ! $this->permisos->tiene(CentroRematesService::PERMISO_VARIOS)) {
            return Respuestas::json(['error' => 'No tiene permiso para aplazar varios contratos a la vez.'], 403);
        } elseif (count($compras) > self::MAXIMO) {
            return Respuestas::json(['error' => 'Marque máximo '.self::MAXIMO.' contratos a la vez.'], 422);
        }
        $fecha = $this->texto($request, 'fecha');
        if ($fecha !== '' && ! $this->fechaValida($fecha)) {
            return Respuestas::json(['error' => 'La fecha no es válida.'], 422);
        }
        $probar = $this->texto($request, 'probar') === '1';

        return $this->operar(function () use ($request, $compras, $fecha, $probar): array {
            $filas = $this->remates->aplazar($compras, $this->negocio(), $this->usuario(), $this->hoy(), $this->texto($request, 'plantilla'), $fecha === '' ? null : $fecha, $this->texto($request, 'observacion', 300),
                $this->entero($request->post('sucursal')) ?: null, $this->texto($request, 'responsable', 80), $probar);
            $guardados = count(array_filter($filas, fn (object $f): bool => (bool) $f->guardado));

            return ['filas' => $filas, 'guardados' => $guardados, 'mensaje' => $guardados.($guardados === 1 ? ' contrato aplazado.' : ' contratos aplazados.')
                .($guardados === count($filas) ? '' : ' '.(count($filas) - $guardados).' no se pudieron aplazar: vea el motivo de cada uno.')];
        }, ! $probar);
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

    /** GET centro_remates_resumen?formato=: vuelve a evaluar todo. Sin formato, JSON con la huella para confirmar. */
    public function resumen(Request $request, DocumentosRemateService $documentos): Response
    {
        $resumen = $this->remates->paraConfirmar($this->negocio(), $this->hoy());

        return match ($request->query('formato')) {
            'pdf' => $documentos->resumenPdf($resumen, $this->negocio(), $this->hoy(), (string) $this->sesion->get('usuario')),
            'excel' => $documentos->resumenExcel($resumen, $this->hoy()),
            default => Respuestas::json($resumen),
        };
    }

    public function confirmar(Request $request): Response
    {
        return $this->operar(function () use ($request): array {
            $acta = $this->remates->confirmar($this->entero($request->post('lote')), $this->negocio(), $this->usuario(), $this->hoy(), $this->texto($request, 'huella', 40), $this->texto($request, 'observacion', 300));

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
