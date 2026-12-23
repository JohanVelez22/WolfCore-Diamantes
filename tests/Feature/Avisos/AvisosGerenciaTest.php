<?php

namespace Tests\Feature\Avisos;

use App\Services\Avisos\AvisosService;
use App\Support\Avisos\Canal;
use App\Support\Avisos\CanalSimulado;
use App\Support\Avisos\TipoAviso;
use Tests\TestCase;

/**
 * Avisos a administradores y gerencia (docs/modulos/7-avisos-peticiones.md): qué eventos se avisan, un mensaje por
 * operación, sin historial la primera vez y solo por el canal simulado. Sin base de datos.
 */
class AvisosGerenciaTest extends TestCase
{
    private string $carpeta;

    /** @var list<array{0: array<string, string>, 1: string}> */
    public array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_avisos_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.avisos.destinatarios' => 'Gerente|telegram|123456789;Admin|whatsapp|573001112233;Malo|sms|1;Incompleto|telegram|']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_reconoce_anulaciones_bajas_y_modificaciones_y_descarta_lo_demas(): void
    {
        $this->assertSame(TipoAviso::AnulaAbono, TipoAviso::de('abono', '{"desactiva abono":[{"abono":"1"}]}'));
        $this->assertSame(TipoAviso::BajaCompra, TipoAviso::de('compra', '{"baja compra":[{"compra":"1"}]}'));
        $this->assertSame(TipoAviso::ValorMinimo, TipoAviso::de('deco', '{"Actualiza deco_valor_min_admin":[]}'));
        $this->assertSame(TipoAviso::ModificaMovimiento, TipoAviso::de('movimiento', 'MODIFICA MOVIMIENTO'));
        $this->assertNull(TipoAviso::de('compra', null));
        $this->assertNull(TipoAviso::de('prorroga', '{"desactiva abono"'));
        $this->assertTrue(TipoAviso::AnulaMovimiento->urgente());
        $this->assertFalse(TipoAviso::ModificaCliente->urgente());
    }

    public function test_solo_toma_destinatarios_validos_de_whatsapp_y_telegram(): void
    {
        $this->assertSame([
            ['nombre' => 'Gerente', 'canal' => 'telegram', 'destino' => '123456789'],
            ['nombre' => 'Admin', 'canal' => 'whatsapp', 'destino' => '573001112233'],
        ], $this->servicio([])->destinatarios());
    }

    public function test_la_primera_vez_marca_el_punto_de_partida_sin_mandar_el_historial(): void
    {
        $servicio = $this->servicio([$this->evento(10, 'abono', '{"desactiva abono":[]}', 'p1')], 50);

        $resultado = $servicio->procesar();

        $this->assertSame([], $resultado['mensajes']);
        $this->assertSame(50, $servicio->cursor());
        $this->assertSame([], $this->enviados);
    }

    public function test_un_mensaje_por_operacion_a_cada_destinatario_sin_datos_del_cliente(): void
    {
        $servicio = $this->servicio([
            $this->evento(11, 'abono', '{"desactiva abono":[]}', 'p1', 'Cliente pidió devolución'),
            $this->evento(12, 'separado', '{"desactiva separado":[]}', 'p1'),
            $this->evento(13, 'compra', '{"MODIFICA COMPRA":[]}', 'p2'),
            $this->evento(14, 'compra', 'texto que no es aviso', 'p3'),
        ], 14);

        $resultado = $servicio->procesar(10);

        $this->assertCount(2, $resultado['mensajes']);
        $this->assertSame(4, $resultado['enviados']);
        $this->assertSame(14, $servicio->cursor());
        $this->assertSame("⚠️ Anulación de abono\nSede: PUNTO DEMO\nUsuario: cajero.demo\nFecha: 2026-12-22 10:15\nRegistro: 990011\nObservación: Cliente pidió devolución\nWolfCore Diamantes · aviso automático", $resultado['mensajes'][0]);
        $this->assertStringStartsWith('ℹ️ Modificación de compra', $resultado['mensajes'][1]);
        $this->assertSame(['telegram', 'whatsapp', 'telegram', 'whatsapp'], array_map(fn (array $e): string => $e[0]['canal'], $this->enviados));
    }

    public function test_en_seco_no_envia_ni_mueve_el_punto_de_avance(): void
    {
        $servicio = $this->servicio([$this->evento(11, 'movimiento', '{"desactiva movimiento":[]}', 'p1')], 11);
        file_put_contents($this->carpeta.'/cursor.txt', '10');

        $resultado = $servicio->procesar(null, false);

        $this->assertCount(1, $resultado['mensajes']);
        $this->assertSame([], $this->enviados);
        $this->assertSame(10, $servicio->cursor());
    }

    public function test_canal_simulado_guarda_el_mensaje_con_el_numero_enmascarado(): void
    {
        $canal = new CanalSimulado($this->carpeta.'/bandeja.jsonl');

        $canal->enviar(['nombre' => 'Admin', 'canal' => 'whatsapp', 'destino' => '573001112233'], 'hola');

        $ultimo = $canal->ultimos()[0];
        $this->assertSame('•••••••••233', $ultimo['destino']);
        $this->assertTrue($ultimo['simulado']);
        $this->assertStringNotContainsString('573001112233', (string) file_get_contents($this->carpeta.'/bandeja.jsonl'));
    }

    public function test_apagados_por_omision_y_canal_real_no_autorizado(): void
    {
        $this->artisan('wolfcore:avisos')->expectsOutputToContain('Avisos apagados')->assertSuccessful();

        config(['wolfcore.avisos.canal' => 'whatsapp_meta']);
        $this->expectException(\RuntimeException::class);
        app(Canal::class);
    }

    /** @param  list<object>  $eventos */
    private function servicio(array $eventos, int $tope = 0): AvisosService
    {
        $prueba = $this;
        $canal = new class($prueba) implements Canal
        {
            public function __construct(private AvisosGerenciaTest $prueba) {}

            public function enviar(array $destinatario, string $texto): array
            {
                $this->prueba->enviados[] = [$destinatario, $texto];

                return ['ok' => true, 'detalle' => 'prueba'];
            }
        };

        return new class($canal, $this->carpeta.'/cursor.txt', $eventos, $tope) extends AvisosService
        {
            /** @param  list<object>  $lista */
            public function __construct(Canal $canal, string $archivo, private array $lista, private int $tope)
            {
                parent::__construct($canal, $archivo);
            }

            protected function eventos(int $desde, int $hasta): array
            {
                return array_values(array_filter($this->lista, fn (object $e): bool => $e->evento_id > $desde && $e->evento_id <= $hasta));
            }

            protected function ultimoEventoDeLaBase(): int
            {
                return $this->tope;
            }
        };
    }

    private function evento(int $id, string $tabla, string $descripcion, string $peticion, string $observacion = ''): object
    {
        return (object) ['evento_id' => $id, 'evento_tabla' => $tabla, 'evento_descripcion' => $descripcion, 'evento_observacion' => $observacion,
            'evento_peticion' => $peticion, 'evento_compra' => '990011', 'evento_key' => '5', 'evento_fecha' => '2026-12-22 10:15',
            'usuario' => 'cajero.demo', 'sede' => 'PUNTO DEMO'];
    }
}
