<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página de referencia del sistema de diseño (skin "El Diamante", docs/DISENO.md): tokens, colores y componentes en el
 * tema activo. Solo lectura, no está en el menú. Mismo permiso que Eventos (84, lo exige el middleware).
 * Migrado de admin/C_SistemaDiseno (Proyectodiamantes 3.9.0).
 */
class SistemaDisenoController extends Controller
{
    /** GET sistema_diseno */
    public function __invoke(): Response
    {
        return response()->view('admin.sistema_diseno', [
            'tittle' => 'Sistema de diseño',
            'linkActivo' => 0,
            'conDatatables' => true,
            'sinMasScripts' => false,
        ]);
    }
}
