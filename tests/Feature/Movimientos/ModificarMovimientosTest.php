<?php

namespace Tests\Feature\Movimientos;

use App\Services\Clientes\ClientesService;
use App\Services\Movimientos\ModificarMovimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Modificar > Movimientos (docs/modulos/4-modificar-movimientos.md): validaciones previas a fn_movimiento_modificar,
 * solo AJAX, error de base y la advertencia de periodo exportado según el permiso 109. Pantalla, búsqueda, detalle y
 * escrituras se comparan contra CodeIgniter en tests/Paridad/casos/4-modificar-movimientos.php.
 */
class ModificarMovimientosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_modmov_'.bin2hex(random_bytes(4));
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

    public function test_sin_ajax_responde_404(): void
    {
        $this->falso(['ok' => true]);
        $this->conSesion()->post('/modificar_movimientos_guardar', $this->datos())->assertNotFound();
    }

    public function test_validaciones_no_llaman_a_la_base(): void
    {
        $falso = $this->falso(['ok' => true]);
        $this->guardar(['valor' => '0'])->assertExactJson(['ok' => false, 'codigo' => 'valor', 'mensaje' => 'El valor debe ser un número mayor que cero, sin decimales.']);
        $this->guardar(['fecha' => '21/12/2026'])->assertJsonPath('codigo', 'fecha');
        $this->guardar(['motivo' => '  corto  '])->assertJsonPath('codigo', 'motivo');
        $this->assertSame([], $falso->llamadas);
    }

    public function test_error_de_base_responde_error_generico(): void
    {
        $this->falso(['ok' => false, 'codigo' => 'error', 'mensaje' => 'No se pudo guardar la modificación.']);
        $this->guardar()->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8')
            ->assertExactJson(['ok' => false, 'codigo' => 'error', 'mensaje' => 'No se pudo guardar la modificación.']);
    }

    public function test_sin_permiso_109_no_autoriza_y_cambia_el_mensaje(): void
    {
        $falso = $this->falso(['ok' => false, 'codigo' => 'requiere_autorizacion', 'mensaje' => 'Periodo exportado.']);
        $this->guardar(['autorizar' => '1'])->assertJsonPath('puedeAutorizar', false)
            ->assertJsonPath('mensaje', 'Este cambio afecta un periodo que puede estar ya en contabilidad. Solo un administrador con el permiso de autorizar puede hacerlo.');
        $this->assertFalse($falso->recibido['autorizar']);
        $this->assertSame('10000', $falso->recibido['valor']);
        $this->assertSame('VALOR MAL DIGITADO EN CAJA', $falso->recibido['motivo']);
    }

    public function test_con_permiso_109_pasa_la_autorizacion(): void
    {
        $falso = $this->falso(['ok' => false, 'codigo' => 'requiere_autorizacion', 'mensaje' => 'Periodo exportado.']);
        $this->guardar(['autorizar' => '1'], permiso109: true)->assertJsonPath('puedeAutorizar', true)->assertJsonPath('mensaje', 'Periodo exportado.');
        $this->assertTrue($falso->recibido['autorizar']);
    }

    public function test_guardado_devuelve_el_comprobante(): void
    {
        $this->falso(['ok' => true, 'movimiento_id' => 990380]);
        $this->guardar()->assertJsonPath('imprimir', 'http://wolfcore.test/imprimir_movimientos?idMovimiento=990380');
    }

    /** @param array<string, string> $cambios */
    private function guardar(array $cambios = [], bool $permiso109 = false): TestResponse
    {
        return $this->conSesion($permiso109)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/modificar_movimientos_guardar', $cambios + $this->datos());
    }

    /** @return array<string, string> */
    private function datos(): array
    {
        return ['csrf_diamond' => 'ficha', 'id' => '990380', 'concepto' => '3', 'personaId' => '5', 'valor' => '$ 10.000',
            'fecha' => '2026-12-21', 'obs' => 'prueba', 'motivo' => "valor  mal digitado\nen caja"];
    }

    /** @param array<string, mixed> $respuesta */
    private function falso(array $respuesta): ModificarMovimientosService
    {
        $falso = new class($respuesta) extends ModificarMovimientosService
        {
            /** @var list<string> */
            public array $llamadas = [];

            /** @var array<string, mixed> */
            public array $recibido = [];

            /** @param array<string, mixed> $respuesta */
            public function __construct(private array $respuesta) {}

            public function modificar(array $d): mixed
            {
                $this->llamadas[] = 'modificar';
                $this->recibido = $d;

                return $this->respuesta;
            }
        };
        $this->app->instance(ModificarMovimientosService::class, $falso);

        return $falso;
    }

    private function conSesion(bool $permiso109 = false): static
    {
        $control = str_repeat('0', 140);
        $control[104] = '1';
        if ($permiso109) {
            $control[108] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
