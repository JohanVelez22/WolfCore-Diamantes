<?php

namespace Tests\Feature\Compras;

use App\Http\Middleware\EnvioUnico;
use App\Services\Compras\AbonoCapitalService;
use App\Services\Compras\RetroventasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * WCD-FIN-007 · Abono a capital en el mismo contrato (docs/modulos/4-retroventas.md): no retira el contrato, rechaza el
 * descuento y muestra el motivo de la base. La plata se prueba en tests/Financiero/abono_y_sedes.php.
 */
class AbonoCapitalTest extends TestCase
{
    private string $carpeta;

    private int $tipo = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_abono_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->mock(Configuracion::class, fn (MockInterface $m) => $m->shouldReceive('booleano')->with('abono_capital_mismo_contrato', false)->andReturn(true)
            ->shouldReceive('todos')->andReturn([])->shouldReceive('fila')->andReturn(null)->shouldReceive('valor')->andReturnUsing(fn ($clave, $defecto = null) => $defecto)
            ->shouldReceive('entero')->andReturnUsing(fn ($clave, $defecto) => $defecto)->shouldReceive('booleano')->andReturnUsing(fn ($clave, $defecto) => $defecto));
        $this->partialMock(RetroventasService::class, fn (MockInterface $m) => $m->shouldNotReceive('nueva')->shouldReceive('tipoContrato')->andReturnUsing(fn () => $this->tipo));
        $this->mock(MedioPago::class, fn (MockInterface $m) => $m->shouldReceive('preparar')->andReturn('')->shouldReceive('cerrar')->andReturn(''));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    public function test_baja_el_capital_sin_retirar_el_contrato(): void
    {
        $this->mock(EnvioMekano::class, fn (MockInterface $m) => $m->shouldReceive('enviar')->once()->with(55)->andReturn('OK'));
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldReceive('mismoContrato')->andReturn(true)
            ->shouldReceive('nuevo')->once()->with(7, 13, 25, '2026-12-21', 400000)->andReturn((object) ['id' => 9, 'factura' => 55]));
        $this->guardar()->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/retroventa_compras?limpiarSessionStorage=ok&abonoCapital=9&clase=factura&idFactura=55&tipo=SOBRECOSTO');
    }

    /** El abono no entrega la prenda: lo registra quien puede retirar o renovar ese tipo de contrato, y nadie más (WCD-SEC-018). */
    #[TestWith([1, 9, true])]
    #[TestWith([3, 14, true])]
    #[TestWith([3, 13, false])]
    #[TestWith([4, 9, false])]
    public function test_exige_retirar_o_renovar_del_tipo(int $tipo, int $permiso, bool $pasa): void
    {
        $this->tipo = $tipo;
        $this->mock(EnvioMekano::class, fn (MockInterface $m) => $m->shouldReceive('enviar')->andReturn('OK'));
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldReceive('mismoContrato')->andReturn(true)
            ->shouldReceive('nuevo')->times($pasa ? 1 : 0)->andReturn((object) ['id' => 9, 'factura' => 55]));
        $this->guardar(permisos: [$permiso])->assertStatus(303);
        if (! $pasa) {
            $this->assertSame('Su usuario no puede retirar ese tipo de contrato. No se registró ningún cambio.', $this->aviso());
        }
    }

    public function test_con_descuento_no_se_registra(): void
    {
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldReceive('mismoContrato')->andReturn(true)->shouldNotReceive('nuevo'));
        $this->guardar(['descuentoContrato_1' => '5.000'])->assertHeader('Location', 'http://wolfcore.test/retroventa_compras');
        $this->assertStringStartsWith('Un abono a capital no lleva descuento', (string) $this->aviso());
    }

    public function test_motivo_de_la_base_vuelve_con_el_aviso(): void
    {
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldReceive('mismoContrato')->andReturn(true)
            ->shouldReceive('nuevo')->andThrow(new QueryException('pgsql', 'SELECT', [], new PDOException('SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: Debe haber pasado al menos 1 mes.'))));
        $this->guardar()->assertHeader('Location', 'http://wolfcore.test/retroventa_compras');
        $this->assertStringStartsWith('Debe haber pasado al menos 1 mes.', (string) $this->aviso());
    }

    public function test_sin_abono_dice_lo_que_debe_y_no_calcula(): void
    {
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldNotReceive('calcular')
            ->shouldReceive('deuda')->once()->with(7, 13, '2026-12-21')->andReturn((object) ['capital' => 200000, 'meses_cobrar' => 1, 'interes' => 20000]));
        $this->conSesion([13])->get('/abono_capital_previo?compra=7&fecha=2026-12-21')->assertOk()->assertJson(['ok' => true, 'interes' => 20000]);
    }

    public function test_contrato_de_otra_sede_no_muestra_su_deuda(): void
    {
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldReceive('deuda')->andReturn(null));
        $this->conSesion([13])->get('/abono_capital_previo?compra=7&fecha=2026-12-21')->assertOk()->assertExactJson(['ok' => false, 'mensaje' => 'El contrato no existe en esta sede.']);
    }

    public function test_anular_exige_su_permiso(): void
    {
        $this->partialMock(AbonoCapitalService::class, fn (MockInterface $m) => $m->shouldNotReceive('anular'));
        $this->conSesion([13])->post('/abono_capital_anular', ['csrf_diamond' => 'ficha', 'id' => '9', 'motivo' => 'se digitó mal el valor'])
            ->assertHeader('Refresh');
    }

    /**
     * @param  array<string, string>  $cambios
     * @param  list<int>  $permisos
     */
    private function guardar(array $cambios = [], array $permisos = [13]): TestResponse
    {
        return $this->conSesion($permisos)->post('/guardar_retroventa', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'retroventa_compras', 'numeroContratos' => '1', 'fechaRetiro' => '2026-12-21', 'medio_pago' => 'EFECTIVO',
            'numContrato_1' => '7', 'valorContrato_1' => '1000000', 'sobreContrato_1' => '0', 'numMeses_1' => '0', 'descuentoContrato_1' => '0', 'abonoCapital_1' => '400.000',
        ]);
    }

    private function aviso(): ?string
    {
        return (SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [])['error'] ?? null;
    }

    /** @param list<int> $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
