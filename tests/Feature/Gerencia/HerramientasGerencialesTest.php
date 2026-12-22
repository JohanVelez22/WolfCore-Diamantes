<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\GerenciaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Herramientas Gerenciales (docs/modulos/1-herramientas-gerenciales.md): permiso 113, pestañas, período,
 * tiempos por consulta, calificación de la tasa de retiro y frases automáticas. El HTML y el JSON se comparan con
 * CodeIgniter en tests/Paridad/casos/1-herramientas-gerenciales.php.
 */
class HerramientasGerencialesTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_gerencia_'.bin2hex(random_bytes(4));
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
        $this->app->instance(GerenciaService::class, new class($this) extends GerenciaService
        {
            public function __construct(private HerramientasGerencialesTest $prueba) {}

            public function operacional(int $negocio, string $desde, string $hasta): array
            {
                $this->prueba->consultas[] = [$negocio, $desde, $hasta];
                $this->tiempos['operacional'] = 1.5;

                return [(object) ['usuario' => 'ana']];
            }
        });
    }

    public function test_datos_exigen_113_ajax_y_pestana_conocida(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([114])->withHeaders($ajax)->get('/gerencia_datos?pestana=operacional')->assertForbidden();
        $this->conSesion([113])->withHeaders($ajax)->get('/gerencia_datos?pestana[]=resumen')
            ->assertStatus(400)->assertExactJson(['ok' => false, 'mensaje' => 'Pestaña desconocida.']);
        $this->flushHeaders();
        $this->conSesion([113])->get('/gerencia_datos?pestana=operacional')->assertNotFound();
        $this->assertSame([], $this->consultas);
    }

    public function test_operacional_con_periodo_ordenado_y_tiempos(): void
    {
        $r = $this->conSesion([113])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/gerencia_datos?pestana=operacional&desde=2026-11-30&hasta=2026-11-01')->assertOk()
            ->assertJsonPath('usuarios.0.usuario', 'ana')->assertJsonPath('periodo.ant_desde', '2026-10-01')
            ->assertJsonPath('tiempos.operacional', 1.5);
        $this->assertArrayHasKey('total', $r->json('tiempos'));
        $this->assertSame([[13, '2026-11-01', '2026-11-30']], $this->consultas);
    }

    public function test_calificacion_de_la_tasa_de_retiro(): void
    {
        $this->assertSame(['—', 'secondary'], GerenciaService::calificacion(null));
        $this->assertSame(['Excelente', 'success'], GerenciaService::calificacion(85.0));
        $this->assertSame(['Buena', 'green'], GerenciaService::calificacion(70.0));
        $this->assertSame(['Regular', 'warning'], GerenciaService::calificacion(55.0));
        $this->assertSame(['Baja', 'danger'], GerenciaService::calificacion(54.9));
    }

    public function test_frases_automaticas_con_umbrales(): void
    {
        $periodo = fn (?float $tasa, int $contratos, float $ventas, float $neto): array => ['tasa_retiro' => $tasa,
            'totales' => ['contratos' => ['n' => $contratos, 'valor' => 1000.0], 'ventas' => ['valor' => $ventas], 'prorrogas' => []],
            'balance' => ['neto' => $neto, 'prestado' => 1000.0, 'recuperado' => 400.0, 'a_almacen' => 100.0],
            'clases' => ['contratos' => ['ORO' => ['valor' => 750.0], 'PLATA' => ['valor' => 250.0]]]];
        $cartera = ['d7' => 1.0, 'd7_valor' => 2500000.0, 'vencidos' => 0.0, 'vencidos_valor' => 0.0, 'capital' => 0.0];
        $frases = (new GerenciaService)->insights($periodo(80.5, 104, 0.0, 500.0), $periodo(78.0, 100, 0.0, 0.0), $cartera);
        $this->assertSame([
            ['tono' => 'success', 'texto' => 'La tasa de retiro subió 2,5 puntos frente al período anterior (78 % → 80,5 %).'],
            ['tono' => 'success', 'texto' => 'El capital en contratos creció $ 500 (prestado $ 1.000, recuperado $ 400, al almacén $ 100).'],
            ['tono' => 'warning', 'texto' => '1 contrato por $ 2.500.000 vence en los próximos 7 días: conviene avisar a los clientes (Pre-vencimientos).'],
            ['tono' => 'info', 'texto' => 'Oro representa el 75 % del capital de los contratos nuevos.'],
        ], $frases);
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
