<?php

namespace Tests\Feature\Movimientos;

use App\Services\Clientes\ClientesService;
use App\Services\Movimientos\CierreCajaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

/**
 * Cierre de Caja (docs/modulos/4-cierre-caja.md): cálculo del contado, observación obligatoria con diferencia,
 * autorización de compras sin fotos y error de base al guardar o reabrir (CodeIgniter en producción, db_debug
 * apagado). Pantalla, escrituras y PDF se comparan contra CodeIgniter en tests/Paridad/casos/4-cierre-caja.php.
 */
class CierreCajaTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_cierre_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(ClientesService::class, new class extends ClientesService
        {
            public function documentoRegistrado(string $documento): bool
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_cuenta_denominaciones_y_otros_y_guarda_en_mayusculas(): void
    {
        $falso = $this->falso(esperado: 574500.0);
        $this->guardar()->assertExactJson(['ok' => true, 'mensaje' => 'Caja cerrada.', 'id' => 7, 'diferencia' => 0,
            'imprimir' => 'http://wolfcore.test/cierre_caja_imprimir?id=7']);
        $this->assertSame(574500, $falso->recibido['contado']);
        $this->assertSame(['b100000' => 0, 'b50000' => 10, 'b20000' => 3, 'b10000' => 0, 'b5000' => 0, 'b2000' => 0, 'b1000' => 0,
            'm1000' => 0, 'm500' => 4, 'm200' => 0, 'm100' => 0, 'm50' => 0, 'otros' => 12500], $falso->recibido['denominaciones']);
        $this->assertSame('CUADRA ÑANDÚ', $falso->recibido['observacion']);
    }

    public function test_diferencia_exige_observacion(): void
    {
        $falso = $this->falso(esperado: 600000.0);
        $this->guardar(['observacion' => ' corta '])->assertJsonPath('codigo', 'observacion')
            ->assertJsonPath('mensaje', 'Hay una diferencia de $-25.500: explique en la observación (mínimo 10 caracteres).');
        $this->assertSame([], $falso->recibido);
    }

    public function test_la_diferencia_exige_diez_caracteres_despues_de_normalizar_espacios_y_unicode(): void
    {
        $falso = $this->falso(esperado: 600000.0);
        $this->guardar(['observacion' => " 1234   \n 5678 "])->assertJsonPath('codigo', 'observacion');
        $this->guardar(['observacion' => '12345678😀'])->assertJsonPath('codigo', 'observacion');
        $this->assertSame([], $falso->recibido);

        $this->guardar(['observacion' => " 1234   \n 56789 "])->assertJsonPath('ok', true);
        $this->assertSame('1234 56789', $falso->recibido['observacion']);
    }

    /** WCD-UX-001: con diferencia, la pantalla avisa antes de guardar que la observación pide mínimo 10 caracteres. */
    public function test_script_avisa_en_vivo_el_minimo_de_la_observacion(): void
    {
        $script = view('movimientos.cierre_script')->render();
        $this->assertStringContainsString('avisoObservacion(dif);', $script);
        $this->assertStringContainsString("on('input', '#ccObservacion'", $script);
        $this->assertStringContainsString('con al menos 10 caracteres (lleva', $script);
    }

    public function test_compras_sin_fotos_solo_las_autoriza_el_permiso_108(): void
    {
        $falso = $this->falso(esperado: 574500.0, sinFotos: [['id' => 9, 'contrato' => '181728', 'tipo' => 'COMPRA', 'fotos' => 0]]);
        $this->guardar(['autorizar_fotos' => '1', 'motivo_fotos' => 'se suben mañana'])->assertStatus(403)
            ->assertExactJson(['ok' => false, 'mensaje' => 'Solo un administrador puede autorizar el cierre con compras sin fotos.']);
        $this->guardar(['autorizar_fotos' => '1', 'motivo_fotos' => 'se  suben mañana'], permiso108: true)->assertOk();
        $this->assertSame('CONTRATOS: 181728 (0 foto(s)). MOTIVO: SE SUBEN MAÑANA', $falso->recibido['fotos_pendientes']);
    }

    /** R-006: con la regla prendida, la respuesta avisa que la diferencia queda por aprobar. */
    public function test_con_diferencia_avisa_que_falta_la_aprobacion(): void
    {
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }

            public function booleano(string $clave, bool $defecto = false): bool
            {
                return $clave === 'cierre_diferencia_aprueba';
            }
        });
        $falso = $this->falso(esperado: 574501.0);
        $this->guardar(['observacion' => 'Falta un peso en monedas'])
            ->assertJsonPath('aviso', 'El cierre queda pendiente: un administrador debe aprobar la diferencia en Peticiones.');

        $falso->esperado = 574500.0;
        $this->guardar()->assertJsonMissingPath('aviso');
    }

    public function test_error_de_base_al_guardar_y_reabrir(): void
    {
        DB::shouldReceive('transaction')->twice()->andThrow(new QueryException('pgsql', 'INSERT INTO dipei.caja_cierre', [], new PDOException('fallo')));
        $servicio = new CierreCajaService;
        $this->assertSame(['ok' => false, 'mensaje' => 'No se pudo guardar el cierre.'], $servicio->guardar([
            'negocio' => 13, 'usuario' => 25, 'fecha' => '2026-12-21', 'contado' => 0, 'denominaciones' => [], 'observacion' => '',
        ]));
        $this->assertSame(['ok' => false, 'mensaje' => 'El cierre no existe o ya estaba reabierto.'], $servicio->reabrir(13, 1, 25, 'MOTIVO LARGO'));
    }

    /** @param array<string, string> $cambios */
    private function guardar(array $cambios = [], bool $permiso108 = false): TestResponse
    {
        return $this->conSesion($permiso108)->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/cierre_caja_guardar', $cambios + [
            'csrf_diamond' => 'ficha', 'fecha' => '2026-12-21', 'b50000' => '10', 'b20000' => '3', 'm500' => '4', 'otros' => '$ 12.500',
            'observacion' => " cuadra\n ñandú ",
        ]);
    }

    /** @param list<array{id: int, contrato: string, tipo: string, fotos: int}> $sinFotos */
    private function falso(float $esperado, array $sinFotos = []): CierreCajaService
    {
        $falso = new class($esperado, $sinFotos) extends CierreCajaService
        {
            /** @var array<string, mixed> */
            public array $recibido = [];

            /** @param list<array{id: int, contrato: string, tipo: string, fotos: int}> $sinFotos */
            public function __construct(public float $esperado, private array $sinFotos) {}

            public function resumen(int $negocio, string $fecha): array
            {
                return ['fecha' => $fecha, 'saldo_inicial' => 0.0, 'ingresos' => 0.0, 'egresos' => 0.0, 'saldo_sistema' => $this->esperado,
                    'no_efectivo' => 0.0, 'banco' => 0.0, 'efectivo_esperado' => $this->esperado, 'operaciones' => 0, 'menores' => 0.0,
                    'mayores' => 0.0, 'detalle' => []];
            }

            public function comprasSinFotos(int $negocio, string $fecha, int $minimas): array
            {
                return $this->sinFotos;
            }

            public function guardar(array $d): array
            {
                $this->recibido = $d;

                return ['ok' => true, 'mensaje' => 'Caja cerrada.', 'id' => 7, 'diferencia' => $d['contado'] - $this->esperado];
            }
        };
        $this->app->instance(CierreCajaService::class, $falso);

        return $falso;
    }

    private function conSesion(bool $permiso108 = false): static
    {
        $control = str_repeat('0', 140);
        $control[105] = '1';
        if ($permiso108) {
            $control[107] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-19', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
