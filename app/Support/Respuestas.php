<?php

namespace App\Support;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Respuestas comunes con el mismo comportamiento que CodeIgniter.
 */
class Respuestas
{
    /**
     * Verificar::denegar(): AJAX → 401 (sin sesión) o 403 (sin permiso) en JSON; navegación → aviso
     * pendiente (solo al abrir una pantalla) y redirect($destino, 'refresh') de CodeIgniter
     * (cabecera Refresh, código 200, cuerpo vacío).
     */
    public static function denegar(Request $request, string $destino): Response
    {
        $sesion = app(SesionCi::class);
        $sinSesion = ! $sesion->has('usuarioId');
        if (Vista::esAjax($request)) {
            return self::json(['error' => $sinSesion ? 'Sesión no válida' : 'Sin permiso'], $sinSesion ? 401 : 403);
        }
        $modo = (string) $request->header('Sec-Fetch-Mode', '');
        if (! $sinSesion && $request->getRealMethod() === 'GET' && ($modo === '' || $modo === 'navigate')) {
            // Como Dollar (corrección de la ronda 13): el aviso queda en la sesión hasta que se pinte una página
            // completa (el pie lo muestra y lo borra). Las dos instancias lo muestran desde V_Footer.
            $sesion->put('dl_aviso_pendiente', ['Error', 'No tiene permiso para esta opción.', 'error']);
        }

        return self::refrescar(Vista::url($destino));
    }

    /**
     * JSON como lo envía CodeIgniter: json_encode() por defecto (escapa / y Unicode) y
     * Content-Type: application/json; charset=UTF-8.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function json(array $datos, int $codigo = 200): Response
    {
        return response((string) json_encode($datos), $codigo, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /**
     * redirect($uri, 'refresh') de CodeIgniter.
     */
    public static function refrescar(string $url): Response
    {
        return response('', 200, ['Refresh' => '0;url='.$url, 'Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * redirect($uri) de CodeIgniter 3.1.13 (método "location", sin código): con HTTP/1.1 es 307 en GET y 303
     * en los demás métodos; con otro protocolo, 302.
     */
    public static function redirigir(string $ruta): Response
    {
        $request = request();
        $codigo = $request->server('SERVER_PROTOCOL') === 'HTTP/1.1' ? ($request->getRealMethod() === 'GET' ? 307 : 303) : 302;

        return response('', $codigo, ['Location' => Vista::url($ruta), 'Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * show_error($mensaje, $codigo) de CodeIgniter: página de error general con el encabezado por defecto.
     */
    public static function errorGeneral(string $mensaje, int $codigo = 500, string $titulo = 'An Error Was Encountered'): Response
    {
        return response()->view('errores.general', ['titulo' => $titulo, 'mensaje' => $mensaje], $codigo);
    }

    /**
     * MY_Security::csrf_show_error().
     */
    public static function csrfInvalido(Request $request): Response
    {
        if (Vista::esAjax($request)) {
            return self::json(['error' => 'La página expiró. Recárguela e intente de nuevo.'], 403);
        }

        return response()->view('errores.general', [
            'titulo' => 'Solicitud no permitida',
            'mensaje' => 'La página expiró o la solicitud no es válida. Vuelva atrás, recargue la página (F5) e intente de nuevo.',
        ], 403);
    }
}
