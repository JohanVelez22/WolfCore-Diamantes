<?php

namespace App\Http\Controllers\Imprimibles;

use App\Http\Controllers\Controller;
use App\Services\Imprimibles\TiquetesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Interfaz;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tiquetes POS en HTML (se imprimen solos al abrirse): factura, comprobante, historial de renovaciones, Zeta e
 * informe diario. Migrado de imprimibles/C_Imprimibles (Proyectodiamantes 3.9.0). Exigen sesión y un permiso
 * operativo (V-17); la factura y los comprobantes por id solo de los negocios permitidos al usuario. Sin
 * parámetros GET responden vacío, como el original.
 */
class TiquetesController extends Controller
{
    public function __construct(private SesionCi $sesion, private TiquetesService $tiquetes) {}

    /** GET facturaPOS?idFactura=&tipo= */
    public function factura(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        $idFactura = $request->query('idFactura');
        $factura = $this->tiquetes->factura($idFactura, $this->negociosPermitidos());
        if (empty($factura?->negocio)) {
            $this->sesion->flash('error', 'No se encuentran registros.');

            return response('');
        }

        return response()->view('imprimibles.tiquetes.factura', ['data' => [
            'factura' => $factura,
            'result' => $this->tiquetes->detallesFactura($idFactura),
            'tipo' => $request->query('tipo'),
            'pago' => $request->query('tipo') === 'PRORROGA' && Interfaz::nueva($request) ? $this->tiquetes->pagoRenovacion($idFactura) : null,
            'adelantos' => $request->query('tipo') === 'PRORROGA' ? $this->tiquetes->adelantos($idFactura) : [],
            'salidas' => $request->query('tipo') === 'PRORROGA' ? $this->tiquetes->salidasRemate($idFactura) : [],
        ]]);
    }

    /** GET comprobantePOS?idTipo=&tipo=&tico=&n=: renovación, retiro, salida de almacén o abono. */
    public function comprobante(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        $idTipo = $request->query('idTipo');
        $tipo = $request->query('tipo');
        $n = $request->query('n');
        $negocio = $this->negocioPermitido($n) ? (int) $n : (int) $this->sesion->get('negocioId');
        if (! ctype_digit((string) $idTipo)) {
            $tipo = '';
        }
        $comprobante = null;
        $detalles = null;
        if ($tipo == 'Renovación' || $tipo == 'PRORROGA') {
            $comprobante = $this->tiquetes->prorroga($idTipo, $request->query('tico'), $negocio);
            if ($comprobante !== null) {
                $detalles = $this->tiquetes->detallesProrroga($idTipo, $request->query('tico'), $negocio);
            }
        } elseif ($tipo == 'Retiro' || $tipo == 'Salida de Almacén') {
            $comprobante = $this->tiquetes->retiro($idTipo, $this->negociosPermitidos());
            if ($comprobante !== null) {
                $detalles = $this->tiquetes->detallesRetiro($idTipo);
            }
        } elseif ($tipo == 'Abono') {
            $comprobante = $this->tiquetes->abono($idTipo, $this->negociosPermitidos());
        }
        if ($comprobante === null) {
            return response('No se encuentran registros.');
        }

        return response()->view('imprimibles.tiquetes.comprobante', ['data' => [
            'comprobante' => $comprobante, 'tipo' => $tipo, 'result' => $detalles,
            'pago' => in_array($tipo, ['Renovación', 'PRORROGA'], true) && Interfaz::nueva($request) ? $this->tiquetes->pagoRenovacion(null, $idTipo, $request->query('tico'), $negocio) : null,
            'adelantos' => in_array($tipo, ['Renovación', 'PRORROGA'], true) ? $this->tiquetes->adelantos(null, $idTipo, $request->query('tico'), $negocio) : [],
            'salidas' => in_array($tipo, ['Renovación', 'PRORROGA'], true) ? $this->tiquetes->salidasRemate(null, $idTipo, $request->query('tico'), $negocio) : [],
        ]]);
    }

