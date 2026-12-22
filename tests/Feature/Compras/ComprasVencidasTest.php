<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ComprasVencidasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Botones de vencidos (docs/modulos/4-compras-vencidas.md): cancelar remate solo por POST, el aviso según lo que
 * devuelve la base y el retiro automático que la base no habilita para mayores. Los efectos reales en la base se
 * comparan contra CodeIgniter en tests/Paridad/casos/4-compras-vencidas.php.
 */
class ComprasVencidasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_vencidas_'.bin2hex(random_bytes(4));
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

    public function test_cancelar_remate_por_get_no_cambia_nada(): void
    {
        $vencidas = $this->falso(0, null);
        $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/cancelar_remate')
            ->assertStatus(405)->assertHeader('Allow', 'POST')->assertSee('actualice la p', false);
        $this->assertSame([], $vencidas->llamadas);
    }

    public function test_rematar_avisa_si_no_hay_vencidos(): void
    {
        $this->falso(0, null);
        $this->boton('rematar', ['fechaVencidos' => '2026-12-21', 'tiposVencidos' => '1'])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertSee('No hay contratos vencidos', false);
    }

    public function test_retiro_automatico_de_mayores_no_habilitado(): void
    {
        $vencidas = $this->falso(0, -999);
        $this->boton('retirar_vencidas', ['tiposRetiros' => '3'])->assertOk()->assertSee('solo est\\u00e1 habilitado para compras normales', false);
        $this->assertSame([['retirar', '3', '13', '25', '2026-12-21']], $vencidas->llamadas);
    }

    public function test_retiro_automatico_cuenta_los_retirados(): void
    {
        $this->falso(0, 2);
        $this->boton('retirar_vencidas', ['tiposRetiros' => '1'])->assertOk()->assertSee('Se retiraron 2 contratos exitosamente', false);
    }

    /** @param  array<string, string>  $datos */
    private function boton(string $ruta, array $datos): TestResponse
    {
        return $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/'.$ruta, ['csrf_diamond' => 'ficha'] + $datos);
    }

    private function falso(int $rematados, ?int $retirados): ComprasVencidasService
    {
        $vencidas = new class($rematados, $retirados) extends ComprasVencidasService
        {
            /** @var list<list<mixed>> */
            public array $llamadas = [];

            public function __construct(private int $rematados, private ?int $retirados) {}

            public function procesoRemate(mixed $negocio, mixed $tipoCompra, mixed $fechaVencidos, mixed $usuario): int
            {
                $this->llamadas[] = ['rematar', $tipoCompra, $negocio];

                return $this->rematados;
            }

            public function retirarVencidas(mixed $tipos, mixed $negocio, mixed $usuario, mixed $fecha): ?int
            {
                $this->llamadas[] = ['retirar', $tipos, $negocio, $usuario, $fecha];

                return $this->retirados;
            }
        };
        $this->app->instance(ComprasVencidasService::class, $vencidas);

        return $vencidas;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[28] = '1'; // permiso 29: Vencidos
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
