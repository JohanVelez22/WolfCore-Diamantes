<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ConsultaComprasService;
use App\Services\Compras\ConsultaContratoService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

/**
 * Consultas AJAX de una compra (docs/modulos/4-consultas-compra.md): lo que debe un contrato vigente a la fecha de
 * trabajo (meses × sobrecosto − renovaciones pagadas), los meses de uno retirado, el negocio pedido que no es del usuario
 * y el permiso operativo. Las respuestas con datos de la copia se comparan contra CodeIgniter en
 * tests/Paridad/casos/4-consultas-compra.php.
 */
class ConsultasCompraTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_consultas_'.bin2hex(random_bytes(4));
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

    public function test_contrato_vigente_debe_los_meses_menos_lo_renovado(): void
    {
        $consultas = $this->falso(['estado_compra_id' => '1', 'meses_activa' => '3', 'compra_valpro' => '50000']);
        $this->consultar()->assertOk()->assertJson(['meses' => '3', 'mesesVencidos' => 2, 'sobrecosto' => '100,000', 'retroventa' => '1,100,000',
            'prorrogas' => '1', 'renova_paga' => '50,000', 'abono' => 'No fue creado por un abono.']);
        $this->assertSame(['1234', 13, '1', '2026-12-21'], $consultas->pedidos[0]);
    }

    public function test_contrato_retirado_cuenta_los_meses_hasta_el_retiro_y_no_debe(): void
    {
        $this->falso(['estado_compra_id' => '2', 'meses_activa' => '9']);
        $this->consultar()->assertOk()->assertJson(['meses' => 5, 'mesesVencidos' => 0, 'sobrecosto' => '0', 'retroventa' => '0']);
    }

    public function test_negocio_que_no_es_del_usuario_responde_sin_permiso(): void
    {
        $consultas = $this->falso([]);
        $this->consultar(['negocio_id' => '99'], true)->assertStatus(403)->assertExactJson(['error' => 'Sin permiso']);
        $this->assertSame([], $consultas->pedidos);
    }

    public function test_sin_permiso_operativo_responde_sin_permiso(): void
    {
        $this->falso([]);
        $this->consultar([], true, '')->assertStatus(403)->assertExactJson(['error' => 'Sin permiso']);
    }

    public function test_consulta_de_contrato_usa_la_sede_permitida_y_el_tipo_pedido(): void
    {
        $contratos = $this->contratosFalsos();
        $this->conSesion('53')->get('/contrato_buscar?q=ana%20ruiz&tipo=3&abiertos=1')->assertOk()->assertExactJson(['contratos' => []]);
        $this->conSesion('53')->get('/contrato_ficha?numero=1234&tipo=3&negocio_id=13')->assertNotFound();
        $this->assertSame([['ana ruiz', 13, 3, true], [1234, 13, 3, '2026-12-21']], $contratos->pedidos);
    }

    public function test_consulta_de_contrato_rechaza_otra_sede_y_otro_tipo(): void
    {
        $contratos = $this->contratosFalsos();
        foreach (['contrato_buscar?q=1234', 'contrato_ficha?numero=1234'] as $ruta) {
            $this->conSesion('52')->get("/$ruta&tipo=1&negocio_id=99")->assertForbidden();
            $this->conSesion('52')->get("/$ruta&tipo=4")->assertForbidden();
            $this->conSesion('52')->get("/$ruta&tipo=2")->assertForbidden();
        }
        $this->assertSame([], $contratos->pedidos);
    }

    public function test_busqueda_corta_no_consulta_la_base(): void
    {
        $contratos = $this->contratosFalsos();
        $this->conSesion('52')->get('/contrato_buscar?q=an&tipo=1')->assertOk()->assertExactJson(['contratos' => []]);
        $this->assertSame([], $contratos->pedidos);
    }

    private function contratosFalsos(): ConsultaContratoService
    {
        $falso = new class extends ConsultaContratoService
        {
            /** @var list<list<mixed>> */
            public array $pedidos = [];

            public function __construct() {}

            public function buscar(string $texto, int $negocio, int $tipo, bool $soloAbiertos): array
            {
                $this->pedidos[] = [$texto, $negocio, $tipo, $soloAbiertos];

                return [];
            }

            public function ficha(int $numero, int $negocio, int $tipo, string $fecha): ?array
            {
                $this->pedidos[] = [$numero, $negocio, $tipo, $fecha];

                return null;
            }
        };
        $this->app->instance(ConsultaContratoService::class, $falso);

        return $falso;
    }

    /** @param  array<string, string>  $extra */
    private function consultar(array $extra = [], bool $ajax = false, string $permiso = '52'): TestResponse
    {
        $peticion = $this->conSesion($permiso);
        if ($ajax) {
            $peticion = $peticion->withHeader('X-Requested-With', 'XMLHttpRequest');
        }

        return $peticion->post('/consultarCompras', ['csrf_diamond' => 'ficha', 'compra' => '1234', 'tipo' => '1'] + $extra);
    }

    /** @param  array<string, string>  $datos */
    private function falso(array $datos): ConsultaComprasService
    {
        $fila = (object) ($datos + ['compra_id' => '77', 'compra_sobre' => '0.05', 'tipo_compra_id' => '1', 'compra_valpro' => '0',
            'compra_valactual' => '1000000.00', 'compra_fechaco' => '2026-09-01', 'compra_valabon' => '0', 'compra_fecvenci' => '2027-01-01',
            'compra_valorico' => '1000000.00', 'compra_valsal' => '0', 'valor_min_venta_admin' => null, 'compra_obser' => '', 'estado_compra' => 'X',
            'compra_origen' => null, 'avaluador_id' => '1', 'avaluador_nombre' => 'A', 'persona_cedula' => '1', 'persona_nombre' => 'N',
            'persona_apellido' => 'P', 'persona_telefono' => '3']);
        $consultas = new class($fila) extends ConsultaComprasService
        {
            /** @var list<list<mixed>> */
            public array $pedidos = [];

            public function __construct(private stdClass $fila) {}

            public function compra(mixed $numero, mixed $negocio, mixed $tipoCompra, ?string $fecha = null): ?stdClass
            {
                $this->pedidos[] = [$numero, $negocio, $tipoCompra, $fecha];

                return $this->fila;
            }

            public function abonoOrigen(mixed $numero, mixed $negocio, mixed $tipo): string
            {
                return 'No fue creado por un abono.';
            }

            public function mesesHastaRetiro(mixed $compraId): int
            {
                return 5;
            }
        };
        $this->app->instance(ConsultaComprasService::class, $consultas);

        return $consultas;
    }

    private function conSesion(string $permiso): static
    {
        $control = str_repeat('0', 140);
        if ($permiso !== '') {
            $control[(int) $permiso - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
