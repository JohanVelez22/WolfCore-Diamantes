<?php

namespace App\Console\Commands;

use App\Services\Auditoria\IntegridadService;
use Illuminate\Console\Command;

/**
 * php artisan wolfcore:integridad [--desde=AAAA-MM-DD] [--detalle]
 *
 * Auditoría diaria de integridad, de solo lectura (WCD-FIN-001). Imprime cuántos casos hay por comprobación y,
 * con --detalle, cada caso (solo ids técnicos, números de documento, fechas y valores; nunca datos de clientes).
 * Sale con código 1 si hay casos P0, para que una tarea programada pueda avisar.
 */
class AuditarIntegridad extends Command
{
    protected $signature = 'wolfcore:integridad
        {--desde= : Fecha inicial AAAA-MM-DD (por defecto, hace 90 días)}
        {--detalle : Muestra cada caso encontrado}';

    protected $description = 'Busca consecutivos repetidos, dobles operaciones y otras inconsistencias en dipei (solo lectura)';

    public function handle(IntegridadService $integridad): int
    {
        $desde = (string) ($this->option('desde') ?: now()->subDays(90)->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || ! strtotime($desde)) {
            $this->error('--desde debe ser una fecha AAAA-MM-DD');

            return self::INVALID;
        }

        $resultado = $integridad->auditar($desde);
        $hayP0 = false;
        $filas = [];
        foreach ($resultado as $clave => $r) {
            $casos = count($r['casos']);
            $hayP0 = $hayP0 || ($r['severidad'] === 'P0' && $casos > 0);
            $filas[] = [$r['severidad'], $clave, $r['error'] ? 'error' : $casos, $r['error'] ?? $r['descripcion']];
        }
        $this->info("Auditoría de integridad desde {$desde} (base ".config('database.connections.'.config('database.default').'.database').')');
        $this->table(['Sev.', 'Comprobación', 'Casos', 'Descripción'], $filas);

        if ($this->option('detalle')) {
            foreach ($resultado as $clave => $r) {
                if ($r['casos'] !== []) {
                    $this->line("\n<comment>{$clave}</comment>");
                    $this->table(array_keys($r['casos'][0]), $r['casos']);
                }
            }
        }

        return $hayP0 ? self::FAILURE : self::SUCCESS;
    }
}
