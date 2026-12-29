<?php

namespace Tests\Feature\Compras;

use App\Http\Middleware\EnvioUnico;
use App\Services\Compras\RetroventasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Retroventas (docs/modulos/4-retroventas.md): rechazo de la base con su motivo (CodeIgniter en producción, db_debug
 * apagado), pago mixto que supera lo cobrado (se deshace todo), la factura que nunca se envía a Mekano y el abono a
 * capital cuando la base rechaza el retiro. Pantallas y escrituras se comparan contra CodeIgniter en
 * tests/Paridad/casos/4-retroventas.php.
 */
class RetroventasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_retroventas_'.bin2hex(random_bytes(4));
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
        $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: El sobrecosto del contrato 181730 al 2026-12-21 es 400000, no 5. Vuelva a consultar el contrato con la fecha del retiro.');
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/retroventa_compras');
        $this->assertSame('El sobrecosto del contrato 181730 al 2026-12-21 es 400000, no 5. Vuelva a consultar el contrato con la fecha del retiro. No se registró ningún cambio.', $this->aviso());
    }

    public function test_pago_mixto_mayor_que_lo_cobrado_no_confirma(): void
    {
        [$retroventas] = $this->falsos(errorPago: 'El valor por banco ($9.000.000) es mayor que lo que se cobra. Revise el pago mixto: no se guardó nada.');
        $this->guardar(['numeroContratos' => '2', 'numContrato_2' => '8', 'valorContrato_2' => '1000000', 'sobreContrato_2' => '400000', 'numMeses_2' => '4'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/retroventa_compras');
        $this->assertSame(2, $retroventas->llamadas);
        $this->assertStringStartsWith('El valor por banco', (string) $this->aviso());
    }

    public function test_la_factura_queda_por_enviar_y_el_segundo_retiro_usa_la_misma(): void
    {
        config(['wolfcore.integraciones_externas' => true]); // Ni con el envío encendido se contacta Mekano
        [$retroventas, $mekano] = $this->falsos();
        $this->guardar(['numeroContratos' => '2', 'numContrato_2' => '8', 'valorContrato_2' => '1000000', 'sobreContrato_2' => '400000', 'numMeses_2' => '4',
            'descuentoContrato_2' => '50000'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/retroventa_compras?limpiarSessionStorage=ok&movimiento=ok&idMovimiento=90&clase=factura&idFactura=55&tipo=SOBRECOSTO')
            ->assertSee('la factura queda por enviar', false);
        $this->assertSame([null, '55'], $retroventas->facturas);
        $this->assertSame(['55'], $mekano->facturas);
    }

    public function test_abono_a_capital_con_retiro_rechazado_no_crea_el_contrato_nuevo(): void
    {
        [$retroventas] = $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: El capital del contrato 181730 es 1000000, no 5. Vuelva a consultar el contrato.');
        $this->guardar(['abonoCapital_1' => '400.000'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/compras');
        $this->assertSame(0, $retroventas->relaciones);
        $this->assertSame('El capital del contrato 181730 es 1000000, no 5. Vuelva a consultar el contrato. No se registró ningún cambio.', $this->aviso());
    }

    public function test_retirar_desde_consulta_sin_permiso_del_tipo_vuelve_al_tablero(): void
    {
        $this->conSesion()->post('/retirar_compras', ['csrf_diamond' => 'ficha', 'tipoCompra' => '2'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
    }

    /** El permiso se mira con el tipo guardado del contrato (WCD-SEC-018): el 13 no sirve para mayores ni vehículos. */
    #[TestWith([1, 1])]
    #[TestWith([3, 0])]
    #[TestWith([4, 0])]
    public function test_retirar_exige_el_permiso_del_tipo(int $tipo, int $retirados): void
    {
        [$retroventas] = $this->falsos(tipo: $tipo);
        $this->guardar()->assertStatus(303);
        $this->assertSame($retirados, $retroventas->llamadas);
        if ($retirados === 0) {
            $this->assertSame('Su usuario no puede retirar ese tipo de contrato. No se registró ningún cambio.', $this->aviso());
        }
    }

    /** Antes solo se miraba el último retiro: si fallaba el primero, los demás se guardaban sin decirlo (WCD-FIX-033). */
    public function test_vencidos_se_retiran_todos_o_ninguno(): void
    {
        [$retroventas] = $this->falsos();
        $campos = ['csrf_diamond' => 'ficha', 'ruta' => 'vencidos_compras', 'fechaRetiro' => '2026-12-21', 'numeroContratos' => '2',
            'numContrato_1' => '7', 'valorContrato_1' => '1000000', 'numMeses_1' => '5', 'sobreContrato_1' => '500000',
            'numContrato_2' => '8', 'valorContrato_2' => '1000000', 'numMeses_2' => '5', 'sobreContrato_2' => '500000'];
        $this->conSesion()->post('/guardar_retroventa_vencida', $campos)->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/vencidos_compras?limpiarSessionStorage=ok');
        $this->assertSame(1, $retroventas->llamadas);
        $this->assertSame('No se pudo guardar la retroventa.', $this->aviso());

        $this->conSesion()->post('/guardar_retroventa_vencida', ['numContrato_1' => '9'] + $campos)->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/vencidos_compras?limpiarSessionStorage=ok&clase=comprobante&idTipo=41&tipo=Retiro');
    }

    private function guardar(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_retroventa', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'retroventa_compras', 'numeroContratos' => '1', 'fechaRetiro' => '2026-12-21',
            'numContrato_1' => '7', 'valorContrato_1' => '1000000', 'sobreContrato_1' => '400000', 'numMeses_1' => '4', 'descuentoContrato_1' => '0',
            'medio_pago' => 'EFECTIVO',
        ]);
    }

    /** @return array{0: RetroventasService, 1: EnvioMekano} */
    private function falsos(?string $error = null, string $errorPago = '', int $tipo = 1): array
    {
        $retroventas = new class($error, $tipo) extends RetroventasService
        {
            public int $llamadas = 0;

            public int $relaciones = 0;

            /** @var list<?string> */
            public array $facturas = [];

            public function __construct(private ?string $error, private int $tipo) {}

            public function nueva(mixed $negocio, mixed $usuario, mixed $compra, string $fecha, mixed $valor, mixed $sobrecosto, mixed $meses, ?string $factura, mixed $descuento): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_retiro_nuevo(...)', [], new PDOException($this->error));
                }
                $this->llamadas++;
                $this->facturas[] = $factura === 'null' ? null : $factura;

                return '[0:2]={'.(30 + $this->llamadas).',55,'.($descuento > 0 ? 90 : 0).'}';
            }

            public function tipoContrato(mixed $compra): ?int
            {
                return $this->tipo;
            }

            /** El contrato 7 no se puede retirar; los demás sí. */
            public function vencida(mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $valor, mixed $meses, mixed $sobrecosto): int
            {
                $this->llamadas++;

                return (int) $compra === 7 ? 0 : 41;
            }

            public function contrato(mixed $compra): ?\stdClass
            {
                return (object) ['compra_id' => 7, 'sufijo' => 1, 'compra_fechaco' => '2026-09-01', 'compra_valactual' => '1000000', 'fk_tipo_compra' => 1, 'fk_negocio' => 13];
            }

            public function articulos(mixed $compra, mixed $negocio): array
            {
                return [(object) ['item' => 1, 'fk_subgrupo' => 47, 'descripcion' => 'ANILLO', 'peso' => 3, 'deco_peso_oro' => 0]];
            }

            public function relacionarAbono(int $origen, int $nuevo, int $abono, int $negocio): void
            {
                $this->relaciones++;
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
        $this->app->instance(RetroventasService::class, $retroventas);
        $this->app->instance(MedioPago::class, $medioPago);
        $this->app->instance(EnvioMekano::class, $mekano);

        return [$retroventas, $mekano];
    }

    private function aviso(): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos['error'] ?? null;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[12] = '1'; // permiso 13: Retroventa de compras
        $control[30] = '1'; // permiso 31: Retroventa de vencidos
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
