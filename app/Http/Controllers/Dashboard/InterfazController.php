<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\Interfaz;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * WCD-UI-002: activa o quita la vista previa del diseño nuevo en el navegador del usuario (cookie
 * wc_interfaz). Solo cambia cómo se ve el tablero y el menú; los datos, permisos y rutas son los mismos.
 * Rutas propias de Laravel (CodeIgniter no las tiene); exigen sesión.
 */
class InterfazController extends Controller
{
    public function activar(): RedirectResponse
    {
        return $this->volverAlTablero(Interfaz::VALOR_NUEVA, time() + Interfaz::DURACION);
    }

    public function desactivar(): RedirectResponse
    {
        return config('wolfcore.interfaz_inicial') === Interfaz::VALOR_NUEVA
            ? $this->volverAlTablero(Interfaz::VALOR_ANTERIOR, time() + Interfaz::DURACION)
            : $this->volverAlTablero('', 1);
    }

    private function volverAlTablero(string $valor, int $expira): RedirectResponse
    {
        $ruta = parse_url((string) config('wolfcore.url_base'), PHP_URL_PATH) ?: '/';
        $respuesta = new RedirectResponse(base_url('dashboard'));
        $respuesta->headers->setCookie(Cookie::create(Interfaz::COOKIE, $valor, $expira, $ruta, null, null, true, true, Cookie::SAMESITE_LAX));

        return $respuesta;
    }
}
