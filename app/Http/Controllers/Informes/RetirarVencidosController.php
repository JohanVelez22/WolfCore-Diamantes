<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Compras\ComprasService;
use App\Services\Informes\RematesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vencidos › Retirar vencidos: pantallas (38 normales con la decisión de remate, 61 mayores, 62 vehículos), consulta
 * AJAX de los contratos en remate y "Dar prórroga" de un contrato. Migrado de informes/C_RetirarComprasVencidas
 * (Proyectodiamantes 3.9.0). Los permisos de las pantallas y de la prórroga los exigen los middleware de la ruta; la
 * consulta exige el de la pantalla del tipo que pide.
 */
class RetirarVencidosController extends Controller
{
    /** Permisos de la consulta según el tipo de la pantalla (otro tipo: 1). */
    private const PERMISOS_CONSULTA = [1 => [29, 38], 3 => [61], 4 => [62]];

    public function __construct(private SesionCi $sesion, private RematesService $remates) {}

    /** retirar_vencidos: contratos normales en remate a la fecha (POST fechaRetiros; vacía o mal escrita, hoy). */
    public function vigentes(Request $request): Response
    {
        $fechaReal = $request->request->get('fechaRetiros');
        $fechaEnviar = date('Y-m-d');
        $fechaConsulta = null;
        if ($fechaReal != '') {
            try {
                $fechaEnviar = ComprasService::fecha($fechaReal);
                $fechaConsulta = $fechaEnviar;
            } catch (InvalidArgumentException) {
                $this->sesion->flash('error', 'La fecha no es válida; se muestra la de hoy.');
            }
        }

        return response()->view('informes.vencidos.retirar', [
            'tittle' => 'Retirar Compras Vencidas Vigentes',
            'comprasVencidas' => $this->remates->comprasVencidas(1, $this->sesion->get('negocioId'), $fechaConsulta),
            'linkActivo' => 38,
            'tipoCompra' => 1,
            'fecha' => $fechaEnviar,
            'cardColor' => 'primary',
            'ruta' => 'consulta_compras',
            'conDatatables' => true,
            'remateDecisiones' => true,
            'sinMasScripts' => false,
        ]);
    }

    public function mayores(): Response
    {
        return response()->view('informes.vencidos.retirar', ['tittle' => 'Retirar Compras Vencidas Mayores', 'linkActivo' => 67, 'tipoCompra' => 3,
            'cardColor' => 'info', 'ruta' => 'consulta_compras_mayores', 'sinMasScripts' => false]);
    }

    public function vehiculos(): Response
    {
        return response()->view('informes.vencidos.retirar', ['tittle' => 'Retirar Compras Vencidas Vehículos', 'linkActivo' => 68, 'tipoCompra' => 4,
            'cardColor' => 'primary', 'ruta' => 'consulta_compras_vehiculos', 'sinMasScripts' => false]);
    }

    /** AJAX getComprasVencidas: contratos en estado 8 del tipo (POST tipoRetiros) a la fecha fechaRetiros (o hoy). */
    public function consultar(Request $request, Permisos $permisos): Response
    {
        $tipoCompra = (int) $request->request->get('tipoRetiros');
        if (! isset(self::PERMISOS_CONSULTA[$tipoCompra])) {
            $tipoCompra = 1;
        }
        if (! array_filter(self::PERMISOS_CONSULTA[$tipoCompra], fn (int $permiso): bool => $permisos->tiene($permiso))) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $fechaReal = $request->request->get('fechaRetiros');
        $fechaConsulta = null;
        if ($fechaReal != '') {
            try {
                $fechaConsulta = ComprasService::fecha($fechaReal);
            } catch (InvalidArgumentException) {
                return self::texto(['error' => 'La fecha no es válida.']);
            }
        }

        return self::texto($this->remates->comprasVencidas($tipoCompra, $this->sesion->get('negocioId'), $fechaConsulta));
    }

    /**
     * AJAX "Dar prórroga" (.../actualizarEstadoCompra/<número>): el contrato normal en remate vuelve a vigente con la
     * observación y, si hay lote abierto, queda la decisión APLAZAR de origen PRORROGA. Todo o nada.
     * Solo por POST, con la protección de formularios (WCD-SEC-012).
     */
    public function prorroga(Request $request, string $numero): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return self::texto(false)->setStatusCode(405);
        }
        $observacion = $request->request->get('observacion');
        $negocio = $this->sesion->get('negocioId');
        $usuario = $this->sesion->get('usuarioId');
        $compra = $this->remates->compraEnRemate((int) $numero, $negocio, 1);
        if (! $compra) {
            return self::texto(false);
        }
        DB::beginTransaction();
        $correcto = true;
        if ($lote = $this->remates->loteActual($negocio, 1, $usuario)) {
            $motivo = trim((string) $observacion);
            $correcto = is_int($this->remates->decidir($lote, [(int) $compra->compra_id], 'APLAZAR', 'Prórroga'.($motivo !== '' ? ': '.mb_substr($motivo, 0, 280) : ''),
                null, $usuario, $negocio, 'PRORROGA'));
        }
        $resultado = $this->remates->devolverAVigente((int) $compra->compra_id, $negocio, $observacion);
        $correcto ? DB::commit() : DB::rollBack();

        return self::texto($resultado);
    }

    /** die(json_encode()) de CodeIgniter: JSON como texto HTML. */
    private static function texto(mixed $datos): Response
    {
        return response((string) json_encode($datos), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
