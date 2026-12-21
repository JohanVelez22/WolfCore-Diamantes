<?php

namespace Tests\Feature\Movimientos;

use App\Services\Clientes\ClientesService;
use App\Services\Movimientos\MovimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ErrorOperacion;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

/**
 * Movimientos de caja (docs/modulos/4-movimientos.md): lo que hace guardar_movimientos cuando la base rechaza la
 * operación (CodeIgniter en producción, db_debug apagado: vuelve con el motivo "DL: ..." o el aviso por defecto),
 * caja cerrada y función sin movimiento. Pantallas, catálogos y escrituras se comparan contra CodeIgniter en
 * tests/Paridad/casos/4-movimientos.php.
 */
class MovimientosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_movimientos_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(ClientesService::class, new class extends ClientesService
        {
            public function documentoRegistrado(string $documento): bool
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_motivo_de_la_base_vuelve_a_la_pantalla_con_el_aviso(): void
    {
        $falso = $this->falso(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: El negocio no existe.'."\nCONTEXT: PL/pgSQL function");
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/ingresos');
        $this->assertSame('El negocio no existe. No se registró ningún cambio.', $this->aviso());
        $this->assertSame(['persona'], $falso->llamadas);
    }

    public function test_error_sin_motivo_usa_el_aviso_por_defecto(): void
    {
        $this->falso(error: 'SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "fk_movimiento_tipo"');
        $this->guardar(['Concepto_Movimiento' => ''])->assertStatus(303);
        $this->assertSame('No se pudo guardar el movimiento. No se registró ningún cambio; intente de nuevo.', $this->aviso());
    }

    public function test_sin_movimiento_avisa_tipo_no_valido_y_conserva_el_tercero(): void
    {
        $falso = $this->falso(movimiento: null);
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/ingresos');
        $this->assertSame('El tipo de movimiento no es válido.', $this->aviso());
        $this->assertSame(['persona', 'movimiento'], $falso->llamadas);
    }

    public function test_con_movimiento_abre_el_comprobante(): void
    {
        $this->falso(movimiento: '271400');
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/imprimir_movimientos?idMovimiento=271400');
    }

    public function test_dia_con_caja_cerrada_no_escribe(): void
    {
        $falso = $this->falso(cierre: '2026-12-21');
        $this->guardar()->assertStatus(303);
        $this->assertSame('La caja del 2026-12-21 ya está cerrada: no se pueden registrar movimientos con fecha 2026-12-21. Un administrador debe reabrir el cierre.', $this->aviso());
        $this->assertSame([], $falso->llamadas);
    }

    public function test_motivo_de_negocio_cerrado(): void
    {
        $error = new \RuntimeException("ERROR:  NEGOCIO CERRADO: solo consulta\nCONTEXT: x");
        $this->assertSame('Negocio cerrado: solo consulta No se registró ningún cambio.', ErrorOperacion::mensaje($error, 'otro'));
    }

    /** @param array<string, string> $cambios */
    private function guardar(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_movimientos', $cambios + [
            'csrf_diamond' => 'ficha', 'idCliente' => '5', 'Cedula_Cliente' => '123', 'Nombres_Cliente' => 'ana', 'Apellidos_Cliente' => 'ruiz',
            'Municipio_Cliente' => '66001', 'Concepto_Movimiento' => '3', 'Fecha_Movimiento' => '2026-12-21', 'obs' => 'prueba',
            'Valor_Movimiento' => '10.000', 'ruta' => 'ingresos', 'numero' => '1', 'Tipo_Movimiento' => '1', 'Tipo_Compra' => '1',
        ]);
    }

    private function falso(?string $error = null, ?string $movimiento = '1', ?string $cierre = null): MovimientosService
    {
        $falso = new class($error, $movimiento, $cierre) extends MovimientosService
        {
            /** @var list<string> */
            public array $llamadas = [];

            public function __construct(private ?string $error, private ?string $movimiento, private ?string $cierre) {}

            public function cierreDesde(int $negocio, string $fecha): ?string
            {
                return $this->cierre;
            }

            public function actualizarPersona(mixed $persona, array $datos): void
            {
                $this->llamadas[] = 'persona';
            }

            public function crearMovimiento(int $negocio, mixed $tipoCompra, int $usuario, mixed $persona, mixed $concepto, string $valor,
                string $observacion, string $fecha, mixed $numero, mixed $contraparte, ?string $grupo): ?string
            {
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_movimiento_nuevo(...)', [], new PDOException($this->error));
                }
                $this->llamadas[] = 'movimiento';

                return $this->movimiento;
            }
        };
        $this->app->instance(MovimientosService::class, $falso);

        return $falso;
    }

    private function aviso(): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos['error'] ?? null;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[25] = '1';
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
