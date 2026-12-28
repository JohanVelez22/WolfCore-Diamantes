<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\ConsultaComprasService;
use App\Services\Compras\ConsultaContratoService;
use App\Services\Compras\MesesContratoService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\UbicacionArticulo;
use App\Support\Vista;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas › Compras: las cinco pantallas de consulta (permisos 52–56; los exigen los middleware de la ruta).
 * Migrado de compras/C_ConsultaCompras (Proyectodiamantes 3.9.0), con sus consultas AJAX (WCD-FEAT-053): la compra
 * con lo que debe a la fecha de trabajo, meses a otra fecha, artículos, vehículo, renovaciones, retiros, historial de
 * abonos a capital, separados y abonos. Las usan también las pantallas de operaciones. Todas piden sesión y un permiso
 * operativo (middleware de la ruta). Responden el JSON como texto HTML, igual que CodeIgniter (echo / die).
 */
class ConsultaComprasController extends Controller
{
    /**
     * Por tipo de compra: título, menú activo, color, vista y si acepta ?numero= (solo contratos).
     *
     * @var array<int, array{tittle: string, linkActivo: int, cardColor: string, vista: string, numero: bool}>
     */
    private const PANTALLAS = [
        1 => ['tittle' => 'Consulta de Compras', 'linkActivo' => 52, 'cardColor' => 'primary', 'vista' => 'vigentes', 'numero' => true],
        3 => ['tittle' => 'Consulta de Compras Mayores', 'linkActivo' => 53, 'cardColor' => 'info', 'vista' => 'vigentes', 'numero' => true],
        4 => ['tittle' => 'Consulta de Compras Vehículos', 'linkActivo' => 54, 'cardColor' => 'primary-dark', 'vista' => 'vigentes', 'numero' => true],
        2 => ['tittle' => 'Consulta de Compras Almacén', 'linkActivo' => 55, 'cardColor' => 'primary', 'vista' => 'almacen', 'numero' => false],
        5 => ['tittle' => 'Consulta de Compras Almacén Mayores', 'linkActivo' => 56, 'cardColor' => 'info', 'vista' => 'almacen', 'numero' => false],
    ];

    private const SIN_ACCESO = 'No puede consultar contratos de esa sucursal o de ese tipo.';

    public function vigentes(Request $request): Response
    {
        return $this->pantalla($request, 1);
    }

    public function mayores(Request $request): Response
    {
        return $this->pantalla($request, 3);
    }

    public function vehiculos(Request $request): Response
    {
        return $this->pantalla($request, 4);
    }

    public function almacen(Request $request): Response
    {
        return $this->pantalla($request, 2);
    }

    public function almacenMayores(Request $request): Response
    {
        return $this->pantalla($request, 5);
    }

    private function pantalla(Request $request, int $tipoCompra): Response
    {
        $pantalla = self::PANTALLAS[$tipoCompra];
        $datos = [
            'tittle' => $pantalla['tittle'],
            'consultasCompras' => true,
            'linkActivo' => $pantalla['linkActivo'],
            'cardColor' => $pantalla['cardColor'],
            'tipo_compra' => $tipoCompra,
            'sinMasScripts' => false,
            'mesesHabiles' => in_array($tipoCompra, [1, 3, 4], true) && app(MesesContratoService::class)->activo(),
        ];
        if ($pantalla['numero']) {
            // ?numero= con valor abre la pantalla con ese contrato (get_post lee primero el GET)
            $numero = $request->query->all()['numero'] ?? null;
            $datos['numeroCompra'] = ! empty($numero) ? $numero : null;
        }

        return response()->view('compras.consultas.'.$pantalla['vista'], $datos);
    }

