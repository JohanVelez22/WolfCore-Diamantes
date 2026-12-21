<?php

namespace Tests\Feature\Informes;

use App\Services\Informes\VencidosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Vencidos › Proceso de remate (docs/modulos/1-compras-vencidas.md) sin base de datos: permiso por tipo,
 * parámetros del tipo y botones. El HTML completo se compara contra CodeIgniter en
 * tests/Paridad/casos/1-compras-vencidas.php.
 */
class ComprasVencidasTest extends TestCase
{
    private string $carpeta;

    /** @var list<int> */
    private array $tiposPedidos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_vencidos_'.bin2hex(random_bytes(4));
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
        $tipos = &$this->tiposPedidos;
        $this->app->instance(VencidosService::class, new class($tipos) extends VencidosService
        {
            public function __construct(private array &$tipos) {}

            public function parametros(int $tipoCompra): array
            {
                $this->tipos[] = $tipoCompra;

                return [(object) ['parametro_id' => '7', 'parametro_desde' => '0', 'parametro_hasta' => '<3>', 'parametro_meses' => '4']];
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_cada_pantalla_exige_su_permiso(): void
    {
        $this->conSesion([60])->get('/compras_vencidas_restriccion_mayor')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([60])->get('/compras_vencidas_restriccion_vehiculo')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $this->tiposPedidos);
    }

    public function test_vigentes_muestra_parametros_escapados_y_botones_de_remate(): void
    {
        $this->conSesion([60, 38])->get('/compras_vencidas_restriccion')->assertOk()
            ->assertSee('Informe Compras Vencidas Vigentes')
            ->assertSee('<td>&lt;3&gt;</td>', false)
            ->assertSee('id="btnComprasRemate"', false)
            ->assertSee('http://wolfcore.test/retirar_vencidos', false)
            ->assertSee('value="2026-12-21"', false);
        $this->assertSame([1], $this->tiposPedidos);

        $this->conSesion([60])->get('/compras_vencidas_restriccion')->assertOk()
            ->assertDontSee('http://wolfcore.test/retirar_vencidos', false);
    }

    public function test_vehiculos_usa_grupo_oculto_y_la_ruta_de_compras_normales(): void
    {
        $this->conSesion([62, 38])->get('/compras_vencidas_restriccion_vehiculo')->assertOk()
            ->assertSee('name="gruposVencidos" value="vehiculos"', false)
            ->assertSee('name="ruta" value="compras_vencidas_restriccion"', false)
            ->assertDontSee('id="btnComprasRemate"', false);
        $this->assertSame([4], $this->tiposPedidos);
    }

    public function test_sin_registros_muestra_el_aviso(): void
    {
        $this->conSesion([61])->get('/compras_vencidas_restriccion_mayor?respuesta=0')->assertOk()
            ->assertSee("swal('Sin registros'", false);
        $this->conSesion([61])->get('/compras_vencidas_restriccion_mayor')->assertOk()
            ->assertDontSee("swal('Sin registros'", false);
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
