<?php

namespace App\Http\Controllers\Parametrizacion;

use App\Http\Controllers\Controller;
use App\Services\Parametrizacion\SedesConsultaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opciones › Sedes en Consulta (WCD-NEG-001, R-004; no existe en CodeIgniter): un administrador habilita para operar una
 * sede de solo consulta (D14) o la devuelve a consulta, con motivo y registro. Permiso 155 y ser administrador.
 * Ficha: docs/modulos/7-reglas-caja-bajas-permisos.md.
 */
class SedesConsultaController extends Controller
{
    public function __construct(private SedesConsultaService $sedes, private SesionCi $sesion) {}

    public function pantalla(Request $request): Response
    {
        if ($this->sesion->get('admin') !== 't') {
            return Respuestas::denegar($request, 'dashboard');
        }

        return response()->view('negocio.sedes_consulta', [
            'tittle' => 'Sedes en Consulta',
            'linkActivo' => 155,
            'sinMasScripts' => false,
            'sedes' => $this->sedes->sedes(),
            'historial' => $this->sedes->historial(),
        ]);
    }

    /** POST sedes_consulta_cambiar: negocio, solo_consulta (1 = devolver a consulta, 0 = habilitar) y motivo. */
    public function cambiar(Request $request): Response
    {
        if ($this->sesion->get('admin') !== 't') {
            return Respuestas::denegar($request, 'dashboard');
        }
        $motivo = $request->post('motivo');
        $soloConsulta = $request->post('solo_consulta');
        if (! in_array($soloConsulta, ['0', '1'], true)) {
            $this->sesion->flash('error', 'Elija si la sede se habilita o vuelve a solo consulta.');

            return Respuestas::redirigir('sedes_consulta');
        }
        try {
            $this->sedes->cambiar((int) $request->post('negocio'), (int) $this->sesion->get('usuarioId'), $soloConsulta === '1', is_string($motivo) ? $motivo : '');
            $this->sesion->flash('ok', $soloConsulta === '1' ? 'La sede volvió a solo consulta.' : 'La sede quedó habilitada para operar. Devuélvala a solo consulta cuando termine.');
        } catch (QueryException $error) {
            $this->sesion->flash('error', ErrorOperacion::mensaje($error, 'No se pudo cambiar la sede.'));
        }

        return Respuestas::redirigir('sedes_consulta');
    }
}
