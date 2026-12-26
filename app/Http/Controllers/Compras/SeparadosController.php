<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\ComprasService;
use App\Services\Compras\SeparadosService;
use App\Services\Parametrizacion\NegocioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ErrorOperacion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Separados y abonos (WCD-FEAT-046): compras/C_SepararCompras de Proyectodiamantes 3.9.0. La plata la
 * calcula y valida la base (ADR-002): dipei.fn_separado_nuevo, fn_abono_nuevo (si salda el valor genera la venta y su
 * factura, que no se envía a Mekano: EnvioMekano) y fn_separado_cancelar. Ficha: docs/modulos/4-separados.md.
 */
class SeparadosController extends Controller
{
    /**
     * Por ruta: [tipo, título, permiso, color, vista, número].
     *
     * @var array<string, array{0: int, 1: string, 2: int, 3: string, 4: string}>
     */
    private const PANTALLAS = [
        'separar_compras_almacen' => [2, 'Separados Compras Almacén', 20, 'primary', 'separar'],
        'separar_compras_almacen_mayores' => [5, 'Separados Compras Almacén Mayores', 21, 'info', 'separar'],
        'abonar_compras_almacen' => [2, 'Abonos Compras Almacén', 23, 'primary', 'abonar'],
        'abono_compras_almacen' => [2, 'Abonos Compras Almacén', 23, 'primary', 'abonar'],
        'abonar_compras_almacen_mayores' => [5, 'Abonos Compras Almacén Mayores', 24, 'info', 'abonar'],
    ];

    public function __construct(private SeparadosService $separados, private NegocioService $negocios, private SesionCi $sesion) {}

