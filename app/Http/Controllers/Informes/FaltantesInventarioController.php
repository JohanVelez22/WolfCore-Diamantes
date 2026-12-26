<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\FaltantesInventarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-008 (R-017) · Inventario › Artículos que Faltan (158; no existe en CodeIgniter): lo que no apareció en el último
 * conteo cerrado queda pendiente hasta que un administrador escribe la explicación. No bloquea ni cambia nada más.
 * Ficha: docs/modulos/8-traslados-y-faltantes.md.
 */
class FaltantesInventarioController extends Controller
{
    public function __construct(private FaltantesInventarioService $faltantes, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET faltantes_inventario?sede=&ver=pendientes|cerrados. Solo sedes del usuario. */
    public function pantalla(Request $request): Response
    {
        if (! $this->faltantes->disponible()) {
            $this->sesion->flash('error', 'Falta actualizar la base: aplique database/sql/2026-12_inventario_traslados_faltantes.sql.');

            return Respuestas::redirigir('dashboard');
        }
        $propia = (int) $this->sesion->get('negocioId');
        $resumen = $this->faltantes->resumen(array_values(array_unique([$propia, ...array_map('intval', array_keys((array) $this->sesion->get('negocios', [])))])));
        $sede = $request->integer('sede') ?: $propia;
        if (! isset($resumen[$sede])) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $ver = $request->query('ver') === 'cerrados' ? 'cerrados' : 'pendientes';

        return response()->view('informes.faltantes.pantalla', [
            'tittle' => 'Artículos que Faltan',
            'linkActivo' => FaltantesInventarioService::PERMISO,
            'sinMasScripts' => false,
            'ver' => $ver,
            'sede' => $sede,
            'resumen' => $resumen,
            'faltantes' => $this->faltantes->lista($sede, $ver === 'cerrados'),
            'esAdmin' => $this->sesion->get('admin') === 't',
        ]);
    }

    /** POST faltante_registrar: articulo, tipo (NOTA, CIERRE o REABRE), texto y, al cerrar, resultado y explica. */
    public function registrar(Request $request): Response
    {
        $id = $request->integer('articulo');
        $sede = $this->faltantes->sede($id);
        if ($sede === null || ! $this->permisos->negocioPermitido($sede)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $tipo = (string) $request->string('tipo');
        $listo = ['NOTA' => 'La nota quedó guardada. El artículo sigue pendiente.', 'CIERRE' => 'La explicación quedó guardada y el faltante se cerró.', 'REABRE' => 'El artículo vuelve a quedar pendiente.'];
        if (! isset($listo[$tipo])) {
            return Respuestas::denegar($request, 'dashboard');
        }
        try {
            $this->faltantes->registrar((int) $this->sesion->get('usuarioId'), $id, $tipo, mb_substr(trim((string) $request->string('texto')), 0, 500),
                $tipo === 'CIERRE' ? (string) $request->string('resultado') : null, $tipo === 'CIERRE' ? mb_substr(trim((string) $request->string('explica')), 0, 80) : null);
            $this->sesion->flash('ok', $listo[$tipo]);
        } catch (QueryException $e) {
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar. Intente de nuevo.'));
        }

        return Respuestas::redirigir('faltantes_inventario?sede='.$sede);
    }
}
