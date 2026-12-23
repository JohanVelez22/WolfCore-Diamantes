<?php

namespace Tests\Feature\Movimientos;

use App\Services\Compras\RenovacionesService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * WCD-FIN-008 · Prórrogas pagadas en otra sede (docs/modulos/4-cuentas-entre-sedes.md): quién queda debiendo, el aviso al
 * cobrar y quién puede confirmar. La plata se prueba en tests/Financiero/abono_y_sedes.php.
 */
class CuentasSedesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_sedes_'.bin2hex(random_bytes(4));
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

    public function test_contrato_de_otra_sede_queda_por_entregar_y_avisa(): void
    {
        $this->renovacion(fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldReceive('esperar')->once()->with(22, 13)
            ->shouldReceive('registrar')->once()->with(7, 13, 25)->andReturn(100000.0));
        $this->renovar('22');
        $this->assertStringStartsWith('Recibió $100.000 que NO son de esta sede: son de D04- OTRA SEDE.', (string) $this->aviso('alerta'));
    }

    public function test_contrato_de_la_misma_sede_no_genera_cuenta(): void
    {
        $this->renovacion(fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldNotReceive('registrar'));
        $this->renovar('13');
        $this->assertNull($this->aviso('alerta'));
    }

    public function test_confirma_a_nombre_de_la_sede_de_la_sesion(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('confirmar')->once()->with([4, 5], 13, 25, '2026-12-21')->andReturn(200000.0));
        $this->conSesion([151])->post('/cuentas_sedes_confirmar', ['csrf_diamond' => 'ficha', 'prorrogas' => ['4', '5', '4', 'x'], 'fechaEntrega' => '2026-12-21', 'negocio_id' => '22'])
            ->assertHeader('Location', 'http://wolfcore.test/cuentas_sedes');
        $this->assertSame('Confirmó que recibió $200.000 de 2 prórroga(s). Ya no se deben.', $this->aviso('ok'));
    }

    public function test_sin_el_permiso_de_confirmar_no_confirma(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldNotReceive('confirmar'));
        $this->conSesion([150])->post('/cuentas_sedes_confirmar', ['csrf_diamond' => 'ficha', 'prorrogas' => ['4'], 'fechaEntrega' => '2026-12-21'])->assertHeader('Refresh');
    }

    /** @param \Closure(MockInterface): mixed $cuentas */
    private function renovacion(\Closure $cuentas): void
    {
        $this->mock(CuentasSedesService::class, $cuentas);
        $this->mock(RenovacionesService::class, fn (MockInterface $m) => $m->shouldReceive('puedeFacturar')->andReturn(true)->shouldReceive('nueva')->andReturn('[0:1]={20,0}'));
        $this->mock(MedioPago::class, fn (MockInterface $m) => $m->shouldReceive('preparar', 'cerrar')->andReturn('')->shouldReceive('apartar', 'retomar'));
        $this->mock(EnvioMekano::class);
    }

    private function renovar(string $negocio): void
    {
        $this->conSesion([9])->post('/guardar_renovacion', ['csrf_diamond' => 'ficha', 'ruta' => 'renovacion_compras', 'negocio_id' => $negocio, 'numeroContratos' => '1',
            'fechaProrroga' => '2026-12-21', 'numContrato_1' => '7', 'valor_1' => '100000', 'numMeses_1' => '1', 'medio_pago' => 'EFECTIVO'])->assertStatus(303);
    }

    private function aviso(string $clave): ?string
    {
        return (SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [])[$clave] ?? null;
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
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA', 22 => 'D04- OTRA SEDE'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
