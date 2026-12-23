<?php

namespace App\Console\Commands;

use App\Services\Auditoria\EmpalmeService;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * php artisan wolfcore:empalme <base_actual> <base_nueva> [--desde=] [--hasta=] [--detalle]
 *
 * Compara el programa actual con el nuevo sobre dos copias (WCD-FIN-009). Solo lee. Pasos para preparar las copias en
 * docs/enterprise/EMPALME.md. Sale con código 1 si algún total o algún cobro no coincide.
 */
class CompararEmpalme extends Command
{
    protected $signature = 'wolfcore:empalme
        {actual : Copia del programa actual (nombre terminado en _prueba)}
        {nueva : Copia del programa nuevo, con las migraciones (nombre terminado en _prueba)}
        {--desde= : Fecha inicial AAAA-MM-DD (cobros: por defecto, hace un año; totales: toda la historia)}
        {--hasta= : Fecha final AAAA-MM-DD (por defecto, hoy)}
        {--detalle : Muestra cada renovación que el programa nuevo no dejaría hacer}';

    protected $description = 'Compara totales y cobros del programa actual con el nuevo, sobre dos copias (solo lectura)';

    public function handle(EmpalmeService $empalme): int
    {
        foreach (['desde', 'hasta'] as $opcion) {
            $dia = $this->option($opcion);
            if ($dia !== null && (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dia, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1]))) {
                $this->error("--{$opcion} debe ser una fecha AAAA-MM-DD");

                return self::INVALID;
            }
        }
        $desde = $this->option('desde') ?? now()->subYear()->toDateString();
        $hasta = $this->option('hasta') ?? now()->toDateString();

        try {
            $actual = $empalme->conectar($this->argument('actual'));
            $nueva = $empalme->conectar($this->argument('nueva'));
            $totales = $empalme->totales($actual, $nueva, $this->option('desde'), $this->option('hasta'));
            $cobros = $empalme->cobros($nueva, $desde, $hasta);
            $rechazadas = $empalme->renovacionesRechazadas($nueva, $desde, $hasta);
            $vencimientos = $empalme->vencimientos($nueva, $desde, $hasta);
        } catch (QueryException $e) {
            $this->error((string) strtok($e->getPrevious()?->getMessage() ?? $e->getMessage(), "\n"));

            return self::INVALID;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        $this->info('1. Totales por sede: '.$totales['comparadas'].' comparados, '.count($totales['diferencias']).' distintos');
        if ($totales['diferencias'] !== []) {
            $this->table(['Concepto', 'Sede', 'Cant. actual', 'Cant. nuevo', 'Valor actual', 'Valor nuevo'], $totales['diferencias']);
        }
        $this->info("2. Cobros del programa actual recalculados con el nuevo ({$desde} a {$hasta})");
        $this->table(['Operación', 'Cobros', 'Cobrado', 'Distintos', 'Diferencia'], $cobros);
        $this->info('3. Renovaciones que el programa nuevo no dejaría hacer (pagan más meses de los que deben): '.count($rechazadas));
        if ($this->option('detalle') && $rechazadas !== []) {
            $this->table(['Renovación', 'Sede', 'Fecha', 'Meses pagados', 'Meses que debía', 'Valor'], $rechazadas);
        }
        $this->info('4. Días que se corre el vencimiento de las renovaciones con la regla nueva');
        $this->table(['Días', 'Renovaciones'], $vencimientos);

        $distintos = count($totales['diferencias']) + array_sum(array_column($cobros, 'distintos'));

        return $distintos > 0 ? self::FAILURE : self::SUCCESS;
    }
}
