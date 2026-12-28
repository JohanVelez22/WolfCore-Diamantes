<?php

use App\Http\Middleware\Cabeceras;
use App\Http\Middleware\CsrfCodeIgniter;
use App\Http\Middleware\EnvioUnico;
use App\Http\Middleware\FechaOperacion;
use App\Http\Middleware\PoliticaContenido;
use App\Http\Middleware\RequierePermiso;
use App\Http\Middleware\RequierePermisoOperativo;
use App\Http\Middleware\RequierePermisoORevision;
use App\Http\Middleware\RequiereSesion;
use App\Http\Middleware\SesionCodeIgniter;
use App\Http\Middleware\ValidarDocumento;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        using: function () {
            // Rutas migradas desde CodeIgniter: misma sesión, mismo CSRF y misma CSP que CodeIgniter.
            // Sin el grupo "web" de Laravel (su sesión, sus cookies cifradas y su CSRF no se usan).
            Route::middleware('ci')->group(base_path('routes/ci.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // CodeIgniter entrega los campos tal cual (sin recortar ni convertir '' en null)
        $middleware->remove([
            TrimStrings::class,
            ConvertEmptyStringsToNull::class,
        ]);
        // El CSRF va antes que la sesión, como en CodeIgniter (CI_Security verifica antes de cargar la sesión):
        // un POST rechazado no toca la sesión (ni envejece sus avisos).
        $middleware->group('ci', [
            Cabeceras::class,
            CsrfCodeIgniter::class,
            SesionCodeIgniter::class,
            // Ganchos de CodeIgniter en su orden: Validar_documento, Csp, Envio_unico (Fecha_operacion va por ruta)
            ValidarDocumento::class,
            PoliticaContenido::class,
            // Envío único (dl_envio), como el gancho post_controller_constructor de CodeIgniter: después de la
            // sesión y de la CSP (mismo orden de ganchos) y antes de los permisos que el controlador revisa en su método.
            EnvioUnico::class,
            SubstituteBindings::class,
        ]);
        $middleware->alias([
            'ci.sesion' => RequiereSesion::class,
            'ci.permiso' => RequierePermiso::class,
            'ci.permiso_revision' => RequierePermisoORevision::class,
            'ci.operativo' => RequierePermisoOperativo::class,
            'ci.fecha_operacion' => FechaOperacion::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->ajax() || $request->expectsJson(),
        );
        // Un error de la base se registra sin los valores de la consulta ni su DETAIL: traen cédulas, nombres y teléfonos (WCD-SEC-016)
        $exceptions->report(function (QueryException $e): void {
            $lugar = collect($e->getTrace())->first(fn (array $paso): bool => str_starts_with($paso['file'] ?? '', app_path()));
            Log::error('Error de la base: '.trim((string) preg_replace('/^\s*(DETAIL|DETALLE|LINE \d+|LÍNEA \d+|CONTEXT|CONTEXTO):.*$/msu', '', (string) $e->getPrevious()?->getMessage())), [
                'codigo' => $e->getCode(), 'consulta' => $e->getSql(), 'lugar' => $lugar ? basename($lugar['file']).':'.($lugar['line'] ?? '') : null,
            ]);
        })->stop();
        // show_404() de CodeIgniter: ruta inexistente, o una ruta ['get'] pedida por POST (para CodeIgniter tampoco
        // existe). Misma página para todos, también por AJAX. Otros métodos (PUT, DELETE...) siguen en 405 (D-03).
        $exceptions->render(function (NotFoundHttpException|MethodNotAllowedHttpException $e, Request $request) {
            if ($e instanceof MethodNotAllowedHttpException && ! in_array($request->method(), ['GET', 'HEAD', 'POST'], true)) {
                return null;
            }

            return response()->view('errores.general', [
                'titulo' => '404 Page Not Found',
                'mensaje' => 'The page you requested was not found.',
            ], 404, ['Content-Type' => 'text/html; charset=UTF-8']);
        });
    })->create();

// Una base de código, varias instancias: WOLFCORE_INSTANCIA (fastcgi_param en Nginx, o variable de entorno
// en consola) elige .env.diamantes o .env.dollar. Con APP_ENV=testing Laravel agrega ".testing"
// (.env.diamantes.testing), que apunta a una copia desechable de la base.
$instancia = $_SERVER['WOLFCORE_INSTANCIA'] ?? $_ENV['WOLFCORE_INSTANCIA'] ?? getenv('WOLFCORE_INSTANCIA');
$valida = is_string($instancia) && preg_match('/^[a-z]+$/', $instancia) && is_file($app->basePath('.env.'.$instancia));
if ($valida) {
    $app->loadEnvironmentFrom('.env.'.$instancia);
}
// Caché de configuración propia de cada instancia: "php artisan config:cache" (u optimize) de una instancia no
// puede servir la base, la sesión ni la marca de la otra. Sin instancia, la caché va a un archivo que ninguna lee.
$cacheConfig = 'bootstrap/cache/config.'.($valida ? $instancia : 'sin-instancia').'.php';
$_SERVER['APP_CONFIG_CACHE'] = $_ENV['APP_CONFIG_CACHE'] = $cacheConfig;
putenv('APP_CONFIG_CACHE='.$cacheConfig);

return $app;
