<?php

namespace App\Http\Controllers\ConsultaQr;

use App\Http\Controllers\Controller;
use App\Services\ConsultaQr\VistaClienteService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Qr\Metodos;
use App\Support\Respuestas;
use App\Support\UbicacionArticulo;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consulta pública del contrato por el QR impreso (no exige sesión): migrada de consulta_qr/C_info_contrato
 * (Proyectodiamantes 3.9.0). Rutas consulta_vista_cliente (QR del contrato), consulta_vista_cedula (el cliente
 * digita su cédula) e i (QR de la etiqueta). El parámetro del QR viene ofuscado (Metodos) y, si se acepta, queda
 * en la sesión compartida como compra_id. Máximo 5 cédulas erradas por IP cada 15 minutos y 10 por contrato cada
 * hora (caché de Laravel; en CodeIgniter era su caché de archivos).
 */
class InfoContratoController extends Controller
{
    /** Pantalla de Consulta de compras de cada tipo (redirección del QR del contrato y de la etiqueta). */
    private const CONSULTA_POR_TIPO = [
        '1' => 'consulta_compras', '2' => 'consulta_compras_almacen', '3' => 'consulta_compras_mayores',
        '4' => 'consulta_compras_vehiculos', '5' => 'consulta_compras_almacen_mayores',
    ];

    /** Sesión: compra de la etiqueta leída sin haber entrado. La abre IngresoController al entrar. */
    public const PENDIENTE = 'qr_pendiente';

    public function __construct(private SesionCi $sesion, private VistaClienteService $vistaCliente, private UbicacionArticulo $ubicacion) {}

    /**
     * GET consulta_vista_cliente: un usuario con sesión del mismo negocio va directo a la Consulta del contrato
     * (tipos 1, 3 y 4); los demás ven el formulario de la cédula con el logo del negocio.
     */
    public function vistaCliente(Request $request): Response
    {
        $this->recibirQr($request);
        $compraId = $this->sesion->get('compra_id');
        if ($this->sesion->get('key') && isset($compraId)) {
            $compra = $this->vistaCliente->tipoCompra((int) $compraId);
            if ($this->sesion->get('negocioId') == $compra?->id_negocio && in_array($compra?->tipo_compra, ['1', '3', '4'], true)) {
                return Respuestas::redirigir(self::CONSULTA_POR_TIPO[$compra->tipo_compra].'?numero='.$compra->id_contrato);
            }
        }

        return $this->pagina(['negocio' => $this->vistaCliente->negocioGlobus(isset($compraId) ? (int) $compraId : null)]);
    }

    /**
     * GET i?c=compra_id (QR de la etiqueta): con sesión de la sede donde está el artículo abre la Consulta del tipo de
     * compra. Sin sesión (WCD-REQ-017) guarda la compra para abrirla al entrar; de otra sede lo avisa. En los dos casos
     * vuelve al inicio, como el original. Un tipo sin pantalla deja solo el encabezado.
     */
    public function etiqueta(Request $request): Response
    {
        $get = $this->recibirQr($request);
        $c = (string) ($get['c'] ?? '');
        $compraId = ctype_digit($c) ? (int) $c : null;
        if (! empty($compraId) && strlen($c) <= 9) {
            if (! $this->sesion->get('key')) {
                $this->sesion->put(self::PENDIENTE, $compraId);

                return Respuestas::redirigir('');
            }
            $negocio = (int) $this->sesion->get('negocioId');
            $compra = $this->vistaCliente->tipoCompra($compraId);
            if ($compra !== null && $this->ubicacion->dueno($compraId, $negocio) === (int) $compra->id_negocio) {
                $tipo = (string) $compra->tipo_compra;

                return isset(self::CONSULTA_POR_TIPO[$tipo])
                    ? Respuestas::redirigir(self::CONSULTA_POR_TIPO[$tipo].'?numero='.$compra->id_contrato)
                    : $this->pagina(['soloCabecera' => true]);
            }
            $this->sesion->flash('error', $compra === null ? 'Esa etiqueta no corresponde a ningún artículo del programa.' : 'Ese artículo no está en la sede con la que entró. Cambie de sede para consultarlo.');
        }

        return Respuestas::redirigir('');
    }

    /**
     * POST consulta_vista_cedula (Cedula): si coincide con el cliente del contrato de la sesión muestra fechas,
     * valor, valor de retroventa a la fecha de trabajo, artículos y renovaciones; si no, cuenta un intento fallido.
     */
    public function vistaCedula(Request $request): Response
    {
        $this->recibirQr($request);
        $compraId = $this->sesion->get('compra_id');
        $datos = null;
        if ($request->post() !== [] && isset($compraId)) {
            if ($this->intentosAgotados($request, (int) $compraId)) {
                $datos = ['error' => 'Demasiados intentos. Intente de nuevo en 15 minutos.'];
            } else {
                $filas = $this->vistaCliente->infoBasica((int) $compraId, $request->post('Cedula'));
                if ($filas !== []) {
                    $datos = $this->datosContrato($filas, $this->vistaCliente->negocioGlobus((int) $compraId), (int) $compraId);
                } else {
                    $this->registrarIntentoFallido($request, (int) $compraId);
                    $datos = ['error' => 'Error'];
                }
            }
        }

        return $this->pagina($datos === null ? [] : ['datos' => $datos]);
    }

