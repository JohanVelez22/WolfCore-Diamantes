<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verificar::verificarPermisoOperativo() (V-17): cualquiera de los permisos 1..70 o de los operativos; sin
 * ninguno, al Dashboard con el aviso. Lo usan los imprimibles por id (datos de clientes y caja).
 */
class RequierePermisoOperativo
{
    public function __construct(private Permisos $permisos) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->permisos->operativo() ? $next($request) : Respuestas::denegar($request, 'dashboard');
    }
}
