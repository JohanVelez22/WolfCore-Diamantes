<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\ComprasService;
use App\Services\Compras\VentasService;
use App\Services\Parametrizacion\NegocioService;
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
 * Ola 4 · Venta de compra directa (WCD-FEAT-047): compras/C_VentaCompras de Proyectodiamantes 3.9.0. La venta la
 * registra la base (ADR-002): una llamada a dipei.fn_venta_nueva por compra (la primera crea el retiro V y, en almacén,
 * la factura que usan las siguientes) y los medios de pago en dipei.facturas_medios_pago. La factura queda por enviar a
 * Mekano (EnvioMekano). Ficha: docs/modulos/4-ventas.md.
 */
class VentasController extends Controller
{
    /**
     * Por ruta: [tipo, título, permiso, color].
     *
     * @var array<string, array{0: int, 1: string, 2: int, 3: string}>
     */
    private const PANTALLAS = [
        'venta_compras_almacen' => [2, 'Venta de Compras Almacén', 17, 'primary'],
        'venta_compras_almacen_mayores' => [5, 'Venta de Compras Almacén Mayores', 18, 'info'],
    ];

    public function __construct(private VentasService $ventas, private NegocioService $negocios, private SesionCi $sesion) {}

    /** GET de las pantallas de venta (17, 18). El permiso lo revisa la ruta. */
    public function pantalla(string $ruta): Response
    {
        [$tipo, $titulo, $permiso, $color] = self::PANTALLAS[$ruta];
        $negocio = $this->sesion->get('negocioId');

        return response()->view('compras.ventas.venta', [
            'tittle' => $titulo,
            'tipo_compra' => $tipo,
            'numero_factura' => $this->ventas->numeroFactura($negocio, $tipo),
            'numero_venta' => $this->ventas->numeroVenta($negocio, $tipo),
            'estados' => $this->negocios->estados(),
            'ciudades' => $this->negocios->ciudadesOpciones(),
            'tiposPago' => $this->ventas->tiposPago(),
            'cardColor' => $color,
            'linkActivo' => $permiso,
            'consultasCompras' => true,
            'consultasClientes' => true,
            'ventasCompras' => true,
            'ruta' => $ruta,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST vender_compras: botón Vender de Consultas. Permiso de Venta del tipo (17, 18), o 9 más la consulta del tipo
     * (55, 56). En mayores el número de factura es 0 (no factura).
     */
    public function desdeConsulta(Request $request, Permisos $permisos): Response
    {
        $tipoRecibido = $request->post('tipoCompra');
        $tipo = (int) $tipoRecibido;
        $operacion = [2 => 17, 5 => 18];
        $consulta = [2 => 55, 5 => 56];
        if (! (isset($operacion[$tipo]) && $permisos->tiene($operacion[$tipo]))
            && ! (isset($consulta[$tipo]) && $permisos->tiene(9) && $permisos->tiene($consulta[$tipo]))) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = $this->sesion->get('negocioId');
        $ruta = $tipo === 2 ? 'venta_compras_almacen' : 'venta_compras_almacen_mayores';
        [, $titulo, $permiso, $color] = self::PANTALLAS[$ruta];

        return response()->view('compras.ventas.venta', [
            'tittle' => $titulo,
            'estados' => $this->negocios->estados(),
            'ciudades' => $this->negocios->ciudadesOpciones(),
            'tiposPago' => $this->ventas->tiposPago(),
            'numero_venta' => $this->ventas->numeroVenta($negocio, $tipo),
            'numero_factura' => $tipo === 2 ? $this->ventas->numeroFactura($negocio, $tipo) : 0,
            'linkActivo' => $permiso,
            'numeroCompra' => $request->post('numeroCompra'),
            'recibido' => $request->integer('recibido'),
            'consultasCompras' => true,
            'consultasClientes' => true,
            'ventasCompras' => true,
            'tipo_compra' => $tipoRecibido,
            'ruta' => $ruta,
            'cardColor' => $color,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST guardar_venta, en una transacción: cliente, medio de pago, revisión contra la base (sucursal, estado, suma y
     * valor mínimo), una venta por compra y sus medios de pago. Después de confirmar, la factura queda por enviar a Mekano. La fecha la valida antes
     * ci.fecha_operacion:fechaVenta.
     */
    public function guardar(Request $request, ComprasService $compras, MedioPago $medioPago, EnvioMekano $mekano): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('');
        }
        $ruta = self::rutaInterna($post->get('ruta'));
        $factura = 'null';
        $venta = 'null';
        DB::beginTransaction();
        try {
            $negocio = $this->sesion->get('negocioId');
            $usuario = $this->sesion->get('usuarioId');
            $idPersona = $this->guardarCliente($request, $compras);
            $tipoPago = self::tipoPago($post->get('tipo_pago'));
            $total = intval(str_replace(',', '', (string) $post->get('Total_Venta')));
            $mediosPago = [];
            if ($tipoPago === '7') {
                $mediosPago = self::mediosPago($post->get('jsonMediosPago'));
                if (array_sum($mediosPago) !== $total) {
                    // CodeIgniter cierra la transacción (el cliente queda guardado) y vuelve con el aviso
                    DB::commit();
                    $this->sesion->flash('error', 'La suma de los medios de pago debe ser igual al total de la venta.');

                    return Respuestas::redirigir($ruta);
                }
            }
            // Medio de pago en caja: todo lo que no es efectivo entra por banco
            $banco = $tipoPago === '7' ? array_sum($mediosPago) - ($mediosPago[1] ?? 0) : ($tipoPago === '1' ? 0 : $total);
            $medioPago->fijar($banco <= 0 ? 'EFECTIVO' : ($banco >= $total ? 'BANCO' : 'MIXTO'), $banco);
            $cantidad = (int) $post->get('numeroCompras');
            $porCompra = [];
            for ($i = 1; $i <= $cantidad; $i++) {
                $porCompra[(int) $post->get('numCompra_'.$i)] = intval(str_replace(',', '', (string) $post->get('valorVenta_'.$i)));
            }
            // El mínimo, la sucursal y el estado salen de la base, no del formulario (WCD-SEC-013)
            $rechazo = $this->ventas->revisar($porCompra, $cantidad, $total, $negocio);
            if ($rechazo !== null) {
                DB::rollBack(); // También se deshace el cliente
                if ($rechazo === 'minimo') {
                    return Respuestas::redirigir($ruta.'?estado=null');
                }
                $this->sesion->flash('error', $rechazo);

                return Respuestas::redirigir($ruta);
            }
            for ($i = 1; $i <= $cantidad; $i++) {
                $compra = $post->get('numCompra_'.$i);
                $resultado = (string) $this->ventas->nueva($idPersona, $compra, $negocio, $usuario, $post->get('fechaVenta'), $post->get('valorVenta_'.$i), 0,
                    $factura, $venta, $this->ventas->iva((int) $compra), $tipoPago);
                // "{venta,factura}"
                $partes = explode(',', str_replace('}', '', substr($resultado, strpos($resultado, '{') + 1)));
                $venta = $partes[0];
                if (($partes[1] ?? '') && intval($partes[1]) > 0) {
                    $factura = $partes[1];
                }
            }
            if ($tipoPago === '7') {
                $primera = array_key_first($porCompra);
                foreach ($mediosPago as $medio => $valor) {
                    $this->ventas->relacionarMedioPago($primera, $medio, $valor);
                }
            } else {
                foreach ($porCompra as $idCompra => $valor) {
                    $this->ventas->relacionarMedioPago($idCompra, (int) $tipoPago, $valor);
                }
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar la venta. No se registró ningún cambio; intente de nuevo.'));

            return Respuestas::redirigir($ruta);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }
        $cuerpo = $this->informarMekano($mekano, $factura);
        $destino = $ruta.'?limpiarSessionStorage=ok';
        if ($factura != 'null' && $factura > 0) {
            $destino .= "&clase=factura&idFactura=$factura&tipo=VENTA";
        } elseif ($venta != 997 && $venta != -997) {
            $destino .= "&clase=comprobante&idTipo=$venta&tipo=Salida de Almacén";
        } else {
            $this->sesion->flash('ok', 'Factura impresa.');
        }
        $respuesta = Respuestas::redirigir($destino);
        $respuesta->setContent($cuerpo);

        return $respuesta;
    }

    /** Cliente de la venta: lo actualiza (idCliente o cédula ya registrada) o lo crea. NIT (tipo 2) si la cédula lleva guion. */
    private function guardarCliente(Request $request, ComprasService $compras): mixed
    {
        $post = $request->request;
        $idPersona = empty($post->get('idCliente')) ? 0 : $post->get('idCliente');
        $cedula = $post->get('Cedula_Cliente');
        $persona = [
            'persona_cedula' => $cedula,
            'persona_nombre' => strtoupper((string) $post->get('Nombres_Cliente')),
            'persona_apellido' => strtoupper((string) $post->get('Apellidos_Cliente')),
            'fk_ciudad' => $post->get('Municipio_Cliente'),
            'persona_direccion' => strtoupper(empty($post->get('Direccion_Cliente')) ? '' : (string) $post->get('Direccion_Cliente')),
            'persona_telefono' => empty($post->get('Telefono_Cliente')) ? '' : $post->get('Telefono_Cliente'),
            'persona_email' => empty($post->get('Email_Cliente')) ? '' : $post->get('Email_Cliente'),
            'documento_tipo' => strpos((string) $cedula, '-') ? '2' : '1',
        ];
        if (! empty($idPersona) && $idPersona > 0) {
            $compras->actualizarCliente($idPersona, $persona);

            return $idPersona;
        }
        $idPersona = $compras->idCliente($cedula);
        if ($idPersona === null) {
            return $compras->crearCliente($persona);
        }
        $compras->actualizarCliente($idPersona, $persona);

        return $idPersona;
    }

    /** tipo_pago '1' a '6' o '7' (multipago); cualquier otro valor es '1'. */
    private static function tipoPago(mixed $valor): string
    {
        $tipo = is_scalar($valor) ? (string) $valor : '';

        return in_array($tipo, ['1', '2', '3', '4', '5', '6', '7'], true) ? $tipo : '1';
    }

    /**
     * Multipago: jsonMediosPago {medio: valor}, medios 1 a 6 con valor positivo.
     *
     * @return array<int, int>
     */
    private static function mediosPago(mixed $json): array
    {
        $medios = [];
        $datos = json_decode(is_scalar($json) ? (string) $json : '', true);
        foreach (is_array($datos) ? $datos : [] as $medio => $valor) {
            if (in_array((string) $medio, ['1', '2', '3', '4', '5', '6'], true) && (int) $valor > 0) {
                $medios[(int) $medio] = (int) $valor;
            }
        }

        return $medios;
    }

    private function informarMekano(EnvioMekano $mekano, mixed $factura): string
    {
        if ($factura != 'null' && $factura > 0) {
            $respuesta = $mekano->enviar($factura);
            if ($respuesta !== 'OK') {
                return "<hr><strong>Error al informar a Mekano:</strtong><p>$respuesta</p><hr>";
            }
        }

        return '';
    }

    /** Verificar::rutaInterna(): solo rutas internas; si no, el tablero. */
    private static function rutaInterna(mixed $ruta): string
    {
        return is_scalar($ruta) && preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', (string) $ruta) ? (string) $ruta : 'dashboard';
    }
}
