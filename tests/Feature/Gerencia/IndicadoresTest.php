<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\GerenciaService;
use App\Services\Gerencia\IndicadoresService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Indicadores y Metas (docs/modulos/1-indicadores.md): permiso 114, mes pedido validado, cumplimiento (también
 * el inverso de cartera vencida) y corte del mes anterior. El HTML y el JSON se comparan con CodeIgniter en
 * tests/Paridad/casos/1-indicadores.php.
 */
class IndicadoresTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_indicadores_'.bin2hex(random_bytes(4));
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
        $this->app->instance(IndicadoresService::class, $this->servicio());
        $this->app->instance(GerenciaService::class, new class($this) extends GerenciaService
        {
            public function __construct(private IndicadoresTest $prueba) {}

            public function serieMensual(int $negocio, string $hasta): array
            {
                $this->prueba->consultas[] = ['serie', $negocio, $hasta];

                return [['mes' => '2026-12', 'contratos' => 3, 'capital' => 900.0, 'retiros' => 1, 'retiros_capital' => 0, 'utilidad' => 0,
                    'perdidos' => 0, 'ventas' => 2, 'ventas_valor' => 50.0, 'prorrogas' => 0, 'prorrogas_valor' => 0, 'tasa_retiro' => 100.0]];
            }
        });
    }

    public function test_datos_exigen_114_y_ajax(): void
    {
        $this->conSesion([113])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/indicadores_datos')->assertForbidden();
        $this->flushHeaders();
        $this->conSesion([114])->get('/indicadores_datos')->assertNotFound();
        $this->assertSame([], $this->consultas);
    }

    public function test_mes_invalido_usa_el_de_la_fecha_de_trabajo_y_serie_cero_la_omite(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([114])->withHeaders($ajax)->get('/indicadores_datos?mes=2026-13')->assertOk()
            ->assertJsonPath('mes', '2026-12')->assertJsonPath('en_curso', true)
            ->assertJsonPath('serie.0', ['mes' => '2026-12', 'contratos' => 3, 'capital' => 900, 'ventas' => 2, 'ventas_valor' => 50]);
        $r = $this->conSesion([114])->withHeaders($ajax)->get('/indicadores_datos?mes=2026-03&serie=0')->assertOk()
            ->assertJsonPath('mes', '2026-03')->assertJsonPath('corte', '2026-03-31')->assertJsonPath('corte_anterior', '2026-02-28');
        $this->assertArrayNotHasKey('serie', $r->json());
        $series = array_values(array_filter($this->consultas, fn (array $c): bool => $c[0] === 'serie'));
        $this->assertSame([['serie', 13, '2026-12-31']], $series);
    }

    public function test_cumplimiento_y_variacion_por_indicador(): void
    {
        $r = $this->servicio()->indicadores(13, '2026-12-01', '2026-12-21');
        $porClave = array_column($r['indicadores'], null, 'clave');
        $this->assertSame('2026-11-21', $r['corte_anterior']);
        $this->assertSame(200.0, $porClave['ventas']['cumplimiento']);
        $this->assertSame(100.0, $porClave['ventas']['variacion']);
        $this->assertTrue($porClave['ventas']['cumple']);
        // Cartera vencida: menos es mejor (meta / valor)
        $this->assertSame(50.0, $porClave['cartera_vencida']['cumplimiento']);
        $this->assertFalse($porClave['cartera_vencida']['cumple']);
        $this->assertNull($porClave['contratos']['cumplimiento']);
        $this->assertNull($porClave['rotacion']['variacion']);
        $this->assertSame(['pendientes' => 4, 'capital' => 2500.0], $r['vencimientos']);
    }

    private function servicio(): IndicadoresService
    {
        return new class($this) extends IndicadoresService
        {
            public function __construct(private IndicadoresTest $prueba) {}

            public function valores(int $negocio, string $mes, string $corte, bool $cartera): array
            {
                $this->prueba->consultas[] = ['valores', $mes, $corte, $cartera];

                return $mes === '2026-12-01'
                    ? ['ventas' => 2000.0, 'contratos' => 5, 'capitalizacion' => 800.0, 'rotacion' => 30.0, 'cartera_vencida' => 20.0]
                    : ['ventas' => 1000.0, 'contratos' => 4, 'capitalizacion' => 0.0, 'rotacion' => null, 'cartera_vencida' => null];
            }

            public function metas(int $negocio, string $mes): array
            {
                return ['ventas' => 1000.0, 'contratos' => null, 'capitalizacion' => 400.0, 'cartera_vencida' => 10.0, 'rotacion' => 60.0];
            }

            public function vencimientosMes(int $negocio, string $mes, string $desde): \stdClass
            {
                return (object) ['n' => '4', 'capital' => '2500'];
            }
        };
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
