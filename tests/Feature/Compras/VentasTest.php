<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ComprasService;
use App\Services\Compras\VentasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

/**
 * Venta de compra directa (docs/modulos/4-ventas.md): rechazo de la base con su motivo (CodeIgniter en producción,
 * db_debug apagado), factura compartida por dos compras que nunca se envía a Mekano, medio de pago que fija la caja y
 * medios de pago por compra. Pantallas y escrituras se comparan contra CodeIgniter en tests/Paridad/casos/4-ventas.php.
 */
class VentasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_ventas_'.bin2hex(random_bytes(4));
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
        [$ventas] = $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: La compra 990350 no está para la venta.');
        $this->vender()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/venta_compras_almacen');
        $this->assertSame('La compra 990350 no está para la venta. No se registró ningún cambio.', $this->aviso());
        $this->assertSame([], $ventas->medios);
    }

    public function test_dos_compras_comparten_la_factura_que_queda_por_enviar(): void
    {
        config(['wolfcore.integraciones_externas' => true]); // Ni con el envío encendido se contacta Mekano
        [$ventas, $mekano, $medioPago] = $this->falsos();
        $this->vender(['numeroCompras' => '2', 'numCompra_2' => '8', 'valorVenta_2' => '850000', 'Total_Venta' => '1,400,000', 'tipo_pago' => '3'])
            ->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/venta_compras_almacen?limpiarSessionStorage=ok&clase=factura&idFactura=55&tipo=VENTA')
            ->assertSee('la factura queda por enviar', false);
        $this->assertSame([['null', 'null'], ['55', '31']], $ventas->anteriores);
        $this->assertSame([[7, 3, 550000], [8, 3, 850000]], $ventas->medios);
        $this->assertSame(['55'], $mekano->facturas);
        $this->assertSame([['BANCO', 1400000]], $medioPago->fijados);
    }

    public function test_multipago_reparte_efectivo_y_banco(): void
    {
        [$ventas, , $medioPago] = $this->falsos();
        $this->vender(['tipo_pago' => '7', 'jsonMediosPago' => '{"1":"300000","5":"250000"}'])->assertStatus(303);
        $this->assertSame([[7, 1, 300000], [7, 5, 250000]], $ventas->medios);
        $this->assertSame([['MIXTO', 250000]], $medioPago->fijados);
    }

    public function test_bajo_el_valor_minimo_no_vende(): void
    {
        [$ventas] = $this->falsos();
        $this->vender(['Total_Venta' => '450,000', 'valorVenta_1' => '450000', 'valorOculto' => '1', 'Venta_Compra' => '1'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/venta_compras_almacen?estado=null');
        $this->assertSame([], $ventas->anteriores);
    }

    public function test_no_vende_si_la_suma_no_da_el_total(): void
    {
        [$ventas] = $this->falsos();
        $this->vender(['valorVenta_1' => '1000'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/venta_compras_almacen');
        $this->assertStringStartsWith('El total no es igual a la suma de los artículos.', (string) $this->aviso());
        $this->assertSame([], $ventas->anteriores);
    }

    public function test_no_vende_un_articulo_que_no_esta_en_la_sucursal(): void
    {
        [$ventas] = $this->falsos();
        $this->vender(['numCompra_1' => '99'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/venta_compras_almacen');
        $this->assertStringStartsWith('Uno de los artículos ya no está para la venta en esta sucursal.', (string) $this->aviso());
        $this->assertSame([], $ventas->anteriores);
    }

    /** @param array<string, string> $cambios */
    private function vender(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_venta', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'venta_compras_almacen', 'numeroCompras' => '1', 'fechaVenta' => '2026-12-21', 'numCompra_1' => '7',
            'valorVenta_1' => '550000', 'Total_Venta' => '550,000', 'Venta_Compra' => '500,000', 'valorOculto' => '0', 'IVA_Compra' => '0.19',
            'tipo_pago' => '1', 'idCliente' => '12', 'Nombres_Cliente' => 'ana', 'Apellidos_Cliente' => 'paz',
        ]);
    }

    /** @return array{0: VentasService, 1: EnvioMekano, 2: MedioPago} */
    private function falsos(?string $error = null): array
    {
        $ventas = new class($error) extends VentasService
        {
            /** @var list<array{0: string, 1: string}> */
            public array $anteriores = [];

            /** @var list<array{0: int, 1: int, 2: int}> */
            public array $medios = [];

            public function __construct(private ?string $error) {}

            /** Artículos 7 y 8 para la venta, con mínimo de $500.000 cada uno. */
            protected function articulosParaVender(array $compras, int $negocio): array
            {
                return array_map(fn (int $id) => (object) ['compra_id' => $id, 'minimo' => '500000.00'], array_values(array_intersect($compras, [7, 8])));
            }

            public function iva(int $compra): ?string
            {
                return '0.19';
            }

            public function nueva(mixed $persona, mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $valor, mixed $sobrecosto,
                mixed $factura, mixed $venta, mixed $iva, mixed $tipoPago): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_venta_nueva(...)', [], new PDOException($this->error));
                }
                $this->anteriores[] = [(string) $factura, (string) $venta];

                return '[0:1]={31,55}';
            }

            public function relacionarMedioPago(int $compra, int $medio, int $valor): void
            {
                $this->medios[] = [$compra, $medio, $valor];
            }
        };
        $compras = new class(app(SesionCi::class)) extends ComprasService
        {
            public function actualizarCliente(mixed $idPersona, array $datos): void {}
        };
        $medioPago = new class extends MedioPago
        {
            /** @var list<array{0: string, 1: int}> */
            public array $fijados = [];

            public function __construct() {}

            public function fijar(string $medio, int $banco): void
            {
                $this->fijados[] = [$medio, $banco];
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
        $this->app->instance(VentasService::class, $ventas);
        $this->app->instance(ComprasService::class, $compras);
        $this->app->instance(MedioPago::class, $medioPago);
        $this->app->instance(EnvioMekano::class, $mekano);

        return [$ventas, $mekano, $medioPago];
    }

    private function aviso(): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos['error'] ?? null;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[16] = '1'; // permiso 17: Venta de compras almacén
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
