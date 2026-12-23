<?php

namespace App\Console\Commands;

use App\Services\Avisos\AvisosService;
use Illuminate\Console\Command;

/**
 * php artisan wolfcore:avisos [--desde=ID] [--en-seco]
 *
 * WCD-NOT-001: avisa a administradores y gerencia las anulaciones, bajas y modificaciones nuevas del registro de
 * eventos. Apagado por omisión (WOLFCORE_AVISOS=0). Hoy solo existe el canal simulado: nada sale del servidor.
 * Pensado para correr cada minuto desde el programador de tareas.
 */
class AvisosGerencia extends Command
{
    protected $signature = 'wolfcore:avisos
        {--desde= : Avisar desde este evento (sin él, sigue desde el último avisado)}
        {--en-seco : Muestra los mensajes sin enviarlos ni mover el punto de avance}';

    protected $description = 'Avisos de anulaciones y modificaciones a administradores y gerencia (WhatsApp y Telegram, simulados)';

    public function handle(AvisosService $avisos): int
    {
        $enSeco = (bool) $this->option('en-seco');
        if (! config('wolfcore.avisos.activo') && ! $enSeco) {
            $this->line('Avisos apagados (WOLFCORE_AVISOS=0). Use --en-seco para ver qué se avisaría.');

            return self::SUCCESS;
        }
        $desde = $this->option('desde');
        $resultado = $avisos->procesar(is_numeric($desde) ? (int) $desde : null, ! $enSeco);
        foreach ($resultado['mensajes'] as $texto) {
            $this->line($texto);
            $this->line('');
        }
        $this->info(sprintf('Eventos %d a %d: %d aviso(s)%s.', $resultado['desde'], $resultado['hasta'], count($resultado['mensajes']),
            $enSeco ? ' (en seco, nada enviado)' : ', '.$resultado['enviados'].' mensaje(s) a la bandeja simulada'));

        return self::SUCCESS;
    }
}
