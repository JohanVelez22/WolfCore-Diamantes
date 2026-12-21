<?php

namespace App\Http\Middleware;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use App\Support\Vista;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FEAT-037 (E4): envío único de formularios, port del gancho Envio_unico de CodeIgniter.
 *
 * Una compra, retroventa, renovación, venta, abono o movimiento no se registra dos veces por doble clic, F5
 * sobre el POST o volver atrás y enviar de nuevo. assets/js/seguridad.js (lo cargan las dos aplicaciones)
 * agrega a cada formulario POST normal el campo dl_envio con un UUID. Se registra en la MISMA tabla que usa
 * CodeIgniter (dipei.envio_formulario, llave primaria): un formulario recibido por una aplicación tampoco lo
 * acepta la otra. Si ya estaba, vuelve a la pantalla de origen con el aviso, sin llegar al controlador.
 * Sin el campo, por AJAX, sin sesión o con un valor que no es UUID, no hace nada (igual que CodeIgniter).
 */
class EnvioUnico
{
    public const CAMPO = 'dl_envio';

    public const AVISO = 'Este formulario ya se había enviado: la operación no se registró dos veces. Revise el resultado antes de repetirla.';

    private const PATRON = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function __construct(private SesionCi $sesion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $valor = $request->request->get(self::CAMPO);
        if ($request->getRealMethod() !== 'POST' || ! is_string($valor) || $valor === '') {
            return $next($request);
        }
        $token = strtolower(trim($valor));
        $request->request->remove(self::CAMPO); // Los controladores no lo ven (algunos recorren todo el POST)
        if (Vista::esAjax($request) || ! $this->sesion->has('usuarioId') || ! preg_match(self::PATRON, $token)) {
            return $next($request);
        }
        $usuario = (int) $this->sesion->get('usuarioId');
        $ruta = substr(trim($request->path(), '/'), 0, 120);
        $nuevo = DB::affectingStatement(
            'INSERT INTO dipei.envio_formulario (envio_token, fk_usuario, envio_ruta) VALUES (?, ?, ?) ON CONFLICT (envio_token) DO NOTHING',
            [$token, $usuario, $ruta]
        ) === 1;
        if (mt_rand(1, 200) === 1) {
            DB::statement("DELETE FROM dipei.envio_formulario WHERE envio_fecha < now() - interval '2 days'");
        }
        if (! $nuevo) {
            Log::info('Envío repetido rechazado: '.$ruta.' usuario '.$usuario);
            $this->sesion->flash('error', self::AVISO);

            return Respuestas::redirigir($this->rutaOrigen($request));
        }

        return $next($request);
    }

    /** Ruta interna de la página que envió el formulario (Referer), o el tablero. */
    private function rutaOrigen(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $base = Vista::url();
        $ruta = str_starts_with($referer, $base) ? substr($referer, strlen($base)) : '';
        $ruta = (string) preg_replace('/[?#].*$/', '', $ruta);

        return preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', $ruta) ? $ruta : 'dashboard';
    }
}
