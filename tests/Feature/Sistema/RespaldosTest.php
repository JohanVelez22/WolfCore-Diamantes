<?php

namespace Tests\Feature\Sistema;

use App\Services\Sistema\RespaldosService;
use App\Support\Sistema\Respaldos;
use stdClass;
use Tests\TestCase;

/**
 * Copias de Seguridad en solo lectura (docs/modulos/4-sistema.md): plan de retención, alerta del respaldo automático y
 * problemas de configuración, con respaldos de ejemplo y sin base de datos. La pantalla, la lista y Estado del Sistema
 * se comparan contra CodeIgniter en tests/Paridad/casos/4-sistema.php.
 */
class RespaldosTest extends TestCase
{
    public function test_retencion_conserva_ultimo_conservados_manuales_recientes_y_uno_por_periodo(): void
    {
        config(['wolfcore.respaldos' => ['retener_diarios' => '2', 'retener_semanales' => '0', 'retener_mensuales' => '0', 'retener_manuales_dias' => '5']]);
        $plan = $this->respaldos([
            $this->fila(5, 'today 12:00'), $this->fila(4, 'today 09:00'), $this->fila(3, 'yesterday 12:00'),
            $this->fila(2, '-3 days', 'AUTOMATICO', 't'), $this->fila(1, '-20 days', 'MANUAL'),
        ])->planRetencion();

        $this->assertSame('Último, Diario', $plan[5]);
        $this->assertNull($plan[4]);
        $this->assertSame('Diario', $plan[3]);
        $this->assertSame('Conservar', $plan[2]);
        $this->assertNull($plan[1]);
    }

    public function test_alerta_sin_automatico_viejo_o_con_ultimo_intento_fallido(): void
    {
        config(['wolfcore.respaldos' => ['alerta_horas' => '24']]);
        $this->assertStringStartsWith('No hay ningún respaldo automático correcto.', $this->respaldos([])->estado()['alerta']);
        $this->assertSame('El último respaldo automático correcto tiene 30 horas (más de 24). Revise la tarea programada.',
            $this->respaldos([], $this->fila(1, '-30 hours'))->estado()['alerta']);
        $fallido = $this->fila(2, '-1 hour', 'AUTOMATICO', 'f', 'ERROR', 'sin conexión');
        $this->assertSame('El último intento automático falló: sin conexión', $this->respaldos([], $this->fila(1, '-2 hours'), $fallido)->estado()['alerta']);
    }

    public function test_problemas_de_configuracion_no_crean_la_carpeta(): void
    {
        config(['wolfcore.respaldos' => ['dir' => '']]);
        $this->assertSame(['Falta BACKUP_DIR en el .env (carpeta de los respaldos, fuera de la carpeta del sitio).'], $this->respaldos([])->problemas());
        config(['wolfcore.respaldos' => ['dir' => 'relativa/respaldos']]);
        $this->assertSame(['BACKUP_DIR debe ser una ruta absoluta.'], $this->respaldos([])->problemas());
        $carpeta = sys_get_temp_dir().'/wolfcore_respaldos_no_existe_'.bin2hex(random_bytes(4));
        config(['wolfcore.respaldos' => ['dir' => $carpeta]]);
        $this->assertStringStartsWith('La carpeta BACKUP_DIR no existe todavía', $this->respaldos([])->problemas()[0]);
        $this->assertDirectoryDoesNotExist($carpeta);
        $this->assertSame('1,5 KB', Respaldos::tamano(1536));
    }

    public function test_sin_sesion_vuelven_al_ingreso(): void
    {
        $this->get('/respaldos_lista')->assertOk()->assertHeader('Refresh');
        $this->get('/estado_sistema')->assertOk()->assertHeader('Refresh');
    }

    /** @param  list<stdClass>  $vigentes */
    private function respaldos(array $vigentes, ?stdClass $ultimoOk = null, ?stdClass $ultimoIntento = null): Respaldos
    {
        return new Respaldos(new class($vigentes, $ultimoOk, $ultimoIntento) extends RespaldosService
        {
            public function __construct(private array $filas, private ?stdClass $ok, private ?stdClass $intento) {}

            public function vigentes(): array
            {
                return $this->filas;
            }

            public function ultimo(?string $tipo = null, ?string $estado = null): ?stdClass
            {
                return $estado === 'OK' ? $this->ok : ($this->intento ?? $this->ok);
            }
        });
    }

    private function fila(int $id, string $hace, string $tipo = 'AUTOMATICO', string $conservar = 'f', string $estado = 'OK', string $mensaje = ''): stdClass
    {
        return (object) ['respaldo_id' => $id, 'respaldo_fecha' => date('Y-m-d H:i:s', strtotime($hace)), 'respaldo_tipo' => $tipo,
            'respaldo_conservar' => $conservar, 'respaldo_estado' => $estado, 'respaldo_mensaje' => $mensaje];
    }
}
