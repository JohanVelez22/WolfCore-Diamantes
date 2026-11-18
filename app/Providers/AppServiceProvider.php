<?php

namespace App\Providers;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Permisos;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición (scoped): la sesión compartida con CodeIgniter, sus ajustes y permisos
        $this->app->scoped(SesionCi::class, fn () => new SesionCi(config('wolfcore.sesion')));
        $this->app->scoped(Configuracion::class, fn () => new Configuracion);
        $this->app->scoped(Permisos::class, fn ($app) => new Permisos($app->make(SesionCi::class)));
    }

    public function boot(): void
    {
        //
    }
}
