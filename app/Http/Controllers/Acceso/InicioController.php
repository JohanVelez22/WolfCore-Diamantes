<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Support\CodeIgniter\SesionCi;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pantalla de inicio de sesión (C_Index de Proyectodiamantes 3.9.0; rutas raíz e inicio). No exige sesión.
 * Lee los avisos que deja C_Login (bloqueo por intentos fallidos y alerta) y, como V_Script_Index, destruye la
 * sesión cuando hubo alerta.
 */
class InicioController extends Controller
{
    /** Llamadas fijas que la pantalla acepta como alerta (V_Script_Index): cualquier otro texto no se imprime. */
    public const ALERTAS = ['error_usuario()', 'error_datos()', 'error_password()', 'sesion_terminada()', 'sesion_inactividad()'];

    public function __construct(private SesionCi $sesion) {}

    /** index: pantalla de ingreso. */
    public function index(): Response
    {
        // session_start() de CodeIgniter: la pantalla siempre deja una sesión (y su cookie) para el ingreso.
        if (! $this->sesion->existe()) {
            $this->sesion->crear();
        }
        $bloqueoSegundos = (int) $this->sesion->flashdata('bloqueo_segundos');
        $bloqueoMensaje = (string) $this->sesion->flashdata('bloqueo_mensaje');
        $alerta = rtrim(trim((string) $this->sesion->flashdata('alerta')), ';');
        if ($alerta !== '') {
            $this->sesion->destruir(); // sess_destroy() de V_Script_Index
        }

        return response()->view('inicio.index', [
            'tittle' => 'Iniciar sesión',
            'bloqueoSegundos' => $bloqueoSegundos,
            'bloqueoMensaje' => $bloqueoMensaje,
            'alerta' => $alerta,
        ]);
    }
}
