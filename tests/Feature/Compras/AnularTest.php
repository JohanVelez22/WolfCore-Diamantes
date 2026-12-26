<?php

namespace Tests\Feature\Compras;

use App\Services\Anular\AnularService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Anular (docs/modulos/4-anular.md): solo se anula lo que validó la consulta en la misma sesión y negocio, la consulta
 * vence a los 15 minutos, el rechazo de la base vuelve con su motivo y el doble envío (-998) no toca nada. Las
 * anulaciones reales se comparan contra CodeIgniter en tests/Paridad/casos/4-anular.php.
 */
class AnularTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_anular_'.bin2hex(random_bytes(4));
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

    public function test_sin_consulta_valida_no_llama_la_base(): void
    {
        $anular = $this->falso('1');
        $this->anular(['compra|7' => ['clase' => 'CONTRATO', 'negocio' => 13, 'hasta' => time() - 1]])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/anular');
        $this->assertSame('Consulte de nuevo la operación antes de anularla (la consulta venció o no corresponde).', $this->aviso('error'));
        $this->assertSame([], $anular->llamadas);
    }

    public function test_consulta_de_otro_negocio_no_anula(): void
    {
        $anular = $this->falso('1');
        $this->anular(['compra|7' => ['clase' => 'CONTRATO', 'negocio' => 14, 'hasta' => time() + 60]])->assertStatus(303);
        $this->assertSame([], $anular->llamadas);
    }

    public function test_anula_con_la_funcion_de_la_operacion(): void
    {
        $anular = $this->falso('15');
        $this->anular(['compra|7' => ['clase' => 'CONTRATO', 'negocio' => 13, 'hasta' => time() + 60]])->assertStatus(303);
        $this->assertSame([['compra', '7', 'motivo']], $anular->llamadas);
        $this->assertSame('Operación anulada correctamente.', $this->aviso('ok'));
    }

    public function test_doble_envio_avisa_que_ya_estaba_anulada(): void
    {
        $this->falso('-998');
        $this->anular(['movimiento|7' => ['clase' => 'EGRESO', 'negocio' => 13, 'hasta' => time() + 60]], 'movimiento', 'EGRESO')->assertStatus(303);
        $this->assertSame('Esta operación ya estaba anulada. No se hizo ningún cambio.', $this->aviso('error'));
    }

    /** WCD-FIX-021: fn_compra_inactivar no distingue sus negativas como las demás; se explica antes de llamarla. */
    public function test_compra_que_ya_no_se_puede_anular_se_explica_sin_llamar_la_base(): void
    {
        $anular = $this->falso('-999', compraNoAnulable: 'Esta operación ya estaba anulada. No se hizo ningún cambio.');
        $this->anular(['compra|7' => ['clase' => 'CONTRATO', 'negocio' => 13, 'hasta' => time() + 60]])->assertStatus(303);
        $this->assertSame('Esta operación ya estaba anulada. No se hizo ningún cambio.', $this->aviso('error'));
        $this->assertSame([], $anular->llamadas);
    }

    public function test_motivo_de_la_base_vuelve_con_el_aviso(): void
    {
        $this->falso(null, 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: La compra pertenece a otro negocio.');
        $this->anular(['compra|7' => ['clase' => 'CONTRATO', 'negocio' => 13, 'hasta' => time() + 60]])->assertStatus(303);
        $this->assertSame('La compra pertenece a otro negocio. No se registró ningún cambio.', $this->aviso('error'));
    }

    /** Regla A-1 (opción 3, WCD-FIN-005): si al anular el separado tiene abonos activos, no se llama la función de la base. */
    public function test_separado_con_abonos_activos_no_se_anula(): void
    {
        $anular = $this->falso('15', abonosActivos: 1);
        $this->anular(['separado|7' => ['clase' => 'SEPARADO COMPRA DIRECTA', 'negocio' => 13, 'hasta' => time() + 60]], 'separado', 'SEPARADO COMPRA DIRECTA')
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/anular');
        $this->assertSame(AnularService::AVISO_SEPARADO_CON_ABONOS, $this->aviso('error'));
        $this->assertSame([], $anular->llamadas);
    }

    public function test_separado_sin_abonos_activos_se_anula(): void
    {
        $anular = $this->falso('15', abonosActivos: 0);
        $this->anular(['separado|7' => ['clase' => 'SEPARADO COMPRA DIRECTA', 'negocio' => 13, 'hasta' => time() + 60]], 'separado', 'SEPARADO COMPRA DIRECTA')
            ->assertStatus(303);
        $this->assertSame([['separado', '7', 'motivo']], $anular->llamadas);
    }

    /**
     * Con facturación, renovación y retroventa comparten el número de factura (WCD-FIX-019): la de la otra operación no se
     * anula, porque la base dejaría anulada la factura sin reversar la caja ni el contrato.
     *
     * @param  list<array{0: string, 1: string|null, 2: string}>  $contratos  tipo, meses y contrato de la factura
     */
    #[DataProvider('facturasDeOtraOperacion')]
    public function test_factura_de_otra_operacion_no_se_anula(string $operacion, string $clase, array $contratos, string $aviso): void
    {
        $anular = $this->falso('15', contratos: $contratos);
        $this->anular([$operacion.'|7' => ['clase' => $clase, 'negocio' => 13, 'hasta' => time() + 60]], $operacion, $clase)->assertStatus(303);
        $this->assertSame($aviso, $this->aviso('error'));
        $this->assertSame([], $anular->llamadas);
    }

    /** @return array<string, array{0: string, 1: string, 2: list<array{0: string, 1: string|null, 2: string}>, 3: string}> */
    public static function facturasDeOtraOperacion(): array
    {
        return [
            'retroventa pedida como renovación' => ['renovacion', 'PRORROGA', [['retroventa', null, '4501']],
                'Ese número es de una retroventa (contrato 4501), no de una renovación. No se anuló nada. Para anularla escoja «Retroventa» en Operación a anular.'],
            'renovación pedida como retroventa' => ['retroventa', 'RETROVENTA', [['renovacion', '1', '4501'], ['renovacion', '2', '4502']],
                'Ese número es de una renovación (contratos 4501 por 1 mes, 4502 por 2 meses), no de una retroventa. No se anuló nada. Para anularla escoja «Renovación» en Operación a anular.'],
            'factura de otra cosa' => ['renovacion', 'PRORROGA', [], 'Ese número no es de una renovación: corresponde a otra operación. No se anuló nada.'],
        ];
    }

    public function test_factura_de_la_operacion_elegida_se_anula(): void
    {
        $anular = $this->falso('15', contratos: [['retroventa', null, '4501']]);
        $this->anular(['retroventa|7' => ['clase' => 'RETROVENTA', 'negocio' => 13, 'hasta' => time() + 60]], 'retroventa', 'RETROVENTA')->assertStatus(303);
        $this->assertSame([['retiro_factura', '7', 'motivo']], $anular->llamadas);
    }

    /** @param array<string, array{clase: string, negocio: int, hasta: int}> $validadas */
    private function anular(array $validadas, string $tipo = 'compra', string $clase = 'CONTRATO'): TestResponse
    {
        return $this->conSesion($validadas)->post('/anular_operacion', ['csrf_diamond' => 'ficha', 'operacionID' => '7', 'operacionTipo' => $tipo,
            'operacionClase' => $clase, 'observacion' => 'motivo']);
    }

    /** @param list<array{0: string, 1: string|null, 2: string}> $contratos tipo, meses y contrato de la factura */
    private function falso(?string $respuesta, ?string $error = null, int $abonosActivos = 0, array $contratos = [], ?string $compraNoAnulable = null): AnularService
    {
        $anular = new class($respuesta, $error, $abonosActivos, $contratos, $compraNoAnulable) extends AnularService
        {
            /** @var list<array{0: string, 1: string, 2: string}> */
            public array $llamadas = [];

            public function __construct(private ?string $respuesta, private ?string $error, private int $abonosActivos, private array $contratos, private ?string $compraNoAnulable) {}

            public function contratosDe(string $operacion, mixed $id, bool $porFactura): array
            {
                return array_map(fn (array $fila) => (object) ['tipo' => $fila[0], 'meses' => $fila[1], 'contrato' => $fila[2], 'cliente' => ''], $this->contratos);
            }

            public function compraNoAnulable(mixed $id): ?string
            {
                return $this->compraNoAnulable;
            }

            public function abonosActivosSeparado(mixed $separado): int
            {
                return $this->abonosActivos;
            }

            public function inactivar(string $anulacion, mixed $id, mixed $usuario, mixed $negocio, string $observacion): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_compra_inactivar(...)', [], new PDOException($this->error));
                }
                $this->llamadas[] = [$anulacion, (string) $id, $observacion];

                return $this->respuesta;
            }
        };
        $this->app->instance(AnularService::class, $anular);

        return $anular;
    }

    private function aviso(string $clave): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos[$clave] ?? null;
    }

    /** @param array<string, array{clase: string, negocio: int, hasta: int}> $validadas */
    private function conSesion(array $validadas): static
    {
        $control = str_repeat('0', 140);
        $control[48] = '1'; // permiso 49: Anular
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21', 'factura' => 't',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'), 'dl_anulable' => $validadas,
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
