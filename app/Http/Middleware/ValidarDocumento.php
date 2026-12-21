<?php

namespace App\Http\Middleware;

use App\Services\Clientes\ClientesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use App\Support\Vista;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FIX-002: documento del cliente validado en el servidor, port del gancho Validar_documento de CodeIgniter
 * (el primero de sus ganchos post_controller_constructor, antes de la CSP).
 *
 * Si el POST trae Cedula_Cliente o cedula: se quitan los espacios de los extremos y los dobles; un documento que
 * ya existe en dipei.persona se deja tal cual (datos heredados); uno nuevo debe tener 1 a 50 caracteres de
 * [0-9 A-Z a-z . = -] empezando por letra o número. Si no cumple: 422 JSON por AJAX o vuelve a la página de
 * origen con el aviso.
 *
 * Solo con sesión: en CodeIgniter el gancho corre después del constructor del controlador, y los controladores
 * que reciben estos campos exigen la sesión en su constructor (sin ella redirigen antes de validar). Si además
 * falta el permiso y el documento es inválido, aquí gana el aviso del documento (CodeIgniter puede negar antes):
 * en los dos casos no se guarda nada.
 */
class ValidarDocumento
{
    public const AVISO = 'El documento solo puede tener números, letras, punto, guion o signo igual (hasta 50 caracteres).';

    private const CAMPOS = ['Cedula_Cliente', 'cedula'];

    private const PATRON = '/^[0-9A-Za-z][0-9A-Za-z .=\-]{0,49}$/';

    public function __construct(private SesionCi $sesion, private ClientesService $clientes) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->request->count() === 0 || ! $this->sesion->has('usuarioId')) {
            return $next($request);
        }
        foreach (self::CAMPOS as $campo) {
            $valor = $request->request->get($campo);
            if (! is_string($valor)) {
                continue;
            }
            // Un documento ya guardado se acepta tal cual (hay heredados como ".40355835" o "10/88270640")
            if ($valor !== '' && $this->clientes->documentoRegistrado($valor)) {
                continue;
            }
            $limpio = trim((string) preg_replace('/\s+/', ' ', $valor));
            if ($limpio !== '' && ! preg_match(self::PATRON, $limpio)) {
                return $this->rechazar($request);
            }
            $request->request->set($campo, $limpio);
        }

        return $next($request);
    }

    private function rechazar(Request $request): Response
    {
        if (Vista::esAjax($request)) {
            return Respuestas::json(['error' => self::AVISO, 'mensaje' => self::AVISO], 422);
        }
        $this->sesion->flash('error', self::AVISO);
        $referer = (string) $request->headers->get('referer', '');
        $base = Vista::url();
        $ruta = str_starts_with($referer, $base) ? substr($referer, strlen($base)) : '';

        return Respuestas::redirigir(preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*$#', $ruta) ? $ruta : 'dashboard');
    }
}
