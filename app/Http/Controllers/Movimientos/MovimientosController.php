<?php

namespace App\Http\Controllers\Movimientos;

use App\Http\Controllers\Controller;
use App\Services\Clientes\ClientesService;
use App\Services\Movimientos\MovimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Movimientos de caja (WCD-FEAT-038): movimientos/C_Ingresos, C_Egresos, C_Movimientos y
 * C_GuardarMovimientos de Proyectodiamantes 3.9.0. Ficha: docs/modulos/4-movimientos.md.
 */
class MovimientosController extends Controller
{
    public function __construct(private MovimientosService $movimientos, private ClientesService $clientes, private SesionCi $sesion) {}

    /** GET ingresos (permiso 26): ingreso de caja de compras (tipo 1). */
    public function ingresos(): Response
    {
        return $this->formulario('movimientos.ingresos', 'Ingresos', 1, 26);
    }

    /** GET egresos (permiso 27). */
    public function egresos(): Response
    {
        return $this->formulario('movimientos.egresos', 'Egresos', -1, 27);
    }

    /** GET movimientos_m (permiso 28): ingresos y egresos de mayores (tipo de compra 3). */
    public function mayores(): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');

        return response()->view('movimientos.movimientos_m', [
            'tittle' => 'Movimientos M',
            'numeroIngreso' => $this->movimientos->siguienteNumero(1, $negocio, 3),
            'numeroEgreso' => $this->movimientos->siguienteNumero(-1, $negocio, 3),
            'estados' => $this->clientes->estados(),
            'ciudades' => $this->clientes->ciudades(),
            'tipoCompra' => 3,
            'linkActivo' => 28,
            'consultasClientes' => true,
            'sinMasScripts' => false,
        ]);
    }

    private function formulario(string $vista, string $titulo, int $signo, int $permiso): Response
    {
        return response()->view($vista, [
            'tittle' => $titulo,
            'numero_movimiento' => $this->movimientos->siguienteNumero($signo, (int) $this->sesion->get('negocioId'), 1),
            'movimientos' => $this->movimientos->tiposMovimiento($signo),
            'estados' => $this->clientes->estados(),
            'ciudades' => $this->clientes->ciudades(),
            'tipoMovimiento' => $signo,
            'tipoCompra' => 1,
            'linkActivo' => $permiso,
            'consultasClientes' => true,
            'sinMasScripts' => false,
        ]);
    }

    /** POST AJAX obtener_movimientos (movimiento_id = signo): conceptos del signo. */
    public function conceptos(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }

        return response((string) json_encode($this->movimientos->conceptos((int) $request->post('movimiento_id'))));
    }

    /** AJAX obtener_negocios_* / obtener_*_mi_negocio: negocios activos. */
    public function negocios(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('');
        }

        return response((string) json_encode($this->movimientos->negociosActivos()));
    }

    /**
     * POST guardar_movimientos (permisos 26, 27 o 28; fecha validada por ci.fecha_operacion): crea o actualiza el
     * tercero y registra el movimiento con dipei.fn_movimiento_nuevo en una transacción; abre el comprobante.
     */
    public function guardar(Request $request): Response
    {
        $post = $request->request;
        $ruta = self::rutaInterna($post->get('ruta'));
        if ($post->count() === 0) {
            return Respuestas::redirigir('');
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = (string) $post->get('Fecha_Movimiento');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && ($cerrado = $this->movimientos->cierreDesde($negocio, $fecha))) {
            $this->sesion->flash('error', 'La caja del '.$cerrado.' ya está cerrada: no se pueden registrar movimientos con fecha '.$fecha.'. Un administrador debe reabrir el cierre.');

            return Respuestas::redirigir($ruta);
        }
        $valor = str_replace(['.', ',', ' '], '', (string) $post->get('Valor_Movimiento'));
        if (! ctype_digit($valor) || (int) $valor <= 0) {
            $this->sesion->flash('error', 'El valor del movimiento debe ser un número entero mayor que cero.');

            return Respuestas::redirigir($ruta);
        }
        $concepto = $post->get('Concepto_Movimiento');
        $contraparte = empty($post->get('conceptoNegocios')) ? null : $post->get('conceptoNegocios');
        $persona = empty($post->get('idCliente')) ? 0 : $post->get('idCliente');
        $datosPersona = [
            'persona_cedula' => $post->get('Cedula_Cliente'),
            'persona_nombre' => strtoupper((string) $post->get('Nombres_Cliente')),
            'persona_apellido' => strtoupper((string) $post->get('Apellidos_Cliente')),
            'fk_ciudad' => $post->get('Municipio_Cliente'),
            'persona_direccion' => strtoupper(empty($post->get('Direccion_Cliente')) ? '' : (string) $post->get('Direccion_Cliente')),
            'persona_telefono' => empty($post->get('Telefono_Cliente')) ? '' : $post->get('Telefono_Cliente'),
            'persona_email' => empty($post->get('Email_Cliente')) ? '' : $post->get('Email_Cliente'),
            'documento_tipo' => empty($post->get('tipo_documento')) ? 1 : $post->get('tipo_documento'),
        ];
        DB::beginTransaction();
        try {
            $grupo = null;
            if (in_array((int) $concepto, [127, 128, 129, 130], true) && ! empty($contraparte)) {
                $grupo = $this->movimientos->grupoAbierto($negocio, $contraparte);
                if ((int) $concepto === 128 && empty($grupo)) {
                    $grupo = $this->movimientos->grupoNuevo();
                }
            }
            if (! empty($persona) && $persona > 0) {
                $this->movimientos->actualizarPersona($persona, $datosPersona);
            } else {
                $ids = $this->movimientos->personasPorDocumento($post->get('Cedula_Cliente'));
                $persona = $ids !== [] ? end($ids) : $this->movimientos->crearPersona($datosPersona);
            }
            $movimiento = $this->movimientos->crearMovimiento($negocio, $post->get('Tipo_Compra'), (int) $this->sesion->get('usuarioId'),
                $persona, $concepto, $valor, strtoupper((string) $post->get('obs')), $fecha, $post->get('numero'), $contraparte, $grupo);
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar el movimiento. No se registró ningún cambio; intente de nuevo.'));

            return Respuestas::redirigir($ruta);
        }
        if ($movimiento > 0 && ! is_null($movimiento)) {
            return Respuestas::redirigir('imprimir_movimientos?idMovimiento='.$movimiento);
        }
        $this->sesion->flash('error', 'El tipo de movimiento no es válido.');

        return Respuestas::redirigir($ruta);
    }

    /** Verificar::rutaInterna(). */
    private static function rutaInterna(mixed $ruta): string
    {
        $ruta = is_scalar($ruta) ? (string) $ruta : '';

        return preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', $ruta) ? $ruta : 'dashboard';
    }
}
