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
 * En las rutas de dinero de contratos el campo es obligatorio. En las demás, sin el campo, por AJAX, sin sesión o con un valor que no es UUID, no hace nada (igual que CodeIgniter).
 */
class EnvioUnico
{
    public const CAMPO = 'dl_envio';

    public const AVISO = 'Este formulario ya se había enviado: la operación no se registró dos veces. Revise el resultado antes de repetirla.';

    public const AVISO_SIN_CAMPO = 'La pantalla no terminó de cargar bien y no se registró nada. Actualícela con la tecla F5 e intente de nuevo.';

    /** Rutas de dinero que no se aceptan sin el campo: sin él no se puede saber si el envío está repetido (WCD-SEC-016). */
    public const OBLIGATORIO = ['guardar_compras', 'guardar_renovacion', 'guardar_retroventa', 'guardar_retroventa_vencida'];

    private const PATRON = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function __construct(private SesionCi $sesion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $valor = $request->request->get(self::CAMPO);
        if ($request->getRealMethod() !== 'POST') {
            return $next($request);
        }
        $obligatorio = in_array(trim($request->path(), '/'), self::OBLIGATORIO, true);
        if (! is_string($valor) || ! preg_match(self::PATRON, strtolower(trim($valor)))) {
            if ($obligatorio && $this->sesion->has('usuarioId')) {
                return $this->rechazar($request, self::AVISO_SIN_CAMPO);
            }
            if (! is_string($valor) || $valor === '') {
                return $next($request);
            }
        }
        $token = strtolower(trim($valor));
        $request->request->remove(self::CAMPO); // Los controladores no lo ven (algunos recorren todo el POST)
        if ((Vista::esAjax($request) && ! $obligatorio) || ! $this->sesion->has('usuarioId') || ! preg_match(self::PATRON, $token)) {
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

            return $this->rechazar($request, self::AVISO);
        }
        $request->attributes->set(self::CAMPO, $token);

        return $next($request);
    }

    /**
     * WCD-FIX-049: el controlador rechazó y no guardó nada. El mismo formulario, corregido, se puede enviar otra vez aunque la
     * persona haya vuelto con «Atrás». Solo después de deshacer la transacción.
     */
    public static function liberar(Request $request): void
    {
        $token = $request->attributes->get(self::CAMPO);
        if (is_string($token)) {
            DB::delete('DELETE FROM dipei.envio_formulario WHERE envio_token = ?', [$token]);
            $request->attributes->remove(self::CAMPO);
        }
    }

    private function rechazar(Request $request, string $aviso): Response
    {
        $this->sesion->flash('error', $aviso);

        return Respuestas::redirigir($this->rutaOrigen($request));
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
