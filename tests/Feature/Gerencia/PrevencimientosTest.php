<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\PrevencimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Pre-vencimientos (docs/modulos/1-prevencimientos.md): permiso, tipos de compra según permisos, días de
 * vencidos y solo AJAX. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-prevencimientos.php.
 */
class PrevencimientosTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_prevenc_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(PrevencimientosService::class, new class($this) extends PrevencimientosService
        {
            public function __construct(private PrevencimientosTest $prueba) {}

            public function lista(int $negocio, string $fecha, int $vencidosDesde, array $tipos): array
            {
                $this->prueba->consultas[] = [$negocio, $fecha, $vencidosDesde, $tipos];

                return [];
            }

            public function contrato(int $negocio, int $compraId, string $fecha): ?\stdClass
            {
                $this->prueba->consultas[] = ['contrato', $negocio, $compraId, $fecha];

                return $compraId === 77 ? (object) ['compra_id' => 77, 'numero' => 501, 'tipo' => 3, 'vence' => '2026-12-21', 'dias' => 0,
                    'valor_prorroga' => 20000, 'capital' => 100000, 'cliente' => 'ana  PÉREZ', 'telefono' => '300-123-4567'] : null;
            }
        });
    }

    public function test_exige_el_permiso_116(): void
    {
        $this->conSesion([52])->get('/prevencimientos')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([52])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/prevencimientos_datos')->assertForbidden();
        $this->assertSame([], $this->consultas);
    }

    public function test_tipos_segun_permisos_y_dias_de_vencidos(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([116, 9, 54])->withHeaders($ajax)->get('/prevencimientos_datos')->assertOk()->assertJsonPath('fecha', '2026-12-21');
        $this->conSesion([116, 4])->withHeaders($ajax)->get('/prevencimientos_datos?vencidos=99999')->assertOk();
        $this->conSesion([116])->withHeaders($ajax)->get('/prevencimientos_datos?vencidos=-5')->assertOk();
        $this->assertSame([
            [13, '2026-12-21', 90, [1, 4]],
            [13, '2026-12-21', 3650, [3]],
            [13, '2026-12-21', 0, []],
        ], $this->consultas);
    }

    public function test_pantalla_sin_envio_cuando_las_integraciones_estan_apagadas(): void
    {
        config(['wolfcore.integraciones_externas' => false]);
        $this->conSesion([116, 52, 88])->get('/prevencimientos')->assertOk()
            ->assertSee('El envío por SMS o WhatsApp está desactivado en este equipo')
            ->assertDontSee('id="Modal_Nego"', false);
        $this->flushHeaders()->conSesion([116])->get('/prevencimientos_datos')->assertNotFound();
    }

    public function test_aviso_arma_el_texto_sin_enviar_y_respeta_los_tipos_permitidos(): void
    {
        config(['wolfcore.integraciones_externas' => false]);
        $token = str_repeat('c', 32);
        $aviso = fn (array $permisos, string $compra) => $this->conSesion($permisos)->withUnencryptedCookie('csrf_diamond', $token)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/prevencimientos_aviso', ['compra' => $compra, 'csrf_diamond' => $token]);

        $aviso([116, 53, 88], '77')->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('numero', 501)->assertJsonPath('telefono', '3001234567')->assertJsonPath('enviar', false)
            ->assertJsonPath('mensaje', 'Hola Ana Pérez, le recordamos que su contrato No. 501 en NEGOCIO PRUEBA vence hoy 21/12/2026. Puede renovarlo pagando $ 20.000 por mes o retirarlo. Informes: 1.');
        $aviso([116, 52], '77')->assertOk()->assertExactJson(['ok' => false, 'mensaje' => 'El contrato no está vigente o no existe.']);
        $aviso([116, 53], 'abc')->assertOk()->assertJsonPath('ok', false);
        $this->assertSame(['contrato', 13, 0, '2026-12-21'], end($this->consultas));
    }

    /** @param  list<int>  $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