    /**
     * Constructor de C_info_contrato: decodifica el parámetro del QR (encima de los parámetros normales, como en
     * $_GET) y, si CompraId es un número y el QR se acepta, lo deja en la sesión.
     *
     * @return array<string, mixed>
     */
    private function recibirQr(Request $request): array
    {
        $get = array_merge($request->query->all(), Metodos::desencriptar($request->getRequestUri()));
        $compra = is_string($get['CompraId'] ?? null) ? $get['CompraId'] : '';
        if ($compra !== '' && ctype_digit($compra) && $this->qrAceptado((int) $compra, $get)) {
            $this->sesion->put('compra_id', (int) $compra);
        }

        return $get;
    }

    /**
     * qrAceptado: firma correcta sí, firma errada no; sin firma (contratos impresos antes de v10) solo si el
     * contrato se creó antes de QR_FIRMA_DESDE (sin esa fecha se aceptan todos). Cada QR sin firma aceptado queda
     * en el log.
     *
     * @param  array<string, mixed>  $get
     */
    private function qrAceptado(int $compraId, array $get): bool
    {
        $firma = Metodos::estadoFirma($get);
        if ($firma !== null) {
            return $firma;
        }
        $desde = (string) config('wolfcore.qr.firma_desde');
        $aceptado = $desde === '' || $this->vistaCliente->creadaAntesDe($compraId, $desde);
        if ($aceptado) {
            logger()->info('QR de contrato sin firma aceptado: compra '.$compraId.($desde === '' ? ' (QR_FIRMA_DESDE sin configurar)' : ' (anterior a '.$desde.')').'.');
        }

        return $aceptado;
    }

    /**
     * datosContrato: datos para la vista (tipos 1, 3 y 4; otro tipo, arreglo vacío como el original). Valor de
     * retroventa a la fecha de trabajo de la sesión (hoy sin sesión): meses empezados x sobrecosto - prórrogas
     * pagadas + valor, nunca menos que el valor (mismo cálculo que el original).
     *
     * @param  list<\stdClass>  $filas
     * @return array<string, mixed>
     */
    private function datosContrato(array $filas, ?string $idNegocio, int $compraId): array
    {
        $estadoCompra = '';
        $tipoCompra = null;
        $fechaTrabajo = (string) $this->sesion->get('fechaUsuario');
        if ($fechaTrabajo === '') {
            $fechaTrabajo = date('Y-m-d');
        }
        foreach ($filas as $row) {
            $estadoCompra = $row->estado_compra;
            $tipoCompra = $row->tipo_compra;
            $fechaInicio = $row->f_compra;
            $fechaVencimiento = $row->f_vencimiento;
            $valorContrato = number_format((float) $row->valor_contrato);
            $porcentaje = ($row->porcentaje_compra) * 100;
            $valorPorcentaje = $row->valor_contrato * $row->porcentaje_compra;
            $prorrogasPagas = intval($row->compra_valpro);
            $idCompra = $row->id_compra;
            $hasta = date_add(new DateTime($fechaTrabajo), date_interval_create_from_date_string('-1 days'));
            $diferencia = (new DateTime($fechaInicio))->diff($hasta);
            $meses = ($diferencia->y * 12) + $diferencia->m + 1;
            $debe = $meses * $valorPorcentaje - $prorrogasPagas;
            $retiro = intval($debe) + $row->valor_contrato;
            if ($retiro < $row->valor_contrato) {
                $retiro = $row->valor_contrato;
            }
        }
        if (! in_array((string) $tipoCompra, ['1', '3', '4'], true)) {
            return [];
        }

        return [
            'idNegocio' => $idNegocio,
            'tipoCompra' => $tipoCompra,
            'compraCompra' => $idCompra,
            'fechaInicio' => $fechaInicio,
            'fechaVencimiento' => $fechaVencimiento,
            'valorContrato' => $valorContrato,
            'valorRetiro' => number_format($retiro),
            'porcentaje' => $porcentaje,
            'descripcion' => (string) $tipoCompra === '4' ? $this->vistaCliente->vehiculos($compraId) : $this->vistaCliente->articulos($compraId),
            'listadoProrrogas' => (string) $tipoCompra === '1' ? $this->vistaCliente->prorrogasFacturadas($compraId) : $this->vistaCliente->prorrogasNumeradas($compraId),
            'estadoCompra' => $estadoCompra,
        ];
    }

    private function intentosAgotados(Request $request, int $compraId): bool
    {
        return (int) Cache::get($this->claveIntentos($request)) >= (int) config('wolfcore.qr.max_intentos_ip')
            || (int) Cache::get('qr_intentos_compra_'.$compraId) >= (int) config('wolfcore.qr.max_intentos_contrato');
    }

    /** Suma un intento fallido a la IP (15 minutos) y al contrato (1 hora); cada fallo renueva el plazo. */
    private function registrarIntentoFallido(Request $request, int $compraId): void
    {
        $clave = $this->claveIntentos($request);
        Cache::put($clave, (int) Cache::get($clave) + 1, 900);
        $claveCompra = 'qr_intentos_compra_'.$compraId;
        Cache::put($claveCompra, (int) Cache::get($claveCompra) + 1, 3600);
    }

    /** Intentos por IP: ip_address() de CodeIgniter con proxy_ips vacío es REMOTE_ADDR. */
    private function claveIntentos(Request $request): string
    {
        return 'qr_intentos_'.md5((string) $request->server('REMOTE_ADDR', ''));
    }

    /** @param  array<string, mixed>  $datos */
    private function pagina(array $datos): Response
    {
        return response()->view('consulta_qr.pagina', $datos + [
            'tittle' => 'Consulta QR',
            'linkActivo' => 53,
            'cardColor' => 'info',
            'sinMasScripts' => false,
        ]);
    }
}
