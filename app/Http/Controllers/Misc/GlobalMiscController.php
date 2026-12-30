<?php

namespace App\Http\Controllers\Misc;

use App\Http\Controllers\Controller;
use App\Services\Acceso\IngresoService;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Misc\GlobalMiscService;
use App\Services\Parametrizacion\NegocioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Interfaz;
use App\Support\Mayores;
use App\Support\Respuestas;
use App\Support\Vista;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas AJAX compartidas por muchas pantallas (departamentos, ciudades, grupos, subgrupos, cliente por cédula, sus
 * contratos y retiros, número de compra) y cambio de negocio y de fecha de trabajo. Migrado de misc/C_GlobalMisc
 * (Proyectodiamantes 3.9.0). Todas piden sesión; las de datos de clientes y contratos, además, un permiso operativo
 * (middleware de la ruta). Responden el JSON como texto HTML, igual que CodeIgniter (echo / die).
 */
class GlobalMiscController extends Controller
{
    public function __construct(private SesionCi $sesion, private GlobalMiscService $misc) {}

    /** consultar_estado_cliente (AJAX): departamentos con el POST estado_id primero. */
    public function estados(Request $request, ClientesService $clientes): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }

        return self::json(self::oNulo($clientes->estados((int) self::entero($request->request->get('estado_id')))));
    }

    /** consultar_ciudad_cliente (AJAX): ciudades del departamento con la del cliente primero. */
    public function ciudadesCliente(Request $request, ClientesService $clientes): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $post = $request->request;

        return self::json(self::oNulo($clientes->ciudades((int) self::entero($post->get('estado_id')), (int) self::entero($post->get('ciudad_id')))));
    }

    /** consultar_ciudad (AJAX): ciudades del departamento. */
    public function ciudades(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }

        return self::json($this->misc->ciudades((int) self::entero($request->request->get('estado_id'))));
    }

    /** consultar_grupo (AJAX): grupos de artículos para las filas nuevas del formulario de compra. */
    public function grupos(Request $request, ComprasService $compras): Response
    {
        return Vista::esAjax($request) ? self::json($compras->grupos()) : self::texto(null);
    }

    /** consultar_subgrupo (AJAX): subgrupos del grupo (o de cada uno de gruposId). */
    public function subgrupos(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $post = $request->request;

        return self::json($this->misc->subgrupos($post->get('grupo_id'), $post->get('gruposId') ?? ''));
    }

    /**
     * cambiar_negocio (AJAX): solo administradores y cajeros invitados, y solo a un negocio de su lista. Cambia los datos
     * del negocio en la sesión y la llave; al cajero invitado le cambia el perfil y el menú. Siempre responde el script
     * que recarga la página.
     */
    public function cambiarNegocio(Request $request, NegocioService $negocios, IngresoService $ingreso): Response
    {
        $recargar = ['error' => csp_script(' location.reload();')];
        if (! Vista::esAjax($request)) {
            return self::texto($recargar);
        }
        $negocioId = (int) self::entero($request->request->get('negocio'));
        $permitidos = (array) $this->sesion->get('negocios');
        $puede = $this->sesion->get('admin') === 't' || $this->sesion->get('cajeroInvitado') === true;
        if (! $puede || ! array_key_exists($negocioId, $permitidos)) {
            return self::texto($recargar);
        }
        $negocio = $negocios->datos($negocioId);
        if (empty($negocio)) {
            return self::texto($recargar);
        }
        $this->sesion->put([
            'negocioId' => $negocio->id,
            'negocio' => $negocio->nombre,
            'plazo' => $negocio->plazo,
            'sobre' => $negocio->sobrecosto,
            'manual' => $negocio->consecutivo,
            'negocioCodigo' => $negocio->codigo,
            'negocioPer' => $negocio->persona,
            'factura' => $negocio->factura,
            'negocioPropietario' => $negocio->propietario,
            'negocioNit' => $negocio->nit,
            'negocioDireccion' => $negocio->direccion,
            'negocioTelefono' => $negocio->telefono,
        ]);
        if ($this->sesion->get('cajeroInvitado') && $this->sesion->get('negocioId') == $this->sesion->get('negocioIdOri')) {
            $this->sesion->put(['control' => $this->sesion->get('controlOri')]);
            $this->redibujarMenu($ingreso);
        } elseif ($this->sesion->get('cajeroInvitado')) {
            $this->sesion->put(['control' => $this->misc->controlPerfil($this->sesion->get('mayor') == '1' ? '12' : '11')]);
            $this->redibujarMenu($ingreso);
        }
        $this->sesion->put(['key' => md5($this->sesion->get('usuarioId').'230916'.$negocio->id)]);

        return self::texto($recargar);
    }

    /**
     * POST ver_mayores (WCD-UX-040): enciende o apaga el interruptor «M» y vuelve a la pantalla donde estaba si sigue permitida.
     * Un cajero invitado en otra sede conserva allí el perfil de invitado (12 con mayores, 11 sin ellos), como en cambiarNegocio.
     */
    public function verMayores(Request $request, Mayores $mayores, IngresoService $ingreso): Response
    {
        $encender = $request->request->get('encender') === '1';
        $control = $mayores->disponible() ? $mayores->control($encender) : null;
        if ($control === null) {
            return Respuestas::redirigir('dashboard');
        }
        $visita = $this->sesion->get('cajeroInvitado') && $this->sesion->get('negocioId') != $this->sesion->get('negocioIdOri');
        $this->sesion->put([
            'controlOri' => $control,
            'control' => $visita ? $this->misc->controlPerfil($encender ? '12' : '11') : $control,
            'mayor' => $encender ? '1' : '0',
        ]);
        $this->redibujarMenu($ingreso);
        $pantalla = self::cadena($request->request->get('pantalla'));

        return Respuestas::redirigir(isset(Interfaz::rutasPermitidas($this->sesion)[$pantalla]) ? $pantalla : 'dashboard');
    }

    /** misc/C_GlobalMisc/cambiarFecha (AJAX): fecha de trabajo válida y dentro de fechaMin..fechaMax del usuario. */
    public function cambiarFecha(Request $request): Response
    {
        $error = ['error' => csp_script(' error_fecha();')];
        if (! Vista::esAjax($request)) {
            return self::texto($error);
        }
        $fechaUsuario = self::cadena($request->request->get('fechaUsuario'));
        $fecha = DateTime::createFromFormat('!Y-m-d', $fechaUsuario);
        if (! $fecha || $fecha->format('Y-m-d') !== $fechaUsuario
            || $fechaUsuario < $this->sesion->get('fechaMin') || $fechaUsuario > $this->sesion->get('fechaMax')) {
            return self::texto($error);
        }
        $this->sesion->put(['fechaUsuario' => $fechaUsuario, 'key' => md5($this->sesion->get('usuarioId').'230916'.$this->sesion->get('negocioId'))]);

        return self::texto(['error' => csp_script(" cambiar_fecha('".$fechaUsuario."');")]);
    }

    /** consultarCliente: datos del cliente por cédula, o {error: ''} si no existe. */
    public function cliente(Request $request, ClientesService $clientes): Response
    {
        if (! $request->request->has('cedula')) {
            return self::texto(['error' => csp_script(' cedula_no_enviada();')]);
        }
        $respuesta = ['error' => ''];
        foreach ($clientes->porCedula($request->request->get('cedula')) as $row) {
            $respuesta = [
                'id_persona' => $row->persona_id,
                'cedula' => $row->persona_cedula,
                'nombres' => $row->persona_nombre,
                'apellidos' => $row->persona_apellido,
                'telefono' => $row->persona_telefono,
                'direccion' => $row->persona_direccion,
                'email' => $row->persona_email,
                'estado' => $row->estado_id,
                'ciudad' => $row->ciudad_id,
            ];
        }

        return self::texto($respuesta);
    }

    /** consultarInformacionCompras: contratos vigentes o en remate del cliente del tipo en el negocio. */
    public function comprasCliente(Request $request): Response
    {
        $post = $request->request;
        if (! $post->has('idCliente')) {
            return self::texto(['error' => 'No llego cliente']);
        }
        $filas = $this->misc->comprasCliente($post->get('idCliente'), $this->sesion->get('negocioId'), $post->get('tipo'));

        return self::texto($filas ?: ['error' => 'Sin contratos']);
    }

    /** consultarInformacionRetiros: retiros activos del cliente del tipo en el negocio. */
    public function retirosCliente(Request $request): Response
    {
        $post = $request->request;
        if (! $post->has('idCliente')) {
            return self::texto(['error' => 'No llego cliente']);
        }
        $filas = $this->misc->retirosCliente($post->get('idCliente'), $this->sesion->get('negocioId'), $post->get('tipo'));

        return self::texto($filas ?: ['error' => 'Sin retiros']);
    }

    /** misc/C_GlobalMisc/consultarNumeroCompra (AJAX): número, fecha y valor de la compra del negocio. */
    public function numeroCompra(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            return self::texto(null);
        }
        $post = $request->request;

        return self::json($this->misc->numeroCompra($this->sesion->get('negocioId'), $post->get('compra'), $post->get('tipo')));
    }

    /** C_GlobalMisc::redibujarMenu(): menú de la sesión por niveles después de cambiar el perfil (cajero invitado). */
    private function redibujarMenu(IngresoService $ingreso): void
    {
        $niveles = ['0' => [], '1' => [], '2' => [], '3' => []];
        foreach ($ingreso->adquirirMenu((string) $this->sesion->get('control')) as $fila) {
            if (isset($niveles[$fila->menu_nivel])) {
                $niveles[$fila->menu_nivel][] = $fila;
            }
        }
        $this->sesion->put(['menuNivel0' => $niveles['0'], 'menuNivel1' => $niveles['1'], 'menuNivel2' => $niveles['2'], 'menuNivel3' => $niveles['3']]);
    }

    /** CI devuelve null (no una lista vacía) cuando la consulta no trae filas. */
    private static function oNulo(array $lista): ?array
    {
        return $lista === [] ? null : $lista;
    }

    /** echo json_encode() de CodeIgniter. */
    private static function json(mixed $datos): Response
    {
        return response(json_encode($datos), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** die(json_encode()) de CodeIgniter; null = sin salida. */
    private static function texto(mixed $datos): Response
    {
        return response($datos === null ? '' : json_encode($datos), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** El valor como lo convierte (int) en CI (un arreglo cuenta como 1 si tiene datos). */
    private static function entero(mixed $valor): int
    {
        return is_array($valor) ? ($valor === [] ? 0 : 1) : (int) $valor;
    }

    private static function cadena(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
