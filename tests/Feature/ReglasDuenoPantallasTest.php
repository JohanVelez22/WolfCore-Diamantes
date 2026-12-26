<?php

namespace Tests\Feature;

use App\Services\Informes\BajasService;
use App\Services\Parametrizacion\SedesConsultaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pantallas Sedes en Consulta (R-004) e informe de bajas (R-009), docs/modulos/7-reglas-caja-bajas-permisos.md: quién
 * entra y qué sedes ve. Lo que decide la base está en ReglasDuenoTest.
 */
class ReglasDuenoPantallasTest extends TestCase
{
    private string $carpeta;

    /** @var list<array{0: int, 1: int, 2: bool, 3: string}> */
    public array $cambios = [];

    /** @var list<array{0: list<int>, 1: string, 2: string}> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_reglas_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'funciones.funciones.negocio_solo_consulta' => false]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(SedesConsultaService::class, new class($this) extends SedesConsultaService
        {
            public function __construct(private ReglasDuenoPantallasTest $prueba) {}

            public function sedes(): array
            {
                return [(object) ['negocio_id' => '18', 'nombre' => 'SEDE CATORCE', 'solo_consulta' => 't', 'fecha' => null, 'cambio_motivo' => null, 'usuario' => null]];
            }

            public function historial(int $limite = 50): array
            {
                return [];
            }

            public function cambiar(int $negocio, int $usuario, bool $soloConsulta, string $motivo): void
            {
                $this->prueba->cambios[] = [$negocio, $usuario, $soloConsulta, $motivo];
            }
        });
        $this->app->instance(BajasService::class, new class($this) extends BajasService
        {
            public function __construct(private ReglasDuenoPantallasTest $prueba) {}

            public function lista(array $sedes, string $desde, string $hasta): array
            {
                $this->prueba->consultas[] = [$sedes, $desde, $hasta];

                return [(object) ['compra_compra' => '1234', 'sede' => 'SEDE TRECE', 'tipo' => 'COMPRA DIRECTA', 'costo' => '100000.00', 'venta' => '180000.00',
                    'fecha' => '2026-12-20 10:00', 'motivo' => 'Dañado <b>vitrina</b>', 'aprobo' => 'gerente', 'solicito' => 'cajera', 'peticion_id' => '9', 'articulos' => 'CADENA']];
            }

            public function nombres(array $sedes): array
            {
                return [13 => 'SEDE TRECE', 14 => 'SEDE CATORCE'];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    public function test_sedes_en_consulta_exige_permiso_155_y_ser_administrador(): void
    {
        $datos = ['csrf_diamond' => 'ficha', 'negocio' => '18', 'solo_consulta' => '0', 'motivo' => 'Entregar un artículo'];
        $this->conSesion([155], 'f')->get('/sedes_consulta')->assertDontSee('SEDE CATORCE');
        $this->conSesion([155], 'f')->post('/sedes_consulta_cambiar', $datos);
        $this->conSesion([], 't')->post('/sedes_consulta_cambiar', $datos);
        $this->assertSame([], $this->cambios);

        $this->conSesion([155], 't')->get('/sedes_consulta')->assertOk()->assertSee('SEDE CATORCE')->assertSee('Habilitar para operar');
        $this->conSesion([155], 't')->post('/sedes_consulta_cambiar', ['solo_consulta' => ''] + $datos)->assertRedirect();
        $this->assertSame([], $this->cambios, 'Sin decir cómo queda la sede no se cambia');
        $this->conSesion([155], 't')->post('/sedes_consulta_cambiar', $datos)->assertRedirect();
        $this->assertSame([[18, 25, false, 'Entregar un artículo']], $this->cambios);
    }

    public function test_el_informe_de_bajas_solo_consulta_las_sedes_de_la_sesion(): void
    {
        $this->conSesion([], 't')->get('/informe_bajas')->assertDontSee('1234');
        $this->assertSame([], $this->consultas);

        $rango = 'desde=2026-12-01&hasta=2026-12-21';
        $this->conSesion([154], 'f')->get('/informe_bajas?'.$rango.'&sede=99')->assertOk()->assertSee('1234')->assertSee('Dañado <b>vitrina</b>')->assertSee('$ 100.000');
        $this->conSesion([154], 'f')->get('/informe_bajas?'.$rango.'&sede=14')->assertOk();
        $this->conSesion([154], 'f')->get('/informe_bajas_exportar?'.$rango.'&sede=todas')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="bajas_2026-12-01_2026-12-21.xlsx"');
        $this->assertSame([[[13], '2026-12-01', '2026-12-21'], [[14], '2026-12-01', '2026-12-21'], [[13, 14], '2026-12-01', '2026-12-21']], $this->consultas);
    }

    /** @param  list<int>  $permisos */
    private function conSesion(array $permisos, string $admin): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => $admin, 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'SEDE TRECE', 14 => 'SEDE CATORCE'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
