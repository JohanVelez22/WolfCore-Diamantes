<?php

namespace Tests\Feature\Asistente;

use App\Services\Dashboard\CifrasTableroService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use stdClass;
use Tests\TestCase;
use ZipArchive;

/**
 * WCD-AI-004 · Cifras por sede de Diamantes AI y sus archivos (docs/modulos/7-diamantes-ai.md): salen de las consultas del
 * tablero, con los permisos y la sede de quien pregunta. Sin base de datos.
 */
class ConsultaSedesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_aisedes_'.bin2hex(random_bytes(4));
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

    public function test_administrador_ve_contratos_y_renovaciones_de_cada_sede_con_su_total(): void
    {
        $this->cifras();

        $json = $this->preguntar('¿Cuántos contratos y renovaciones hizo cada sucursal del 1 al 15 de diciembre?', [58, 5], administrador: true)->assertOk()->json();

        $this->assertSame('Contratos nuevos, Renovaciones del 01/12/2026 al 15/12/2026:', $json['texto']);
        $this->assertSame([
            ['titulo' => 'D01 · UNO', 'texto' => 'Contratos nuevos: 13 por $1.300.000 · Renovaciones: 26 por $260.000'],
            ['titulo' => 'D04 · CUATRO', 'texto' => 'Contratos nuevos: 22 por $2.200.000 · Renovaciones: 44 por $440.000'],
            ['titulo' => 'TOTAL', 'texto' => 'Contratos nuevos: 35 por $3.500.000 · Renovaciones: 70 por $700.000'],
            ['texto' => 'Sin movimientos recientes, no se incluyen: D09.'],
        ], $json['puntos']);
        $this->assertSame(['xlsx', 'pdf', 'txt'], array_column($json['archivos'], 'formato'));
        $this->assertNull($json['descargar']);
    }

    public function test_cajero_no_ve_otra_sede_ni_por_la_pregunta_ni_por_el_enlace(): void
    {
        $this->mock(CifrasTableroService::class, fn (MockInterface $m) => $m->shouldNotReceive('cajaMes', 'saldoCaja', 'detalleCaja', 'cajaPorDia'));

        $json = $this->preguntar('caja de D04 ayer', [58])->assertOk()->json();
        $this->assertStringContainsString('solo puede consultar la sucursal en la que está trabajando', $json['texto']);
        $this->assertSame([], $json['puntos']);

        $this->conSesion([58])->get('/diamantes_ai/archivo?formato=txt&temas=caja&desde=2026-12-01&hasta=2026-12-15&sedes=22')->assertForbidden()
            ->assertSee('solo puede consultar la sucursal');
    }

    public function test_sin_permiso_de_caja_no_hay_cifras_ni_archivo(): void
    {
        $this->mock(CifrasTableroService::class, fn (MockInterface $m) => $m->shouldNotReceive('cajaMes', 'saldoCaja'));

        $json = $this->preguntar('caja de ayer en excel', [52])->assertOk()->json();
        $this->assertStringContainsString('no tiene permiso para ver la caja', $json['texto']);
        $this->assertSame([], $json['archivos']);
        $this->conSesion([52])->get('/diamantes_ai/archivo?formato=xlsx&temas=caja&desde=2026-12-01&hasta=2026-12-15&sedes=13')->assertForbidden();
    }

    public function test_sin_el_permiso_5_solo_suma_menores_y_lo_dice(): void
    {
        $this->cifras(soloNormales: true);

        $json = $this->preguntar('contratos de ayer', [58])->json();

        $this->assertSame('Solo compras de menores: su perfil no ve las de mayores ni vehículos.', end($json['puntos'])['texto']);
    }

    public function test_avisa_lo_que_no_tuvo_en_cuenta_y_no_descarga_solo(): void
    {
        $this->cifras();

        $json = $this->preguntar('contratos de María ayer en excel', [58, 5])->json();

        $this->assertStringStartsWith('Atención: no tuve en cuenta "maria".', $json['texto']);
        $this->assertNull($json['descargar']);
    }

    public function test_deudas_de_un_cajero_son_solo_las_de_su_sede(): void
    {
        $deuda = fn (int $debe, int $recibe): stdClass => (object) ['estado' => 'PENDIENTE', 'debe_id' => (string) $debe, 'debe' => 'S'.$debe, 'recibe_id' => (string) $recibe,
            'recibe' => 'S'.$recibe, 'cantidad' => '2', 'total' => '80000', 'desde' => '2026-12-15'];
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('activo')->andReturn(true)->shouldReceive('deudas')->andReturn([$deuda(13, 22), $deuda(22, 9)]));

        $this->assertSame([['titulo' => 'S13 debe a S22', 'texto' => '$80.000 · Sin entregar · desde el 15/12/2026']],
            array_slice($this->preguntar('¿Quién le debe a quién?', [150])->json('puntos'), 0, 1));
        $this->assertStringNotContainsString('S22 debe a S9', (string) $this->preguntar('¿Quién le debe a quién?', [150])->getContent());
        $this->assertStringContainsString('S22 debe a S9', (string) $this->preguntar('¿Quién le debe a quién?', [150, 152], administrador: true)->getContent());
        $this->assertStringContainsString('no tiene permiso', $this->preguntar('¿Quién le debe a quién?', [])->json('texto'));
    }

    public function test_pedir_un_archivo_devuelve_el_enlace_y_los_tres_formatos_traen_las_mismas_cifras(): void
    {
        $this->cifras();
        $json = $this->preguntar('contratos del 1 al 15 de diciembre de todas las sucursales en Excel', [58, 5], administrador: true)->json();
        $this->assertSame('xlsx', $json['descargar']);
        $enlaces = array_column($json['archivos'], 'url', 'formato');

        $txt = (string) $this->get($enlaces['txt'])->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="diamantes_ai_operaciones_2026-12-01_2026-12-15.txt"')->getContent();
        $this->assertStringStartsWith("\u{FEFF}WOLFCORE DIAMANTES\r\n", $txt);
        $this->assertMatchesRegularExpression('/D04 · CUATRO +22 +\$2\.200\.000/', $txt);
        $this->assertMatchesRegularExpression('/TOTAL +35 +\$3\.500\.000/', $txt);
        $this->assertStringContainsString('10/12/2026', $txt);

        $this->assertStringStartsWith('%PDF-', (string) $this->get($enlaces['pdf'])->assertOk()->assertHeader('Content-Type', 'application/x-download')->getContent());

        $archivo = $this->carpeta.'/libro.xlsx';
        file_put_contents($archivo, $this->get($enlaces['xlsx'])->assertOk()->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archivo));
        $hoja = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<v>2200000</v>', $hoja);
        $this->assertStringContainsString('<v>3500000</v>', $hoja);
        $this->assertStringContainsString('10/12/2026', (string) $zip->getFromName('xl/worksheets/sheet2.xml'));
        $zip->close();
    }

    public function test_formato_desconocido_o_asistente_apagado_es_404(): void
    {
        $this->conSesion([58])->get('/diamantes_ai/archivo?formato=exe&temas=caja&desde=2026-12-01&hasta=2026-12-15&sedes=13')->assertNotFound();
        config(['wolfcore.asistente.activo' => false]);
        $this->conSesion([58])->get('/diamantes_ai/archivo?formato=txt&temas=caja&desde=2026-12-01&hasta=2026-12-15&sedes=13')->assertNotFound();
    }

    /** Cada sede hace tantos contratos de $100.000 como su id y el doble de renovaciones de $10.000; la 9 no tiene movimientos. */
    private function cifras(bool $soloNormales = false): void
    {
        $this->mock(CifrasTableroService::class, function (MockInterface $m) use ($soloNormales): void {
            $m->shouldReceive('conMovimientoReciente')->andReturn([13, 22]);
            $m->shouldReceive('cajaMes')->withArgs(fn (int $sede, string $desde, string $hasta, bool $solo): bool => $solo === $soloNormales)
                ->andReturnUsing(fn (int $sede): array => [
                    (object) ['operacion' => '21', 'cantidad' => (string) $sede, 'ingresos' => '0', 'egresos' => (string) ($sede * 100000), 'hoy' => 'f'],
                    (object) ['operacion' => '3', 'cantidad' => (string) ($sede * 2), 'ingresos' => (string) ($sede * 20000), 'egresos' => '0', 'hoy' => 'f'],
                    (object) ['operacion' => '99', 'cantidad' => '1', 'ingresos' => '5', 'egresos' => '5', 'hoy' => 'f'],
                ]);
            $m->shouldReceive('detalleCaja')->andReturn([(object) ['fecha' => '2026-12-10', 'tipo' => 'COMPRA', 'operacion' => '21', 'contrato' => '150922', 'numero' => '7',
                'ingreso' => '0', 'egreso' => '100000', 'usuario' => 'prueba']]);
        });
    }

    /** @param list<int> $permisos */
    private function preguntar(string $pregunta, array $permisos, bool $administrador = false): TestResponse
    {
        return $this->conSesion($permisos, $administrador)->get('/diamantes_ai/consulta?q='.rawurlencode($pregunta), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** @param list<int> $permisos */
    private function conSesion(array $permisos, bool $administrador = false): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'UNO',
            'negocios' => [13 => 'D01- UNO', 22 => 'D04- CUATRO', 9 => 'D09- NUEVE'], 'negocioCodigo' => 'D01', 'admin' => $administrador ? 't' : 'f', 'control' => $control,
            'fechaUsuario' => '2026-12-19', 'fechaMin' => '2026-12-19', 'fechaMax' => '2026-12-19', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
