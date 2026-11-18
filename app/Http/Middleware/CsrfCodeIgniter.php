<?php

namespace App\Http\Middleware;

use App\Support\Respuestas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protección CSRF idéntica a la de CodeIgniter 3 (CI_Security + MY_Security), para que un formulario de
 * CodeIgniter pueda enviar a una ruta de Laravel y al revés:
 *  - token de doble envío: cookie <csrf.cookie> igual al campo POST <csrf.campo> (hash_equals);
 *  - el token no se regenera (csrf_regenerate = FALSE: varias peticiones AJAX en paralelo);
 *  - la cookie se (re)envía en cada petición con vencimiento de csrf.expiracion segundos;
 *  - al fallar: 403 JSON en AJAX o la página de error "Solicitud no permitida".
 */
class CsrfCodeIgniter
{
    public function handle(Request $request, Closure $next): Response
    {
        $c = config('wolfcore.csrf');
        $cookie = $request->cookies->get($c['cookie']);
        $hash = is_string($cookie) && preg_match('/^[0-9a-f]{32}$/i', $cookie) ? $cookie : bin2hex(random_bytes(16));
        $request->attributes->set('csrf_hash', $hash);

        // Método REAL, como CodeIgniter ($_SERVER[REQUEST_METHOD]): _method / X-HTTP-Method-Override no evitan la verificación
        if ($request->getRealMethod() === 'POST' && ! $this->excluida($request, $c['excluir'])) {
            $campo = $request->request->get($c['campo']);
            if (! is_string($campo) || ! is_string($cookie) || ! hash_equals($cookie, $campo)) {
                return $this->conCookie(Respuestas::csrfInvalido($request), $hash, $c);
            }
            $request->request->remove($c['campo']); // CodeIgniter lo quita de $_POST
        }

        return $this->conCookie($next($request), $hash, $c);
    }

    /** @param list<string> $excluir */
    private function excluida(Request $request, array $excluir): bool
    {
        $uri = trim($request->path(), '/');
        foreach ($excluir as $patron) {
            if (preg_match('#^'.$patron.'$#i', $uri)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $c */
    private function conCookie(Response $respuesta, string $hash, array $c): Response
    {
        $respuesta->headers->setCookie(Cookie::create(
            $c['cookie'], $hash, time() + $c['expiracion'], '/', null, \App\Support\Vista::cookieSegura(), true, true, 'strict'
        ));

        return $respuesta;
    }
}
