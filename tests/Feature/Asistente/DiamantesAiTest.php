<?php

namespace Tests\Feature\Asistente;

use App\Http\Controllers\Busqueda\BusquedaGlobalController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Diamantes AI en modo de solo consulta (docs/modulos/7-diamantes-ai.md): responde con las cifras del tablero y
 * la búsqueda global ya filtradas por permisos, rechaza operaciones y registra cada consulta. Sin base de datos.
 */
class DiamantesAiTest extends TestCase
{
    private string $carpeta;

    /** @var list<string> términos que recibió la búsqueda global falsa */
    private array $buscados = [];

    /** @var array<string, mixed> lo que devuelve el tablero falso */
    private array $tablero = [];

    private int $consultasTablero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_ai_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->tablero = ['ok' => true, 'fecha' => '2026-12-22', 'cartera' => null, 'almacen' => null,
            'caja' => ['saldo' => 1234567, 'ingresos_hoy' => 50000, 'egresos_hoy' => 20000, 'ingresos_mes' => 900000, 'egresos_mes' => 300000]];
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $prueba = $this;
        $this->app->instance(DashboardController::class, new class($prueba) extends DashboardController
        {
            public function __construct(private DiamantesAiTest $prueba) {}

            public function datosTablero(): array
            {
                return $this->prueba->tableroFalso();
            }

            public function comparacionMes(): ?array
            {
                return $this->prueba->comparacionFalsa();
            }
        });
        $this->app->instance(BusquedaGlobalController::class, new class($prueba) extends BusquedaGlobalController
        {
            public function __construct(private DiamantesAiTest $prueba) {}

            public function resultados(string $q): array
            {
                return $this->prueba->busquedaFalsa($q);
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    public function tableroFalso(): array
    {
        $this->consultasTablero++;

        return $this->tablero;
    }

    /** @return array<string, mixed>|null */
    public function comparacionFalsa(): ?array
    {
        $mes = fn (float $ingresos, int $nuevos): array => ['ingresos' => $ingresos, 'egresos' => 100000.0, 'recibidos' => ['n' => $nuevos, 'valor' => $nuevos * 100000.0],
            'renovaciones' => ['n' => 0, 'valor' => 0.0], 'retroventas' => ['n' => 0, 'valor' => 0.0], 'ventas' => ['n' => 0, 'valor' => 0.0]];

        return $this->tablero['caja'] === null ? null : [
            'actual' => ['desde' => '2026-12-01', 'hasta' => '2026-12-22'] + $mes(1200000, 12),
            'anterior' => ['desde' => '2026-11-01', 'hasta' => '2026-11-22'] + $mes(1000000, 10),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function busquedaFalsa(string $q): array
    {
        $this->buscados[] = $q;

        return [['clave' => 'contratos', 'titulo' => 'Contratos y compras', 'items' => [
            ['titulo' => 'Contrato '.$q, 'detalle' => 'Vigente', 'icono' => 'fa-file', 'acciones' => [
                ['texto' => 'Ver', 'url' => 'http://wolfcore.test/consulta_compras', 'metodo' => 'POST', 'datos' => ['x' => 1]],
                ['texto' => 'Abrir', 'url' => 'http://wolfcore.test/renovacion_compras', 'metodo' => 'GET'],
            ]],
        ]]];
    }

    public function test_sin_ajax_ni_json_es_404(): void
    {
        $this->conSesion()->get('/diamantes_ai/consulta?q=caja')->assertStatus(404);
    }

    public function test_apagado_por_configuracion_es_404(): void
    {
        config(['wolfcore.asistente.activo' => false]);

        $this->preguntar('saldo en caja')->assertStatus(404);
    }

    public function test_caja_responde_las_cifras_del_tablero_y_registra_la_consulta(): void
    {
        Log::shouldReceive('channel')->once()->with('asistente')->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(fn (string $m, array $c): bool => $m === 'consulta'
            && $c['usuario'] === 'prueba' && $c['negocio'] === '13' && $c['intencion'] === 'caja' && $c['pregunta'] === '¿Cuál es el saldo en caja?');

        $json = $this->preguntar('¿Cuál es el saldo en caja?')->assertOk()->json();

        $this->assertSame('caja', $json['intencion']);
        $this->assertSame('Simulador local (sin conexión externa)', $json['proveedor']);
        $this->assertSame('Saldo en caja: $1.234.567', $json['puntos'][0]['texto']);
    }

    public function test_contratos_del_mes_y_comparacion_con_el_mismo_corte_del_mes_anterior(): void
    {
        $this->tablero['caja'] += ['recibidos' => ['n' => 85, 'valor' => 62977000], 'renovaciones' => ['n' => 129, 'valor' => 7829500],
            'retroventas' => ['n' => 82, 'valor' => 55746000], 'ventas' => ['n' => 13, 'valor' => 2650000], 'abonos' => ['n' => 0, 'valor' => 0]];

        $json = $this->preguntar('¿Cuántos contratos nuevos llevamos este mes?')->assertOk()->json();
        $this->assertSame('operaciones', $json['intencion']);
        $this->assertSame('Contratos nuevos: 85 por $62.977.000', $json['puntos'][0]['texto']);

        $json = $this->preguntar('Compara las ventas de este mes con el anterior')->assertOk()->json();
        $this->assertSame('comparar', $json['intencion']);
        $this->assertStringContainsString('2026-11-01 al 2026-11-22', $json['texto']);
        $this->assertSame('Ingresos: $1.200.000 frente a $1.000.000 · sube 20,0 %', $json['puntos'][0]['texto']);
        $this->assertSame('Contratos nuevos: $1.200.000 (12) frente a $1.000.000 (10) · sube 20,0 %', $json['puntos'][2]['texto']);

        $this->assertSame('cartera', $this->preguntar('¿Cuántos contratos vencen esta semana?')->json('intencion'));
    }

    public function test_informe_del_mes_junta_solo_lo_que_el_perfil_puede_ver(): void
    {
        $this->tablero['caja'] = null;
        $this->tablero['almacen'] = ['para_venta' => 3, 'para_venta_valor' => 900000, 'separados' => 1, 'separados_saldo' => 50000];

        $json = $this->preguntar('Genera un informe gerencial del mes')->assertOk()->json();

        $this->assertSame('informe', $json['intencion']);
        $this->assertSame('— Almacén de la sede (las mismas cifras del tablero)', $json['puntos'][0]['texto']);
        $this->assertCount(3, $json['puntos'], 'Sin permiso de caja no salen caja ni operaciones');
        $this->assertStringContainsString('no tiene permiso', $this->preguntar('compara con el mes pasado')->json('texto'));
    }

    public function test_sin_permiso_de_caja_no_muestra_cifras(): void
    {
        $this->tablero['caja'] = null;

        $json = $this->preguntar('cuánto hay en caja')->assertOk()->json();

        $this->assertStringContainsString('no tiene permiso para ver la caja', $json['texto']);
        $this->assertSame([], $json['puntos']);
    }

    public function test_pedir_una_operacion_se_rechaza_sin_consultar_datos(): void
    {
        $json = $this->preguntar('Anula el contrato 1234')->assertOk()->json();

        $this->assertSame('operacion', $json['intencion']);
        $this->assertStringContainsString('solo consulta', $json['texto']);
        $this->assertSame(0, $this->consultasTablero);
        $this->assertSame([], $this->buscados);
    }

    public function test_ayuda_responde_con_renglones_de_los_manuales(): void
    {
        $json = $this->preguntar('¿Cómo renuevo un contrato?')->assertOk()->json();

        $this->assertSame('ayuda', $json['intencion']);
        $this->assertNotEmpty($json['puntos']);
        $this->assertStringContainsString('Renovaciones', $json['puntos'][0]['texto']);
        $this->assertStringContainsString('(Manual', $json['puntos'][0]['texto']);
    }

    public function test_buscar_quita_el_relleno_y_solo_enlaza_acciones_get(): void
    {
        $json = $this->preguntar('buscar el contrato 1234')->assertOk()->json();

        $this->assertSame(['1234'], $this->buscados);
        $this->assertSame('Contratos y compras: Contrato 1234 · Vigente', $json['puntos'][0]['texto']);
        $this->assertSame('http://wolfcore.test/renovacion_compras', $json['puntos'][0]['url']);
    }

    public function test_proveedor_distinto_del_simulador_no_arranca(): void
    {
        config(['wolfcore.asistente.proveedor' => 'externo']);

        $this->preguntar('saldo en caja')->assertStatus(500);
    }

    private function preguntar(string $pregunta): TestResponse
    {
        return $this->conSesion()->get('/diamantes_ai/consulta?q='.rawurlencode($pregunta), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function conSesion(): static
    {
        $id = str_repeat('7', 32);
        $datos = ['__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'control' => str_repeat('0', 140), 'fechaUsuario' => date('Y-m-d'),
            'fechaMin' => date('Y-m-d'), 'fechaMax' => date('Y-m-d'), 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13')];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => $id]);
    }
}
