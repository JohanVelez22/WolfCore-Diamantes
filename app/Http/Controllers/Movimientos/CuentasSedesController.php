<?php

namespace App\Http\Controllers\Movimientos;

use App\Http\Controllers\Controller;
use App\Services\Compras\AbonoCapitalService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FIN-008 y 009 · Movimientos de Caja > Dinero entre sucursales: prórrogas pagadas en una sede distinta a la del
 * contrato. La sede que cobró registra la entrega al mensajero; la del contrato cuenta la plata y confirma, o reporta que
 * llegó menos. Cada sede solo hace su parte. Ficha: docs/modulos/4-cuentas-entre-sedes.md.
 */
class CuentasSedesController extends Controller
{
    private const SECCIONES = ['entregar', 'recibir', 'transito', 'diferencias', 'banco', 'conciliadas', 'historial', 'reporte'];

    public function __construct(private CuentasSedesService $cuentas, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET cuentas_sedes?ver= (150; el reporte, 152). Sin sección abre la que tenga algo por hacer. */
    public function pantalla(Request $request): Response
    {
        if (! $this->cuentas->activo() || ! $this->cuentas->conTraslados()) {
            $this->sesion->flash('error', $this->cuentas->activo()
                ? 'Falta actualizar la base: aplique otra vez database/sql/2026-12_prorrogas_entre_sedes.sql.'
                : 'El dinero entre sucursales está apagado en Configuración.');

            return Respuestas::redirigir('dashboard');
        }
        $negocio = $this->negocio();
        $resumen = $this->cuentas->resumen($negocio);
        $verReporte = $this->permisos->tiene(CuentasSedesService::PERMISO_REPORTE);
        $ver = $request->query('ver');
        if (! in_array($ver, self::SECCIONES, true) || ($ver === 'reporte' && ! $verReporte)) {
            $ver = $resumen['entregar'] === [] && ($resumen['llega'] !== [] || $resumen['cobrar'] !== []) ? 'recibir' : 'entregar';
        }
        $datos = [
            'tittle' => 'Dinero entre sucursales',
            'linkActivo' => CuentasSedesService::PERMISO_VER,
            'ver' => $ver,
            'resumen' => $resumen,
            'verReporte' => $verReporte,
            'esAdmin' => $this->esAdmin(),
            'negocioId' => $negocio,
            'puedeOperar' => $this->permisos->tiene(CuentasSedesService::PERMISO_CONFIRMAR),
            'fecha' => $this->sesion->get('fechaUsuario'),
            'fechaMin' => $this->sesion->get('fechaMin'),
            'fechaMax' => $this->sesion->get('fechaMax'),
            'sinMasScripts' => false,
        ];

        return response()->view('movimientos.cuentas_sedes.pantalla', $datos + match ($ver) {
            'entregar' => ['prorrogas' => $this->cuentas->pendientes($negocio, 'recibe')],
            'recibir' => ['prorrogas' => $this->cuentas->pendientes($negocio, 'dueno'),
                'traslados' => array_values(array_filter($this->cuentas->traslados($negocio, ['TRANSITO']), fn ($t) => (int) $t->dueno_id === $negocio))],
            'transito' => ['traslados' => $this->cuentas->traslados($negocio, ['TRANSITO'])],
            'conciliadas' => ['traslados' => $this->cuentas->traslados($negocio, ['CONCILIADO'])],
            'diferencias' => ['traslados' => $this->cuentas->traslados($negocio, ['DIFERENCIA'])],
            'historial' => ['traslados' => $this->cuentas->traslados($negocio)],
            'banco' => $this->fechas($request) + ['pagos' => $this->cuentas->porBanco($negocio, ...array_values($this->fechas($request)))],
            'reporte' => $this->reporte($request),
        });
    }

    /** GET traslado_comprobante?id=: tiquete de 80 mm. */
    public function comprobante(Request $request): Response
    {
        $id = AbonoCapitalService::pesosEnteros($request->query('id'));
        $traslado = $id > 0 && $id <= 2147483647 && $this->cuentas->conTraslados() ? ($this->cuentas->traslados($this->negocio(), [], $id)[0] ?? null) : null;

        return $traslado === null ? response('No se encuentran registros.', 404) : response()->view('imprimibles.tiquetes.trasladoSede', ['traslado' => $traslado]);
    }

    /** POST traslado_entregar (151): prorrogas[], mensajero, observacion y fechaTraslado (la valida ci.fecha_operacion). */
    public function entregar(Request $request): Response
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn (mixed $id): int => is_scalar($id) && ctype_digit((string) $id) && strlen((string) $id) < 10 ? (int) $id : 0, (array) ($request->request->all()['prorrogas'] ?? [])))));
        if ($ids === []) {
            return $this->volver('entregar', 'error', 'Marque al menos una prórroga para entregar.');
        }

        return $this->operar('entregar', 'transito', function () use ($ids, $request): string {
            $id = $this->cuentas->entregar($ids, $this->negocio(), $this->usuario(), $this->texto($request, 'fechaTraslado'), $this->texto($request, 'mensajero'), $this->texto($request, 'observacion'));

            return "Entrega registrada. Traslado N.º $id en tránsito: falta que la otra sucursal confirme.";
        }, 'No se pudo registrar la entrega. No se guardó ningún cambio.');
    }

    /** POST traslado_recibir (151): traslado, contado (lo que llegó), nota (obligatoria si falta) y fechaTraslado. */
    public function recibir(Request $request): Response
    {
        // Miles con punto o con coma (así los escriben las demás pantallas); "150,50" se rechaza en vez de leerse como 15.050
        $escrito = preg_replace('/[\s$]/', '', $this->texto($request, 'contado'));
        $contado = str_replace(['.', ','], '', $escrito);
        if (! preg_match('/^(\d+|\d{1,3}([.,]\d{3})+)$/', $escrito) || strlen($contado) > 12) {
            return $this->volver('recibir', 'error', 'Escriba cuánto dinero contó, en pesos y sin decimales. Por ejemplo: 150.000.');
        }

        return $this->operar('recibir', 'historial', function () use ($request, $contado): string {
            $estado = $this->cuentas->recibir($this->traslado($request), $this->negocio(), $this->usuario(), $this->texto($request, 'fechaTraslado'), (int) $contado, $this->texto($request, 'nota'));

            return $estado === 'CONCILIADO' ? 'Confirmó que recibió $'.pesos((float) $contado).'. Las dos sucursales quedaron a paz y salvo.'
                : 'Registró que recibió $'.pesos((float) $contado).'. Lo que falta queda como diferencia por revisar.';
        }, 'No se pudo confirmar la recepción. No se guardó ningún cambio.');
    }

    /** POST traslado_completar (151): traslado, nota y fechaTraslado. Llegó todo lo que faltaba. */
    public function completar(Request $request): Response
    {
        return $this->operar('diferencias', 'historial', fn (): string => 'Recibió los $'.pesos($this->cuentas->completar($this->traslado($request), $this->negocio(), $this->usuario(),
            $this->texto($request, 'fechaTraslado'), $this->texto($request, 'nota'))).' que faltaban. El traslado quedó conciliado.', 'No se pudo cerrar la diferencia. No se guardó ningún cambio.');
    }

    /** POST traslado_resolver (administrador): traslado, responsable y motivo. Cierra la diferencia sin mover plata (WCD-FIN-012). */
    public function resolver(Request $request): Response
    {
        if (! $this->esAdmin()) {
            return $this->volver('diferencias', 'error', 'Solo un administrador puede cerrar una diferencia.');
        }
        $motivo = $this->texto($request, 'motivo');
        if (mb_strlen($motivo) < 10) {
            return $this->volver('diferencias', 'error', 'Explique la decisión (mínimo 10 caracteres).');
        }

        return $this->operar('diferencias', 'historial', fn (): string => 'Diferencia de $'.pesos($this->cuentas->resolver($this->traslado($request), $this->usuario(),
            $this->texto($request, 'responsable'), $motivo)).' cerrada. No se le cobró a nadie ni se movió dinero de las cajas.', 'No se pudo cerrar la diferencia. No se guardó ningún cambio.');
    }

    /** POST traslado_deshacer (151): traslado y motivo. La que entregó anula la entrega; la que recibió, su confirmación. */
    public function deshacer(Request $request): Response
    {
        $motivo = $this->texto($request, 'motivo');
        if (mb_strlen($motivo) < 10) {
            return $this->volver('historial', 'error', 'Escriba el motivo (mínimo 10 caracteres).');
        }

        return $this->operar('historial', 'historial', fn (): string => $this->cuentas->deshacer($this->traslado($request), $this->negocio(), $this->usuario(), $motivo) === 'DEVUELTO'
            ? 'Entrega anulada: la plata vuelve a estar en esta sucursal, por entregar.'
            : 'Confirmación anulada: el traslado vuelve a quedar en tránsito.', 'No se pudo corregir el traslado. No se guardó ningún cambio.');
    }

    /** Rango pedido en la dirección; si falta o no es válido, los últimos 30 días. @return array{desde: string, hasta: string} */
    private function fechas(Request $request): array
    {
        $dia = function (string $campo, string $defecto) use ($request): string {
            $valor = $request->query($campo);
            $fecha = is_string($valor) ? DateTimeImmutable::createFromFormat('!Y-m-d', $valor) : false;

            return $fecha && $fecha->format('Y-m-d') === $valor ? $valor : $defecto;
        };
        $hasta = $dia('hasta', date('Y-m-d'));

        return ['desde' => $dia('desde', date('Y-m-d', (int) strtotime("$hasta -30 days"))), 'hasta' => $hasta];
    }

    /** @return array<string, mixed> */
    private function reporte(Request $request): array
    {
        ['desde' => $desde, 'hasta' => $hasta] = $this->fechas($request);
        $consolidado = $this->cuentas->consolidado();
        $sede = AbonoCapitalService::pesosEnteros($request->query('sucursal'));
        $elegida = array_values(array_filter($consolidado, fn ($f) => (int) $f->id === $sede))[0] ?? null;

        return ['demorados' => $this->cuentas->demorados(0), 'consolidado' => $consolidado, 'empleados' => $this->cuentas->porEmpleado($desde, $hasta), 'desde' => $desde, 'hasta' => $hasta, 'elegida' => $elegida,
            'pagos' => $this->cuentas->porBanco($elegida ? $sede : null, $desde, $hasta),
            'prorrogas' => $elegida ? array_merge($this->cuentas->pendientes($sede, 'recibe'), $this->cuentas->pendientes($sede, 'dueno')) : [],
            'traslados' => $elegida ? $this->cuentas->traslados($sede, ['TRANSITO', 'DIFERENCIA']) : []];
    }

    /** @param Closure(): string $operacion */
    private function operar(string $desde, string $listo, Closure $operacion, string $error): Response
    {
        try {
            return $this->volver($listo, 'ok', DB::transaction($operacion));
        } catch (QueryException $e) {
            report($e);

            return $this->volver($desde, 'error', ErrorOperacion::mensaje($e, $error));
        }
    }

    private function volver(string $ver, string $clave, string $mensaje): Response
    {
        $this->sesion->flash($clave, $mensaje);

        return Respuestas::redirigir('cuentas_sedes?ver='.$ver);
    }

    private function negocio(): int
    {
        return (int) $this->sesion->get('negocioId');
    }

    private function esAdmin(): bool
    {
        return $this->sesion->get('admin') === 't';
    }

    private function usuario(): int
    {
        return (int) $this->sesion->get('usuarioId');
    }

    private function traslado(Request $request): int
    {
        $id = $this->texto($request, 'traslado');

        return ctype_digit($id) && strlen($id) < 10 ? (int) $id : 0;
    }

    private function texto(Request $request, string $campo): string
    {
        $valor = $request->request->all()[$campo] ?? null;

        return is_scalar($valor) ? mb_substr(trim((string) $valor), 0, 200) : '';
    }
}
