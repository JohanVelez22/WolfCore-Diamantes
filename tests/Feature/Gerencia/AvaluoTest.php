<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\PreciosOroService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Avalúo de Joyas, partes de lectura (docs/modulos/1-avaluo.md): orden AJAX y luego permiso en los precios
 * vigentes, permisos de lectura (111, 112, 91, 3-7) y bandera "editar" (112). El HTML y el JSON se comparan con
 * CodeIgniter en tests/Paridad/casos/1-avaluo.php.
 */
class AvaluoTest extends TestCase
{
    private string $carpeta;

    public int $lecturas = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_avaluo_'.bin2hex(random_bytes(4));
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
        $this->app->instance(PreciosOroService::class, new class($this) extends PreciosOroService
        {
            public function __construct(private AvaluoTest $prueba) {}

            public function vigentes(int $negocio): array
            {
                $this->prueba->lecturas++;

                return [(object) ['pureza_id' => '4', 'pureza_codigo' => '18K_NAL', 'pureza_nombre' => 'Nacional 18K', 'pureza_clase' => 'ORO',
                    'valor_contrato' => '184900.00', 'valor_compra' => '0.00', 'actualizado' => '2026-12-20 09:00']];
            }

            public function dolar(int $negocio): ?\stdClass
            {
                return (object) ['valor' => '4012.50', 'actualizado' => '2026-12-21 08:00', 'usuario' => null];
            }

            public function mapaSubgrupos(): array
            {
                return [];
            }
        });
    }

    public function test_vigentes_exige_ajax_antes_que_el_permiso(): void
    {
        $this->conSesion([60])->get('/precios_oro_vigentes')->assertNotFound();
        $this->conSesion([60])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/precios_oro_vigentes')
            ->assertForbidden()->assertExactJson(['error' => 'Sin permiso']);
        $this->assertSame(0, $this->lecturas);
    }

    public function test_vigentes_con_permiso_de_compras_sin_editar(): void
    {
        $this->conSesion([91])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/precios_oro_vigentes')->assertOk()
                        ->assertExactJson(['ok' => true, 'actualizado' => '2026-12-21 08:00', 'dolar' => ['valor' => 4012.5, 'actualizado' => '2026-12-21 08:00'],
                'purezas' => [['id' => 4, 'codigo' => '18K_NAL', 'nombre' => 'Nacional 18K', 'clase' => 'ORO', 'contrato' => 184900, 'compra' => 0]],
                'subgrupos' => [], 'editar' => false]);
        $this->assertSame('{}', json_encode(json_decode($this->conSesion([112])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/precios_oro_vigentes')->assertJsonPath('editar', true)->getContent())->subgrupos));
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
