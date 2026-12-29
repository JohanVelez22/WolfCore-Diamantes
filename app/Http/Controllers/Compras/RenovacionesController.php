<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Compras\AbonoCapitalService;
use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Compras\MesesContratoService;
use App\Services\Compras\RenovacionesService;
use App\Services\Compras\RetroventasService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    private const SIN_ACCESO = 'No puede consultar contratos de esa sucursal o de ese tipo.';

    public function __construct(private RenovacionesService $renovaciones, private SesionCi $sesion, private CuentasSedesService $cuentas,
        private AbonoCapitalService $abonos, private DescuentoGraciaService $gracia, private MesesContratoService $meses) {}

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
     * POST renovar_compras: botón Renovar de Consultas. Exige el permiso de renovación del tipo (WCD-SEC-018).
     */
    public function renovar(Request $request, Permisos $permisos): Response
    {
        $tipo = (int) $request->post('tipoCompra');
        $operacion = [1 => 9, 3 => 10, 4 => 11];
        if (! isset($operacion[$tipo]) || ! $permisos->tiene($operacion[$tipo])) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = $this->negocio($request);
        if (! $permisos->negocioPermitido((int) $negocio)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return $this->vista($tipo, [
            'numero_renovacion' => $this->renovaciones->numeroRenovacion($negocio, $tipo),
            'numero_factura' => $tipo === 1 ? $this->renovaciones->numeroFactura($negocio, $tipo) : 0,
            'negocioElegido' => $negocio,
            'numeroCompra' => $request->post('numeroCompra'),
        ]);
    }

    /** GET renovacion_buscar?q=&tipo=&negocio_id=&fecha=: contratos por renovar por número, documento o nombre. */
    public function buscar(Request $request, LiquidacionRenovacionService $liquidacion, Permisos $permisos): JsonResponse
    {
        $datos = $this->consultaDe($request, $permisos);
        if ($datos === []) {
            return $this->json(['error' => self::SIN_ACCESO], 403);
        }
        [$tipo, $negocio, $fecha] = $datos;
        $texto = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $request->string('q'))), 0, 60);

        return $this->json(['contratos' => mb_strlen($texto) < (ctype_digit($texto) ? 1 : 3) ? [] : $liquidacion->buscar($texto, $negocio, $tipo, $fecha)]);
    }

    /** GET renovacion_liquidar?numero=&tipo=&negocio_id=&fecha=: lo que debe, opciones de meses e historial. */
    public function liquidar(Request $request, LiquidacionRenovacionService $liquidacion, Permisos $permisos): JsonResponse
    {
        $datos = $this->consultaDe($request, $permisos);
        if ($datos === []) {
            return $this->json(['error' => self::SIN_ACCESO], 403);
        }
        [$tipo, $negocio, $fecha] = $datos;
        $numero = (string) $request->string('numero');
        $resultado = ctype_digit($numero) && strlen($numero) < 10 ? $liquidacion->liquidar((int) $numero, $negocio, $tipo, $fecha) : null;
        if ($resultado !== null && $negocio === (int) $this->sesion->get('negocioId')) {
            $conDescuento = fn (array $c): array => $c + ['descuento' => $this->gracia->aprobado($c['id'], $c['debe'], $fecha)];
            $resultado['contrato'] = $conDescuento($resultado['contrato']);
            $resultado['otros'] = array_map($conDescuento, $resultado['otros']);
        }

        return $resultado === null ? $this->json(['error' => 'No hay un contrato con ese número en la sucursal elegida.'], 404) : $this->json($resultado);
    }

    /** GET renovacion_resultado?contratos=id:meses,id:meses&tipo=&negocio_id=&fecha=: cómo queda cada contrato de la lista antes de cobrar (WCD-UX-026). */
    public function resultado(Request $request, Permisos $permisos): JsonResponse
    {
        $datos = $this->consultaDe($request, $permisos);
        if ($datos === []) {
            return $this->json(['error' => self::SIN_ACCESO], 403);
        }
        [$tipo, $negocio, $fecha] = $datos;
        preg_match_all('/(?:^|,)(\d{1,9}):(\d{1,3})(?=,|$)/D', (string) $request->string('contratos'), $partes);
        $pagos = array_slice(array_combine(array_map(intval(...), $partes[1]), array_map(intval(...), $partes[2])), 0, 100, true);

        return $this->json(['contratos' => $this->meses->resultado($pagos, $negocio, $tipo, $fecha)]);
    }

    /**
     * Tipo, sede y fecha de una consulta para renovar; vacío si el usuario no puede verla. La fecha fuera del rango de
     * trabajo se cambia por la de la sesión, como en obtenerMesesVencidos.
     *
     * @return array{}|array{0: int, 1: int, 2: string}
     */
    private function consultaDe(Request $request, Permisos $permisos): array
    {
        $tipo = $request->integer('tipo');
        $propio = (int) $this->sesion->get('negocioId');
        $negocio = $request->integer('negocio_id') ?: $propio;
        if (! isset(self::TIPOS[$tipo]) || ! $permisos->tiene(self::TIPOS[$tipo][1]) || ($negocio !== $propio && ! $permisos->negocioPermitido($negocio))) {
            return [];
        }

        return [$tipo, $negocio, FechaOperacion::validar($request->query('fecha'), $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'))
            ?? (string) $this->sesion->get('fechaUsuario', date('Y-m-d'))];
    }

    /** @param array<string, mixed> $datos */
    private function json(array $datos, int $estado = 200): JsonResponse
    {
        return response()->json($datos, $estado, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * POST guardar_renovacion: una renovación por contrato (numContrato_i, valor_i, numMeses_i) en una transacción; la
     * primera crea la factura y las demás se suman a ella. Vuelve a la pantalla con la factura o el comprobante.
     */
    public function guardar(Request $request, MedioPago $medioPago, EnvioMekano $mekano, RetroventasService $retroventas, Permisos $permisos): Response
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
                    ? FechaOperacion::aviso($this->sesion)
                    : 'No hay contratos para renovar.');

                return Respuestas::redirigir($ruta);
            }
            if (! $retroventas->permitidos(array_map(fn (int $i): mixed => $post->get('numContrato_'.$i), range(1, $tope)), [1 => [9], 3 => [10], 4 => [11]], $permisos)) {
                DB::commit();
                $this->sesion->flash('error', 'Su usuario no puede renovar ese tipo de contrato. No se registró ningún cambio.');

                return Respuestas::redirigir($ruta);
            }
            if (($diferencia = RenovacionesService::listaDistinta($post->all(), $tope)) !== '') {
                DB::commit();
                Log::error('Renovación no guardada. Usuario '.(int) $usuario.', negocio '.(int) $negocio.': '.$diferencia);
                $this->sesion->flash('error', $diferencia);

                return Respuestas::redirigir($ruta);
            }
            $factura = 'null';
            $prorroga = 'null';
            // WCD-FIN-008 y 011: contrato de otra sede → el efectivo entra a la caja de esta y queda por entregar; lo de banco no
            $recibe = (int) $this->sesion->get('negocioId');
            $otraSede = (int) $negocio !== $recibe && $this->cuentas->activo();
            $recibido = ['efectivo' => 0.0, 'banco' => 0.0];
            if ($otraSede) {
                $this->cuentas->esperar((int) $negocio, $recibe);
            }
            if ((int) $negocio !== $recibe && preg_grep('/^descuento_/', array_map(strval(...), $post->keys())) !== []) {
                DB::commit();
                $this->sesion->flash('error', 'El descuento por días de gracia solo se usa en la sucursal del contrato. No se guardó nada.');

                return Respuestas::redirigir($ruta);
            }
            if (($cambio = $this->renovaciones->contratoCambiado($post->all(), $tope, (int) $negocio)) !== '') {
                DB::commit();
                $this->sesion->flash('error', $cambio);

                return Respuestas::redirigir($ruta);
            }
            $pagos = [];
            for ($i = 1; $i <= $tope; $i++) {
                $pagos[(int) $post->get('numContrato_'.$i)] = min(999, max(0, (int) $post->get('numMeses_'.$i)));
            }
            $antes = $this->meses->resultado($pagos, (int) $negocio, null, $fecha);
            for ($i = 1; $i <= $tope; $i++) {
                $resultado = (string) $this->renovaciones->nueva($negocio, $usuario, $post->get('numContrato_'.$i), $fecha,
                    $post->get('valor_'.$i), $post->get('numMeses_'.$i), $factura, $prorroga);
                // fn_prorroga_nueva devuelve "[0:1]={llave,factura}": la factura de la primera la usan las demás
                $partes = explode(',', str_replace('}', '', substr($resultado, strpos($resultado, '{') + 1)));
                $prorroga = $partes[0];
                if (isset($partes[1]) && $partes[1] > 0) {
                    $factura = $partes[1];
                }
                // WCD-FIN-019: la base revisa que esté aprobado, que no haya vencido y que el contrato quede al día
                if (($descuento = AbonoCapitalService::pesosEnteros($post->get('descuento_'.$i))) > 0) {
                    $this->gracia->descontar((int) $post->get('numContrato_'.$i), (int) $usuario, $descuento);
                }
                if ($otraSede) {
                    $parte = $this->cuentas->registrar((int) $post->get('numContrato_'.$i), $recibe, (int) $usuario);
                    $recibido = ['efectivo' => $recibido['efectivo'] + $parte['efectivo'], 'banco' => $recibido['banco'] + $parte['banco']];
                }
            }
            if (($errorPago = $medioPago->cerrar($request)) !== '') {
                DB::rollBack();
                $this->sesion->flash('error', $errorPago);

                return Respuestas::redirigir($ruta);
            }
            $hecho = $antes === [] ? '' : MesesContratoService::aviso($antes, $this->meses->resultado(array_map(fn (): int => 0, $pagos), (int) $negocio, null, $fecha));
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
        if ($hecho !== '' && ! $otraSede) {
            $this->sesion->flash('ok', $hecho);
        }
        if ($otraSede) {
            $sede = isset($permitidos[(int) $negocio]) ? html_entity_decode($permitidos[(int) $negocio], ENT_QUOTES) : 'la sucursal del contrato';
            $avisos = array_filter([$hecho]);
            if ($recibido['efectivo'] > 0) {
                $avisos[] = 'Recibió $'.number_format($recibido['efectivo'], 0, ',', '.')." que NO son de esta sucursal: son de $sede. Apártelos y registre la entrega cuando se los lleve el mensajero.";
            }
            if ($recibido['banco'] > 0) {
                $avisos[] = 'Por banco entraron $'.number_format($recibido['banco'], 0, ',', '.')." de un contrato de $sede: no tiene que entregarlos.";
            }
            $this->sesion->flash('alerta', implode(' ', $avisos));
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
            'mesesHabiles' => $this->meses->activo(),
            'cobroOtraSede' => $this->cuentas->activo(),
            'abonoMismoContrato' => $tipo !== 4 && $this->abonos->mismoContrato(),
        ]);
    }
}
