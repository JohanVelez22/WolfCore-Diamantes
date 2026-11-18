<?php

namespace App\Http\Middleware;

use App\Support\Vista;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy con nonce, como el hook Csp de CodeIgniter (V-15). El nonce es el mismo que usa
 * CodeIgniter (dl_csp_nonce en la sesión compartida), así una página puede mezclar partes de los dos.
 */
class PoliticaContenido
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $politica = (string) config('wolfcore.csp');
        if ($politica !== '') {
            $respuesta->headers->set('Content-Security-Policy', str_replace('{nonce}', Vista::nonce(), $politica));
        }

        return $respuesta;
    }
}
