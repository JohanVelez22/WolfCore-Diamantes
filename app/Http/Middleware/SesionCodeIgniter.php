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

        return $this->sesion->cerrar($next($request));
    }
}
