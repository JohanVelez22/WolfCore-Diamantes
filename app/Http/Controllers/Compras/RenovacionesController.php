<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Compras\RenovacionesService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Renovaciones (WCD-FEAT-043): compras/C_RenovacionCompras de Proyectodiamantes 3.9.0. La plata la
 * calcula y valida dipei.fn_prorroga_nueva; la factura de la renovación (contratos tipo 1) no se envía a Mekano
 * (queda por enviar, ver App\Support\Facturacion\EnvioMekano). Una renovación de otra sede deja la plata en la caja de
 * la sesión y queda por entregar (WCD-FIN-008, Cuentas entre sedes). Ficha: docs/modulos/4-renovaciones.md.
 */
class RenovacionesController extends Controller
{
    /**
     * Por tipo: [título, permiso, color, ruta].
     *
     * @var array<int, array{0: string, 1: int, 2: string, 3: string}>
     */
    private const TIPOS = [
        1 => ['Renovación de Compras', 9, 'primary', 'renovacion_compras'],
        3 => ['Renovación de Compras Mayores', 10, 'info', 'renovacion_compras_mayores'],
        4 => ['Renovación de Compras Vehículos', 11, 'primary-dark', 'renovacion_compras_vehiculos'],
    ];

    public function __construct(private RenovacionesService $renovaciones, private SesionCi $sesion, private CuentasSedesService $cuentas) {}

    /** GET renovacion_compras (9), _mayores (10), _vehiculos (11). El permiso lo revisa la ruta. */
    public function pantalla(Request $request, int $tipo): Response
    {
        $negocio = $this->negocio($request);
        $datos = ['numero_renovacion' => $this->renovaciones->numeroRenovacion($negocio, $tipo)];
        if ($tipo !== 4) {
            $datos['numero_factura'] = $this->renovaciones->numeroFactura($negocio, $tipo);
        }

        return $this->vista($tipo, $datos);
    }

    /**
     * POST renovar_compras: botón Renovar de Consultas. Permiso de renovación del tipo, o 9 más la consulta del tipo.
     */
    public function renovar(Request $request, Permisos $permisos): Response
    {
        $tipo = (int) $request->post('tipoCompra');
        $operacion = [1 => 9, 3 => 10, 4 => 11];
        $consulta = [1 => 52, 3 => 53, 4 => 54];
        if (! (isset($operacion[$tipo]) && $permisos->tiene($operacion[$tipo]))
            && ! (isset($consulta[$tipo]) && $permisos->tiene(9) && $permisos->tiene($consulta[$tipo]))) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = $this->negocio($request);

        return $this->vista($tipo, [
            'numero_renovacion' => $this->renovaciones->numeroRenovacion($negocio, $tipo),
            'numero_factura' => $tipo === 1 ? $this->renovaciones->numeroFactura($negocio, $tipo) : 0,
            'numeroCompra' => $request->post('numeroCompra'),
        ]);
    }

