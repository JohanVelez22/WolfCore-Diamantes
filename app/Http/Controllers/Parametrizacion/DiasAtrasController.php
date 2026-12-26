<?php

namespace App\Http\Controllers\Parametrizacion;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Parametrizacion\DiasAtrasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Respuestas;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opciones › Días hacia Atrás (WCD-REQ-006, R-057; no existe en CodeIgniter): un administrador amplía por unos días la
 * fecha más antigua que se puede usar, para una persona, una sede o todas, con motivo y registro. Permiso 156 y ser
 * administrador. Ficha: docs/modulos/7-reglas-caja-bajas-permisos.md.
 */
class DiasAtrasController extends Controller
{
    public function __construct(private DiasAtrasService $dias, private SesionCi $sesion) {}

    public function pantalla(Request $request): Response
    {
        $maximo = $this->dias->maximo();
        if ($this->sesion->get('admin') !== 't' || $maximo === null) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return response()->view('negocio.dias_atras', [
            'tittle' => 'Días hacia Atrás',
            'linkActivo' => 156,
            'sinMasScripts' => false,
            'maximo' => $maximo,
            'ampliaciones' => $this->dias->ampliaciones(),
            'personas' => $this->dias->personas(),
            'sedes' => (array) $this->sesion->get('negocios', []),
        ]);
    }

    /** POST dias_atras_ampliar: para (persona, sede o todas), usuario o negocio, dias, vence y motivo. */
    public function ampliar(Request $request): Response
    {
        return $this->cambiar($request, function (int $administrador) use ($request): string {
            $para = $request->post('para');
            $usuario = $para === 'persona' ? (int) $request->post('usuario') : null;
            $negocio = $para === 'sede' ? (int) $request->post('negocio') : null;
            $dias = $request->post('dias');
            $vence = FechaOperacion::validar($request->post('vence'), '', '');
            $motivo = $request->post('motivo');
            if (! in_array($para, ['persona', 'sede', 'todas'], true) || $usuario === 0 || $negocio === 0) {
                return 'Elija para quién es: una persona, una sede o todas las sedes.';
            }
            if (! is_string($dias) || ! preg_match('/^\d{1,3}$/', $dias) || $vence === null) {
                return 'Escriba cuántos días hacia atrás y hasta qué día sirve.';
            }
            $this->dias->ampliar($administrador, $usuario, $negocio, (int) $dias, $vence, is_string($motivo) ? $motivo : '');
            $this->sesion->flash('ok', 'Listo. Los días quedaron ampliados y ya se pueden usar, sin volver a iniciar sesión.');

            return '';
        });
    }

    /** POST dias_atras_quitar: ampliacion. */
    public function quitar(Request $request): Response
    {
        return $this->cambiar($request, function (int $administrador) use ($request): string {
            $this->dias->quitar($administrador, (int) $request->post('ampliacion'));
            $this->sesion->flash('ok', 'La ampliación se quitó. Vuelven a valer los días normales.');

            return '';
        });
    }

    /** @param  Closure(int): string  $cambio  devuelve el error o '' */
    private function cambiar(Request $request, Closure $cambio): Response
    {
        if ($this->sesion->get('admin') !== 't') {
            return Respuestas::denegar($request, 'dashboard');
        }
        try {
            $error = $cambio((int) $this->sesion->get('usuarioId'));
        } catch (QueryException $e) {
            $error = ErrorOperacion::mensaje($e, 'No se pudo hacer el cambio.');
        }
        if ($error !== '') {
            $this->sesion->flash('error', $error);
        }

        return Respuestas::redirigir('dias_atras');
    }
}