    /** POST consultarCompras: la compra del negocio (o del negocio_id permitido) con lo que debe a la fecha de trabajo. */
    public function consultarCompras(Request $request, ConsultaComprasService $consultas, SesionCi $sesion, Permisos $permisos, UbicacionArticulo $ubicacion): Response
    {
        $post = $request->request;
        if (empty($post->get('compra')) || empty($post->get('tipo'))) {
            return self::texto(['error' => csp_script(' contrato_no_enviado();')]);
        }
        $numero = $post->get('compra');
        $tipoCompra = $post->get('tipo');
        $negocio = $this->negocioSolicitado($request, $sesion, $permisos);
        if ($negocio instanceof Response) {
            return $negocio;
        }
        $row = $consultas->compra($numero, $negocio, $tipoCompra, $sesion->get('fechaUsuario'));
        $traslado = [];
        if (in_array((int) $tipoCompra, [2, 5], true)) {
            [$traslado, $negocio] = $this->traslado($ubicacion, $row, $numero, $negocio, $tipoCompra, $post->get('recibido'));
            $row = isset($traslado['recibido']) ? $consultas->compra($numero, $negocio, $tipoCompra, $sesion->get('fechaUsuario')) : $row;
        }
        $abono = $consultas->abonoOrigen($numero, $negocio, $tipoCompra);
        if (! $row) {
            return self::texto(['error' => csp_script(' contrato_no_encontrado(); ')]);
        }
        $porcentaje = $row->compra_sobre * 100;
        $tipoCompra = $row->tipo_compra_id;
        $estado = $row->estado_compra_id;
        $valpro = intval($row->compra_valpro); // total pagado en renovaciones
        $valPorcentaje = $row->compra_valactual * $row->compra_sobre; // sobrecosto de un mes
        $meses = null;
        $debe = null;
        $retiro = null;
        $prorrogas = null;
        $hoy = date('Y-m-d');
        if (in_array((int) $tipoCompra, [1, 3, 4], true)) {
            if ($estado == 1 || $estado == 8) {
                $meses = $row->compra_fechaco > $hoy ? 0 : $row->meses_activa;
                $debe = $meses * $valPorcentaje - $valpro;
                $retiro = intval($debe) + $row->compra_valactual;
                $prorrogas = ($row->compra_fechaco > $hoy || $valPorcentaje == 0) ? 0 : $valpro / $valPorcentaje;
                if ($retiro < $row->compra_valactual) {
                    $retiro = $row->compra_valactual;
                }
            } elseif ($estado == 2) {
                $meses = $consultas->mesesHastaRetiro($row->compra_id);
                $debe = 0;
            }
        }

        return self::texto([
            'avaluador_id' => $row->avaluador_id,
            'avaluador' => $row->avaluador_nombre,
            'cedula' => $row->persona_cedula,
            'nombres' => $row->persona_nombre,
            'apellidos' => $row->persona_apellido,
            'telefono' => $row->persona_telefono,
            'porcentaje' => $porcentaje,
            'fecha' => $row->compra_fechaco,
            'meses' => $row->compra_fechaco > $hoy ? 0 : $meses,
            'mesesVencidos' => $estado == 2 ? 0 : max(0, $meses - $prorrogas), // Ya retirado no debe meses (WCD-FIX-025)
            'abonos' => number_format((float) $row->compra_valabon),
            // Con meses adelantados no debe nada: el adelanto no se devuelve (WCD-FIN-013)
            'sobrecosto' => number_format($row->compra_fechaco > $hoy ? 0 : max(0, (float) $debe)),
            'retroventa' => number_format((float) $retiro),
            'vencimiento' => $row->compra_fecvenci,
            'original' => number_format((float) $row->compra_valorico),
            'valor' => number_format((float) $row->compra_valactual),
            'venta' => number_format((float) $row->compra_valsal),
            'valorMinVentaAdmin' => isset($row->valor_min_venta_admin) ? number_format((float) $row->valor_min_venta_admin) : '',
            'renova_paga' => number_format($valpro),
            'renova_debe' => number_format($row->compra_fechaco > $hoy ? 0 : (float) $debe),
            'prorrogas' => number_format((float) $prorrogas),
            'observaciones' => $row->compra_obser,
            'tipo_compra_id' => $row->tipo_compra_id,
            'estado_compra_id' => $row->estado_compra_id,
            'estado_compra_nombre' => $row->estado_compra,
            'compra_id' => $row->compra_id,
            'compra_origen' => $row->compra_origen,
            'abono' => $abono,
        ] + $traslado);
    }

    /**
     * Compra directa y traslados entre sedes (WCD-REQ-007). El número lo pone cada sede, así que el que se digita puede ser
     * de un artículo propio o de uno recibido de otra: se avisa cuál es y se ofrecen los demás. Sin traslados no agrega nada.
     *
     * @return array{0: array{recibido?: int, avisoTraslado?: string, noDisponible?: bool, otros?: list<array{id: int, texto: string}>}, 1: int} datos para la pantalla y sede de la compra
     */
    private function traslado(UbicacionArticulo $ubicacion, ?stdClass $propia, mixed $numero, int $negocio, mixed $tipo, mixed $pedido): array
    {
        $recibidos = $ubicacion->recibidos($numero, $negocio, $tipo);
        $elegido = array_values(array_filter($recibidos, fn (stdClass $r): bool => $r->compra_id == $pedido))[0] ?? ($propia === null ? $recibidos[0] ?? null : null);
        $datos = [];
        if ($elegido !== null) {
            $datos = ['recibido' => (int) $elegido->compra_id, 'avisoTraslado' => "Este artículo es de {$elegido->sede} y está aquí por un traslado."];
        } elseif ($propia !== null && ($aviso = $ubicacion->aviso($propia->compra_id)) !== null) {
            $datos = ['avisoTraslado' => $aviso, 'noDisponible' => in_array((int) $propia->estado_compra_id, [3, 5], true)];
        }
        $otros = [];
        foreach ($recibidos as $r) {
            if ($r !== $elegido) {
                $otros[] = ['id' => (int) $r->compra_id, 'texto' => "Usar el N.º $numero de {$r->sede}: {$r->descripcion}"];
            }
        }
        if ($elegido !== null && $propia !== null) {
            $otros[] = ['id' => 0, 'texto' => "Usar el N.º $numero de esta sede"];
        }

        return [$datos + ($otros === [] ? [] : ['otros' => $otros]), $elegido === null ? $negocio : (int) $elegido->dueno_id];
    }