    /**
     * POST guardar_renovacion: una renovación por contrato (numContrato_i, valor_i, numMeses_i) en una transacción; la
     * primera crea la factura y las demás se suman a ella. Vuelve a la pantalla con la factura o el comprobante.
     */
    public function guardar(Request $request, MedioPago $medioPago, EnvioMekano $mekano): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('');
        }
        $rutaInterna = fn (mixed $r): string => is_scalar($r) && preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', (string) $r) ? (string) $r : 'dashboard';
        DB::beginTransaction();
        try {
            if (($errorPago = $medioPago->preparar($request)) !== '') {
                DB::commit();
                $this->sesion->flash('error', $errorPago);

                return Respuestas::redirigir($rutaInterna($post->get('ruta')));
            }
            $negocio = $this->negocio($request);
            $usuario = $this->sesion->get('usuarioId');
            $ruta = $rutaInterna($post->get('ruta'));
            $permitidos = (array) $this->sesion->get('negocios');
            $error = '';
            if ($negocio != $this->sesion->get('negocioId') && ! array_key_exists((int) $negocio, $permitidos)) {
                $error = 'El negocio elegido no está disponible para su usuario.';
            } elseif ($ruta === 'renovacion_compras' && ! $this->renovaciones->puedeFacturar($negocio)) {
                $error = 'El negocio '.(isset($permitidos[(int) $negocio]) ? html_entity_decode($permitidos[(int) $negocio], ENT_QUOTES) : $negocio)
                    .' no tiene una resolución de facturación de sobrecostos activa: no se puede facturar la renovación. Un administrador debe registrarla en Negocio.';
            }
            if ($error !== '') {
                DB::commit();
                $this->sesion->flash('error', $error);

                return Respuestas::redirigir($ruta);
            }
            $tope = (int) $post->get('numeroContratos');
            $fecha = FechaOperacion::validar($post->get('fechaProrroga'), $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'));
            if ($fecha === null || $tope < 1) {
                DB::commit();
                $this->sesion->flash('error', $fecha === null
                    ? 'La fecha de la operación no es válida o está fuera de su rango de trabajo ('.$this->sesion->get('fechaMin', '').' a '.$this->sesion->get('fechaMax', '').').'
                    : 'No hay contratos para renovar.');

                return Respuestas::redirigir($ruta);
            }
            $factura = 'null';
            $prorroga = 'null';
            // WCD-FIN-008: contrato de otra sede → la plata (y su medio de pago) entra a la caja de esta y queda por entregar
            $recibe = (int) $this->sesion->get('negocioId');
            $otraSede = (int) $negocio !== $recibe && $this->cuentas->activo();
            $recibido = 0.0;
            if ($otraSede) {
                $this->cuentas->esperar((int) $negocio, $recibe);
            }
            for ($i = 1; $i <= $tope; $i++) {
                if ($otraSede) {
                    $medioPago->apartar();
                }
                $resultado = (string) $this->renovaciones->nueva($negocio, $usuario, $post->get('numContrato_'.$i), $fecha,
                    $post->get('valor_'.$i), $post->get('numMeses_'.$i), $factura, $prorroga);
                // fn_prorroga_nueva devuelve "[0:1]={llave,factura}": la factura de la primera la usan las demás
                $partes = explode(',', str_replace('}', '', substr($resultado, strpos($resultado, '{') + 1)));
                $prorroga = $partes[0];
                if (isset($partes[1]) && $partes[1] > 0) {
                    $factura = $partes[1];
                }
                if ($otraSede) {
                    $medioPago->retomar();
                    $recibido += $this->cuentas->registrar((int) $post->get('numContrato_'.$i), $recibe, (int) $usuario);
                }
            }
            if (($errorPago = $medioPago->cerrar($request)) !== '') {
                DB::rollBack();
                $this->sesion->flash('error', $errorPago);

                return Respuestas::redirigir($ruta);
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar la renovación. No se registró ningún cambio; intente de nuevo.'));

            return Respuestas::redirigir($ruta ?? 'dashboard');
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $cuerpo = '';
        if ($otraSede) {
            $this->sesion->flash('alerta', 'Recibió $'.number_format($recibido, 0, ',', '.').' que NO son de esta sucursal: son de '
                .(isset($permitidos[(int) $negocio]) ? html_entity_decode($permitidos[(int) $negocio], ENT_QUOTES) : 'la sucursal del contrato')
                .'. Apártelos y registre la entrega cuando se los lleve el mensajero.');
        }
        // La factura se informa después de confirmar (en WolfCore queda por enviar: EnvioMekano)
        if ($factura != 'null' && $factura > 0) {
            $respuesta = $mekano->enviar($factura);
            if ($respuesta !== 'OK') {
                $cuerpo .= "<hr><strong>Error al informar a Mekano:</strtong><p>$respuesta</p><hr>";
            }
        }
        $ruta .= '?limpiarSessionStorage=ok';
        if ($factura != 'null' && $factura > 0) {
            $ruta .= "&clase=factura&idFactura=$factura&tipo=PRORROGA&idTipo=$prorroga&negocioId=$negocio";
        } elseif ($prorroga != 997 && $prorroga != -997) {
            $ruta .= "&clase=comprobante&idTipo=$prorroga&tipo=Renovación&negocioId=$negocio";
        } else {
            $cuerpo .= 'Error de tipo de compra';
        }
        $respuesta = Respuestas::redirigir($ruta);
        $respuesta->setContent($cuerpo);

        return $respuesta;
    }

    /** Negocio del contrato: el del selector (negocio_id) o el de la sesión. */
    private function negocio(Request $request): mixed
    {
        return ! empty($request->post('negocio_id')) ? $request->post('negocio_id') : $this->sesion->get('negocioId');
    }

    /** @param array<string, mixed> $datos */
    private function vista(int $tipo, array $datos): Response
    {
        [$titulo, $permiso, $color, $ruta] = self::TIPOS[$tipo];

        return response()->view('compras.renovaciones.vigentes', $datos + [
            'tittle' => $titulo,
            'linkActivo' => $permiso,
            'consultasCompras' => true,
            'renovacionCompras' => true,
            'tipo_compra' => $tipo,
            'cardColor' => $color,
            'ruta' => $ruta,
            'sinMasScripts' => false,
            'cuentasSedes' => $this->cuentas->resumen((int) $this->sesion->get('negocioId')),
            'cobroOtraSede' => $this->cuentas->activo(),
        ]);
    }
}
