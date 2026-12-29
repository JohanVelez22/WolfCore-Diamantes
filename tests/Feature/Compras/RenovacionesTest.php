<?php

namespace Tests\Feature\Compras;

use App\Http\Middleware\EnvioUnico;
use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Compras\MesesContratoService;
use App\Services\Compras\RenovacionesService;
use App\Services\Compras\RetroventasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Renovaciones (docs/modulos/4-renovaciones.md): rechazo de la base con su motivo (CodeIgniter en producción,
 * db_debug apagado), pago mixto que supera lo cobrado (se deshace todo) y la factura, que nunca se envía a Mekano.
 * Pantallas y escrituras se comparan contra CodeIgniter en tests/Paridad/casos/4-renovaciones.php.
 */
class RenovacionesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_renovaciones_'.bin2hex(random_bytes(4));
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

    public function test_motivo_de_la_base_vuelve_con_el_aviso(): void
    {
        $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: La renovación del contrato 7 por 1 mes(es) vale 100000, no 5. Vuelva a consultar el contrato.');
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/renovacion_compras');
        $this->assertSame('La renovación del contrato 7 por 1 mes(es) vale 100000, no 5. Vuelva a consultar el contrato. No se registró ningún cambio.', $this->aviso());
    }

    public function test_pago_mixto_mayor_que_lo_cobrado_no_confirma(): void
    {
        [$renovaciones] = $this->falsos(errorPago: 'El valor por banco ($150.000) es mayor que lo que se cobra. Revise el pago mixto: no se guardó nada.');
        $this->guardar(['numeroContratos' => '2', 'numContrato_2' => '8', 'valor_2' => '100000', 'numMeses_2' => '1'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/renovacion_compras');
        $this->assertSame(2, $renovaciones->llamadas);
        $this->assertStringStartsWith('El valor por banco', (string) $this->aviso());
    }

    /** @param array<string, string> $cambios */
    #[DataProvider('listasQueNoCoinciden')]
    public function test_una_lista_distinta_a_la_de_la_pantalla_no_renueva_nada(array $cambios, string $aviso): void
    {
        [$renovaciones] = $this->falsos();
        $this->guardar($cambios)->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/renovacion_compras');
        $this->assertSame(0, $renovaciones->llamadas);
        $this->assertStringContainsString($aviso, (string) $this->aviso());
    }

    public function test_un_contrato_que_cambio_en_otra_pestana_no_se_renueva(): void
    {
        [$renovaciones] = $this->falsos();
        $this->guardar(['vencia_1' => '2026-12-01'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/renovacion_compras');
        $this->assertSame(0, $renovaciones->llamadas);
        $this->assertStringContainsString('cambió después de que lo buscó', (string) $this->aviso());
    }

    /** El permiso se mira con el tipo guardado del contrato (WCD-SEC-018): el 9 no sirve para mayores ni vehículos. */
    #[TestWith([1, 1])]
    #[TestWith([3, 0])]
    #[TestWith([4, 0])]
    public function test_renovar_exige_el_permiso_del_tipo(int $tipo, int $renovadas): void
    {
        [$renovaciones] = $this->falsos(tipo: $tipo);
        $this->guardar()->assertStatus(303);
        $this->assertSame($renovadas, $renovaciones->llamadas);
        if ($renovadas === 0) {
            $this->assertSame('Su usuario no puede renovar ese tipo de contrato. No se registró ningún cambio.', $this->aviso());
        }
    }

    public function test_el_boton_renovar_de_consultas_exige_el_permiso_del_tipo(): void
    {
        $this->conSesion([9, 53])->post('/renovar_compras', ['csrf_diamond' => 'ficha', 'tipoCompra' => '3'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function listasQueNoCoinciden(): array
    {
        $segundo = ['numContrato_2' => '8', 'valor_2' => '100000', 'numMeses_2' => '1'];

        return [
            'falta un contrato' => [['numeroContratos' => '2'], 'llegaron 1 contratos por $ 100.000 y en la pantalla había 2'],
            'sobra un contrato' => [$segundo, 'llegaron 2 contratos por $ 200.000 y en la pantalla había 1'],
            'contrato repetido' => [['numeroContratos' => '2', 'numContrato_2' => '7'] + $segundo, 'Encontramos una diferencia en la renovación'],
            'el total es otro' => [['Total_Renovaciones' => '150,000'], 'en la pantalla había 1 por $ 150.000'],
        ];
    }

    public function test_la_factura_queda_por_enviar_y_la_segunda_renovacion_usa_la_misma(): void
    {
        config(['wolfcore.integraciones_externas' => true]); // Ni con el envío encendido se contacta Mekano
        [$renovaciones, $mekano] = $this->falsos();
        $this->guardar(['numeroContratos' => '2', 'numContrato_2' => '8', 'valor_2' => '100000', 'numMeses_2' => '1'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/renovacion_compras?limpiarSessionStorage=ok&clase=factura&idFactura=55&tipo=PRORROGA&idTipo=21&negocioId=13')
            ->assertSee('la factura queda por enviar', false);
        $this->assertSame([null, '55'], $renovaciones->facturas);
        $this->assertSame(['55'], $mekano->facturas);
    }

    public function test_liquida_en_la_sede_y_fecha_pedidas(): void
    {
        $contrato = ['id' => 7, 'debe' => 200000.0];
        $descuento = ['valor' => 20000, 'vence' => '2026-12-24', 'dias' => 8];
        $this->mock(LiquidacionRenovacionService::class, fn (MockInterface $m) => $m->shouldReceive('liquidar')->once()->with(181730, 13, 1, '2026-12-21')->andReturn(['contrato' => $contrato, 'otros' => []]));
        $this->mock(DescuentoGraciaService::class, fn (MockInterface $m) => $m->shouldReceive('aprobado')->once()->with(7, 200000.0, '2026-12-21')->andReturn($descuento));
        $this->conSesion()->get('/renovacion_liquidar?numero=181730&tipo=1&fecha=2026-12-21')->assertOk()
            ->assertExactJson(['contrato' => $contrato + ['descuento' => $descuento], 'otros' => []]);
    }

    public function test_una_fecha_fuera_de_rango_liquida_a_la_fecha_de_trabajo(): void
    {
        $this->mock(LiquidacionRenovacionService::class, fn (MockInterface $m) => $m->shouldReceive('liquidar')->once()->with(181730, 13, 1, '2026-12-21')->andReturn(null));
        $this->conSesion()->get('/renovacion_liquidar?numero=181730&tipo=1&fecha=2020-01-01')->assertNotFound()->assertJsonStructure(['error']);
    }

    #[DataProvider('consultasSinAcceso')]
    public function test_no_consulta_contratos_sin_acceso(string $ruta): void
    {
        $this->mock(LiquidacionRenovacionService::class, fn (MockInterface $m) => $m->shouldNotReceive('liquidar')->shouldNotReceive('buscar'));
        $this->conSesion()->get($ruta)->assertForbidden();
    }

    /** @return array<string, array{0: string}> */
    public static function consultasSinAcceso(): array
    {
        return [
            'sede que no es del usuario' => ['/renovacion_liquidar?numero=181730&tipo=1&negocio_id=99'],
            'tipo sin permiso' => ['/renovacion_liquidar?numero=181730&tipo=3'],
            'resultado en otra sede' => ['/renovacion_resultado?contratos=7:1&tipo=1&negocio_id=99'],
            'búsqueda en otra sede' => ['/renovacion_buscar?q=181730&tipo=1&negocio_id=99'],
        ];
    }

    public function test_un_texto_muy_corto_no_recorre_los_contratos(): void
    {
        $this->mock(LiquidacionRenovacionService::class, fn (MockInterface $m) => $m->shouldNotReceive('buscar'));
        $this->conSesion()->get('/renovacion_buscar?q=ma&tipo=1')->assertOk()->assertExactJson(['contratos' => []]);
    }

    /** WCD-UX-026: el resultado se consulta para los contratos de la sede pedida y nada más. */
    public function test_el_resultado_de_la_lista_lee_contratos_y_meses(): void
    {
        $this->mock(MesesContratoService::class, fn (MockInterface $m) => $m->shouldReceive('resultado')->once()->with([7 => 1, 8 => 3], 13, 1, '2026-12-21')->andReturn([['id' => 7]]));
        $this->conSesion()->get('/renovacion_resultado?contratos=7:1,8:3,x:2,9:-1&tipo=1&fecha=2026-12-21')->assertOk()->assertExactJson(['contratos' => [['id' => 7]]]);
    }

    /** @param array{0: array<string, mixed>, 1: array<string, mixed>} $contrato antes y después de guardar */
    #[DataProvider('salidasDeRemate')]
    public function test_despues_de_guardar_dice_si_salio_de_remate(array $contrato, string $aviso): void
    {
        $this->falsos();
        $this->mock(MesesContratoService::class, fn (MockInterface $m) => $m->shouldReceive('resultado')->twice()->andReturn([$contrato[0]], [$contrato[1]]));
        $this->guardar()->assertStatus(303);
        $this->assertSame($aviso, $this->aviso('ok'));
    }

    /** @return array<string, array{array{0: array<string, mixed>, 1: array<string, mixed>}, string}> */
    public static function salidasDeRemate(): array
    {
        $antes = ['id' => 7, 'numero' => 181730, 'sale_remate' => true];

        return [
            'sale y sigue debiendo' => [[$antes, ['id' => 7, 'debidos' => 3, 'estado_antes' => 'DESBLOQUEADO']], 'Renovación realizada correctamente. El contrato salió de remate y conserva 3 meses pendientes.'],
            'sale con un solo mes' => [[$antes, ['id' => 7, 'debidos' => 1, 'estado_antes' => 'DESBLOQUEADO']], 'Renovación realizada correctamente. El contrato salió de remate y conserva 1 mes pendiente.'],
            'sale al día' => [[$antes, ['id' => 7, 'debidos' => 0, 'estado_antes' => 'AL_DIA']], 'Renovación realizada correctamente. El contrato salió de remate y se encuentra al día.'],
            'no estaba en remate' => [[['sale_remate' => false] + $antes, ['id' => 7, 'debidos' => 0, 'estado_antes' => 'AL_DIA']], 'Renovación realizada correctamente. El contrato se encuentra al día.'],
            'la base no lo sacó: no se anuncia' => [[$antes, ['id' => 7, 'debidos' => 3, 'estado_antes' => 'REMATE']], 'Renovación realizada correctamente. El contrato queda con 3 meses pendientes.'],
        ];
    }

    public function test_si_la_renovacion_falla_no_se_anuncia_la_salida_de_remate(): void
    {
        $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: La caja está cerrada.');
        $this->mock(MesesContratoService::class, fn (MockInterface $m) => $m->shouldReceive('resultado')->once()->andReturn([['id' => 7, 'numero' => 181730, 'sale_remate' => true]]));
        $this->guardar()->assertStatus(303);
        $this->assertNull($this->aviso('ok'));
        $this->assertStringContainsString('La caja está cerrada.', (string) $this->aviso());
    }

    /** @param array<string, string> $cambios */
    private function guardar(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_renovacion', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'renovacion_compras', 'negocio_id' => '13', 'numeroContratos' => '1', 'fechaProrroga' => '2026-12-21',
            'numContrato_1' => '7', 'valor_1' => '100000', 'numMeses_1' => '1', 'medio_pago' => 'EFECTIVO',
        ]);
    }

    /** @return array{0: RenovacionesService, 1: EnvioMekano} */
    private function falsos(?string $error = null, string $errorPago = '', int $tipo = 1): array
    {
        $this->app->instance(RetroventasService::class, new class($tipo) extends RetroventasService
        {
            public function __construct(private int $tipo) {}

            public function tipoContrato(mixed $compra): ?int
            {
                return $this->tipo;
            }
        });
        $renovaciones = new class($error) extends RenovacionesService
        {
            public int $llamadas = 0;

            /** @var list<?string> */
            public array $facturas = [];

            public function __construct(private ?string $error) {}

            public function puedeFacturar(mixed $negocio): bool
            {
                return true;
            }

            public function contratoCambiado(array $post, int $tope, int $negocio): string
            {
                return isset($post['vencia_1']) ? 'El contrato 7 cambió después de que lo buscó' : '';
            }

            public function nueva(mixed $negocio, mixed $usuario, mixed $compra, string $fecha, mixed $valor, mixed $meses, ?string $factura, ?string $prorroga): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_prorroga_nueva(...)', [], new PDOException($this->error));
                }
                $this->llamadas++;
                $this->facturas[] = $factura === 'null' ? null : $factura;

                return '[0:1]={'.(19 + $this->llamadas).',55}';
            }
        };
        $medioPago = new class($errorPago) extends MedioPago
        {
            public function __construct(private string $errorPago) {}

            public function preparar(Request $request): string
            {
                return '';
            }

            public function cerrar(Request $request): string
            {
                return $this->errorPago;
            }
        };
        $mekano = new class extends EnvioMekano
        {
            /** @var list<string> */
            public array $facturas = [];

            public function __construct() {}

            public function enviar(mixed $idFactura): string
            {
                $this->facturas[] = (string) $idFactura;

                return 'El envío a Mekano se activa en la etapa de facturación electrónica: la factura queda por enviar.';
            }
        };
        $this->app->instance(RenovacionesService::class, $renovaciones);
        $this->app->instance(MedioPago::class, $medioPago);
        $this->app->instance(EnvioMekano::class, $mekano);

        return [$renovaciones, $mekano];
    }

    private function aviso(string $clave = 'error'): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos[$clave] ?? null;
    }

    /** @param list<int> $permisos */
    private function conSesion(array $permisos = [9]): static
    {
        $control = str_repeat('0', 140);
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
