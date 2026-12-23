<?php

namespace App\Console\Commands;

use App\Services\Asistente\AsistenteCanalService;
use Illuminate\Console\Command;

/**
 * php artisan wolfcore:ai-canal {canal} {numero} {mensaje} | php artisan wolfcore:ai-canal --resumen-diario
 *
 * WCD-AI-002: simula un mensaje que llega a Diamantes AI por WhatsApp o Telegram y muestra la respuesta (que va a la
 * bandeja simulada, storage/app/avisos/bandeja_salida.jsonl). Con --resumen-diario manda el resumen de la mañana a
 * todos los contactos autorizados. Apagado por omisión (WOLFCORE_AI_CANAL=0): nada sale del servidor.
 */
class AsistenteCanal extends Command
{
    protected $signature = 'wolfcore:ai-canal
        {canal? : whatsapp o telegram}
        {numero? : número o chat que escribe}
        {mensaje?* : lo que pregunta}
        {--resumen-diario : Manda el resumen de la mañana a todos los contactos autorizados}';

    protected $description = 'Diamantes AI por WhatsApp y Telegram (simulado): responde una pregunta o manda el resumen diario';

    public function handle(AsistenteCanalService $asistente): int
    {
        if (! config('wolfcore.asistente_canal.activo')) {
            $this->line('Diamantes AI por WhatsApp y Telegram está apagado (WOLFCORE_AI_CANAL=0).');

            return self::SUCCESS;
        }
        if ($this->option('resumen-diario')) {
            $this->info($asistente->resumenDiario().' resumen(es) enviados a la bandeja simulada.');

            return self::SUCCESS;
        }
        $respuesta = $asistente->recibir((string) $this->argument('canal'), (string) $this->argument('numero'), implode(' ', (array) $this->argument('mensaje')));
        $this->line($respuesta ?? 'Número no autorizado: no se respondió.');

        return self::SUCCESS;
    }
}
