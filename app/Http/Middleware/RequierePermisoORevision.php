<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use App\Support\Peticiones\Revision;
use App\Support\Respuestas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Como ci.permiso, pero sin el permiso deja pasar en modo revisión (WCD-REQ-003) cuando la bandeja de peticiones
 * está prendida y el usuario usa el diseño nuevo: lo que guarde se vuelve una petición para un administrador.
 * Si no, niega igual que CodeIgniter (al Dashboard con el aviso).
 */
class RequierePermisoORevision
{
    public function __construct(private Permisos $permisos) {}

    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        foreach ($permisos as $permiso) {
            if ($this->permisos->tiene($permiso)) {
                return $next($request);
            }
        }
        if (Revision::disponible()) {
            $request->attributes->set(Revision::ATRIBUTO, true);

            return $next($request);
        }

        return Respuestas::denegar($request, 'dashboard');
    }
}
