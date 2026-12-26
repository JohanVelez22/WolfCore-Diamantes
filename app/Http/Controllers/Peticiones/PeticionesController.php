<?php

namespace App\Http\Controllers\Peticiones;

use App\Http\Controllers\Controller;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\ReglasAprobacion;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bandeja de peticiones (WCD-REQ-001/003, no existe en CodeIgniter): las peticiones nacen en su pantalla normal (modo
 * revisión de Anular, Modificar compras y Actualizar clientes). GET peticiones: al usuario le muestra sus solicitudes
 * y respuestas; a un administrador (admin = 't' en la sesión) las de la sede con los botones Aprobar y Rechazar. Al aprobar, el cambio se aplica solo en nombre del administrador
 * (PeticionesService). Ficha: docs/modulos/7-avisos-peticiones.md.
 */
class PeticionesController extends Controller
{
    /** Opción del menú lateral que se marca activa cuando dipei.menu no la tiene. */
    public const LINK_ACTIVO = 998;

    /** Opción de dipei.menu (2026-12_reglas_caja_bajas_permisos.sql). */
    public const MENU = 153;

    public function __construct(private PeticionesService $peticiones, private SesionCi $sesion, private Permisos $permisos, private ReglasAprobacion $reglas) {}

    public function pantalla(): Response
    {
        $this->exigirActiva();
        $negocio = (int) $this->sesion->get('negocioId');
        $esAdmin = $this->esAdmin();
        $mias = $this->peticiones->delUsuario((int) $this->sesion->get('usuarioId'));
        // Abrir sus solicitudes = ya vio las respuestas: dejan de salir en la campana
        $this->peticiones->marcarVistas((int) $this->sesion->get('usuarioId'));

        return response()->view('peticiones.index', [
            'tittle' => 'Peticiones',
            'linkActivo' => $this->permisos->tiene(self::MENU) ? self::MENU : self::LINK_ACTIVO,
            'sinMasScripts' => false,
            'esAdmin' => $esAdmin,
            'delNegocio' => $esAdmin ? $this->peticiones->delNegocio($negocio) : [],
            'otrasSedes' => $esAdmin && $this->reglas->diferenciaCaja() ? $this->peticiones->diferenciasDeOtrasSedes($this->sedes(), $negocio) : [],
            'usuarioId' => (int) $this->sesion->get('usuarioId'),
            'mias' => $mias,
        ]);
    }

    public function aprobar(Request $request): Response
    {
        $this->exigirActiva();
        if (! $this->esAdmin()) {
            return $this->volver('error', 'Solo un administrador puede aprobar peticiones.');
        }
        try {
            $resultado = $this->peticiones->aprobar((int) $request->post('peticion'), $this->administrador(), (string) $request->post('nota'), (string) $request->post('dias'));
        } catch (PeticionInvalida $error) {
            return $this->volver('error', $error->getMessage());
        }

        return $resultado['estado'] === PeticionesService::APROBADA
            ? $this->volver('ok', 'Petición aprobada. '.$resultado['mensaje'])
            : $this->volver('error', 'La petición no se pudo aplicar. '.$resultado['mensaje']);
    }

    public function rechazar(Request $request): Response
    {
        $this->exigirActiva();
        if (! $this->esAdmin()) {
            return $this->volver('error', 'Solo un administrador puede rechazar peticiones.');
        }
        try {
            $resultado = $this->peticiones->rechazar((int) $request->post('peticion'), $this->administrador(), (string) $request->post('respuesta'));
        } catch (PeticionInvalida $error) {
            return $this->volver('error', $error->getMessage());
        }

        return $this->volver('ok', 'Petición rechazada. '.$resultado);
    }

    /** Administrador = usuario_admin 't' (en CodeIgniter userdata('admin') == true también acepta 'f'; aquí no). */
    private function esAdmin(): bool
    {
        return $this->sesion->get('admin') === 't' || $this->sesion->get('admin') === true;
    }

    /** @return array{id: int, usuario: string, negocio: int, fechaMin: string, fechaMax: string, sedes: list<int>} */
    private function administrador(): array
    {
        return [
            'id' => (int) $this->sesion->get('usuarioId'),
            'usuario' => (string) $this->sesion->get('usuario'),
            'negocio' => (int) $this->sesion->get('negocioId'),
            'fechaMin' => (string) $this->sesion->get('fechaMin'),
            'fechaMax' => (string) $this->sesion->get('fechaMax'),
            'sedes' => $this->sedes(),
        ];
    }

    /** @return list<int> sedes que el usuario tiene en su sesión */
    private function sedes(): array
    {
        return array_map('intval', array_keys((array) $this->sesion->get('negocios', [])));
    }

    private function exigirActiva(): void
    {
        if (! $this->reglas->bandeja()) {
            abort(404);
        }
    }

    private function volver(string $tipo, string $mensaje): Response
    {
        $this->sesion->flash($tipo, $mensaje);

        return Respuestas::redirigir('peticiones');
    }
}