    /**
     * POST compras/C_ConsultaCompras/obtenerMesesVencidos: meses, sobrecosto y retroventa a la fecha elegida (o la de
     * trabajo). El mes empezado cuenta completo.
     */
    public function obtenerMesesVencidos(Request $request, ConsultaComprasService $consultas, SesionCi $sesion, Permisos $permisos): Response
    {
        $post = $request->request;
        if (empty($post->get('compra')) || empty($post->get('tipo'))) {
            return self::texto(['error' => csp_script(' contrato_no_enviado();')]);
        }
        $fechaFinal = self::cadena($post->get('fecha'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFinal) || ! strtotime($fechaFinal)) {
            $fechaFinal = $sesion->get('fechaUsuario');
        }
        $negocio = $sesion->get('negocioId');
        $negocioPost = (int) $post->get('negocio_id');
        if ($negocioPost > 0 && $permisos->negocioPermitido($negocioPost)) {
            $negocio = $negocioPost;
        }
        $row = $consultas->compra($post->get('compra'), $negocio, $post->get('tipo'), $sesion->get('fechaUsuario'));
        if (! $row) {
            return self::texto(['error' => csp_script(' contrato_no_encontrado();')]);
        }
        $valpro = intval($row->compra_valpro);
        $valPorcentaje = $row->compra_valactual * $row->compra_sobre;
        // WCD-FIX-007: los meses los cuenta la base, como al cobrar. CI restaba fechas en PHP y, después de un mes corto, mostraba
        // uno menos en contratos del 29, 30 o 31 (del 31 de enero al 1 de marzo: 1 en vez de 2).
        $meses = $consultas->mesesALaFecha($row->compra_id, date('Y-m-d', (int) strtotime($fechaFinal)));
        $debe = $meses * $valPorcentaje - $valpro;
        $retiro = intval(max(0, $debe)) + $row->compra_valactual; // el adelanto no se devuelve
        $prorrogas = $valPorcentaje == 0 ? 0 : $valpro / $valPorcentaje;

        return self::texto([
            'meses' => $meses,
            'mesesVencidos' => max(0, $meses - $prorrogas),
            'sobrecosto' => number_format(max(0, $debe)),
            'retroventa' => number_format($retiro),
            'prorrogas' => number_format($prorrogas),
            'renova_paga' => number_format($valpro),
            'renova_debe' => number_format($debe),
        ]);
    }

    /** POST compras/C_ConsultaCompras/consultarDetallesCompra (AJAX): artículos activos de la compra. */
    public function detalles(Request $request, ConsultaComprasService $consultas, SesionCi $sesion, Permisos $permisos, UbicacionArticulo $ubicacion): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $compra = $request->request->get('compra');
        if (empty($compra)) {
            return self::texto([]);
        }
        $negocio = $this->negocioSolicitado($request, $sesion, $permisos);

