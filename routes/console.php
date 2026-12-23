<?php

use App\Services\Automatizaciones\AutomatizacionesService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// WCD-NOT-001 y WCD-AI-002: avisos a gerencia cada minuto y resumen de la mañana por WhatsApp/Telegram.
// Ambos apagados por omisión y, hoy, solo con el canal simulado (docs/modulos/7-avisos-peticiones.md).
// WCD-AUT-001: cada ejecución queda en el historial del Centro de Automatizaciones.
AutomatizacionesService::seguir(Schedule::command('wolfcore:avisos')->everyMinute()->withoutOverlapping()
    ->when(fn (): bool => (bool) config('wolfcore.avisos.activo')), 'avisos');
AutomatizacionesService::seguir(Schedule::command('wolfcore:ai-canal --resumen-diario')->dailyAt((string) config('wolfcore.asistente_canal.hora_resumen', '07:30'))
    ->timezone('America/Bogota')->when(fn (): bool => (bool) config('wolfcore.asistente_canal.activo')), 'resumen_ai');
