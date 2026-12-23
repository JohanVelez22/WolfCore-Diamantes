<?php

namespace Tests\Feature\Asistente;

use App\Services\Asistente\AsistenteCanalService;
use App\Services\Dashboard\CifrasTableroService;
use App\Support\Avisos\Canal;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Diamantes AI por WhatsApp y Telegram (docs/modulos/7-avisos-peticiones.md §5): solo responde a números
 * autorizados, con las cifras del tablero de sus sedes, rechaza operaciones y no responde a desconocidos.
 */
class AsistenteCanalTest extends TestCase
{
    /** @var list<array{0: array<string, mixed>, 1: string}> */
    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['wolfcore.asistente_canal.contactos' => 'Gerente|telegram|100200300|13;Malo|sms|1|13;SinSede|whatsapp|573001112233|x',
            'wolfcore.peticiones.activo' => false]);
        DB::statement("ATTACH DATABASE ':memory:' AS dipei");
        DB::statement('CREATE TABLE dipei.negocio (negocio_id integer, negocio_nombre_alias text, negocio_globus text)');
        DB::table('dipei.negocio')->insert(['negocio_id' => 13, 'negocio_nombre_alias' => 'Sede Centro', 'negocio_globus' => '01']);
        $prueba = $this;
        $this->app->instance(Canal::class, new class($prueba) implements Canal
        {
            public function __construct(private AsistenteCanalTest $prueba) {}

            public function enviar(array $destinatario, string $texto): array
            {
                $this->prueba->registrar($destinatario, $texto);

                return ['ok' => true, 'detalle' => 'prueba'];
            }
        });
        $this->mock(CifrasTableroService::class, function (MockInterface $m): void {
            $m->shouldReceive('cajaMes')->andReturn([
                (object) ['operacion' => 21, 'hoy' => 't', 'cantidad' => 3, 'ingresos' => 0, 'egresos' => 1500000],
                (object) ['operacion' => 21, 'hoy' => 'f', 'cantidad' => 10, 'ingresos' => 0, 'egresos' => 8000000],
                (object) ['operacion' => 3, 'hoy' => 't', 'cantidad' => 2, 'ingresos' => 240000, 'egresos' => 0],
            ]);
            $m->shouldReceive('saldoCaja')->andReturn(12345678.0);
            $m->shouldReceive('cartera')->andReturn([(object) ['vigentes' => 5, 'capital' => 2000000, 'por_vencer' => 1, 'vencidos' => 2, 'en_remate' => 0]]);
        });
        // La consulta de porcentajes usa sintaxis de PostgreSQL: aquí se reemplaza por su resultado
        $this->app->bind(AsistenteCanalService::class, fn ($app) => new class($app->make(Canal::class), $app->make(CifrasTableroService::class)) extends AsistenteCanalService
        {
            protected function porcentajesDelDia(int $negocio, string $fecha): string
            {
                return '2 al 10 %, 1 al 5 %';
            }
        });
    }

    public function registrar(array $destinatario, string $texto): void
    {
        $this->enviados[] = [$destinatario, $texto];
    }

    public function test_solo_acepta_contactos_validos_con_sede(): void
    {
        $contactos = app(AsistenteCanalService::class)->contactos();

        $this->assertCount(1, $contactos);
        $this->assertSame(['nombre' => 'Gerente', 'canal' => 'telegram', 'destino' => '100200300', 'negocios' => [13]], $contactos[0]);
    }

    public function test_responde_caja_y_contratos_con_las_cifras_del_tablero(): void
    {
        $servicio = app(AsistenteCanalService::class);

        $caja = $servicio->recibir('telegram', '100200300', '¿Cuánto hay en caja?');
        $contratos = $servicio->recibir('telegram', '100200300', 'cuantos contratos van hoy');

        $this->assertStringContainsString('Sede Centro', $caja);
        $this->assertStringContainsString('saldo $ 12.345.678 · hoy entró $ 240.000 y salió $ 1.500.000', $caja);
        $this->assertStringContainsString('Contratos nuevos: hoy 3 por $ 1.500.000 · en el mes 13 por $ 9.500.000', $contratos);
        $this->assertStringContainsString('Por porcentaje hoy: 2 al 10 %, 1 al 5 %', $contratos);
        $this->assertCount(2, $this->enviados);
        $this->assertSame('100200300', $this->enviados[0][0]['destino']);
    }

    public function test_rechaza_operaciones_y_no_responde_a_numeros_desconocidos(): void
    {
        $servicio = app(AsistenteCanalService::class);

        $this->assertStringContainsString('solo doy información', $servicio->recibir('telegram', '100200300', 'anula el egreso 4372'));
        $this->assertNull($servicio->recibir('telegram', '999', 'caja'));
        $this->assertNull($servicio->recibir('whatsapp', '100200300', 'caja'));
        $this->assertCount(1, $this->enviados);
    }

    public function test_el_comando_esta_apagado_por_omision(): void
    {
        config(['wolfcore.asistente_canal.activo' => false]);

        $this->artisan('wolfcore:ai-canal', ['canal' => 'telegram', 'numero' => '100200300', 'mensaje' => ['caja']])
            ->expectsOutputToContain('apagado')->assertSuccessful();
        $this->assertSame([], $this->enviados);
    }
}
