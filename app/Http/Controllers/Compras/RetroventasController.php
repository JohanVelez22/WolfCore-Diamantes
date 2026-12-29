<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Compras\AbonoCapitalService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Compras\RenovacionesService;
use App\Services\Compras\RetroventasService;
use App\Services\Imagenes\ImagenesService;
use App\Services\Imprimibles\TiquetesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ErrorOperacion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Interfaz;
use App\Support\Pagos\MedioPago;
use App\Support\Permisos;
use App\Support\Respuestas;
use DateTime;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Retroventas (WCD-FEAT-045): compras/C_RetroventaCompras de Proyectodiamantes 3.9.0, salvo el retiro
 * automático de vencidos (guardar_retroventa_vencida_auto), que sigue en CodeIgniter con Imprimir vencidos. La plata
 * la calcula y valida dipei.fn_retiro_nuevo / fn_compra_vencida_retiro_manual (ADR-002); la factura de sobrecosto no
 * se envía a Mekano (queda por enviar, EnvioMekano). Ficha: docs/modulos/4-retroventas.md.
 */
class RetroventasController extends Controller
{
    /**
     * Por ruta: [tipo, título, permiso, color, vista].
     *
     * @var array<string, array{0: int, 1: string, 2: int, 3: string, 4: string}>
     */
    private const PANTALLAS = [
        'retroventa_compras' => [1, 'Retroventa de Compras Vigentes', 13, 'primary', 'compras.retroventas.vigentes'],
        'retroventa_compras_mayores' => [3, 'Retroventa de Compras Vigentes Mayores', 14, 'info', 'compras.retroventas.vigentes'],
        'retroventa_compras_vehiculos' => [4, 'Retroventa de Compras Vehículos', 15, 'primary-dark', 'compras.retroventas.vigentes'],
        'vencidos_compras' => [1, 'Retroventa de Compras Vencidas Vigentes', 31, 'primary', 'compras.vencidos.retroventa_vencidas'],
        'vencidos_compras_mayores' => [3, 'Retroventa de Compras Vencidas Vigentes Mayores', 32, 'info', 'compras.vencidos.retroventa_vencidas'],
        'vencidos_compras_vehiculos' => [4, 'Retroventa de Compras Vencidas Vehículos', 33, 'primary-dark', 'compras.vencidos.retroventa_vencidas'],
    ];

    public function __construct(private RetroventasService $retroventas, private RenovacionesService $renovaciones, private SesionCi $sesion, private AbonoCapitalService $abonos, private DescuentoRetiroService $descuentos) {}

    /** GET de las seis pantallas (13, 14, 15 y vencidos 31, 32, 33). El permiso lo revisa la ruta. */
    public function pantalla(string $ruta): Response
    {
        [$tipo, $titulo, $permiso, $color, $vista] = self::PANTALLAS[$ruta];
        $negocio = $this->sesion->get('negocioId');
        $datos = [
            'tittle' => $titulo,
            'numero_retiro' => $this->retroventas->numeroRetiro($negocio, $tipo),
            'linkActivo' => $permiso,
            'consultasCompras' => true,
            'retroventaCompras' => true,
            'tipo_compra' => $tipo,
            'ruta' => $ruta,
            'cardColor' => $color,
            'sinMasScripts' => false,
        ];
        if ($ruta === 'retroventa_compras') {
            $datos['numero_factura'] = $this->renovaciones->numeroFactura($negocio, $tipo);
        }
        $datos['descuentoAprobado'] = $this->pideDescuento();
        if (in_array($ruta, ['retroventa_compras', 'retroventa_compras_mayores'], true)) {
            $datos['tiposPago'] = [];
            $datos['abonoMismoContrato'] = $this->abonos->mismoContrato();
        }

        return response()->view($vista, $datos);
    }

