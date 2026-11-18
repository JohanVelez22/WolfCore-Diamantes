<?php

namespace App\Http\Middleware;

use App\Support\Configuracion;
use App\Support\Respuestas;
use App\Support\Vista;
use App\Support\CodeIgniter\SesionCi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verificar::logueado() de CodeIgniter: exige las variables de sesión y el criptograma del usuario y el
 * negocio, y aplica el cierre por inactividad (sesion_inactividad_min del Centro de Configuración).
 */
class RequiereSesion
{
    public function __construct(private SesionCi $sesion, private Configuracion $configuracion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $s = $this->sesion;
        if (! $s->has('key') || ! $s->has('usuarioId') || ! $s->has('negocioId')) {
            return Respuestas::denegar($request, '');
        }
        $esperado = md5($s->get('usuarioId').'230916'.$s->get('negocioId'));
        if (! hash_equals((string) $s->get('key'), $esperado)) {
            return Respuestas::denegar($request, '');
        }

        $minutos = $this->configuracion->entero('sesion_inactividad_min', 0);
        $ahora = time();
        if ($minutos > 0 && $s->has('ultimaActividad') && $ahora - (int) $s->get('ultimaActividad') > ($minutos + 2) * 60) {
            $s->vaciar();
            $s->flash('alerta', 'sesion_inactividad()');

            return Respuestas::denegar($request, '');
        }
        // Las consultas AJAX GET (refrescos automáticos) no cuentan como actividad
        if (! $s->has('ultimaActividad') || ! (Vista::esAjax($request) && $request->getRealMethod() === 'GET')) {
            $s->put('ultimaActividad', $ahora);
        }

        return $next($request);
    }
}
