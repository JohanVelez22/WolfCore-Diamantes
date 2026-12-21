<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ArticulosOtrasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Consultas › Otras Compraventas (docs/modulos/1-articulos-otras.md): permiso, validación de rangos y filtros que
 * llegan al servicio. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-articulos-otras.php.
 */
class ArticulosOtrasTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<string, mixed>> */
    public array $busquedas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_articulos_'.bin2hex(random_bytes(4));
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
        $this->app->instance(ArticulosOtrasService::class, new class($this) extends ArticulosOtrasService
        {
            public function __construct(private ArticulosOtrasTest $prueba) {}

            public function negocios(): array
            {
                return [(object) ['negocio_id' => '13', 'nombre' => 'D01 - PROPIO'], (object) ['negocio_id' => '16', 'nombre' => 'D05 - OTRO']];
            }

            public function grupos(): array
            {
                return [(object) ['grupo_id' => '3', 'grupo_nombre' => 'JOYERIA']];
            }

            public function buscar(array $f, int $negocioSesion): array
            {
                $this->prueba->busquedas[] = $f + ['sesion' => $negocioSesion];

                return ['filas' => [], 'mas' => false];
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_exige_el_permiso_130_tambien_en_la_busqueda(): void
    {
        $this->conSesion([107])->get('/articulos_otras_compraventas')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([107])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/articulos_otras_buscar')->assertForbidden();
        $this->assertSame([], $this->busquedas);
    }

    public function test_pantalla_no_ofrece_el_negocio_de_la_sesion(): void
    {
        $this->conSesion([130])->get('/articulos_otras_compraventas')->assertOk()
            ->assertSee('D05 - OTRO')
            ->assertDontSee('D01 - PROPIO')
            ->assertDontSee('id="Modal_Nego"', false);
    }

    public function test_rangos_invalidos_no_consultan(): void
    {
        $this->conSesion([130])->get('/articulos_otras_buscar?peso_min=abc')
            ->assertExactJson(['ok' => false, 'mensaje' => 'Revise los rangos: solo números (sin letras ni valores negativos).']);
        $this->conSesion([130])->get('/articulos_otras_buscar?valor_min=500&valor_max=100')
            ->assertExactJson(['ok' => false, 'mensaje' => 'En los rangos, el "desde" no puede ser mayor que el "hasta".']);
        $this->assertSame([], $this->busquedas);
    }

    public function test_filtros_normalizados_y_texto_con_comillas_como_dato(): void
    {
        $this->conSesion([130])->get('/articulos_otras_buscar?'.http_build_query([
            'estado' => 'contrato', 'negocios' => ['16', 'x', '17'], 'grupo' => '3', 'texto' => "  anillo' or 1=1 --",
            'peso_min' => '2,5', 'valor_max' => '$ 1.200.000',
        ]))->assertOk()->assertExactJson(['ok' => true, 'filas' => [], 'mas' => false]);
        $this->assertSame([[
            'negocios' => [16, 17], 'estado' => 'contrato', 'grupo' => 3, 'texto' => "ANILLO' OR 1=1 --",
            'peso_min' => 2.5, 'peso_max' => null, 'valor_min' => null, 'valor_max' => 1200000.0, 'sesion' => 13,
        ]], $this->busquedas);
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
