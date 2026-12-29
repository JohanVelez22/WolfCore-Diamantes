<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\ConsultaQr\InfoContratoController;
use App\Http\Controllers\Controller;
use App\Services\Acceso\IngresoService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\IpCliente;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inicio y cierre de sesión (C_Login de CodeIgniter). La sesión que deja es la misma que dejaba
 * CodeIgniter, así que todas las pantallas que aún no migran siguen funcionando sin volver a entrar.
 *
 * Rutas: iniciar_sesion (POST), cerrar_sesion y misc/C_Login/cerrarSesion.
 */
class IngresoController extends Controller
{
    public function __construct(private IngresoService $ingreso, private SesionCi $sesion) {}

    public function ingresar(Request $request): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return Respuestas::redirigir('');
        }
        $ip = IpCliente::de($request);
        $usuario = trim((string) $request->input('usuario'));
        $password = (string) $request->input('password');

        if ($bloqueo = $this->bloqueoPorIp($ip)) {
            $this->sesion->flash(['alerta' => 'error_usuario()', 'bloqueo_segundos' => $bloqueo[0], 'bloqueo_mensaje' => $bloqueo[1]]);

            return Respuestas::redirigir('');
        }

        $userid = $this->ingreso->verificarUsuario(strtolower($usuario), $password, $ip);
        if (empty($userid)) {
            $this->sesion->flash('alerta', 'error_usuario()');
            $segundos = $this->ingreso->segundosBloqueo(strtolower($usuario));
            if ($segundos > 0) {
                $minutos = (int) ceil($segundos / 60);
                $this->sesion->flash([
                    'bloqueo_segundos' => $segundos,
                    'bloqueo_mensaje' => 'Usuario bloqueado temporalmente por intentos fallidos. Intente de nuevo en '.$minutos.($minutos == 1 ? ' minuto' : ' minutos').' o pida a un administrador que lo desbloquee.',
                ]);
            }

            return Respuestas::redirigir('');
        }

        // Un usuario escrito en mayúsculas entra con el perfil de "mayores"
        $mayor = ctype_upper((string) preg_replace('/[0-9]+/', '', $usuario));
        $filas = $this->ingreso->getUsuario($userid);
        if (count($filas) != 1) {
            $this->sesion->flash('alerta', 'error_datos()');

            return Respuestas::redirigir('');
        }

        $etiqueta = (int) $this->sesion->get(InfoContratoController::PENDIENTE);
        // Nuevo id al autenticarse (fijación de sesión) y sin datos de una sesión anterior
        $this->sesion->regenerar();
        $this->sesion->vaciar();
        $this->cargarSesion($filas[0], $mayor);
        $this->adquirirMenu();

        // WCD-REQ-017: leyó una etiqueta con el celular antes de entrar
        return Respuestas::redirigir($etiqueta > 0 ? 'i?c='.$etiqueta : 'dashboard');
    }

    public function salir(Request $request): Response
    {
        // Solo por POST (con token CSRF): un enlace o una imagen de otro sitio no puede cerrar la sesión
        if ($request->getRealMethod() !== 'POST') {
            return Respuestas::redirigir('dashboard');
        }
        $this->sesion->vaciar();
        $this->sesion->regenerar();
        // get_post(): primero el formulario, luego la URL
        $motivo = $request->request->get('motivo', $request->query('motivo'));
        $this->sesion->flash('alerta', $motivo === 'inactividad' ? 'sesion_inactividad()' : 'sesion_terminada()');

        return Respuestas::redirigir('');
    }

    /**
     * [segundos, mensaje] si la IP superó el límite de intentos; null si puede intentar.
     *
     * @return array{0: int, 1: string}|null
     */
    private function bloqueoPorIp(string $ip): ?array
    {
        if (config('wolfcore.login.ip_modo') === 'deslizante') {
            $segundos = $this->ingreso->segundosBloqueoIp($ip);
            if ($segundos <= 0) {
                return null;
            }
            $minutos = (int) ceil($segundos / 60);

            return [$segundos, 'Demasiados intentos fallidos desde este equipo. Intente de nuevo en '.$minutos.($minutos == 1 ? ' minuto' : ' minutos').'.'];
        }
        $max = (int) config('wolfcore.login.ip_max_fallos');
        $minutos = (int) config('wolfcore.login.bloqueo_minutos');
        if ($max > 0 && $this->ingreso->fallosRecientesIp($ip, $minutos) >= $max) {
            return [$minutos * 60, 'Demasiados intentos fallidos desde este equipo. Intente de nuevo en '.$minutos.' minutos o pida ayuda a un administrador.'];
        }

        return null;
    }

    /**
     * C_Login::cargarSesion(): mismas claves y mismos tipos que CodeIgniter.
     */
    private function cargarSesion(stdClass $row, bool $mayor): void
    {
        $hoy = date('Y-m-d');
        $this->sesion->put([
            'usuarioId' => $row->usuario_id,
            'usuario' => $row->usuario_usuario,
            'negocioId' => $row->negocio_id,
            'negocioIdOri' => $row->negocio_id,
            'negocioCodigo' => $row->negocio_globus,
            'negocio' => $row->negocio_nombre,
            'negocioPropietario' => $row->negocio_propietario,
            'negocioNit' => $row->negocio_nit,
            'negocioDireccion' => $row->negocio_direccion,
            'negocioTelefono' => $row->negocio_telefono,
            'admin' => $row->usuario_admin,
            'control' => $mayor ? $row->usuario_control_mayor : $row->usuario_control,
            'controlOri' => $mayor ? $row->usuario_control_mayor : $row->usuario_control,
            'plazo' => $row->negocio_plazo,
            'sobre' => $row->negocio_sobre,
            'manual' => $row->negocio_manual,
            'factura' => $row->negocio_factura,
            'negocioPer' => $row->fk_persona,
            'fechaUsuario' => $hoy,
            'fechaMin' => date('Y-m-d', strtotime('-'.$row->rango_fechas.' day', strtotime($hoy))),
            'fechaMax' => date('Y-m-d', strtotime('+1 day', strtotime($hoy))),
            'mayor' => $mayor ? '1' : '0',
            'cajeroInvitado' => $row->cajero_invitado == 't',
            'key' => md5($row->usuario_id.'230916'.$row->negocio_id),
        ]);
        // Igual que CodeIgniter: userdata('admin') == true es verdadero para 't' y también para 'f'
        // (texto no vacío), así que la lista de negocios se carga siempre.
        if ($this->sesion->get('admin') == true) {
            $this->sesion->put('negocios', $this->ingreso->getNegocios());
        }
    }

    /**
     * C_Login::adquirirMenu(): opciones permitidas separadas por nivel (0 a 3).
     */
    private function adquirirMenu(): void
    {
        if ($this->sesion->get('menuNivel0')) {
            return;
        }
        $niveles = ['0' => [], '1' => [], '2' => [], '3' => []];
        foreach ($this->ingreso->adquirirMenu((string) $this->sesion->get('control')) as $fila) {
            if (isset($niveles[$fila->menu_nivel])) {
                $niveles[$fila->menu_nivel][] = $fila;
            }
        }
        $this->sesion->put([
            'menuNivel0' => $niveles['0'],
            'menuNivel1' => $niveles['1'],
            'menuNivel2' => $niveles['2'],
            'menuNivel3' => $niveles['3'],
        ]);
    }
}
