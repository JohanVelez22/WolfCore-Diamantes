<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Sistema\EstadoSistemaService;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Herramientas › Estado del Sistema (sistema/C_EstadoSistema de Proyectodiamantes 3.9.0, permiso 101). Solo lectura:
 * no escribe en la base ni en disco.
 */
class EstadoSistemaController extends Controller
{
    public function __construct(private EstadoSistemaService $estado, private Permisos $permisos) {}

    /** estado_sistema: resumen por nivel y cada sección. */
    public function index(Request $request): Response
    {
        $secciones = $this->estado->revisar($request);
        $cuenta = ['ok' => 0, 'aviso' => 0, 'error' => 0, 'info' => 0];
        foreach ($secciones as $items) {
            foreach ($items as $c) {
                $cuenta[$c['nivel']]++;
            }
        }

        return response()->view('sistema.estado', [
            'tittle' => 'Estado del Sistema',
            'linkActivo' => 101,
            'conDatatables' => false,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
            'secciones' => $secciones,
            'cuenta' => $cuenta,
            'puedeRespaldos' => $this->permisos->tiene(100),
        ]);
    }
}
