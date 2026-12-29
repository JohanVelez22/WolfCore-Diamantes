<?php

namespace Tests\Feature\Busqueda;

use App\Services\Busqueda\BusquedaGlobalService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Búsqueda global Ctrl+K (docs/modulos/1-busqueda-global.md) sin base de datos: solo AJAX, consulta mínima y
 * acciones según permisos. Las consultas y el JSON completo se comparan contra CodeIgniter en
 * tests/Paridad/casos/1-busqueda-global.php.
 */
class BusquedaGlobalTest extends TestCase
{
    private string $carpeta;

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $llamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_busqueda_'.bin2hex(random_bytes(4));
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
        $llamadas = &$this->llamadas;
        $this->app->instance(BusquedaGlobalService::class, new class($llamadas) extends BusquedaGlobalService
        {
            public function __construct(private array &$llamadas) {}

            public function clientes(int $negocio, string $q, int $limite = 6): array
            {
                $this->llamadas[] = ['clientes', [$negocio, $q]];

                return [(object) ['persona_id' => 7, 'persona_cedula' => '1003', 'nombre' => 'ANA <B>', 'persona_telefono' => '', 'vigentes' => '2']];
            }

            public function compras(int $negocio, string $numero, array $tipos): array
            {
                $this->llamadas[] = ['compras', [$negocio, $numero, $tipos]];
                if (! $tipos) {
                    return [];
                }

                return [(object) ['compra_compra' => '1003', 'fk_tipo_compra' => '1', 'fk_estado_compra' => '1', 'estado' => 'VIGENTE',
                    'compra_valactual' => '150000', 'compra_fecvenci' => '2027-01-10', 'cliente' => 'ANA B', 'persona_cedula' => '1003',
                    'descripcion' => 'ANILLO']];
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
        $this->conSesion([52])->get('/buscar_global?q=1003')->assertNotFound();
        $this->assertSame([], $this->llamadas);
    }

    public function test_consulta_de_un_caracter_no_busca(): void
    {
        $this->buscar([52, 51], 'a')->assertOk()->assertExactJson(['ok' => true, 'q' => 'a', 'grupos' => []]);
        $this->assertSame([], $this->llamadas);
    }

    public function test_numero_busca_solo_los_tipos_que_el_usuario_puede_ver(): void
    {
        $respuesta = $this->buscar([52, 9], '1003')->assertOk();
        $this->assertStringContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));

        $this->assertSame(['compras', [13, '1003', [1]]], $this->llamadas[0]);
        $this->assertCount(1, $this->llamadas, 'Sin 51/86/107 no se buscan clientes');
        $acciones = array_column($respuesta->json('grupos.0.items.0.acciones'), 'texto');
        $this->assertSame(['Consultar', 'Renovar'], $acciones, 'Retirar exige el permiso 13');
    }

    public function test_sin_permisos_de_compra_no_muestra_contratos(): void
    {
        $this->buscar([51], '1003')->assertOk()->assertJsonCount(1, 'grupos')->assertJsonPath('grupos.0.clave', 'clientes');
        $this->assertSame([['compras', [13, '1003', []]], ['clientes', [13, '1003']]], $this->llamadas);
    }

    public function test_cliente_trae_solo_las_acciones_permitidas_y_escapa_html(): void
    {
        $respuesta = $this->buscar([51], 'ana');

        $this->assertStringContainsString('ANA \u003CB\u003E', $respuesta->getContent());
        $this->assertSame([['texto' => 'Consultar', 'url' => 'http://wolfcore.test/consulta_clientes?cedula=1003', 'metodo' => 'GET']],
            $respuesta->json('grupos.0.items.0.acciones'));
        $this->assertSame('Doc. 1003 · 2 contrato(s) vigente(s)', $respuesta->json('grupos.0.items.0.detalle'));
    }

    public function test_pantallas_salen_del_menu_de_la_sesion_sin_tildes(): void
    {
        $this->buscar([], 'operacion')->assertOk()
            ->assertJsonPath('grupos.0.clave', 'pantallas')
            ->assertJsonPath('grupos.0.items.0.titulo', 'Operación diaria')
            ->assertJsonCount(1, 'grupos.0.items');
    }

    /** @param  list<int>  $permisos */
    private function buscar(array $permisos, string $q): TestResponse
    {
        return $this->conSesion($permisos)->withCredentials()->getJson('/buscar_global?q='.rawurlencode($q), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** @param  list<int>  $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $menu = [
            (object) ['menu_link' => 't', 'menu_referencia' => 'operaciones_diarias', 'menu_nombre' => 'Caja', 'menu_nombre_largo' => 'Operación diaria', 'menu_icono' => 'fa fa-money'],
            (object) ['menu_link' => 't', 'menu_referencia' => 'dashboard', 'menu_nombre' => 'Panel', 'menu_nombre_largo' => '', 'menu_icono' => 'fa fa-home'],
            (object) ['menu_link' => 'f', 'menu_referencia' => 'operaciones', 'menu_nombre' => 'Operaciones', 'menu_nombre_largo' => '', 'menu_icono' => ''],
        ];
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => $menu, 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