    /**
     * POST retirar_compras: botón Retirar de Consultas. Exige el permiso de retroventa del tipo (WCD-SEC-018).
     * Con un tipo que no es 1, 3 ni 4 CodeIgniter falla (variables sin definir): aquí se vuelve al tablero.
     */
    public function retirar(Request $request, Permisos $permisos): Response
    {
        $tipo = (int) $request->post('tipoCompra');
        $operacion = [1 => 13, 3 => 14, 4 => 15];
        if (! isset($operacion[$tipo]) || ! $permisos->tiene($operacion[$tipo])) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = $this->sesion->get('negocioId');
        [$titulo, $permiso, $color, $ruta] = match ($tipo) {
            1 => ['Retroventa de Compras', 13, 'primary', 'retroventa_compras'],
            3 => ['Retroventa de Compras Mayores', 14, 'info', 'retroventa_compras_mayores'],
            default => ['Retroventa de Compras Vehículos', 15, 'primary-dark', 'retroventa_compras_vehiculos'],
        };

        return response()->view('compras.retroventas.vigentes', [
            'tittle' => $titulo,
            'numero_retiro' => $this->retroventas->numeroRetiro($negocio, $tipo),
            'numero_factura' => $tipo === 1 ? $this->renovaciones->numeroFactura($negocio, $tipo) + 1 : 0,
            'linkActivo' => $permiso,
            'numeroCompra' => $request->post('numeroCompra'),
            'consultasCompras' => true,
            'retroventaCompras' => true,
            'tipo_compra' => $tipo,
            'ruta' => $ruta,
            'cardColor' => $color,
            'sinMasScripts' => false,
            'abonoMismoContrato' => $tipo !== 4 && $this->abonos->mismoContrato(),
            'descuentoAprobado' => $this->pideDescuento(),
        ]);
    }

