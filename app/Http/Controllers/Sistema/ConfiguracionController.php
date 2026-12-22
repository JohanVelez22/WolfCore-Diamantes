<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\PanelService;
use App\Services\Gerencia\PrevencimientosService;
use App\Services\Remates\ConceptosRemateService;
use App\Services\Sistema\ConfiguracionService;
use App\Services\Sistema\EstadoConfiguracionService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opciones › Centro de Configuración (permiso 128 por el middleware; las acciones que modifican exigen además el
 * 129): sistema/C_Configuracion de Proyectodiamantes 3.9.0. Pantalla con el panel de estado, accesos a las pantallas
 * de configuración, ajustes de dipei.configuracion, vista previa del aviso de vencimiento, reglas de vencidos,
 * conceptos de remate e historial de cambios (WCD-FEAT-030 las acciones AJAX; WCD-FEAT-041 pantalla y panel).
 */
class ConfiguracionController extends Controller
{
    public function __construct(private SesionCi $sesion, private Permisos $permisos, private ConfiguracionService $configuracion) {}

    /**
     * Pantallas de configuración que ya existen, en el orden de la pantalla: permiso => [ruta, nombre, ícono, para qué sirve].
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string}>
     */
    private const ACCESOS = [
        76 => ['negocio', 'Información Punto', 'fa fa-store', 'Datos del negocio que se imprimen, plazo, sobrecosto, resoluciones DIAN e impresora POS.'],
        71 => ['usuarios', 'Usuarios', 'fa fa-users-gear', 'Usuarios, roles, permisos y desbloqueo.'],
        77 => ['avaluadores', 'Avaluadores', 'fa fa-user-tie', 'Quién avalúa cada compra.'],
        111 => ['avaluo_joyas', 'Precios del oro', 'fa fa-coins', 'Valor por gramo por pureza (contrato y compra directa) y dólar del día.'],
        114 => ['indicadores', 'Metas del mes', 'fa fa-bullseye', 'Ventas, contratos, capitalización, cartera vencida y rotación.'],
        91 => ['precios_almacen', 'Precios Almacén', 'fa fa-tags', 'Ajuste masivo de precios de venta del almacén.'],
        81 => ['parametros', 'Parámetros Planos', 'fa fa-file-signature', 'Cuentas de cada operación en los archivos planos contables.'],
        90 => ['plan_cuentas', 'Plan de Cuentas', 'fa fa-sitemap', 'Catálogo de cuentas contables y cuadre de los planos.'],
        89 => ['facte_estado', 'Facturación Electrónica', 'fa fa-file-invoice-dollar', 'Facturas por enviar, con error y reenvío a Mekano.'],
        88 => ['mensajes', 'SMS y WhatsApp', 'fa fa-envelope', 'Difusión de mensajes a clientes.'],
        100 => ['respaldos', 'Copias de Seguridad', 'fa fa-database', 'Respaldo manual, automático, verificación y restauración de prueba.'],
        101 => ['estado_sistema', 'Estado del Sistema', 'fa fa-heart-pulse', 'Versiones, parches, migraciones, disco y seguridad.'],
        84 => ['eventos', 'Eventos', 'fa fa-clock-rotate-left', 'Auditoría de todo lo que cambia, incluidos estos ajustes.'],
    ];

    /**
     * Grupos de ajustes: clave => [título, ícono, explicación].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const GRUPOS = [
        'avisos' => ['Avisos al cliente', 'fa fa-comment-sms', 'Texto del recordatorio de vencimiento y ciclo de avisos.'],
        'sesion' => ['Sesión y seguridad', 'fa fa-user-lock', 'Cierre automático de la sesión en cajas compartidas.'],
        'operaciones' => ['Operaciones', 'fa fa-cash-register', 'Reglas de separados y abonos a capital.'],
        'impresion' => ['Impresión', 'fa fa-print', 'Valores que se proponen al imprimir.'],
        'panel' => ['Panel de estado', 'fa fa-gauge', 'Cuándo avisa este panel.'],
    ];

    /** GET centro_configuracion: la pantalla completa. */
    public function index(Gerencia $gerencia, EstadoConfiguracionService $estado, Configuracion $ajustes, PanelService $panel, ConceptosRemateService $conceptos): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $fecha = $gerencia->fechaTrabajo();
        $items = $estado->estado($negocio, $fecha);
        $accesos = [];
        foreach (self::ACCESOS as $permiso => $a) {
            if ($this->permisos->tiene($permiso)) {
                $accesos[] = ['ruta' => $a[0], 'nombre' => $a[1], 'icono' => $a[2], 'texto' => $a[3]];
            }
        }
        // Ajustes por grupo, en el orden de GRUPOS (un grupo nuevo en la tabla aparece al final)
        $grupos = [];
        foreach ($ajustes->todos() as $f) {
            $grupos[$f->grupo][] = $f;
        }
        $ordenados = [];
        foreach (array_keys(self::GRUPOS) as $g) {
            if (isset($grupos[$g])) {
                $ordenados[$g] = $grupos[$g];
            }
        }

