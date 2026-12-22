<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\SeparadosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Facturacion\EnvioMekano;
use App\Support\Pagos\MedioPago;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

/**
 * Separados y abonos (docs/modulos/4-separados.md): rechazo de la base con su motivo (CodeIgniter en producción,
 * db_debug apagado), pago mixto que supera lo cobrado (se deshace todo), la factura del abono que salda y que nunca se
 * envía a Mekano, y el tope de días del separado. Pantallas y escrituras se comparan contra CodeIgniter en
 * tests/Paridad/casos/4-separados.php.
 */
class SeparadosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_separados_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }

            public function entero(string $clave, int $defecto): int
            {
                return $clave === 'separado_dias_tope' ? 30 : $defecto;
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
        $this->falsos(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: El abono (900000) supera el saldo del separado (500000).');
        $this->abonar(['valorAbono' => '900.000'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/abonar_compras_almacen?Error=errorTransaccion');
        $this->assertSame('El abono (900000) supera el saldo del separado (500000). No se registró ningún cambio.', $this->aviso());
    }

    public function test_pago_mixto_mayor_que_lo_cobrado_no_confirma(): void
    {
        $this->falsos(errorPago: 'El valor por banco ($900.000) es mayor que lo que se cobra. Revise el pago mixto: no se guardó nada.');
        $this->abonar(['medio_pago' => 'MIXTO', 'valor_banco' => '900.000'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/abonar_compras_almacen?Error=errorTransaccion');
        $this->assertSame('No se pudo guardar la operación. No se registró ningún cambio; intente de nuevo.', $this->aviso());
    }

    public function test_el_abono_que_salda_deja_la_factura_por_enviar(): void
    {
        config(['wolfcore.integraciones_externas' => true]); // Ni con el envío encendido se contacta Mekano
        [$separados, $mekano] = $this->falsos(resultado: '[0:2]={41,61,71}');
        $this->abonar(['valorAbono' => '500.000'])->assertStatus(303)
            ->assertHeader('Location', 'http://wolfcore.test/abonar_compras_almacen?idTipo=41&ruta=abonar_compras_almacen&tipo="Comprobante de Abono"&retiro=61&factura=71');
        $this->assertSame(['500000', '500000'], $separados->valores);
        $this->assertSame(['71'], $mekano->facturas);
    }

    public function test_fecha_de_retiro_despues_del_tope_no_separa(): void
    {
        [$separados] = $this->falsos();
        $this->conSesion()->post('/guardar_separado', ['csrf_diamond' => 'ficha', 'ruta' => 'separar_compras_almacen', 'compraSeparado' => '7',
            'fechaSeparado' => '2026-12-21', 'fechaLimite' => '2027-01-21', 'valorSeparado' => '500.000', 'valorAbono' => '100.000', 'medio_pago' => 'EFECTIVO'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/separar_compras_almacen?Error=fechaLimite');
        $this->assertSame('La fecha de retiro del separado puede ser como máximo 30 días después de la fecha del separado.', $this->aviso());
        $this->assertSame([], $separados->valores);
    }

    /** @param array<string, string> $cambios */
    private function abonar(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_abono', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'abonar_compras_almacen', 'separadoID' => '9', 'compraAbono' => '7', 'numeroAbono' => '2',
            'fechaAbono' => '2026-12-21', 'valorAbono' => '200.000', 'totalSaldo' => '500.000', 'medio_pago' => 'EFECTIVO',
        ]);
    }

    /** @return array{0: SeparadosService, 1: EnvioMekano} */
    private function falsos(?string $error = null, string $errorPago = '', string $resultado = '[0:1]={41,-999}'): array
    {
        $separados = new class($error, $resultado) extends SeparadosService
        {
            /** @var list<string> */
            public array $valores = [];

            public function __construct(private ?string $error, private string $resultado) {}

            public function abono(mixed $separado, mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $abono, mixed $saldo): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_abono_nuevo(...)', [], new PDOException($this->error));
                }
                array_push($this->valores, (string) $abono, (string) $saldo);

                return $this->resultado;
            }

            public function separable(mixed $compra, mixed $negocio): bool
            {
                $this->valores[] = 'separable';

                return true;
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
        $this->app->instance(SeparadosService::class, $separados);
        $this->app->instance(MedioPago::class, $medioPago);
        $this->app->instance(EnvioMekano::class, $mekano);

        return [$separados, $mekano];
    }

    private function aviso(): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos['error'] ?? null;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[19] = '1'; // permiso 20: Separar compras almacén
        $control[22] = '1'; // permiso 23: Abonar compras almacén
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
