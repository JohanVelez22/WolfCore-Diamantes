<?php

namespace Tests\Feature\Movimientos;

use App\Http\Middleware\EnvioUnico;
use App\Services\Compras\RenovacionesService;
use App\Services\Compras\RetroventasService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Support\Facades\File;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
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
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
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
            ->shouldReceive('registrar')->once()->with(7, 13, 25)->andReturn(['efectivo' => 100000.0, 'banco' => 0.0]));
        $this->renovar('22');
        $this->assertStringStartsWith('Recibió $100.000 que NO son de esta sucursal: son de D04- OTRA SEDE.', (string) $this->aviso('alerta'));
    }

    public function test_lo_pagado_por_banco_en_otra_sede_no_se_avisa_como_deuda(): void
    {
        $this->renovacion(fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldReceive('esperar')
            ->shouldReceive('registrar')->once()->andReturn(['efectivo' => 0.0, 'banco' => 100000.0]));
        $this->renovar('22');
        $this->assertSame('Por banco entraron $100.000 de un contrato de D04- OTRA SEDE: no tiene que entregarlos.', $this->aviso('alerta'));
    }

    public function test_pago_mixto_en_otra_sede_solo_se_entrega_el_efectivo(): void
    {
        $this->renovacion(fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldReceive('esperar')
            ->shouldReceive('registrar')->once()->andReturn(['efectivo' => 70000.0, 'banco' => 30000.0]));
        $this->renovar('22');
        $this->assertStringStartsWith('Recibió $70.000 que NO son de esta sucursal', (string) $this->aviso('alerta'));
        $this->assertStringEndsWith('Por banco entraron $30.000 de un contrato de D04- OTRA SEDE: no tiene que entregarlos.', (string) $this->aviso('alerta'));
    }

    public function test_un_administrador_cierra_la_diferencia_con_responsable_y_motivo(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('resolver')->once()->with(9, 25, 'PEDRO', 'SE PERDIO EN EL CAMINO')->andReturn(20000.0));
        $this->conSesion([150], 't')->post('/traslado_resolver', ['csrf_diamond' => 'ficha', 'traslado' => '9', 'responsable' => 'PEDRO', 'motivo' => 'SE PERDIO EN EL CAMINO'])
            ->assertHeader('Location', 'http://wolfcore.test/cuentas_sedes?ver=historial');
        $this->assertSame('Diferencia de $20.000 cerrada. No se le cobró a nadie ni se movió dinero de las cajas.', $this->aviso('ok'));
    }

    public function test_quien_no_es_administrador_no_cierra_la_diferencia(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldNotReceive('resolver'));
        $this->conSesion([150, 151])->post('/traslado_resolver', ['csrf_diamond' => 'ficha', 'traslado' => '9', 'responsable' => 'PEDRO', 'motivo' => 'SE PERDIO EN EL CAMINO']);
        $this->assertSame('Solo un administrador puede cerrar una diferencia.', $this->aviso('error'));
    }

    public function test_contrato_de_la_misma_sede_no_genera_cuenta(): void
    {
        $this->renovacion(fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldNotReceive('registrar'));
        $this->renovar('13');
        $this->assertNull($this->aviso('alerta'));
    }

    public function test_entrega_a_nombre_de_la_sede_de_la_sesion(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('entregar')->once()->with([4, 5], 13, 25, '2026-12-21', 'PEDRO', '')->andReturn(9));
        $this->operar('traslado_entregar', ['prorrogas' => ['4', '5', '4', 'x'], 'mensajero' => ' PEDRO ', 'negocio_id' => '22'], 'transito');
        $this->assertSame('Entrega registrada. Traslado N.º 9 en tránsito: falta que la otra sucursal confirme.', $this->aviso('ok'));
    }

    public function test_confirma_la_recepcion_completa(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('recibir')->once()->with(9, 13, 25, '2026-12-21', 100000, '')->andReturn('CONCILIADO'));
        $this->operar('traslado_recibir', ['traslado' => '9', 'contado' => '100000', 'negocio_id' => '22'], 'historial');
        $this->assertSame('Confirmó que recibió $100.000. Las dos sucursales quedaron a paz y salvo.', $this->aviso('ok'));
    }

    #[TestWith(['$ 80.000'])]
    #[TestWith(['80,000'])]
    public function test_recepcion_con_diferencia_acepta_miles_con_punto_o_coma(string $contado): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('recibir')->once()->with(9, 13, 25, '2026-12-21', 80000, 'FALTARON BILLETES')->andReturn('DIFERENCIA'));
        $this->operar('traslado_recibir', ['traslado' => '9', 'contado' => $contado, 'nota' => 'FALTARON BILLETES'], 'historial');
        $this->assertSame('Registró que recibió $80.000. Lo que falta queda como diferencia por revisar.', $this->aviso('ok'));
    }

    #[TestWith(['80,5'])]
    #[TestWith(['80.50'])]
    #[TestWith(['1,2345'])]
    #[TestWith(['-100'])]
    #[TestWith([''])]
    public function test_valor_contado_invalido_no_llega_a_la_base(string $contado): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldNotReceive('recibir'));
        $this->operar('traslado_recibir', ['traslado' => '9', 'contado' => $contado], 'recibir');
        $this->assertSame('Escriba cuánto dinero contó, en pesos y sin decimales. Por ejemplo: 150.000.', $this->aviso('error'));
    }

    #[TestWith(['traslado_entregar'])]
    #[TestWith(['traslado_recibir'])]
    #[TestWith(['traslado_completar'])]
    #[TestWith(['traslado_deshacer'])]
    public function test_sin_el_permiso_151_no_opera(string $ruta): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldNotReceive('entregar', 'recibir', 'completar', 'deshacer'));
        $this->conSesion([150])->post('/'.$ruta, ['csrf_diamond' => 'ficha', 'prorrogas' => ['4'], 'traslado' => '9', 'contado' => '1', 'motivo' => 'MOTIVO LARGO', 'fechaTraslado' => '2026-12-21'])->assertHeader('Refresh');
    }

    public function test_reporte_de_todas_las_sucursales_solo_con_el_permiso_152(): void
    {
        config(['funciones.funciones.negocio_solo_consulta' => false]);
        $vacio = ['cobrar' => [], 'entregar' => [], 'sale' => [], 'llega' => [], 'faltante' => []];
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('activo', 'conTraslados')->andReturn(true)->shouldReceive('resumen')->andReturn($vacio)
            ->shouldReceive('pendientes')->with(13, 'recibe')->once()->andReturn([])->shouldNotReceive('consolidado'));
        $this->conSesion([150])->get('/cuentas_sedes?ver=reporte')->assertOk()->assertSee('No tiene dinero de otras sucursales.')->assertDontSee('Reporte por sucursal');
    }

    /** WCD-NOT-003 (R-024): hasta cuándo hay plazo para entregar lo que se cobró. */
    #[TestWith(['2026-12-10', [], '2026-12-12'])]
    #[TestWith(['2026-12-10', [20, 15], '2026-12-15'])]
    #[TestWith(['2026-12-15', [15], '2027-01-15'])]
    #[TestWith(['2027-02-10', [31], '2027-02-28'])]
    #[TestWith(['2027-01-31', [31], '2027-02-28'])]
    public function test_plazo_de_entrega(string $cobro, array $diasFijos, string $limite): void
    {
        $this->assertSame($limite, CuentasSedesService::limite($cobro, 2, $diasFijos));
    }

    public function test_aviso_a_administradores_desde_los_dias_configurados(): void
    {
        $this->travelTo('2026-12-26 10:00');
        $deuda = fn (string $estado, int $debe, string $desde): object => (object) ['estado' => $estado, 'debe_id' => $debe, 'debe' => "S$debe", 'recibe_id' => 40, 'recibe' => 'S40', 'cantidad' => 1, 'total' => 50000, 'desde' => $desde];
        $cuentas = Mockery::mock(CuentasSedesService::class, [app(Configuracion::class)])->makePartial();
        $cuentas->shouldReceive('deudas')->andReturn([
            $deuda('PENDIENTE', 13, '2026-12-01'), $deuda('PENDIENTE', 21, '2026-12-25'), $deuda('PENDIENTE', 22, '2026-12-24'), $deuda('PENDIENTE', 23, '2026-12-20'),
            $deuda('TRANSITO', 24, '2026-12-25'), $deuda('TRANSITO', 25, '2026-12-23'), $deuda('DIFERENCIA', 26, '2026-12-26')]);

        // La 13 es la propia y va en sus avisos; la 21 y la 24 llevan un día
        $this->assertSame([
            ['S22 tiene $50.000 de S40', 'Lleva 2 días sin entregarlo. Se debe entregar HOY.', false],
            ['S23 tiene $50.000 de S40', 'Lleva 6 días sin entregarlo. ATRASADO: debió entregarse el 22/12/2026.', true],
            ['S25 envió $50.000 a S40', 'Va con el mensajero desde el 23/12/2026 y S40 no ha confirmado que llegó.', false],
            ['Faltan $50.000 de S26 a S40', 'Diferencia sin cerrar desde el 26/12/2026.', false],
        ], array_map(fn (array $a): array => [$a['texto'], $a['detalle'], $a['atrasado']], $cuentas->demorados(13)));
    }

    /** @param array<string, mixed> $datos */
    private function operar(string $ruta, array $datos, string $ver): void
    {
        $this->conSesion([151])->post('/'.$ruta, ['csrf_diamond' => 'ficha', 'fechaTraslado' => '2026-12-21'] + $datos)
            ->assertHeader('Location', 'http://wolfcore.test/cuentas_sedes?ver='.$ver);
    }

    /** @param \Closure(MockInterface): mixed $cuentas */
    private function renovacion(\Closure $cuentas): void
    {
        $this->mock(CuentasSedesService::class, $cuentas);
        $this->mock(RenovacionesService::class, fn (MockInterface $m) => $m->shouldReceive('puedeFacturar')->andReturn(true)->shouldReceive('contratoCambiado')->andReturn('')->shouldReceive('nueva')->andReturn('[0:1]={20,0}'));
        $this->mock(MedioPago::class, fn (MockInterface $m) => $m->shouldReceive('preparar', 'cerrar')->andReturn(''));
        $this->mock(EnvioMekano::class);
        $this->partialMock(RetroventasService::class, fn (MockInterface $m) => $m->shouldReceive('tipoContrato')->andReturn(1));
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
    private function conSesion(array $permisos, string $admin = 'f'): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => $admin, 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA', 22 => 'D04- OTRA SEDE'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