    /**
     * POST guardar_retroventa: retira los contratos del formulario (numContrato_i, valorContrato_i, sobreContrato_i,
     * numMeses_i, descuentoContrato_i) en una transacción; la primera factura la usan las demás. Con abono a capital
     * (abonoCapital_i, de a un contrato por operación) no lo retira: baja el capital del mismo contrato (WCD-FIN-007). Con
     * el ajuste abono_capital_mismo_contrato apagado se retira y se crea el contrato nuevo por el saldo, como CodeIgniter.
     */
    public function guardar(Request $request, MedioPago $medioPago, EnvioMekano $mekano, ComprasService $compras, ImagenesService $imagenes, Configuracion $configuracion, Permisos $permisos): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('');
        }
        $ruta = self::rutaInterna($post->get('ruta'));
        $negocio = $this->sesion->get('negocioId');
        $usuario = $this->sesion->get('usuarioId');
        $retiros = ['factura' => 'null', 'retiro' => 'null', 'egresos' => []];
        DB::beginTransaction();
        try {
            if (($errorPago = $medioPago->preparar($request)) !== '') {
                DB::commit();

                return $this->volver($ruta, $errorPago);
            }
            $tope = (int) $post->get('numeroContratos');
            $fecha = FechaOperacion::validar($post->get('fechaRetiro'), $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'));
            if ($fecha === null || $tope < 1) {
                DB::commit();

                return $this->volver($ruta, $fecha === null
                    ? FechaOperacion::aviso($this->sesion)
                    : 'No hay contratos para retirar.');
            }
            $conAbono = $sinAbono = [];
            for ($i = 1; $i <= $tope; $i++) {
                $abono = $post->get('abonoCapital_'.$i);
                if (! empty($abono) && intval($abono) > 0) {
                    $conAbono[] = $i;
                } else {
                    $sinAbono[] = $i;
                }
            }
            if (count($conAbono) > 1 || ($conAbono && $sinAbono)) {
                DB::commit();

                return $this->volver($ruta, 'El abono a capital se registra de a un contrato por operación. Retire los demás contratos en otra operación.');
            }
            $contratos = array_map(fn (int $i): mixed => $post->get('numContrato_'.$i), range(1, $tope));
            // El abono baja el capital sin entregar la prenda: también lo hace quien renueva ese tipo
            if (! $this->retroventas->permitidos($contratos, $conAbono ? [1 => [13, 9], 3 => [14, 10], 4 => [15, 11]] : [1 => [13], 3 => [14], 4 => [15]], $permisos)) {
                DB::commit();

                return $this->volver($ruta, 'Su usuario no puede retirar ese tipo de contrato. No se registró ningún cambio.');
            }
            if ($conAbono && $this->abonos->mismoContrato()) {
                return $this->abonoMismoContrato($request, $conAbono[0], (int) $negocio, (int) $usuario, $fecha, $ruta, $medioPago, $mekano);
            }
            if ($conAbono) {
                return $this->abonoCapital($request, $conAbono[0], $negocio, $usuario, $fecha, $ruta, $retiros, $medioPago, $mekano, $compras, $imagenes, $configuracion);
            }
            foreach ($sinAbono as $fila) {
                $this->retirarFila($request, $fila, $negocio, $usuario, $fecha, $retiros);
            }
            if (($errorPago = $medioPago->cerrar($request)) !== '') {
                DB::rollBack();

                return $this->volver($ruta, $errorPago);
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);

            return $this->volver($ruta, ErrorOperacion::mensaje($e, 'No se pudo guardar la retroventa. No se registró ningún cambio; intente de nuevo.'));
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }
        $cuerpo = $this->informarMekano($mekano, $retiros['factura']);
        $destino = $ruta.'?limpiarSessionStorage=ok';
        foreach ($retiros['egresos'] as $egreso) {
            $destino .= "&movimiento=ok&idMovimiento=$egreso";
        }
        if ($retiros['factura'] != 'null' && $retiros['factura'] > 0) {
            $destino .= "&clase=factura&idFactura={$retiros['factura']}&tipo=SOBRECOSTO";
        } elseif ($retiros['retiro'] != 997 && $retiros['retiro'] != -997) {
            $destino .= "&clase=comprobante&idTipo={$retiros['retiro']}&tipo=Retiro";
        } else {
            $cuerpo .= 'Error de tipo de compra';
        }
        $respuesta = Respuestas::redirigir($destino);
        $respuesta->setContent($cuerpo);

        return $respuesta;
    }

    /**
     * POST guardar_retroventa_vencida: retiro manual de vencidos (dipei.fn_compra_vencida_retiro_manual) en una
     * transacción y vuelve con el comprobante del último retiro. La fecha la valida antes el middleware
     * ci.fecha_operacion (gancho Fecha_operacion de CodeIgniter).
     */
    public function guardarVencida(Request $request, MedioPago $medioPago, Permisos $permisos): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return Respuestas::redirigir('?limpiarSessionStorage=ok');
        }
        $ruta = self::rutaInterna($post->get('ruta'));
        $negocio = $this->sesion->get('negocioId');
        $usuario = $this->sesion->get('usuarioId');
        $retiro = 0;
        DB::beginTransaction();
        try {
            if (($errorPago = $medioPago->preparar($request)) !== '') {
                DB::commit();

                return $this->volver($ruta, $errorPago);
            }
            $tope = (int) $post->get('numeroContratos');
            for ($i = 1; $i <= $tope; $i++) {
                $permiso = [1 => 31, 3 => 32, 4 => 33][$this->retroventas->tipoContrato($post->get('numContrato_'.$i))] ?? null;
                if ($permiso !== null && ! $permisos->tiene($permiso)) {
                    DB::rollBack();

                    return $this->volver($ruta.'?limpiarSessionStorage=ok', 'Su usuario no puede retirar ese tipo de contrato. No se registró ningún cambio.');
                }
                $retiro = $this->retroventas->vencida($post->get('numContrato_'.$i), $negocio, $usuario, $post->get('fechaRetiro'),
                    $post->get('valorContrato_'.$i), $post->get('numMeses_'.$i), $post->get('sobreContrato_'.$i));
                if ($retiro <= 0) { // se retiran todos o ninguno; antes solo se miraba el último (WCD-FIX-033)
                    DB::rollBack();

                    return $this->volver($ruta.'?limpiarSessionStorage=ok', 'No se pudo guardar la retroventa.');
                }
            }
            if ($medioPago->cerrar($request) !== '' || $retiro <= 0) {
                DB::rollBack();

                return $this->volver($ruta.'?limpiarSessionStorage=ok', 'No se pudo guardar la retroventa.');
            }
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            report($e);

            return $this->volver($ruta.'?limpiarSessionStorage=ok', ErrorOperacion::mensaje($e, 'No se pudo guardar la retroventa.'));
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }

        return Respuestas::redirigir($ruta.'?limpiarSessionStorage=ok&clase=comprobante&idTipo='.$retiro.'&tipo='.rawurlencode('Retiro'));
    }

    /**
     * POST guardar_retroventa_vencida_auto (permiso 37, formulario de Imprimir vencidos): los retiros por remate marcados
     * (idRetiroN) pasan a retroventa con dipei.fn_retiro_vencidos_tico1 en una transacción y se muestran sus facturas.
     * Sin retiros marcados vuelve a imprimir_vencidos con respuesta=0.
     */
    public function guardarVencidaAutomatica(Request $request, TiquetesService $tiquetes): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        $retiros = '';
        foreach ($post->all() as $campo => $valor) {
            if (substr((string) $campo, 0, 8) == 'idRetiro') {
                $retiros .= (is_scalar($valor) ? $valor : '').',';
            }
        }
        $retiros = substr($retiros, 0, -1);
        if (! $retiros) {
            return Respuestas::redirigir('imprimir_vencidos?respuesta=0');
        }
        try {
            $datos = DB::transaction(fn (): ?string => $this->retroventas->vencidosAutomatica($retiros, $this->sesion->get('negocioId'),
                $this->sesion->get('usuarioId'), $post->get('fechaVencidos'), '0'));
        } catch (QueryException $e) {
            report($e);

            return $this->volver('imprimir_vencidos', ErrorOperacion::mensaje($e, 'No se pudieron facturar los retiros. No se registró ningún cambio.'));
        }
        if (is_null($datos)) {
            return response('Error al guardar', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        // Como CI: quita "[0:n]={" (7 caracteres) y las llaves, y separa los ids
        $facturas = [];
        $detalles = [];
        foreach (explode(',', str_replace(['{', '}'], '', substr($datos, 7))) as $idFactura) {
            $idFactura = str_replace('=', '', $idFactura);
            $facturas[] = $tiquetes->factura($idFactura, null);
            $detalles[] = $tiquetes->detallesFactura($idFactura);
        }

        return response()->view('imprimibles.tiquetes.facturaVencidos', ['factura' => $facturas, 'result' => $detalles]);
    }

    /**
     * Retira la fila $fila del formulario con la factura que lleva la operación y acumula lo que devuelve
     * fn_retiro_nuevo ("{retiro,factura,egreso}").
     *
     * @param  array{factura: string, retiro: string, egresos: array<int, string>}  $retiros
     */
    private function retirarFila(Request $request, int $fila, mixed $negocio, mixed $usuario, string $fecha, array &$retiros): void
    {
        $post = $request->request;
        $resultado = (string) $this->retroventas->nueva($negocio, $usuario, $post->get('numContrato_'.$fila), $fecha, $post->get('valorContrato_'.$fila),
            $post->get('sobreContrato_'.$fila), $post->get('numMeses_'.$fila), $retiros['factura'], $post->get('descuentoContrato_'.$fila));
        $partes = explode(',', str_replace('}', '', substr($resultado, strpos($resultado, '{') + 1)));
        $retiros['retiro'] = $partes[0];
        if (isset($partes[1]) && $partes[1] > 0) {
            $retiros['factura'] = $partes[1];
        }
        if (isset($partes[2]) && $partes[2] > 0) {
            $retiros['egresos'][$fila - 1] = $partes[2];
        }
    }

    /**
     * WCD-FIN-007 · Abono a capital sin cerrar el contrato: la base cobra el interés del mes empezado, baja el capital y
     * conserva número, fecha y día de corte. Cierra la transacción que abrió guardar(); los rechazos de la base suben a
     * guardar(), que deshace todo.
     */
    private function abonoMismoContrato(Request $request, int $fila, int $negocio, int $usuario, string $fecha, string $ruta, MedioPago $medioPago, EnvioMekano $mekano): Response
    {
        $post = $request->request;
        if (AbonoCapitalService::pesosEnteros($post->get('descuentoContrato_'.$fila)) > 0) {
            DB::commit();

            return $this->volver($ruta, 'Un abono a capital no lleva descuento. Quite el descuento e intente de nuevo; no se guardó nada.');
        }
        $abono = $this->abonos->nuevo((int) $post->get('numContrato_'.$fila), $negocio, $usuario, $fecha, AbonoCapitalService::pesosEnteros($post->get('abonoCapital_'.$fila)));
        if (($errorPago = $medioPago->cerrar($request)) !== '') {
            DB::rollBack();

            return $this->volver($ruta, $errorPago);
        }
        DB::commit();
        $cuerpo = $this->informarMekano($mekano, $abono->factura ?? 'null');
        $respuesta = Respuestas::redirigir($ruta.'?limpiarSessionStorage=ok&abonoCapital='.$abono->id
            .($abono->factura > 0 ? "&clase=factura&idFactura={$abono->factura}&tipo=SOBRECOSTO" : ''));
        $respuesta->setContent($cuerpo);

        return $respuesta;
    }

    /**
     * Abono a capital de un contrato (C_RetroventaCompras::guardarAbonoCapital): valida los meses mínimos entre
     * abonos, retira el contrato, crea el contrato nuevo por capital − abono (siguiente consecutivo, mismos
     * artículos con el valor repartido en centavos) y lo relaciona en compra_rel_abono. Si algo falla se deshace
     * todo, también el retiro. Siempre cierra la transacción que abrió guardar().
     *
     * @param  array{factura: string, retiro: string, egresos: array<int, string>}  $retiros
     */
    private function abonoCapital(Request $request, int $fila, mixed $negocio, mixed $usuario, string $fecha, string $ruta, array $retiros,
        MedioPago $medioPago, EnvioMekano $mekano, ComprasService $compras, ImagenesService $imagenes, Configuracion $configuracion): Response
    {
        $post = $request->request;
        $compraId = $post->get('numContrato_'.$fila);
        $contrato = $this->retroventas->contrato($compraId);
        $articulos = $this->retroventas->articulos($compraId, $negocio);
        if ($contrato && (int) $contrato->sufijo > 1) {
            $intervalo = (new DateTime((string) $contrato->compra_fechaco))->diff(new DateTime($fecha));
            $minimos = $configuracion->entero('abono_capital_meses_min', 1);
            if ($intervalo->invert === 1 || $intervalo->y * 12 + $intervalo->m < $minimos) {
                DB::commit();

                return $this->volver($ruta, $minimos === 1 ? 'Debe haber pasado al menos 1 mes para realizar un abono.'
                    : 'Debe haber pasado al menos '.$minimos.' meses para realizar un abono.');
            }
        }
        try {
            $this->retirarFila($request, $fila, $negocio, $usuario, $fecha, $retiros);
        } catch (QueryException $e) {
            report($e);

            return $this->abortarAbono(ErrorOperacion::mensaje($e, 'No se pudo retirar el contrato del abono a capital. No se guardó ningún cambio.'), false);
        }
        if ((int) $retiros['retiro'] <= 0 || ! $contrato || ! $articulos) {
            return $this->abortarAbono('No se pudo retirar el contrato del abono a capital.');
        }
        $abono = (int) str_replace(['.', ','], '', (string) $post->get('abonoCapital_'.$fila));
        $capital = (float) $contrato->compra_valactual;
        if ($abono <= 0 || $abono >= $capital) {
            return $this->abortarAbono('El abono a capital debe ser mayor que cero y menor que el capital del contrato ('.number_format($capital, 0, ',', '.').').');
        }
        $tico = (int) $contrato->fk_tipo_compra;
        $valor = round($capital - $abono, 2);
        $nuevo = $compras->guardarCompra($this->cabeceraAbono($contrato, $compras->numeroContrato($tico, $negocio), $valor, $fecha, (string) $articulos[0]->fk_subgrupo),
            self::articulosAbono($articulos, $valor), $tico);
        if ($nuevo === 'Error' || (int) $nuevo <= 0) {
            return $this->abortarAbono('No se pudo crear el contrato nuevo del abono a capital.');
        }
        $this->retroventas->relacionarAbono((int) $contrato->compra_id, (int) $nuevo, $abono, (int) $contrato->fk_negocio);
        if (($errorPago = $medioPago->cerrar($request)) !== '') {
            DB::rollBack();

            return $this->volver('compras', $errorPago);
        }
        DB::commit();
        $imagenes->heredarFotos((int) $contrato->fk_negocio, (int) $contrato->compra_id, (int) $nuevo);
        $cuerpo = $this->informarMekano($mekano, $retiros['factura']);
        $impresion = match (true) {
            $tico === 4 => 'contrato_vehiculo',
            $tico !== 2 && $tico !== 5 => 'contrato',
            default => 'qr',
        };
        $respuesta = Respuestas::redirigir("compras?print=$impresion&idCompra=$nuevo");
        $respuesta->setContent($cuerpo);

        return $respuesta;
    }

    /**
     * Parámetros de dipei.fn_compra_nueva para el contrato del abono (cabeceraContratoAbono): mismo cliente,
     * negocio, usuario y avaluador del contrato original, plazo 4, sufijo siguiente y fecha real de la operación. La
     * fecha es el siguiente día de corte; si el mes no tiene ese día, el último (CodeIgniter se pasaba al mes siguiente).
     *
     * @return list<?string>
     */
    private function cabeceraAbono(stdClass $c, int $numero, float $valor, string $fecha, string $descripcionCaja): array
    {
        $original = new DateTime((string) $c->compra_fechaco);
        $abono = new DateTimeImmutable($fecha);
        $dia = (int) $original->format('d');
        $nueva = $abono->modify('first day of this month');
        if ((int) $abono->format('d') >= min($dia, (int) $abono->format('t'))) {
            $nueva = $nueva->modify('+1 month');
        }
        $nueva = $nueva->setDate((int) $nueva->format('Y'), (int) $nueva->format('m'), min($dia, (int) $nueva->format('t')));
        $sufijo = (int) $c->sufijo === 0 ? 2 : (int) $c->sufijo + 1;

        return [
            (string) (int) $c->fk_persona, (string) (int) $c->fk_negocio, (string) (int) $c->fk_usuario, (string) (int) $c->fk_avaluador,
            (string) $numero, (string) (int) $c->fk_tipo_compra, $nueva->format('Y-m-d'), '4', sprintf('%.2f', $valor),
            sprintf('%.2f', (float) $c->compra_sobre * 100), (string) $c->compra_obser, $descripcionCaja !== '' ? $descripcionCaja : 'NULL',
            (string) (int) $c->fk_estado_compra, null, 'false', '0.00', (string) $sufijo, $fecha,
        ];
    }

    /**
     * Artículos del contrato nuevo: los mismos, con $valor repartido en centavos (el último lleva el residuo).
     *
     * @param  list<stdClass>  $articulos
     * @return list<array<string, mixed>>
     */
    private static function articulosAbono(array $articulos, float $valor): array
    {
        $filas = max(1, count($articulos));
        $centavos = (int) round($valor * 100);
        $porFila = intdiv($centavos, $filas);
        $nuevos = [];
        foreach (array_values($articulos) as $i => $a) {
            $valorFila = $i === $filas - 1 ? $centavos - $porFila * ($filas - 1) : $porFila;
            $nuevos[] = [
                'deco_conse' => intval($a->item), 'fk_compra' => '', 'fk_subgrupo' => $a->fk_subgrupo, 'deco_descrip' => $a->descripcion,
                'deco_peso' => $a->peso, 'deco_peso_oro' => $a->deco_peso_oro, 'deco_valor' => number_format($valorFila / 100, 2, '.', ''),
                'deco_valminven' => '', 'Valor' => number_format($valor, 2, '.', ''),
            ];
        }

        return $nuevos;
    }

    /** Deshace el abono a capital (también el retiro) y vuelve a Compras con el motivo. */
    private function abortarAbono(string $mensaje, bool $agregarAviso = true): Response
    {
        DB::rollBack();

        return $this->volver('compras', $agregarAviso ? $mensaje.' No se guardó ningún cambio.' : $mensaje);
    }

    /** La factura se informa después de confirmar; en WolfCore queda por enviar (EnvioMekano). */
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

    /** Diseño nuevo con la regla prendida: el cajero pide el descuento desde la pantalla (WCD-FIN-014). */
    private function pideDescuento(): bool
    {
        return Interfaz::nueva() && $this->descuentos->exigeAprobacion();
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
