<?php

namespace Tests\Feature;

use App\Services\Informes\BajasService;
use App\Services\Parametrizacion\DiasAtrasService;
use App\Services\Parametrizacion\SedesConsultaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pantallas Sedes en Consulta (R-004), informe de bajas (R-009) y Días hacia Atrás (R-057), docs/modulos/7-reglas-caja-bajas-permisos.md: quién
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

    public function test_dias_atras_exige_permiso_156_y_ser_administrador(): void
    {
        $dias = $this->diasAtras('2026-12-18');
        $datos = ['csrf_diamond' => 'ficha', 'para' => 'sede', 'negocio' => '13', 'usuario' => '25', 'dias' => '7', 'vence' => '2026-12-28', 'motivo' => 'Una semana sin internet'];
        $this->conSesion([156], 'f')->get('/dias_atras')->assertDontSee('Ampliar los días');
        $this->conSesion([156], 'f')->post('/dias_atras_ampliar', $datos);
        $this->conSesion([], 't')->post('/dias_atras_ampliar', $datos);
        $this->conSesion([156], 'f')->post('/dias_atras_quitar', ['csrf_diamond' => 'ficha', 'ampliacion' => '4']);
        $this->assertSame([], $dias->cambios);

        $this->conSesion([156], 't')->get('/dias_atras')->assertOk()->assertSee('Lo normal: 3 días.')->assertSee('SEDE CATORCE');
        foreach ([['para' => ''], ['negocio' => ''], ['dias' => '7.5'], ['vence' => '28/12/2026']] as $malo) {
            $this->conSesion([156], 't')->post('/dias_atras_ampliar', $malo + $datos)->assertRedirect();
        }
        $this->assertSame([], $dias->cambios, 'Con un dato incompleto no se amplía');
        $this->conSesion([156], 't')->post('/dias_atras_ampliar', $datos)->assertRedirect();
        $this->conSesion([156], 't')->post('/dias_atras_ampliar', ['para' => 'todas'] + $datos)->assertRedirect();
        $this->conSesion([156], 't')->post('/dias_atras_quitar', ['csrf_diamond' => 'ficha', 'ampliacion' => '4'])->assertRedirect();
        $this->assertSame([[25, null, 13, 7, '2026-12-28', 'Una semana sin internet'], [25, null, null, 7, '2026-12-28', 'Una semana sin internet'], [25, 4]], $dias->cambios);
    }

    public function test_la_sesion_abierta_toma_la_fecha_minima_de_la_base_en_cada_peticion(): void
    {
        $this->diasAtras('2026-12-18');
        $this->conSesion([156], 't')->get('/dias_atras')->assertOk();
        $this->assertSame(['2026-12-18', '2026-12-21'], $this->fechasSesion());

        $this->diasAtras('2026-12-23');
        $this->conSesion([156], 't')->get('/dias_atras')->assertOk();
        $this->assertSame(['2026-12-23', date('Y-m-d')], $this->fechasSesion(), 'La fecha de trabajo que quedó por fuera vuelve a hoy');
    }

    /** @return array{0: string, 1: string} fechaMin y fechaUsuario guardadas en la sesión */
    private function fechasSesion(): array
    {
        $sesion = (array) SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32)));

        return [$sesion['fechaMin'], $sesion['fechaUsuario']];
    }

    /** Regla activa con $minima como fecha más antigua; anota los cambios que pide la pantalla. */
    private function diasAtras(string $minima): DiasAtrasService
    {
        $servicio = new class($minima) extends DiasAtrasService
        {
            /** @var list<list<int|string|null>> */
            public array $cambios = [];

            public function __construct(private string $minima) {}

            public function maximo(): ?int
            {
                return 3;
            }

            public function fechaMinima(int $usuario, int $negocio): ?string
            {
                return $this->minima;
            }

            public function ampliaciones(int $limite = 50): array
            {
                return [];
            }

            public function personas(): array
            {
                return [];
            }

            public function ampliar(int $administrador, ?int $usuario, ?int $negocio, int $dias, string $vence, string $motivo): void
            {
                $this->cambios[] = [$administrador, $usuario, $negocio, $dias, $vence, $motivo];
            }

            public function quitar(int $administrador, int $ampliacion): void
            {
                $this->cambios[] = [$administrador, $ampliacion];
            }
        };
        $this->app->instance(DiasAtrasService::class, $servicio);

        return $servicio;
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
