<?php

namespace App\Http\Controllers\Movimientos;

use App\Http\Controllers\Controller;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FIN-008 · Movimientos de Caja > Cuentas entre sedes: prórrogas pagadas en una sede distinta a la del contrato.
 * La sede que recibió la plata ve cuánto tiene que no es suyo; la sede del contrato ve quién se la tiene y confirma,
 * una o varias, cuando el mensajero se la entrega. Ficha: docs/modulos/4-cuentas-entre-sedes.md.
 */
class CuentasSedesController extends Controller
{
    private const RUTA = 'cuentas_sedes';

    public function __construct(private CuentasSedesService $cuentas, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET cuentas_sedes (150). */
    public function pantalla(): Response
    {
        if (! $this->cuentas->activo()) {
            $this->sesion->flash('error', 'Las cuentas por prórrogas entre sedes están apagadas en Configuración.');

            return Respuestas::redirigir('dashboard');
        }
        $negocio = (int) $this->sesion->get('negocioId');

        return response()->view('movimientos.cuentas_sedes.pantalla', [
            'tittle' => 'Cuentas entre sedes',
            'linkActivo' => CuentasSedesService::PERMISO_VER,
            'cobrar' => $this->cuentas->pendientes($negocio, 'dueno'),
            'entregar' => $this->cuentas->pendientes($negocio, 'recibe'),
            'historial' => $this->cuentas->historial($negocio),
            'negocioId' => $negocio,
            'puedeConfirmar' => $this->permisos->tiene(CuentasSedesService::PERMISO_CONFIRMAR),
            'fecha' => $this->sesion->get('fechaUsuario'),
            'fechaMin' => $this->sesion->get('fechaMin'),
            'fechaMax' => $this->sesion->get('fechaMax'),
            'sinMasScripts' => false,
        ]);
    }

    /** POST cuentas_sedes_confirmar (151): prorrogas[] y fechaEntrega (la valida ci.fecha_operacion). */
    public function confirmar(Request $request): Response
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn (mixed $id): int => is_scalar($id) && ctype_digit((string) $id) && strlen((string) $id) < 10 ? (int) $id : 0, (array) ($request->request->all()['prorrogas'] ?? [])))));
        if ($ids === []) {
            return $this->volver('error', 'Marque al menos una prórroga para confirmar.');
        }

        return $this->operar(function () use ($ids, $request): string {
            $total = $this->cuentas->confirmar($ids, (int) $this->sesion->get('negocioId'), (int) $this->sesion->get('usuarioId'), (string) $request->request->get('fechaEntrega'));

            return 'Confirmó que recibió $'.pesos($total).' de '.count($ids).' prórroga(s). Ya no se deben.';
        }, 'No se pudo confirmar la entrega. No se guardó ningún cambio.');
    }

    /** POST cuentas_sedes_deshacer (151): prorroga y motivo. */
    public function deshacer(Request $request): Response
    {
        $motivo = trim(is_scalar($request->request->get('motivo')) ? (string) $request->request->get('motivo') : '');
        if (mb_strlen($motivo) < 10) {
            return $this->volver('error', 'Escriba el motivo (mínimo 10 caracteres).');
        }

        return $this->operar(function () use ($request, $motivo): string {
            $valor = $this->cuentas->deshacer((int) $request->request->get('prorroga'), (int) $this->sesion->get('negocioId'), (int) $this->sesion->get('usuarioId'), mb_substr($motivo, 0, 200));

            return 'Se deshizo la confirmación: los $'.pesos($valor).' vuelven a quedar pendientes.';
        }, 'No se pudo deshacer la confirmación. No se guardó ningún cambio.');
    }

    /** @param Closure(): string $operacion */
    private function operar(Closure $operacion, string $error): Response
    {
        try {
            return $this->volver('ok', DB::transaction($operacion));
        } catch (QueryException $e) {
            report($e);

            return $this->volver('error', ErrorOperacion::mensaje($e, $error));
        }
    }

    private function volver(string $clave, string $mensaje): Response
    {
        $this->sesion->flash($clave, $mensaje);

        return Respuestas::redirigir(self::RUTA);
    }
}
