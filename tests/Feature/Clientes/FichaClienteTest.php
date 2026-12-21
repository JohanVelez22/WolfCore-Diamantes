<?php

namespace Tests\Feature\Clientes;

use App\Services\Clientes\FichaClienteService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use stdClass;
use Tests\TestCase;

/**
 * Consultas › Ficha del Cliente (docs/modulos/1-ficha-cliente.md): permiso, documento válido antes de consultar,
 * negocio de la sesión y enlaces a la Consulta según permisos. El HTML completo se compara contra CodeIgniter en
 * tests/Paridad/casos/1-ficha-cliente.php.
 */
class FichaClienteTest extends TestCase
{
    private string $carpeta;

    /** @var list<string> */
    private array $llamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_ficha_'.bin2hex(random_bytes(4));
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
        $prueba = $this;
        $this->app->instance(FichaClienteService::class, new class($prueba) extends FichaClienteService
        {
            public function __construct(private FichaClienteTest $prueba) {}

            public function persona(string $cedula): ?stdClass
            {
                $this->prueba->registrar("persona:$cedula");

                return $cedula === '123456' ? (object) ['persona_id' => '9', 'persona_cedula' => '123456', 'persona_nombre' => 'ANA', 'persona_apellido' => 'PRUEBA',
                    'persona_telefono' => '300', 'persona_direccion' => 'Calle 1', 'persona_email' => null, 'persona_fecha' => '2020-01-01', 'ciudad' => 'PEREIRA'] : null;
            }

            public function totales(int $negocio, int $persona): ?stdClass
            {
                $this->prueba->registrar("totales:$negocio:$persona");

                return (object) ['vigentes' => '1', 'capital_vigente' => '500000', 'contratos' => '2', 'prestado' => '900000', 'en_remate' => '0',
                    'renovaciones' => '0', 'valor_renovaciones' => '0', 'retiros' => '0', 'compras' => '0', 'valor_compras' => '0',
                    'separados' => '0', 'saldo_separados' => '0', 'cliente_desde' => '2020-01-01'];
            }

            public function contratos(int $negocio, int $persona): array
            {
                return [
                    (object) ['compra_id' => '1', 'compra_compra' => '777', 'fk_tipo_compra' => '1', 'fk_estado_compra' => '1', 'estado' => 'VIGENTE', 'compra_estado' => 't',
                        'compra_fechaco' => '2026-12-01', 'compra_fecvenci' => '2027-01-01', 'compra_plazo' => '1', 'compra_valorico' => '500000',
                        'compra_valactual' => '500000', 'compra_valpro' => '0', 'compra_valabon' => '0', 'descripcion' => 'ANILLO'],
                    (object) ['compra_id' => '2', 'compra_compra' => '888', 'fk_tipo_compra' => '3', 'fk_estado_compra' => '3', 'estado' => 'RETIRADA', 'compra_estado' => 't',
                        'compra_fechaco' => '2026-11-01', 'compra_fecvenci' => '2026-12-01', 'compra_plazo' => '1', 'compra_valorico' => '400000',
                        'compra_valactual' => '0', 'compra_valpro' => '0', 'compra_valabon' => '0', 'descripcion' => 'CADENA'],
                ];
            }

            public function renovaciones(int $negocio, int $persona): array
            {
                return [];
            }

            public function retiros(int $negocio, int $persona): array
            {
                return [];
            }

            public function separados(int $negocio, int $persona): array
            {
                return [];
            }

            public function facturas(int $negocio, int $persona): array
            {
                return [];
            }

            public function movimientos(int $negocio, int $persona): array
            {
                return [];
            }
        });
    }

    public function registrar(string $llamada): void
    {
        $this->llamadas[] = $llamada;
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_exige_el_permiso_107(): void
    {
        $this->conSesion([52])->get('/ficha_cliente?cedula=123456')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $this->llamadas);
    }

    public function test_documento_con_formato_invalido_no_consulta_la_base(): void
    {
        $this->conSesion([107])->get('/ficha_cliente?cedula='.rawurlencode("' or 1=1 --"))->assertOk()
            ->assertSee('No hay un cliente con el documento', false);
        $this->assertSame([], $this->llamadas);
    }

    public function test_ficha_del_negocio_de_la_sesion_con_enlaces_segun_permiso(): void
    {
        $this->conSesion([107, 52])->get('/ficha_cliente?cedula=%20123456%20')->assertOk()
            ->assertSee('ANA PRUEBA')
            ->assertSee('Contratos (2)')
            ->assertSee('<a href="http://wolfcore.test/consulta_compras?numero=777">777</a>', false)
            ->assertDontSee('consulta_compras_mayores?numero=888', false)
            ->assertDontSee('id="Modal_Nego"', false);
        $this->assertSame(['persona:123456', 'totales:13:9'], $this->llamadas);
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