    /** GET de las pantallas de separar (20, 21) y abonar (23, 24). El permiso lo revisa la ruta. */
    public function pantalla(string $ruta): Response
    {
        [$tipo, $titulo, $permiso, $color, $vista] = self::PANTALLAS[$ruta];
        $negocio = $this->sesion->get('negocioId');
        // abono_compras_almacen es un alias de CodeIgniter: la pantalla lleva la ruta de abonar_compras_almacen
        $rutaFormulario = $ruta === 'abono_compras_almacen' ? 'abonar_compras_almacen' : $ruta;
        $datos = $vista === 'separar'
            ? ['numeroSeparado' => $this->separados->numeroSeparado($negocio, $tipo), 'separarCompras' => true]
            : ['numeroAbono' => $this->separados->numeroAbono($negocio, $tipo), 'abonarCompras' => true];

        return response()->view('compras.separados.'.$vista, $datos + [
            'tittle' => $titulo,
            'tipoCompra' => $tipo,
            'estados' => $this->negocios->estados(),
            'ciudades' => $this->negocios->ciudadesOpciones(),
            'linkActivo' => $permiso,
            'cardColor' => $color,
            'ruta' => $rutaFormulario,
            'consultasCompras' => true,
            'consultasClientes' => true,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST separar_compras / abonar_compras: botones de Consultas. Permiso de la operación del tipo, o 9 más la
     * consulta del tipo (55, 56). Con un tipo que no es 2 ni 5 se vuelve al tablero.
     */
    public function desdeConsulta(Request $request, Permisos $permisos, string $operacion): Response
    {
        $tipo = (int) $request->post('tipoCompra');
        $permisoOperacion = $operacion === 'separar' ? [2 => 20, 5 => 21] : [2 => 23, 5 => 24];
        $consulta = [2 => 55, 5 => 56];
        if (! (isset($permisoOperacion[$tipo]) && $permisos->tiene($permisoOperacion[$tipo]))
            && ! (isset($consulta[$tipo]) && $permisos->tiene(9) && $permisos->tiene($consulta[$tipo]))) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = $this->sesion->get('negocioId');
        if ($operacion === 'separar') {
            [$titulo, $permiso, $color, $ruta] = $tipo === 2 ? ['Separados Compras Almacén', 20, 'primary', 'separar_compras_almacen']
                : ['Separados Compras Almacén Mayores', 21, 'info', 'separar_compras_almacen_mayores'];
            $datos = ['numeroSeparado' => $this->separados->numeroSeparado($negocio, $tipo), 'separarCompras' => true,
                'estados' => $this->negocios->estados(), 'ciudades' => $this->negocios->ciudadesOpciones()];
        } else {
            [$titulo, $permiso, $color, $ruta] = $tipo === 2 ? ['Abonos Compras Almacén', 23, 'primary', 'abono_compras_almacen']
                : ['Abonos Compras Almacén Mayores', 24, 'info', 'abonar_compras_almacen_mayores'];
            $datos = ['numeroAbono' => $this->separados->numeroAbono($negocio, $tipo), 'abonarCompras' => true];
        }

        return response()->view('compras.separados.'.$operacion, $datos + [
            'tittle' => $titulo,
            'tipoCompra' => $tipo,
            'ruta' => $ruta,
            'cardColor' => $color,
            'linkActivo' => $permiso,
            'numeroCompra' => $request->post('numeroCompra'),
            'recibido' => $request->integer('recibido'),
            'consultasCompras' => true,
            'consultasClientes' => true,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST guardar_separado: valida los días tope y que la compra sea separable, crea o actualiza el cliente y crea el
     * separado con su primer abono (fn_separado_nuevo) en una transacción. La fecha la valida antes ci.fecha_operacion.
     */
    public function separar(Request $request, MedioPago $medioPago, ComprasService $compras, Configuracion $configuracion): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('?Error=error');
        }
        $ruta = self::rutaInterna($post->get('ruta'));
        DB::beginTransaction();
        try {
            if (($errorPago = $medioPago->preparar($request)) !== '') {
                DB::commit();

                return $this->volver($ruta, $errorPago);
            }
            $negocio = $this->sesion->get('negocioId');
            $usuario = $this->sesion->get('usuarioId');
            $idPersona = empty($post->get('idCliente')) ? 0 : $post->get('idCliente');
            $compra = $post->get('compraSeparado');
            $fecha = $post->get('fechaSeparado');
            $limite = $post->get('fechaLimite');
            $diasTope = $configuracion->entero('separado_dias_tope', 0);
            if ($diasTope > 0 && (strtotime((string) $limite) === false || strtotime((string) $fecha) === false
                || strtotime((string) $limite) > strtotime($fecha.' +'.$diasTope.' day'))) {
                DB::commit();

                return $this->volver($ruta.'?Error=fechaLimite', 'La fecha de retiro del separado puede ser como máximo '.$diasTope.' días después de la fecha del separado.');
            }
            if (! $this->separados->separable($compra, $negocio)) {
                DB::commit();

                return Respuestas::redirigir($ruta.'?Error=compraNoDisponible');
            }
            $persona = [
                'persona_cedula' => $post->get('Cedula_Cliente'),
                'persona_nombre' => strtoupper((string) $post->get('Nombres_Cliente')),
                'persona_apellido' => strtoupper((string) $post->get('Apellidos_Cliente')),
                'fk_ciudad' => $post->get('Municipio_Cliente'),
                'persona_direccion' => strtoupper(empty($post->get('Direccion_Cliente')) ? '' : (string) $post->get('Direccion_Cliente')),
                'persona_telefono' => empty($post->get('Telefono_Cliente')) ? '' : $post->get('Telefono_Cliente'),
                'persona_email' => empty($post->get('Email_Cliente')) ? '' : $post->get('Email_Cliente'),
            ];
            if (! empty($idPersona) && $idPersona > 0) {
                $compras->actualizarCliente($idPersona, $persona);
            } else {
                $idPersona = $compras->idCliente($post->get('Cedula_Cliente'));
                if ($idPersona === null) {
                    $idPersona = $compras->crearCliente($persona);
                } else {
                    $compras->actualizarCliente($idPersona, $persona);
                }
            }
            $resultado = $this->separados->nuevo($idPersona, $compra, $negocio, $usuario, $fecha, $limite, self::pesos($post->get('valorSeparado')),
                self::pesos($post->get('valorAbono')), $post->get('numeroSeparado'), $post->get('observacionSeparado'));
            if (($errorPago = $medioPago->cerrar($request)) !== '') {
                DB::rollBack();

                return $this->volver($ruta.'?Error=errorTransaccion', 'No se pudo guardar la operación. No se registró ningún cambio; intente de nuevo.');
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);

            return $this->volver($ruta.'?Error=errorTransaccion', ErrorOperacion::mensaje($e, 'No se pudo guardar la operación. No se registró ningún cambio; intente de nuevo.'));
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }
        if (! $resultado) {
            return Respuestas::redirigir($ruta.'?Error=errorAbono');
        }
        $partes = self::partes($resultado);
        $adicional = '';
        if ($partes[1] != '-999') {
            $adicional = '&retiro='.$partes[1];
            if (isset($partes[2]) && $partes[2] != '-997') {
                $adicional .= '&factura='.$partes[2];
            }
        }

        return Respuestas::redirigir($ruta.'?idTipo='.$partes[0].'&ruta='.$ruta.'&tipo=Comprobante de Abono'.$adicional);
    }

    /**
     * POST guardar_abono: abono a un separado (fn_abono_nuevo) en una transacción; si salda el valor la base genera la
     * venta y su factura (queda por enviar a Mekano). La fecha la valida antes ci.fecha_operacion.
     */
    public function abonar(Request $request, MedioPago $medioPago, EnvioMekano $mekano): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('?Error=error');
        }
        $ruta = self::rutaInterna($post->get('ruta'));
        DB::beginTransaction();
        try {
            if (($errorPago = $medioPago->preparar($request)) !== '') {
                DB::commit();

                return $this->volver($ruta, $errorPago);
            }
            $resultado = $this->separados->abono($post->get('separadoID'), $post->get('compraAbono'), $this->sesion->get('negocioId'), $this->sesion->get('usuarioId'),
                $post->get('fechaAbono'), self::pesos($post->get('valorAbono')), self::pesos($post->get('totalSaldo')));
            if ($medioPago->cerrar($request) !== '') {
                DB::rollBack();

                return $this->volver($ruta.'?Error=errorTransaccion', 'No se pudo guardar la operación. No se registró ningún cambio; intente de nuevo.');
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);

            return $this->volver($ruta.'?Error=errorTransaccion', ErrorOperacion::mensaje($e, 'No se pudo guardar la operación. No se registró ningún cambio; intente de nuevo.'));
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }
        if (! $resultado) {
            return Respuestas::redirigir($ruta.'?Error=errorAbono');
        }
        $partes = self::partes($resultado);
        $adicional = '';
        if ($partes[1] != '-999') {
            $adicional = '&retiro='.$partes[1];
            if (isset($partes[2]) && $partes[2] != '-997') {
                $adicional .= '&factura='.$partes[2];
                $mekano->enviar($partes[2]); // En WolfCore queda por enviar; CodeIgniter tampoco muestra la respuesta
            }
        }

        return Respuestas::redirigir($ruta.'?idTipo='.$partes[0].'&ruta='.$ruta.'&tipo="Comprobante de Abono"'.$adicional);
    }

    /**
     * AJAX compras/C_SepararCompras/cancelarSeparados (botón de Consulta Compra Directa, permisos 55 o 56): cancela el
     * último separado de la compra con fn_separado_cancelar. Responde el resultado en JSON o "Error".
     */
    public function cancelar(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        $cancelado = 'Error';
        $post = $request->request;
        if (! empty($post->get('idCompra')) && ! empty($post->get('tipoCompra')) && ! empty($post->get('tipoCancelado'))) {
            $negocio = $this->sesion->get('negocioId');
            $separado = $this->separados->ultimoSeparado($post->get('idCompra'), $negocio);
            if ($separado) {
                $cancelado = $this->separados->cancelar($separado->separado_id, $post->get('tipoCancelado'), $this->sesion->get('usuarioId'), $this->sesion->get('negocioPer'));
            }
        }

        return response(json_encode($cancelado), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** "{abono,retiro,factura}" (con o sin "[0:2]=") en sus partes. */
    private static function partes(string $resultado): array
    {
        return explode(',', str_replace(['{', '[0:1]=', '[0:2]=', '}'], '', $resultado));
    }

    /** Pesos del formulario sin separadores de miles. */
    private static function pesos(mixed $valor): string
    {
        return str_replace(['.', ','], '', (string) $valor);
    }

    private function volver(string $ruta, string $error): Response
    {
        $this->sesion->flash('error', $error);

        return Respuestas::redirigir($ruta);
    }

    /** Verificar::rutaInterna(): solo rutas internas; si no, el tablero. */
    private static function rutaInterna(mixed $ruta): string
    {
        return is_scalar($ruta) && preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', (string) $ruta) ? (string) $ruta : 'dashboard';
    }
}
