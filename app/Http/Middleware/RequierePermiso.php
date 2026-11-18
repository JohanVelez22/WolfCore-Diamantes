<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verificar::verificarPermiso(): uso "ci.permiso:acumulado_usuario" (nombre de config/funciones.php) o
 * "ci.permiso:85" (posición en la cadena de control). Sin permiso: al Dashboard con el aviso.
 */
class RequierePermiso
{
    public function __construct(private Permisos $permisos) {}

    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        foreach ($permisos as $permiso) {
            if ($this->permisos->tiene($permiso)) {
                return $next($request);
            }
        }

        return Respuestas::denegar($request, 'dashboard');
    }
}
