<?php

namespace Tests\Feature\Sistema;

use App\Services\Sistema\RespaldosService;
use stdClass;
use Tests\TestCase;

/**
 * Tareas programadas en seco (docs/modulos/4-sistema.md §7): estado completo con su código de salida y lo que harían
 * la retención y el respaldo, con respaldos de ejemplo y sin base de datos.
 */
class TareasProgramadasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $hoy = date('Y-m-d 10:00:00');
        $vigentes = [
            (object) ['respaldo_id' => 3, 'respaldo_fecha' => $hoy, 'respaldo_tipo' => 'AUTOMATICO', 'respaldo_conservar' => 'f', 'respaldo_estado' => 'OK', 'respaldo_tamano' => 1024, 'respaldo_archivos_tamano' => null],
            (object) ['respaldo_id' => 2, 'respaldo_fecha' => date('Y-m-d 09:00:00'), 'respaldo_tipo' => 'AUTOMATICO', 'respaldo_conservar' => 'f', 'respaldo_estado' => 'OK', 'respaldo_tamano' => 2048, 'respaldo_archivos_tamano' => 1024],
        ];
        $this->app->instance(RespaldosService::class, new class($vigentes) extends RespaldosService
        {
            public function __construct(private array $filas) {}

            public function vigentes(): array
            {
                return $this->filas;
            }

            public function ultimo(?string $tipo = null, ?string $estado = null): ?stdClass
            {
                return $this->filas[0];
            }

            public function hayArchivosDesde(int $dias): bool
            {
                return true;
            }
        });
        config(['wolfcore.respaldos' => ['dir' => '', 'retener_semanales' => '0', 'retener_mensuales' => '0', 'retener_manuales_dias' => '0']]);
    }

    public function test_retencion_en_seco_dice_que_eliminaria_sin_eliminar(): void
    {
        $this->artisan('wolfcore:tareas', ['tarea' => 'retencion'])
            ->expectsOutputToContain('OK (en seco) Retención: 1 respaldo(s) se eliminarían (#2), 3,0 KB se liberarían.')
            ->assertExitCode(0);
    }

    public function test_estado_y_respaldo_fallan_con_problemas_de_configuracion(): void
    {
        $this->artisan('wolfcore:tareas', ['tarea' => 'estado'])
            ->expectsOutputToContain('Configuración: Falta BACKUP_DIR en el .env')
            ->assertExitCode(1);
        $this->artisan('wolfcore:tareas', ['tarea' => 'respaldo'])
            ->expectsOutputToContain('ERROR (en seco) No se respaldaría: Falta BACKUP_DIR')
            ->assertExitCode(1);
        $this->artisan('wolfcore:tareas', ['tarea' => 'otra'])->assertExitCode(1);
    }
}
