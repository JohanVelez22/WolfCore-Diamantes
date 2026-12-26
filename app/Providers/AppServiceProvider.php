<?php

namespace App\Providers;

use App\Support\Asistente\Interprete;
use App\Support\Asistente\InterpreteReglas;
use App\Support\Asistente\Proveedor;
use App\Support\Asistente\SimuladorLocal;
use App\Support\Avisos\Canal;
use App\Support\Avisos\CanalSimulado;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ContextoAuditoria;
use App\Support\Permisos;
use App\Support\ProteccionBase;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición (scoped): la sesión compartida con CodeIgniter, sus ajustes y permisos
        $this->app->scoped(SesionCi::class, fn () => new SesionCi(config('wolfcore.sesion')));
        $this->app->scoped(Configuracion::class, fn () => new Configuracion);
        $this->app->scoped(Permisos::class, fn ($app) => new Permisos($app->make(SesionCi::class)));
        // WCD-NOT-001: solo existe el canal simulado; un canal real necesita autorización del dueño
        $this->app->bind(Canal::class, function (): Canal {
            if (config('wolfcore.avisos.canal') !== 'simulador') {
                throw new \RuntimeException('Avisos: canal no autorizado; solo existe "simulador".');
            }

            return new CanalSimulado;
        });
        // WCD-AI-004: qué consulta pide la pregunta. Un modelo de IA entraría aquí, con autorización del dueño
        $this->app->bind(Interprete::class, InterpreteReglas::class);
        // WCD-AI-001: solo existe el simulador local; otro valor de wolfcore.asistente.proveedor no arranca nada externo
        $this->app->bind(Proveedor::class, function (): Proveedor {
            if (config('wolfcore.asistente.proveedor') !== 'simulador') {
                throw new \RuntimeException('Diamantes AI: proveedor no autorizado; solo existe "simulador".');
            }

            return new SimuladorLocal;
        });
    }

    public function boot(): void
    {
        // WCD-SEC-002: ningún comando que borre o reescriba la base corre fuera de una base desechable
        Event::listen(CommandStarting::class, ProteccionBase::class);
        // WCD-FEAT-025: quién hizo cada cambio, igual que MY_Loader de CodeIgniter (disparadores de auditoría)
        Event::listen(ConnectionEstablished::class, ContextoAuditoria::class);
    }
}