        return response()->view('sistema.configuracion', [
            'tittle' => 'Centro de Configuración',
            'linkActivo' => 128,
            'conDatatables' => false,
            'sinMasScripts' => false,
            'fecha' => $fecha,
            'items' => $items,
            'cuenta' => EstadoConfiguracionService::cuenta($items),
            'accesos' => $accesos,
            'grupos' => $ordenados + array_diff_key($grupos, $ordenados),
            'infoGrupos' => self::GRUPOS,
            'historial' => $this->configuracion->historial(50),
            'puedeModificar' => $this->permisos->tiene(129),
            'puedeEventos' => $this->permisos->tiene(84),
            'negocio' => $panel->datosNegocio($negocio),
            'puedeNegocio' => $this->permisos->tiene(76),
            'integraciones' => (bool) config('wolfcore.integraciones_externas'),
            'migrada' => (bool) $ajustes->todos(),
            'vencidos' => $this->configuracion->parametrosVencidos(),
            'conceptosRemate' => $conceptos->conceptos(true),
            'vencidosHoy' => $this->configuracion->contratosPorParametro($negocio, $fecha),
            'tiposVencidos' => ConfiguracionService::TIPOS_VENCIDOS,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET configuracion_estado (AJAX): panel de estado recalculado. */
    public function estado(Request $request, Gerencia $gerencia, EstadoConfiguracionService $estado): Response
    {
        Gerencia::soloAjax($request);
        $items = $estado->estado((int) $this->sesion->get('negocioId'), $gerencia->fechaTrabajo());
        foreach ($items as &$i) {
            $i['url'] = $i['puede'] ? Vista::url($i['ruta']) : null;
        }
        unset($i);

        return Gerencia::json(['ok' => true, 'items' => $items, 'cuenta' => EstadoConfiguracionService::cuenta($items), 'hora' => date('H:i')]);
    }

    /**
     * POST configuracion_guardar: ajuste[clave] = valor (solo los que se envían) y motivo opcional. Todo o nada:
     * si un valor no es válido no se guarda ninguno.
     */
    public function guardar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $ajustes = $request->post('ajuste');
        if (! is_array($ajustes) || ! $ajustes) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'No llegó ningún ajuste para guardar.']);
        }
        $motivo = trim((string) preg_replace('/\s+/', ' ', (string) $request->post('motivo')));

        return Gerencia::json($this->configuracion->guardar($ajustes, $this->sesion->get('usuarioId'), (string) $request->ip(), $motivo));
    }

    /**
     * POST configuracion_vista_previa: el aviso de vencimiento con la plantilla recibida para dos contratos de
     * ejemplo (por vencer y vencido), con el nombre y el teléfono del punto; valida como al guardar.
     */
    public function vistaPrevia(Request $request, Configuracion $ajustes, Gerencia $gerencia): Response
    {
        Gerencia::soloAjax($request);
        $fila = $ajustes->fila('aviso_texto');
        $plantilla = (string) $request->post('plantilla');
        if ($fila) {
            [$ok, $v] = Configuracion::validar($fila, $plantilla);
            if (! $ok) {
                return Gerencia::json(['ok' => false, 'mensaje' => $v]);
            }
            $plantilla = $v;
        }
        $ejemplos = [];
        foreach ([['Por vencer (en 5 días)', 5], ['Vencido (hace 3 días)', -3]] as $e) {
            $c = (object) ['cliente' => 'MARÍA FERNANDA GÓMEZ', 'numero' => '58110',
                'vence' => date('Y-m-d', (int) strtotime($gerencia->fechaTrabajo().' '.($e[1] >= 0 ? '+' : '').$e[1].' day')),
                'dias' => $e[1], 'valor_prorroga' => 45000];
            $texto = PrevencimientosService::textoAviso($c, $this->sesion->get('negocio'), $this->sesion->get('negocioTelefono'), $plantilla);
            $ejemplos[] = ['titulo' => $e[0], 'texto' => $texto, 'caracteres' => mb_strlen($texto)];
        }

        return Gerencia::json(['ok' => true, 'ejemplos' => $ejemplos]);
    }

    /** POST configuracion_vencidos_guardar: crea (id 0) o cambia una regla de vencidos. */
    public function vencidosGuardar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($this->configuracion->guardarParametroVencido($request->post('id'), $request->post('tipo'), $request->post('desde'),
            $request->post('hasta'), $request->post('meses'), $this->sesion->get('negocioId')));
    }

    /** POST configuracion_vencidos_activo: activa (1) o desactiva (otro valor) una regla. */
    public function vencidosActivo(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($this->configuracion->activarParametroVencido((int) $request->post('id'), $request->post('activo') === '1'));
    }

    /** POST configuracion_conceptos_guardar: crea (id 0) o cambia un concepto de remate. */
    public function conceptosGuardar(Request $request, ConceptosRemateService $conceptos): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($conceptos->guardar((int) $request->post('id'), $request->post('nombre'), $request->post('orden')));
    }

    /** POST configuracion_conceptos_activo: activa (1) o desactiva (otro valor) un concepto de remate. */
    public function conceptosActivo(Request $request, ConceptosRemateService $conceptos): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($conceptos->activar((int) $request->post('id'), $request->post('activo') === '1'));
    }
}
