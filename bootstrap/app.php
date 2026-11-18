<?php

use App\Http\Middleware\Cabeceras;
use App\Http\Middleware\CsrfCodeIgniter;
use App\Http\Middleware\PoliticaContenido;
use App\Http\Middleware\RequierePermiso;
use App\Http\Middleware\RequiereSesion;
use App\Http\Middleware\SesionCodeIgniter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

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
            \Illuminate\Foundation\Http\Middleware\TrimStrings::class,
            \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        ]);
        // El CSRF va antes que la sesión, como en CodeIgniter (CI_Security verifica antes de cargar la sesión):
        // un POST rechazado no toca la sesión (ni envejece sus avisos).
        $middleware->group('ci', [
            Cabeceras::class,
            CsrfCodeIgniter::class,
            SesionCodeIgniter::class,
            PoliticaContenido::class,
            SubstituteBindings::class,
        ]);
        $middleware->alias([
            'ci.sesion' => RequiereSesion::class,
            'ci.permiso' => RequierePermiso::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->ajax() || $request->expectsJson(),
        );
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
