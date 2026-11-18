<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las mismas cabeceras de seguridad que agrega Nginx a CodeIgniter (_herramientas/nginx-codeigniter.conf),
 * para que Laravel las envíe también cuando corre sin ese Nginx (php -S, pruebas).
 */
class Cabeceras
{
    private const CABECERAS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(self)',
        'X-Permitted-Cross-Domain-Policies' => 'none',
        'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        foreach (self::CABECERAS as $nombre => $valor) {
            if (! $respuesta->headers->has($nombre)) {
                $respuesta->headers->set($nombre, $valor);
            }
        }
        $respuesta->headers->remove('X-Powered-By');

        return $respuesta;
    }
}
