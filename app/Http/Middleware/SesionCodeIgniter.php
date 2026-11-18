<?php

namespace App\Http\Middleware;

use App\Support\CodeIgniter\SesionCi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Abre la sesión de CodeIgniter al inicio de la petición (bloqueo exclusivo, como CodeIgniter) y la guarda
 * y suelta al final. Las rutas migradas usan app(SesionCi::class) en lugar de la sesión de Laravel.
 */
class SesionCodeIgniter
{
    public function __construct(private SesionCi $sesion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->sesion->iniciar($request);

        $respuesta = $this->sesion->cerrar($next($request));
        // session_cache_limiter('nocache') de PHP, que CodeIgniter envía en toda respuesta: el navegador y los
        // proxys no guardan pantallas, informes ni descargas con datos de clientes.
        // Como header() de PHP, lo que fija el controlador después (p. ej. FPDF: Pragma public) prevalece.
        if (! $respuesta->headers->has('Expires')) {
            $respuesta->headers->set('Expires', 'Thu, 19 Nov 1981 08:52:00 GMT');
        }
        if (! $respuesta->headers->has('Pragma')) {
            $respuesta->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
            $respuesta->headers->set('Pragma', 'no-cache');
        }

        return $respuesta;
    }
}
