<?php

namespace Tests\Feature\Informes;

use App\Services\Informes\CajaDiarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Informe de Caja (docs/modulos/1-informe-caja.md) sin base de datos: permisos, validación y qué consulta
 * pide cada informe. Las consultas y el HTML se comparan contra CodeIgniter en tests/Paridad/casos/1-informe-caja.php.
 */
class CajaDiarioTest extends TestCase
{
    private string $carpeta;

    private string $token;

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $llamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_caja_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        $this->token = str_repeat('c', 32);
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
        $this->app->instance(CajaDiarioService::class, new class($llamadas) extends CajaDiarioService
        {
            public function __construct(private array &$llamadas) {}

            public function __call(string $metodo, array $argumentos): mixed
            {
                return [];
            }

            public function cajaDetallado(int $negocioId, string $informeTipo, string $fecha): array
            {
                $this->llamadas[] = ['cajaDetallado', func_get_args()];

                return [];
            }

            public function cajaAcumulado(int $negocioId, string $informeTipo, string $desde, string $hasta): array
            {
                $this->llamadas[] = ['cajaAcumulado', func_get_args()];

                return [];
            }

            public function cajaAcumuladoFechas(int $negocioId, string $informeTipo, string $desde, string $hasta): array
            {
                $fila = fn (string $fecha, string $tipo, string $grupo, string $ingresos, string $egresos): \stdClass => (object) ['ingresos' => $ingresos,
                    'egresos' => $egresos, 'inicial' => '0', 'sobrecosto' => '0', 'caja_fecha' => $fecha, 'caja_tipo' => $tipo, 'caja_operacion' => $grupo];

                return [$fila('2026-12-01', 'ABONO A CAPITAL', '0', '500000', '0'), $fila('2026-12-01', 'RETROVENTA', '0', '3000000', '0'),
                    $fila('2026-12-02', 'RETROVENTA', '0', '1000000', '0'), $fila('2026-12-02', 'COMPRA', '20', '0', '600000')];
            }

            public function saldoInicial(int $negocioId, string $fecha): ?string
            {
                $this->llamadas[] = ['saldoInicial', func_get_args()];

                return '1000';
            }

            public function saldoFinal(int $negocioId, string $fecha): ?string
            {
                $this->llamadas[] = ['saldoFinal', func_get_args()];

                return '2500';
            }

            public function recibidos(int $negocioId, string $informeTipo, string $desde, string $hasta): array
            {
                return array_map(fn (int $estado): \stdClass => (object) ['compra_compra' => (string) (100 + $estado), 'avaluador_nombre' => 'AVALUADOR',
                    'persona_cedula' => '1', 'persona_nombre' => 'CLIENTE', 'persona_apellido' => 'FICTICIO', 'compra_sobre' => '0.1', 'compra_fechaco' => '2026-12-01',
                    'compra_plazo' => '4', 'compra_fecvenci' => '2027-04-01', 'compra_valactual' => '100000', 'compra_valpro' => '0',
                    'compra_estado' => $estado === 7 ? 'f' : 't', 'fk_estado_compra' => (string) $estado], range(1, 8));
            }

            public function movimientos(int $negocioId, string $informeTipo, int $tipoMovimiento, string $desde, string $hasta): array
            {
                $this->llamadas[] = ['movimientos', func_get_args()];

                return [];
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_sin_permiso_58_va_al_tablero(): void
    {
        $this->conSesion([5])->get('/operaciones_diarias')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
    }

    public function test_formulario_muestra_el_tipo_mayor_solo_con_permiso_5(): void
    {
        $this->conSesion([58, 5])->get('/operaciones_diarias')->assertOk()->assertSee('id="tipoInforme_5"', false);
        $this->conSesion([58])->get('/operaciones_diarias')->assertOk()->assertDontSee('id="tipoInforme_5"', false);
    }

    public function test_sin_tipo_de_informe_vuelve_al_formulario(): void
    {
        $this->enviar([58], ['fechaDesde' => '2026-12-01'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/operaciones_diarias');
        $this->assertSame([], $this->llamadas);
    }

    public function test_informe_desconocido_o_fecha_invalida_vuelven_con_aviso(): void
    {
        $this->enviar([58], ['cajaDiaria' => 'otro', 'fechaDesde' => '2026-12-01'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/operaciones_diarias');
        $this->assertSame('Elija un tipo de informe válido.', $this->flash('error'));

        $this->enviar([58], ['cajaDiaria' => 'acumulado', 'fechaDesde' => '2026-02-31', 'fechaHasta' => '2026-03-01'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/operaciones_diarias');
        $this->assertSame('Las fechas del informe no son válidas.', $this->flash('error'));
        $this->assertSame([], $this->llamadas);
    }

    public function test_sin_permiso_5_el_informe_mayor_se_vuelve_menor(): void
    {
        $this->enviar([58], ['cajaDiaria' => 'detallada', 'tipoInforme' => '5', 'fechaDesde' => '2026-12-18'])
            ->assertOk()->assertSee('Caja Diario Detallado')->assertDontSee('Caja Diario Detallado Mayor');

        $this->assertSame(['cajaDetallado', [13, '1', '2026-12-18']], $this->llamadas[2]);
    }

    public function test_acumulado_mayor_usa_saldo_final_a_la_fecha_hasta(): void
    {
        $this->enviar([58, 5], ['cajaDiaria' => 'acumulado', 'tipoInforme' => '5', 'fechaDesde' => '2026-12-01', 'fechaHasta' => '2026-12-19'])
            ->assertOk()->assertSee('Caja Diario Acumulado Mayor')->assertSee('Saldo Inicial:</b> 1.000', false);

        $this->assertSame([['saldoInicial', [13, '2026-12-01']], ['saldoFinal', [13, '2026-12-19']],
            ['cajaAcumulado', [13, '5', '2026-12-01', '2026-12-19']]], $this->llamadas);
    }

    /** WCD-FIX-050: abono a capital y retroventa son el mismo grupo; el mismo día salía dos veces y el total se sumaba doble. */
    public function test_acumulado_por_fechas_no_repite_un_grupo_con_dos_conceptos(): void
    {
        $html = (string) $this->enviar([58], ['cajaDiaria' => 'acumuladoFechas', 'fechaDesde' => '2026-12-01', 'fechaHasta' => '2026-12-02'])->assertOk()->getContent();

        $this->assertSame(2, preg_match_all('/>\s*RETROVENTA\s*</', $html));
        $this->assertStringContainsString('$ 4.500.000', $html);
        $this->assertStringContainsString('$ 600.000', $html);
    }

    public function test_egresos_piden_movimientos_tipo_menos_uno(): void
    {
        $this->enviar([58], ['cajaDiaria' => 'cajaOperaciones', 'operacionTipo' => '6', 'fechaDesde' => '2026-12-01', 'fechaHasta' => '2026-12-19'])
            ->assertOk()->assertSee('Caja Diario por Operaciones - Egresos');

        $this->assertSame([['movimientos', [13, '1', -1, '2026-12-01', '2026-12-19']]], $this->llamadas);
    }

    /** WCD-FIX-058: un contrato anulado o para venta dejaba su fila sin la celda del estado y la tabla quedaba sin buscador, Excel ni PDF. */
    public function test_recibidos_tiene_todas_las_celdas_en_cualquier_estado(): void
    {
        $html = (string) $this->enviar([58], ['cajaDiaria' => 'cajaOperaciones', 'operacionTipo' => '4', 'fechaDesde' => '2026-12-01', 'fechaHasta' => '2026-12-19'])->assertOk()->getContent();
        $pagina = new \DOMDocument;
        @$pagina->loadHTML('<?xml encoding="utf-8">'.$html);
        $ruta = new \DOMXPath($pagina);
        $columnas = $ruta->query('//table[@id="tblCaja"]/thead/tr/th')->length;
        $filas = $ruta->query('//table[@id="tblCaja"]/tbody/tr');

        $this->assertSame(11, $filas->length);
        foreach ($filas as $fila) {
            $this->assertSame($columnas, $ruta->query('td', $fila)->length, $fila->textContent);
        }
        $this->assertStringContainsString('Para Venta', $html);
        $this->assertMatchesRegularExpression('/>\s*Anulada\s*<\/td>\s*<td[^>]*>\s*Anulada\s*</', $html);
    }

    /**
     * @param  list<int>  $permisos
     * @param  array<string, string>  $datos
     */
    private function enviar(array $permisos, array $datos): TestResponse
    {
        return $this->conSesion($permisos)->post('/informe_caja', $datos + ['csrf_diamond' => $this->token]);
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

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => $this->token]);
    }

    private function flash(string $clave): mixed
    {
        $archivo = glob($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond*')[0];

        return (SesionCi::decodificar((string) file_get_contents($archivo)) ?? [])[$clave] ?? null;
    }
}
