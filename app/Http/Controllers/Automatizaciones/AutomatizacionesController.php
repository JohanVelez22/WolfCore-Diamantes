<?php

namespace App\Http\Controllers\Automatizaciones;

use App\Http\Controllers\Controller;
use App\Services\Automatizaciones\AutomatizacionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Centro de Automatizaciones (WCD-AUT-001, no existe en CodeIgniter). Solo administradores (admin = 't').
 * GET automatizaciones: inventario, estado, última y próxima ejecución, historial.
 * POST automatizaciones/simular: corre la tarea EN SECO y muestra lo que haría. Nunca ejecuta de verdad.
 * Ficha: docs/modulos/7-automatizaciones.md.
 */
class AutomatizacionesController extends Controller
{
    /** Opción del menú lateral que se marca activa (no existe en dipei.menu). */
    public const LINK_ACTIVO = 997;

    public function __construct(private AutomatizacionesService $automatizaciones, private SesionCi $sesion) {}

    public function pantalla(Request $request): Response
    {
        if (! $this->esAdmin()) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $historial = $this->automatizaciones->historial();
        $tareas = [];
        foreach ($this->automatizaciones->catalogo() as $clave => $tarea) {
            $tareas[$clave] = $tarea + ['proxima' => $this->automatizaciones->proxima($tarea), 'ultima' => $this->automatizaciones->ultima($clave, $historial)];
        }

        return response()->view('automatizaciones.index', [
            'tittle' => 'Centro de Automatizaciones',
            'linkActivo' => self::LINK_ACTIVO,
            'sinMasScripts' => false,
            'tareas' => $tareas,
            'historial' => $historial,
            'simulacion' => $this->sesion->flashdata('wc_simulacion'),
        ]);
    }

    public function simular(Request $request): Response
    {
        if (! $this->esAdmin()) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $clave = (string) $request->post('tarea');
        $nombre = $this->automatizaciones->catalogo()[$clave]['nombre'] ?? $clave;
        $resultado = $this->automatizaciones->simular($clave, (string) $this->sesion->get('usuario'));
        $this->sesion->flash('wc_simulacion', ['nombre' => $nombre] + $resultado);
        $this->sesion->flash($resultado['ok'] ? 'ok' : 'error', 'Simulación en seco de "'.$nombre.'" terminada. No se cambió nada.');

        return Respuestas::redirigir('automatizaciones');
    }

    private function esAdmin(): bool
    {
        return $this->sesion->get('admin') === 't' || $this->sesion->get('admin') === true;
    }
}