    /** GET historialPOS?compraId=: renovaciones de una compra del negocio de la sesión. */
    public function historial(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        $compraId = $request->query('compraId');
        $compra = $this->tiquetes->compra($compraId, (int) $this->sesion->get('negocioId'));
        $respuesta = response('');
        if ($compra !== null) {
            $respuesta = response()->view('imprimibles.tiquetes.historial', [
                'dataCompra' => $compra, 'prorrogas' => $this->tiquetes->prorrogas($compraId),
            ]);
        } else {
            $this->sesion->flash('error', 'No se encuentran registros.');
        }
        $this->sesion->flash('ok', 'Historial impreso.');

        return $respuesta;
    }

    /** GET zeta?fechaFacturas=&tipoFacturas=&estadoFacturas=(T|F): facturas del día por resolución. */
    public function zeta(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        $fecha = $request->query('fechaFacturas');
        $estado = self::estado($request->query('estadoFacturas'));
        $negocio = (int) $this->sesion->get('negocioId');
        $resoluciones = $this->tiquetes->resolucionesDelDia($fecha, $negocio, $request->query('tipoFacturas'), $estado);
        if ($resoluciones === []) {
            return response('No se encuentran registros para esta fecha.');
        }
        $facturas = [];
        foreach ($resoluciones as $fila) {
            $facturas[] = $this->tiquetes->facturasDelDia($fecha, $fila->id, $estado);
        }

        return response()->view('imprimibles.tiquetes.zetaDiario', [
            'fecha' => $fecha, 'negocio' => $this->tiquetes->negocio($negocio), 'resoluciones' => $resoluciones, 'facturas' => $facturas,
        ]);
    }

    /**
     * GET comprobante_ventas?fechaFacturas=&tipoFacturas=&estadoFacturas=: totales del día por resolución (las de
     * venta agrupadas por oro / electrodomésticos). Con anuladas no imprime. Una resolución de venta sin líneas deja
     * "Sin Datos para Imprimir" antes del tiquete, como el echo del modelo original.
     */
    public function diario(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        $fecha = $request->query('fechaFacturas');
        $estado = self::estado($request->query('estadoFacturas'));
        if ($estado == 'FALSE') {
            return response('Estado anulados genera sumas en cero.');
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $resoluciones = $this->tiquetes->resolucionesDelDia($fecha, $negocio, $request->query('tipoFacturas'), $estado);
        $antes = '';
        $respuesta = null;
        if ($resoluciones !== []) {
            $facturas = [];
            foreach ($resoluciones as $fila) {
                if ($fila->rt == 'S') {
                    $suma = $this->tiquetes->sumaDelDia($fecha, $fila->id, $estado);
                } else {
                    $suma = $this->tiquetes->sumaAgrupadaDelDia($fecha, $fila->id, $estado);
                    if ($suma === []) {
                        $antes .= 'Sin Datos para Imprimir';
                    }
                }
                $facturas[] = $suma === [] ? null : $suma;
            }
            $html = view('imprimibles.tiquetes.diario', [
                'fecha' => $fecha, 'negocio' => $this->tiquetes->negocio($negocio), 'resoluciones' => $resoluciones, 'facturas' => $facturas,
            ])->render();
            $respuesta = response($antes.$html);
        } else {
            $this->sesion->flash('error', 'No se encuentran registros para esta fecha.');
            $respuesta = response('');
        }
        $this->sesion->flash('ok', 'Comprobante impreso.');

        return $respuesta;
    }

    /** T → 'TRUE', F → 'FALSE'; cualquier otro valor pasa igual. */
    private static function estado(mixed $estado): mixed
    {
        return match ($estado) {
            'T' => 'TRUE',
            'F' => 'FALSE',
            default => $estado,
        };
    }

    /** Verificar::negocioPermitido(): el negocio de la sesión o uno de su lista 'negocios'. */
    private function negocioPermitido(mixed $negocio): bool
    {
        if (! is_numeric($negocio) || (int) $negocio <= 0) {
            return false;
        }

        return (int) $this->sesion->get('negocioId') === (int) $negocio
            || array_key_exists((int) $negocio, (array) $this->sesion->get('negocios', []));
    }

    /**
     * negociosPermitidos(): el de la sesión y los de su lista 'negocios'.
     *
     * @return list<int>
     */
    private function negociosPermitidos(): array
    {
        $ids = [(int) $this->sesion->get('negocioId')];
        foreach (array_keys((array) $this->sesion->get('negocios', [])) as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
