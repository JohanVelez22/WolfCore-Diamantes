<?php

namespace Tests\Feature\Imprimibles;

use App\Services\Imprimibles\DuplicadosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use stdClass;
use Tests\TestCase;

/**
 * Duplicados (docs/modulos/2-impresiones.md): permiso 48 en la pantalla y en las dos consultas AJAX, y la forma de
 * las respuestas. El SQL y el HTML completo se comparan contra CodeIgniter en tests/Paridad/casos/2-impresiones.php.
 */
class DuplicadosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_duplicados_'.bin2hex(random_bytes(4));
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
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_pantalla_y_consultas_exigen_el_permiso_48(): void
    {
        $this->conSesion([37])->get('/duplicados')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([37])->post('/consultar_operacion_duplicado', ['csrf_diamond' => 'ficha', 'codigo' => '1', 'tipo' => '1', 'clase' => 'compra'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertForbidden();
        $this->conSesion([37])->post('/generar_duplicado', ['csrf_diamond' => 'ficha', 'operacionTipo' => '1', 'duplicadoNumero' => '1'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertForbidden();
    }

    public function test_pantalla_muestra_tipos_mayores_solo_con_el_permiso_5(): void
    {
        $this->falso();
        $this->conSesion([48])->get('/duplicados')->assertOk()
            ->assertSee('<option value="188">PE01 123</option>', false)
            ->assertDontSee('Con Restricción Mayor');
        $this->conSesion([48, 5])->get('/duplicados')->assertOk()
            ->assertSee('Con Restricción Vehiculo');
    }

    public function test_consulta_responde_la_operacion_o_la_alerta(): void
    {
        $this->falso();
        $this->conSesion([48])->post('/consultar_operacion_duplicado', ['csrf_diamond' => 'ficha', 'codigo' => '7', 'tipo' => '-3', 'clase' => 'retroventa'])
            ->assertOk()->assertExactJson(['operacionFecha' => '2026-12-01', 'operacionID' => '55', 'operacionValor' => '1000.00',
                'operacionClase' => 'RETROVENTA MAYOR VENCIDA', 'operacionEstado' => 't']);
        $this->conSesion([48])->post('/consultar_operacion_duplicado', ['csrf_diamond' => 'ficha', 'codigo' => '8', 'tipo' => '3', 'clase' => 'renovacion'])
            ->assertOk()->assertJsonPath('key', 'k8')->assertJsonPath('operacionClase', 'PRORROGA MAYOR');
        $this->conSesion([48])->post('/consultar_operacion_duplicado', ['csrf_diamond' => 'ficha', 'codigo' => '9', 'tipo' => '1', 'clase' => 'abono'])
            ->assertOk()->assertSee('no_existe_operacion();', false);
        $this->conSesion([48])->post('/consultar_operacion_duplicado', ['csrf_diamond' => 'ficha', 'tipo' => '1', 'clase' => 'compra'])
            ->assertOk()->assertSee('error_datos();', false);
    }

    public function test_generar_cae_al_caso_siguiente_en_el_contrato_normal(): void
    {
        $falso = $this->falso();
        $this->conSesion([48])->post('/generar_duplicado', ['csrf_diamond' => 'ficha', 'operacionTipo' => '1', 'duplicadoNumero' => '5'])
            ->assertOk()->assertExactJson(['tipo' => 'contrato', 'idCompra' => '1-5']);
        $this->conSesion([48])->post('/generar_duplicado', ['csrf_diamond' => 'ficha', 'operacionTipo' => '5', 'duplicadoNumero' => '6'])
            ->assertOk()->assertExactJson(['tipo' => 'error']);
        $this->assertSame([['6', '-1']], $falso->movimientos);
        $this->conSesion([48])->get('/generar_duplicado')->assertOk()->assertContent('');
    }

    private function falso(): DuplicadosService
    {
        $falso = new class extends DuplicadosService
        {
            /** @var list<array{0: mixed, 1: string}> */
            public array $movimientos = [];

            public function resoluciones(int $negocio): ?array
            {
                return [0 => 'Seleccione Resolución', 188 => 'PE01 123'];
            }

            public function retiro(mixed $numero, int $negocio, mixed $tipo): ?stdClass
            {
                return $tipo === 3 ? (object) ['id' => '55', 'fecha' => '2026-12-01', 'valor' => '1000.00', 'estado' => 't'] : null;
            }

            public function prorroga(mixed $numero, int $negocio, mixed $tipo): ?stdClass
            {
                return (object) ['id' => '80', 'fecha' => '2026-12-02', 'valor' => '9000.00', 'estado' => 't', 'prorroga_key' => 'k'.$numero];
            }

            public function abono(mixed $numero, int $negocio, mixed $tipo): ?stdClass
            {
                return null;
            }

            public function idCompra(mixed $numero, string $tipo, int $negocio): ?string
            {
                return $tipo.'-'.$numero;
            }

            public function idMovimiento(mixed $numero, string $tipo, int $negocio): ?string
            {
                $this->movimientos[] = [$numero, $tipo];

                return null;
            }
        };
        $this->app->instance(DuplicadosService::class, $falso);

        return $falso;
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

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
