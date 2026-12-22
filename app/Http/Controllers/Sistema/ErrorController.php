<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Páginas de error y mantenimiento (C_Error de Proyectodiamantes 3.9.0; rutas error404, error500 y mantenimiento).
 * No exigen sesión. Usan la escena del inicio de sesión y responden con el código HTTP que corresponde.
 */
class ErrorController extends Controller
{
    /** error404: página 404. */
    public function error404(): Response
    {
        return $this->pagina(404, 'Error 404', ['codigo' => '404', 'icono' => 'fa fa-compass',
            'titulo' => 'No pudimos encontrar esta página', 'texto' => 'La página que está buscando no existe o cambió de dirección.']);
    }

    /** error500: página 500. */
    public function error500(): Response
    {
        return $this->pagina(500, 'Error 500', ['codigo' => '500', 'icono' => 'fa fa-screwdriver-wrench',
            'titulo' => 'Algo salió mal', 'texto' => 'Ya estamos revisando. Mientras tanto, pruebe uno de estos enlaces o vuelva en un momento.']);
    }

    /** mantenimiento: página de mantenimiento con código 503, sin enlaces. */
    public function mantenimiento(): Response
    {
        return $this->pagina(503, 'Página en mantenimiento', ['codigo' => '', 'icono' => 'fa fa-gear fa-spin',
            'titulo' => 'La aplicación está en mantenimiento', 'texto' => '¡Volveremos en breve!', 'conEnlaces' => false]);
    }

    /**
     * Dibuja la página con el código HTTP $estado.
     *
     * @param  array{codigo: string, icono: string, titulo: string, texto: string, conEnlaces?: bool}  $datos
     */
    private function pagina(int $estado, string $titulo, array $datos): Response
    {
        return response()->view('errores.pagina', $datos + ['conEnlaces' => true, 'tittle' => $titulo], $estado, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
