<?php

namespace App\Http\Controllers\Parametrizacion;

use App\Http\Controllers\Controller;
use App\Services\Parametrizacion\DiasAtrasService;
use App\Services\Parametrizacion\UsuariosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\LimiteIntentos;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administración › Usuarios (permiso 71, lo exige el middleware): migrado de usuarios/C_Usuarios,
 * C_EditarUsuarios, C_GuardarUsuarios y C_ActualizarUsuarios (Proyectodiamantes 3.9.0).
 * Quien no es administrador solo administra usuarios no administradores de sus negocios. Cada acción vuelve
 * a usuarios con redirect('usuarios', 'refresh') y el aviso en flashdata (alerta, error u ok); los cortes a
 * mitad de camino (redirect + exit en CodeIgniter) se hacen con HttpResponseException.
 */
class UsuariosController extends Controller
{
    /** Perfiles de administrador (ADMINISTRADOR MAYORES y ADMINISTRADOR, dipei.perfil). */
    private const PERFILES_ADMIN = [1, 2];

    public function __construct(
        private SesionCi $sesion,
        private Permisos $permisos,
        private UsuariosService $usuarios,
        private DiasAtrasService $dias,
        private LimiteIntentos $limite,
    ) {}

    /** GET usuarios: lista, ventana para crear y permisos de cada perfil. */
    public function index(): Response
    {
        return response()->view('usuarios.listado', [
            'tittle' => 'Administración de Usuarios',
            'usuarios' => $this->usuarios->usuarios(),
            'perfilesAsignables' => $this->usuarios->perfilesAsignables((string) $this->sesion->get('control')),
            'permisosPerfiles' => $this->usuarios->permisosPerfiles(),
            'diasMaximo' => $this->dias->maximo(),
            'linkActivo' => 71,
            'conDatatables' => true,
            'sinMasScripts' => false,
        ]);
    }

    /** GET editar_usuario?idUsuario= (sin id numérico, el propio). */
    public function editar(Request $request): Response
    {
        $usuario = $this->usuarios->usuario($this->idUsuario($request));
        if (! $usuario) {
            return $this->volver();
        }

        return response()->view('usuarios.editar', [
            'tittle' => 'Editar Usuario',
            'usuario' => $usuario,
            'perfilesAsignables' => $this->usuarios->perfilesAsignables((string) $this->sesion->get('control')),
            'esPropio' => (int) $usuario->id === (int) $this->sesion->get('usuarioId'),
            'diasMaximo' => $this->dias->maximo(),
            'linkActivo' => 71,
            'sinMasScripts' => false,
        ]);
    }

