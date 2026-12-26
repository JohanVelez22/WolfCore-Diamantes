<?php

namespace App\Http\Middleware;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use App\Support\Vista;
use Closure;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FEAT-037 (E4): fecha de las operaciones de dinero validada en el servidor, port del gancho
 * Fecha_operacion de CodeIgniter. Uso en la ruta: ->middleware('ci.fecha_operacion:fechaVenta').
 *
 * El campo debe traer AAAA-MM-DD exacta dentro del rango de trabajo del usuario (fechaMin..fechaMax de la
 * sesión). Si cumple, se deja normalizada; si no, vuelve a la pantalla con el aviso (422 JSON por AJAX).
 * Los días con caja cerrada los rechaza además la base (disparador tr_caja_dia_cerrado).
 */
class FechaOperacion
{
    public function __construct(private SesionCi $sesion) {}

    public function handle(Request $request, Closure $next, string $campo): Response
    {
        if ($request->request->count() === 0 || ! $this->sesion->has('usuarioId')) {
            return $next($request);
        }
        $fecha = self::validar($request->request->get($campo, ''), $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'));
        if ($fecha !== null) {
            $request->request->set($campo, $fecha);

            return $next($request);
        }
        $aviso = self::aviso($this->sesion);
        if (Vista::esAjax($request)) {
            return Respuestas::json(['error' => $aviso, 'mensaje' => $aviso], 422);
        }
        $this->sesion->flash('error', $aviso);

        return Respuestas::redirigir($this->rutaOrigen($request));
    }

    /**
     * Verificar::fechaOperacion() de CodeIgniter: la fecha si es AAAA-MM-DD exacta y está dentro del rango
     * (un extremo vacío no limita); si no, null.
     */
    public static function validar(mixed $fecha, mixed $minimo, mixed $maximo): ?string
    {
        $fecha = is_scalar($fecha) ? trim((string) $fecha) : '';
        $f = DateTime::createFromFormat('!Y-m-d', $fecha);
        if (! $f || $f->format('Y-m-d') !== $fecha) {
            return null;
        }
        $minimo = is_scalar($minimo) ? (string) $minimo : '';
        $maximo = is_scalar($maximo) ? (string) $maximo : '';
        if (($minimo !== '' && $fecha < $minimo) || ($maximo !== '' && $fecha > $maximo)) {
            return null;
        }

        return $fecha;
    }

    /** Verificar::avisoFechaOperacion(). */
    public static function aviso(SesionCi $sesion): string
    {
        return 'La fecha de la operación no es válida o está fuera de su rango de trabajo ('
            .$sesion->get('fechaMin', '').' a '.$sesion->get('fechaMax', '').'). Si necesita una fecha más antigua, pida a un administrador que amplíe los días.';
    }

    /** Campo "ruta" del formulario si es interno y no es el tablero; si no, la página que lo envió. */
    private function rutaOrigen(Request $request): string
    {
        $interna = fn (mixed $r): string => is_string($r) && preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', $r) ? $r : 'dashboard';
        $ruta = $request->request->has('ruta') ? $interna($request->request->get('ruta')) : '';
        if ($ruta === '' || $ruta === 'dashboard') {
            $referer = (string) $request->headers->get('referer', '');
            $base = Vista::url();
            $ruta = $interna(str_starts_with($referer, $base) ? preg_replace('/[?#].*$/', '', substr($referer, strlen($base))) : '');
        }

        return $ruta;
    }
}
