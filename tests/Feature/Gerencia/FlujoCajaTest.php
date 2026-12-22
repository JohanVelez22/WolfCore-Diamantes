<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\FlujoCajaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Flujo de Caja (docs/modulos/1-flujo-caja.md): permiso, tipos de compra según el permiso 5, rango
 * máximo de 92 días y solo AJAX. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-flujo-caja.php.
 */
class FlujoCajaTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_flujo_'.bin2hex(random_bytes(4));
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
        $this->app->instance(FlujoCajaService::class, new class($this) extends FlujoCajaService
        {
            public function __construct(private FlujoCajaTest $prueba) {}

            public function flujo(int $negocio, string $desde, string $hasta, ?array $tipos, int $usuario): array
            {
                $this->prueba->consultas[] = [$negocio, $desde, $hasta, $tipos, $usuario];

                return ['inicial' => 100.0, 'filas' => [(object) ['debito' => '50', 'credito' => '20']], 'dias' => []];
            }

            public function usuarios(int $negocio, string $fecha): array
            {
                return [];
            }
        });
    }

    public function test_exige_el_permiso_118(): void
    {
        $this->conSesion([5])->get('/flujo_caja')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([5])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/flujo_caja_datos')->assertForbidden();
        $this->assertSame([], $this->consultas);
    }

    public function test_sin_permiso_5_solo_tipos_1_y_2_y_rango_maximo_de_92_dias(): void
    {
        $this->conSesion([118])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/flujo_caja_datos?desde=2026-01-01&hasta=2026-12-19&usuario=-3')->assertOk()
            ->assertJsonPath('totales.final', 130)
            ->assertJsonPath('desde', '2026-09-19');
        $this->conSesion([118, 5])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/flujo_caja_datos?usuario=7')->assertOk();
        $this->assertSame([
            [13, '2026-09-19', '2026-12-19', [1, 2], 0],
            [13, '2026-12-01', '2026-12-31', null, 7],
        ], $this->consultas);
    }

    public function test_datos_solo_por_ajax(): void
    {
        $this->conSesion([118])->get('/flujo_caja_datos')->assertNotFound();
        $this->assertSame([], $this->consultas);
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