    /** GET editar_password?idUsuario= (sin id numérico, el propio). */
    public function editarPassword(Request $request): Response
    {
        $usuario = $this->usuarios->usuario($this->idUsuario($request));
        if (! $usuario) {
            return $this->volver();
        }

        return response()->view('usuarios.password', [
            'tittle' => 'Cambiar Contraseña',
            'usuario' => $usuario,
            'diasMaximo' => $this->dias->maximo(),
            'linkActivo' => 71,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST crear_usuarios. Solo un administrador crea usuarios con perfil de administrador; quien no lo es, solo
     * en un negocio permitido y con un rango de fechas no mayor que el suyo.
     */
    public function crear(Request $request): Response
    {
        if (! $this->validos($request, ['negocioUsuario', 'cedulaUsuario', 'nombresUsuario', 'logUsuario', 'direccionUsuario',
            'telefonoUsuario', 'emailUsuario', 'fechasUsuario', 'tipoUsuario', 'passwordUsuario'])) {
            return $this->volver('alerta', '<script>usuario_error();</script>');
        }
        $login = strtolower(trim((string) $request->post('logUsuario')));
        $tipo = (int) $request->post('tipoUsuario');
        $password = (string) $request->post('passwordUsuario');
        $asignables = $this->usuarios->perfilesAsignables((string) $this->sesion->get('control'));
        $negocio = $request->post('negocioUsuario');
        $error = '';
        if (! preg_match('/^[a-z0-9._-]{3,15}$/', $login)) {
            $error = 'El login debe tener de 3 a 15 letras, números, punto, guion o guion bajo (sin espacios).';
        } elseif ($this->usuarios->loginExiste($login)) {
            $error = 'Ya existe un usuario con el login "'.$login.'".';
        } elseif (! isset($asignables[$tipo])) {
            $error = 'Elija un rol válido para el usuario.';
        } elseif (in_array($tipo, self::PERFILES_ADMIN, true) && ! $this->esAdmin()) {
            $error = 'Solo un administrador puede crear usuarios con perfil de administrador.';
        } elseif (! ctype_digit((string) $negocio) || (! $this->esAdmin() && ! $this->permisos->negocioPermitido($negocio))) {
            $error = 'Elija un negocio válido para el usuario.';
        } elseif (($e = $this->errorDiasAtras($request->post('fechasUsuario'))) !== '') {
            $error = $e;
        } elseif (($e = UsuariosService::errorPassword($password)) !== '') {
            $error = $e;
        } elseif ($password !== (string) $request->post('verificacionUsuario')) {
            $error = 'Las contraseñas no coinciden.';
        }
        if ($error !== '') {
            return $this->volver('error', $error);
        }
        $id = $this->usuarios->crear([
            'usuario_usuario' => $login,
            'usuario_identificacion' => $request->post('cedulaUsuario'),
            'usuario_nombre' => $request->post('nombresUsuario'),
            'usuario_email' => $request->post('emailUsuario'),
            'usuario_telefono' => $request->post('telefonoUsuario'),
            'usuario_direccion' => $request->post('direccionUsuario'),
            'usuario_password' => $this->usuarios->hashPassword($password),
            'usuario_admin' => false,
            'fk_perfil' => $tipo,
            'fk_negocio_id' => (int) $negocio,
            'rango_fechas' => (int) $request->post('fechasUsuario'),
            'usuario_estado' => 'true',
        ]);

        return $this->volver('alerta', $id > 0 ? '<script>usuario_guardado();</script>' : '<script>usuario_error();</script>');
    }

    /**
     * POST actualizar_usuario: datos del usuario y, si viene tipoUsuario, su rol (solo un administrador, nunca
     * el propio y solo perfiles que puede asignar).
     */
    public function actualizar(Request $request): Response
    {
        if (! $this->validos($request, ['idUsuario', 'negocioUsuario', 'cedulaUsuario', 'nombresUsuario', 'direccionUsuario',
            'telefonoUsuario', 'emailUsuario', 'fechasUsuario'])) {
            return $this->volver('alerta', '<script>usuario_error();</script>');
        }
        $id = (int) $request->post('idUsuario');
        $usuario = $this->administrable($id);
        $negocio = $request->post('negocioUsuario');
        if (! ctype_digit((string) $negocio) || (! $this->esAdmin() && ! $this->permisos->negocioPermitido($negocio))) {
            $this->cortar('error', 'Elija un negocio válido para el usuario.');
        }
        $datos = [
            'usuario_id' => $id,
            'usuario_identificacion' => $request->post('cedulaUsuario'),
            'usuario_nombre' => $request->post('nombresUsuario'),
            'usuario_email' => $request->post('emailUsuario'),
            'usuario_telefono' => $request->post('telefonoUsuario'),
            'usuario_direccion' => $request->post('direccionUsuario'),
            'fk_negocio_id' => (int) $negocio,
            'rango_fechas' => $this->rangoFechasValido($request->post('fechasUsuario'), (int) $usuario->fechas),
        ];
        $tipo = $request->post('tipoUsuario');
        if ($tipo !== null && $tipo !== '' && $this->esAdmin() && $id !== (int) $this->sesion->get('usuarioId')) {
            $asignables = $this->usuarios->perfilesAsignables((string) $this->sesion->get('control'));
            if (! isset($asignables[(int) $tipo])) {
                $this->cortar('error', 'Elija un rol válido para el usuario.');
            }
            $datos['fk_perfil'] = (int) $tipo;
        }
        $this->usuarios->actualizar($datos);

        return $this->volver('alerta', '<script>usuario_actualizado();</script>');
    }

    /**
     * POST actualizar_password: clave nueva; exige la anterior (verificacionPassword). Tras 5 intentos seguidos
     * con la anterior errada se bloquea 15 minutos (contador en la sesión).
     */
    public function actualizarPassword(Request $request): Response
    {
        if (! $this->validos($request, ['idUsuario', 'passwordUsuario'])) {
            return $this->volver('alerta', '<script>usuario_error();</script>');
        }
        $id = (int) $request->post('idUsuario');
        $this->administrable($id);
        if ($this->limite->bloqueado('clave_usuario')) {
            return $this->volver('error', 'Demasiados intentos con la contraseña anterior errada. Intente de nuevo en unos minutos.');
        }
        if (! $this->usuarios->passwordCoincide($id, (string) $request->post('verificacionPassword'))) {
            $this->limite->fallo('clave_usuario');

            return $this->volver('alerta', '<script>usuario_error();</script>');
        }
        $this->limite->exito('clave_usuario');
        $password = $request->post('passwordUsuario');
        $error = UsuariosService::errorPassword($password);
        if ($error === '' && (string) $password !== (string) $request->post('verificacionUsuario')) {
            $error = 'Las contraseñas no coinciden.';
        }
        if ($error !== '') {
            return $this->volver('error', $error);
        }
        $this->usuarios->actualizar([
            'usuario_id' => $id,
            'usuario_password' => $this->usuarios->hashPassword((string) $password),
            'usuario_fallos' => 0,
            'usuario_bloqueo_hasta' => null,
        ]);

        return $this->volver('alerta', '<script>usuario_actualizado();</script>');
    }

    /**
     * codificar_password (C_Login::codificarPassword): AJAX de Editar Password que comprueba en el servidor la
     * contraseña anterior de idUsuario; responde true o false en JSON. Comparte el contador de intentos con
     * actualizar_password: bloqueado, responde false sin comprobar.
     */
    public function codificarPassword(Request $request): Response
    {
        if ($this->limite->bloqueado('clave_usuario')) {
            return $this->json(false);
        }
        $coincide = $this->usuarios->passwordCoincide((int) $request->post('idUsuario'), (string) $request->post('passwordUsuario'));
        if ($coincide) {
            $this->limite->exito('clave_usuario');
        } else {
            $this->limite->fallo('clave_usuario');
        }

        return $this->json($coincide);
    }

    /** die(json_encode($valor)) de CodeIgniter: JSON con la cabecera HTML por defecto. */
    private function json(bool $valor): Response
    {
        return response(json_encode($valor), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** POST habilitar_usuario: activa y desbloquea. */
    public function habilitar(Request $request): Response
    {
        $id = $this->idUsuarioAccion($request);
        $this->usuarios->actualizar(['usuario_id' => $id, 'usuario_estado' => 'true', 'usuario_fallos' => 0, 'usuario_bloqueo_hasta' => null]);

        return $this->volver('alerta', '<script>usuario_activo();</script>');
    }

    /** POST deshabilitar_usuario: inactiva (no el propio). */
    public function deshabilitar(Request $request): Response
    {
        $id = $this->idUsuarioAccion($request);
        if ($id === (int) $this->sesion->get('usuarioId')) {
            return $this->volver('error', 'No puede deshabilitar su propio usuario.');
        }
        $this->usuarios->actualizar(['usuario_id' => $id, 'usuario_estado' => 'false']);

        return $this->volver('alerta', '<script>usuario_inactivo();</script>');
    }

    /** POST desbloquear_usuario: quita el bloqueo por intentos fallidos sin cambiar la clave. */
    public function desbloquear(Request $request): Response
    {
        $id = $this->idUsuarioAccion($request);
        $this->usuarios->actualizar(['usuario_id' => $id, 'usuario_fallos' => 0, 'usuario_bloqueo_hasta' => null]);

        return $this->volver('ok', 'Usuario desbloqueado: ya puede ingresar con su clave.');
    }

    /** Id de habilitar/deshabilitar/desbloquear: solo por POST, numérico y administrable. */
    private function idUsuarioAccion(Request $request): int
    {
        $id = $request->post('idUsuario');
        if (! $request->isMethod('POST') || ! is_string($id) || ! ctype_digit($id)) {
            throw new HttpResponseException($this->volver());
        }
        $this->administrable((int) $id);

        return (int) $id;
    }

    /** Id de los formularios: ?idUsuario numérico o, si no viene, el de la sesión. */
    private function idUsuario(Request $request): int
    {
        $id = $request->query('idUsuario');

        return is_string($id) && ctype_digit($id) ? (int) $id : (int) $this->sesion->get('usuarioId');
    }

    /** ¿El usuario de la sesión es administrador? (usuario_admin llega como 't'/'f'). */
    private function esAdmin(): bool
    {
        return $this->sesion->get('admin') === 't';
    }

    /**
     * Usuario $id si quien está en sesión puede administrarlo: un administrador, a todos; los demás, solo
     * usuarios no administradores de un negocio permitido. Si no, corta con el aviso.
     */
    private function administrable(int $id): stdClass
    {
        $usuario = $this->usuarios->usuario($id);
        if (! $usuario) {
            $this->cortar('error', 'El usuario no existe.');
        }
        if (! $this->esAdmin() && ($usuario->admin === 't' || ! $this->permisos->negocioPermitido($usuario->negocio))) {
            $this->cortar('error', 'Solo un administrador puede modificar este usuario.');
        }

        return $usuario;
    }

    /** Error de los días hacia atrás, en el mismo orden que CodeIgniter: número válido, máximo general (WCD-REQ-006) y rango propio. */
    private function errorDiasAtras(mixed $valor, ?int $actual = null): string
    {
        $usuarioId = (int) $this->sesion->get('usuarioId');

        return $this->usuarios->errorRangoFechas($valor, true, $usuarioId, $actual)
            ?: DiasAtrasService::errorDiasUsuario($valor, $actual, $this->esAdmin(), $this->dias->maximo())
            ?: $this->usuarios->errorRangoFechas($valor, $this->esAdmin(), $usuarioId, $actual);
    }

    /** Rango de fechas validado (ver UsuariosService::errorRangoFechas); si no es válido, corta con el aviso. */
    private function rangoFechasValido(mixed $valor, ?int $actual = null): int
    {
        $error = $this->errorDiasAtras($valor, $actual);
        if ($error !== '') {
            $this->cortar('error', $error);
        }

        return (int) $valor;
    }

    /**
     * form_validation de CodeIgniter con la regla required: sin POST falla; un campo vale si no queda vacío
     * tras quitar espacios.
     *
     * @param  list<string>  $campos
     */
    private function validos(Request $request, array $campos): bool
    {
        if ($request->post() === []) {
            return false;
        }
        foreach ($campos as $campo) {
            $valor = $request->post($campo);
            if (is_array($valor) ? $valor === [] : trim((string) $valor) === '') {
                return false;
            }
        }

        return true;
    }

    /** redirect('usuarios', 'refresh') + exit de CodeIgniter, con el aviso. */
    private function cortar(string $tipo, string $mensaje): never
    {
        throw new HttpResponseException($this->volver($tipo, $mensaje));
    }

    private function volver(?string $tipo = null, ?string $mensaje = null): Response
    {
        if ($tipo !== null) {
            $this->sesion->flash($tipo, $mensaje);
        }

        return Respuestas::refrescar(base_url('usuarios'));
    }
}
