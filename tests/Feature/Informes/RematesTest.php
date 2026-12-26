<?php

namespace Tests\Feature\Informes;

use App\Services\Informes\RematesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

/**
 * Decisión de remate (docs/modulos/4-remates.md): validaciones antes de llegar a la base, el lote que cambió mientras
 * se trabajaba y el texto del RAISE "REMATE: ..." de la base como mensaje. Lo que escribe la base se compara contra
 * CodeIgniter en tests/Paridad/casos/4-remates.php.
 */
class RematesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_remates_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    public function test_contratos_por_get_no_crea_el_lote(): void
    {
        $remates = $this->falso(7, 1);
        $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/remate_contratos')
            ->assertStatus(405)->assertExactJson(['ok' => false, 'mensaje' => 'Use POST']);
        $this->assertSame([], $remates->llamadas);
    }

    public function test_dar_prorroga_por_get_no_toca_el_contrato(): void
    {
        $remates = $this->falso(7, 1);
        $this->conSesion()->get('/informes/C_RetirarComprasVencidas/actualizarEstadoCompra/7')->assertStatus(405);
        $this->assertSame([], $remates->llamadas);
    }

    public function test_aplazar_sin_motivo_no_llega_a_la_base(): void
    {
        $remates = $this->falso(7, 1);
        $this->decidir(['compras' => '10,11', 'decision' => 'aplazar', 'motivo' => ' x '])
            ->assertExactJson(['ok' => false, 'mensaje' => 'Para aplazar el remate el motivo es obligatorio']);
        $this->assertSame([], $remates->llamadas);
    }

    public function test_lote_que_cambio_mientras_trabajaba(): void
    {
        $remates = $this->falso(7, 1);
        $this->decidir(['compras' => '10', 'decision' => 'SI', 'lote' => '6'])->assertJsonPath('ok', false)->assertJsonPath('mensaje', fn (string $m) => str_starts_with($m, 'El remate cambió'));
        $this->assertSame(['loteActual'], $remates->llamadas);
    }

    public function test_aviso_de_la_base_vuelve_como_mensaje(): void
    {
        $this->falso(7, 'El lote 7 no está abierto');
        $this->decidir(['compras' => ['10', '10', 'x', '-3', '12'], 'decision' => 'si', 'lote' => '7'])
            ->assertExactJson(['ok' => false, 'mensaje' => 'El lote 7 no está abierto']);
    }

    public function test_decision_marcada_con_los_contratos_limpios(): void
    {
        $remates = $this->falso(7, 2);
        $this->decidir(['compras' => ['10', '10', 'x', '-3', '12'], 'decision' => 'no'])
            ->assertExactJson(['ok' => true, 'cantidad' => 2, 'mensaje' => '2 contrato(s) marcados: NO se rematan']);
        $this->assertSame(['loteActual', ['decidir', 7, [10, 12], 'NO', null, null]], $remates->llamadas);
    }

    /** @param  array<string, mixed>  $datos */
    private function decidir(array $datos): TestResponse
    {
        return $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/remate_decidir', ['csrf_diamond' => 'ficha'] + $datos)->assertOk();
    }

    private function falso(?int $lote, int|string $resultado): RematesService
    {
        $remates = new class($lote, $resultado) extends RematesService
        {
            /** @var list<mixed> */
            public array $llamadas = [];

            public function __construct(private ?int $lote, private int|string $resultado) {}

            public function loteActual(mixed $negocio, int $tipoCompra, mixed $usuario): ?int
            {
                $this->llamadas[] = 'loteActual';

                return $this->lote;
            }

            public function compraEnRemate(int $numero, mixed $negocio, int $tipoCompra): ?stdClass
            {
                $this->llamadas[] = 'compraEnRemate';

                return null;
            }

            public function decidir(int $lote, array $compras, string $decision, ?string $motivo, ?string $fechaAplazamiento, mixed $usuario, mixed $negocio, string $origen = 'MANUAL', ?int $concepto = null): int|string
            {
                $this->llamadas[] = ['decidir', $lote, $compras, $decision, $motivo, $fechaAplazamiento];

                return $this->resultado;
            }
        };
        $this->app->instance(RematesService::class, $remates);

        return $remates;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[37] = '1'; // permiso 38: Retirar vencidos
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
