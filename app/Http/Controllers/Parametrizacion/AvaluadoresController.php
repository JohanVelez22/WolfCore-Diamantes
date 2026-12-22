<?php

namespace App\Http\Controllers\Parametrizacion;

use App\Http\Controllers\Controller;
use App\Services\Parametrizacion\AvaluadoresService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administración › Avaluadores (permiso 77, lo exige el middleware): migrado de avaluadores/C_Avaluadores,
 * C_EditarAvaluadores, C_GuardarAvaluadores y C_ActualizarAvaluadores (Proyectodiamantes 3.9.0).
 * Cada acción vuelve a avaluadores con redirect('avaluadores', 'refresh') y la alerta en flashdata.
 */
class AvaluadoresController extends Controller
{
    public function __construct(private SesionCi $sesion, private AvaluadoresService $avaluadores) {}

    /** GET avaluadores: tabla de avaluadores del negocio de la sesión y ventana para crear uno. */
    public function index(): Response
    {
        return response()->view('avaluadores.listado', [
            'tittle' => 'Administración de Avaluadores',
            'avaluadores' => $this->avaluadores->avaluadores($this->sesion->get('negocioId')),
            'linkActivo' => 77,
            'conDatatables' => true,
            'sinMasScripts' => false,
        ]);
    }

    /** GET editar_avaluador?idAvaluador=: formulario de edición (sin id vuelve a avaluadores). */
    public function editar(Request $request): Response
    {
        $id = $request->query('idAvaluador');
        if (empty($id)) {
            return $this->volver();
        }

        return response()->view('avaluadores.editar', [
            'tittle' => 'Editar Avaluador',
            'avaluador' => $this->avaluadores->avaluador($id),
            'linkActivo' => 77,
            'sinMasScripts' => false,
        ]);
    }

    /** POST crear_avaluador: crea el avaluador activo (nombre = nombres + apellidos). */
    public function crear(Request $request): Response
    {
        if (! $this->validos($request, ['negocioAvaluador', 'nombresAvaluador', 'apellidosAvaluador', 'telefonoAvaluador', 'direccionAvaluador'])) {
            return $this->volver('<script>avaluador_error();</script>');
        }
        $id = $this->avaluadores->crear([
            'fk_negocio' => $request->post('negocioAvaluador'),
            'avaluador_nombre' => $request->post('nombresAvaluador').' '.$request->post('apellidosAvaluador'),
            'avaluador_direccion' => $request->post('direccionAvaluador'),
            'avaluador_telefono' => $request->post('telefonoAvaluador'),
            'avaluador_estado' => 'true',
        ]);

        return $this->volver($id > 0 ? '<script>avaluador_guardado();</script>' : '<script>avaluador_error();</script>');
    }

    /** POST actualizar_avaluador: guarda el formulario de edición. */
    public function actualizar(Request $request): Response
    {
        if (! $this->validos($request, ['idAvaluador', 'negocioAvaluador', 'nombresAvaluador', 'telefonoAvaluador', 'direccionAvaluador'])) {
            return $this->volver('<script>usuario_error();</script>');
        }
        $this->avaluadores->actualizar([
            'avaluador_id' => $request->post('idAvaluador'),
            'fk_negocio' => $request->post('negocioAvaluador'),
            'avaluador_nombre' => $request->post('nombresAvaluador'),
            'avaluador_direccion' => $request->post('direccionAvaluador'),
            'avaluador_telefono' => $request->post('telefonoAvaluador'),
        ]);

        return $this->volver('<script>usuario_actualizado();</script>');
    }

    /** POST habilitar_avaluador (idAvaluador numérico; por GET u otro valor solo vuelve). */
    public function habilitar(Request $request): Response
    {
        return $this->cambiarEstado($request, 'true', '<script>usuario_activo();</script>');
    }

    /** POST deshabilitar_avaluador (idAvaluador numérico; por GET u otro valor solo vuelve). */
    public function deshabilitar(Request $request): Response
    {
        return $this->cambiarEstado($request, 'false', '<script>usuario_inactivo();</script>');
    }

    private function cambiarEstado(Request $request, string $estado, string $alerta): Response
    {
        $id = $request->post('idAvaluador');
        if (! $request->isMethod('POST') || ! is_string($id) || ! ctype_digit($id)) {
            return $this->volver();
        }
        $this->avaluadores->actualizar(['avaluador_id' => (int) $id, 'avaluador_estado' => $estado]);

        return $this->volver($alerta);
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

    private function volver(?string $alerta = null): Response
    {
        if ($alerta !== null) {
            $this->sesion->flash('alerta', $alerta);
        }

        return Respuestas::refrescar(base_url('avaluadores'));
    }
}
