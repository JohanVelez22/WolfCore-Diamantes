<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\VitrinaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Vitrina y Etiquetas (docs/modulos/1-vitrina.md): permiso, filtros que llegan al servicio, escape del
 * LIKE como CodeIgniter y solo AJAX. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-vitrina.php.
 */
class VitrinaTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_vitrina_'.bin2hex(random_bytes(4));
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
        $this->app->instance(VitrinaService::class, new class($this) extends VitrinaService
        {
            public function __construct(private VitrinaTest $prueba) {}

            public function lista(int $negocio, string $vista, array $f, string $fechaTrabajo): array
            {
                $this->prueba->consultas[] = [$negocio, $vista, $f, $fechaTrabajo];

                return [];
            }

            public function totales(int $negocio): array
            {
                return [(object) ['estado' => '3', 'n' => '7', 'valor' => '1500000', 'peso' => '12.5']];
            }
        });
    }

    public function test_exige_el_permiso_117(): void
    {
        $this->conSesion([118])->get('/vitrina')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([118])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/vitrina_datos')->assertForbidden();
        $this->assertSame([], $this->consultas);
    }

    public function test_pantalla_con_totales_y_formulario_de_etiquetas_hacia_codeigniter(): void
    {
        $this->conSesion([117])->get('/vitrina')->assertOk()
            ->assertSee('id="vtDisponibles">7<', false)
            ->assertSee('action="http://wolfcore.test/vitrina_etiquetas"', false)
            ->assertSee('name="csrf_diamond"', false)
            ->assertDontSee('id="Modal_Nego"', false);
    }

    public function test_filtros_por_defecto_y_vista_invalida(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([117])->withHeaders($ajax)->get('/vitrina_datos?vista=otra&q='.rawurlencode('  reloj  ').'&tipo=5')->assertOk()
            ->assertJsonPath('vista', 'disponible');
        $this->conSesion([117])->withHeaders($ajax)->get('/vitrina_datos?vista=vendido&desde=2026-12-19&hasta=2026-11-01')->assertOk();
        $this->assertSame([
            [13, 'disponible', ['q' => 'reloj', 'tipo' => 5, 'desde' => '2026-09-22', 'hasta' => '2026-12-21'], '2026-12-21'],
            [13, 'vendido', ['q' => '', 'tipo' => 0, 'desde' => '2026-11-01', 'hasta' => '2026-12-19'], '2026-12-21'],
        ], $this->consultas);
        $this->flushHeaders()->conSesion([117])->get('/vitrina_datos')->assertNotFound();
    }

    public function test_escape_del_like_igual_que_codeigniter(): void
    {
        $this->assertSame("D''ORO !% !_ !!", VitrinaService::escaparLike("D'ORO % _ !"));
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