        return $negocio instanceof Response ? $negocio : self::texto($consultas->detalle($compra, $ubicacion->dueno($compra, $negocio)));
    }

    /** POST compras/C_ConsultaCompras/consultarDetallesCompraVehiculo (AJAX): vehículo activo de la compra. */
    public function detallesVehiculo(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $compra = $request->request->get('compra');

        return self::texto(empty($compra) ? [] : $consultas->vehiculo($compra, $sesion->get('negocioId')));
    }

    /** POST compras/C_ConsultaCompras/consultarRenovacionesCompra (AJAX). */
    public function renovaciones(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        return $this->conCompraYTipo($request, fn (mixed $compra, mixed $tipo): array => $consultas->renovaciones($compra, $sesion->get('negocioId'), $tipo));
    }

    /** POST compras/C_ConsultaCompras/consultarRetirosCompra (AJAX). */
    public function retiros(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        return $this->conCompraYTipo($request, fn (mixed $compra, mixed $tipo): array => $consultas->retiros($compra, $sesion->get('negocioId'), $tipo));
    }

    /** POST compras/C_ConsultaCompras/consultarHistorialAbono (AJAX): cadena de contratos por abono a capital. */
    public function historialAbono(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        return $this->conCompraYTipo($request, fn (mixed $compra): array => $consultas->historialAbono($compra, $sesion->get('negocioId')));
    }

    /** POST compras/C_ConsultaCompras/consultarSeparadosCompra (AJAX). */
    public function separados(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        return $this->conCompraYTipo($request, fn (mixed $compra): array => $consultas->separados($compra, $sesion->get('negocioId')));
    }

    /** POST compras/C_ConsultaCompras/consultarAbonosCompra (AJAX). */
    public function abonos(Request $request, ConsultaComprasService $consultas, SesionCi $sesion): Response
    {
        return $this->conCompraYTipo($request, fn (mixed $compra): array => $consultas->abonos($compra, $sesion->get('negocioId')));
    }

    /** GET contrato_buscar?q=&tipo=&negocio_id=&abiertos=: contratos por número, documento o nombre (WCD-CON-001). */
    public function buscarContrato(Request $request, ConsultaContratoService $contratos, SesionCi $sesion, Permisos $permisos): JsonResponse
    {
        $permitido = $this->tipoYSede($request, $sesion, $permisos);
        if ($permitido === null) {
            return self::json(['error' => self::SIN_ACCESO], 403);
        }
        $texto = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $request->string('q'))), 0, 60);
        $corto = mb_strlen($texto) < (ctype_digit($texto) ? 1 : 3);

        return self::json(['contratos' => $corto ? [] : $contratos->buscar($texto, $permitido['negocio'], $permitido['tipo'], $request->boolean('abiertos'))]);
    }

    /** GET contrato_ficha?numero=&tipo=&negocio_id=: el contrato con su deuda a la fecha de trabajo y su historia (WCD-CON-001). */
    public function fichaContrato(Request $request, ConsultaContratoService $contratos, SesionCi $sesion, Permisos $permisos): JsonResponse
    {
        $permitido = $this->tipoYSede($request, $sesion, $permisos);
        if ($permitido === null) {
            return self::json(['error' => self::SIN_ACCESO], 403);
        }
        $numero = (string) $request->string('numero');
        $fecha = (string) $sesion->get('fechaUsuario', date('Y-m-d'));
        $ficha = ctype_digit($numero) && strlen($numero) < 10 ? $contratos->ficha((int) $numero, $permitido['negocio'], $permitido['tipo'], $fecha) : null;

        return $ficha === null ? self::json(['error' => 'No hay un contrato con ese número en la sucursal elegida.'], 404) : self::json($ficha);
    }

    /**
     * Tipo de contrato y sede que pide la consulta, o null si el usuario no tiene la consulta de ese tipo o esa sede.
     *
     * @return array{tipo: int, negocio: int}|null
     */
    private function tipoYSede(Request $request, SesionCi $sesion, Permisos $permisos): ?array
    {
        $tipo = $request->integer('tipo');
        $negocio = $request->integer('negocio_id') ?: (int) $sesion->get('negocioId');
        $consulta = in_array($tipo, [1, 3, 4], true) ? self::PANTALLAS[$tipo]['linkActivo'] : null;

        return $consulta !== null && $permisos->tiene($consulta) && $permisos->negocioPermitido($negocio) ? ['tipo' => $tipo, 'negocio' => $negocio] : null;
    }

    /** @param array<string, mixed> $datos */
    private static function json(array $datos, int $estado = 200): JsonResponse
    {
        return response()->json($datos, $estado, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Solo AJAX (sin AJAX, vacío); sin compra o tipo, lista vacía. */
    private function conCompraYTipo(Request $request, callable $consulta): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $post = $request->request;
        if (empty($post->get('compra')) || empty($post->get('tipo'))) {
            return self::texto([]);
        }

        return self::texto($consulta($post->get('compra'), $post->get('tipo')));
    }

    /** Verificar::negocioSolicitado(): el negocio_id recibido si está permitido, el de la sesión si no llega. */
    private function negocioSolicitado(Request $request, SesionCi $sesion, Permisos $permisos): int|Response
    {
        $negocio = $request->request->get('negocio_id') ?: null;
        if ($negocio === null || $negocio === '') {
            return (int) $sesion->get('negocioId');
        }
        if (! $permisos->negocioPermitido($negocio)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return (int) $negocio;
    }

    /** echo json_encode() de CodeIgniter (null = sin salida). */
    private static function texto(mixed $datos): Response
    {
        return response($datos === null ? '' : json_encode($datos), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private static function cadena(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
