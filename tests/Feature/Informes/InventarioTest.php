<?php

namespace Tests\Feature\Informes;

use App\Services\Informes\InventarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Informes › Inventario (docs/modulos/1-inventario.md) sin base de datos: validaciones, avisos, permisos por tipo
 * y parámetros que recibe cada consulta. Las consultas y el HTML se comparan contra CodeIgniter en
 * tests/Paridad/casos/1-inventario.php.
 */
class InventarioTest extends TestCase
{
    private string $carpeta;

    private string $token;

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $llamadas = [];

    /** @var list<\stdClass> */
    private array $filas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_inventario_'.bin2hex(random_bytes(4));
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
        $filas = &$this->filas;
        $this->app->instance(InventarioService::class, new class($llamadas, $filas) extends InventarioService
        {
            public function __construct(private array &$llamadas, private array &$filas) {}

            public function grupos(): array
            {
                return ['' => 'Seleccione el Grupo', 1 => 'ELECTRODOMESTICOS'];
            }

            public function negociosInformeGlobal(): array
            {
                return [(object) ['negocio_globus' => '01', 'nombre' => 'CENTRO']];
            }

            public function detallado(array $p, int|string|null $tipoInventario): array
            {
                $this->llamadas[] = ['detallado', [$p, $tipoInventario]];

                return $this->filas;
            }

            public function vehiculos(array $p): array
            {
                $this->llamadas[] = ['vehiculos', [$p]];

                return [];
            }

            public function inventariosCerrados(int|string $negocioId): array
            {
                $this->llamadas[] = ['inventariosCerrados', [$negocioId]];

                return [(object) ['idInventario' => '2', 'fechaIncio' => '2026-12-01 08:00:00', 'fechaCierre' => '2026-12-02 18:00:00']];
            }

            public function contratosInventario(string $inventarioId, int|string $negocioId): array
            {
                $this->llamadas[] = ['contratosInventario', [$inventarioId, $negocioId]];

                return $this->filas;
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_formulario_de_almacen_muestra_el_aviso_en_la_pagina_y_no_en_ventana(): void
    {
        $this->conSesion([63], ['error' => 'El precio menor no es válido.'])->get('/inventario_directa')->assertOk()
            ->assertSee('<div class="alert alert-danger" role="alert">', false)
            ->assertDontSee('swal("Error"', false);
    }

    public function test_sin_datos_obligatorios_vuelve_a_operaciones_diarias(): void
    {
        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '1'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/operaciones_diarias');
        $this->assertSame([], $this->llamadas);
    }

    public function test_tipo_invalido_o_sin_su_permiso_no_consulta(): void
    {
        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '9', 'opcionInventario' => 'oro'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame('Elija un tipo de inventario válido.', $this->flash('error'));

        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '3', 'opcionInventario' => 'oro'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $this->llamadas);
    }

    public function test_rangos_dejan_aviso_y_si_estan_invertidos_vuelven(): void
    {
        $base = ['tipoInventario' => '1', 'tipoCompras' => '1', 'opcionInventario' => 'oro', 'opcionDescripcion' => '1'];
        $this->enviar([60], $base + ['grMenor' => '20', 'grMayor' => '5'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/inventario_directa');
        $this->assertSame('El gramaje menor no es válido.', $this->flash('error'));
        $this->assertSame([], $this->llamadas);

        $this->enviar([60], $base + ['prMenor' => '100', 'prMayor' => '900'])->assertOk()
            ->assertSee('swal("Error", "El precio menor no es v\u00e1lido.", "error")', false);
        $this->assertCount(1, $this->llamadas);
    }

    public function test_fecha_invalida_vuelve_al_tablero_con_aviso(): void
    {
        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '1', 'opcionInventario' => 'oro', 'opcionFechas' => '2', 'fechaLimite' => '2026-02-31'])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame('Las fechas del informe no son válidas.', $this->flash('error'));
        $this->assertSame([], $this->llamadas);
    }

    public function test_oro_por_articulo_pide_sus_subgrupos_y_el_rango_de_gramos(): void
    {
        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '1', 'opcionInventario' => 'oro', 'opcionDescripcion' => '1',
            'opcionFechas' => '2', 'fechaLimite' => '2026-12-19', 'grMayor' => '10'])
            ->assertOk()->assertSee('Informe Inventario Detallado - Oro');

        [$metodo, [$p, $tipoInventario]] = $this->llamadas[0];
        $this->assertSame('detallado', $metodo);
        $this->assertSame('1', $tipoInventario);
        $this->assertSame([5, 6, 46, 47, 48, 49, 50, 51, 52], $p['subgrupoCompras']);
        $this->assertSame(['13', 1, '2026-12-19', '10', null], [$p['negocioID'], $p['tipoCompras'], $p['fechaLimite'], $p['grMayor'], $p['grMenor']]);
    }

    public function test_global_suma_todos_los_negocios_menos_en_vehiculos(): void
    {
        $this->enviar([60], ['tipoInventario' => '1', 'tipoCompras' => '1', 'opcionInventario' => 'todo', 'informeGlobal' => '3'])
            ->assertOk()->assertSee('Inventario Compras Vigentes Global')->assertSee('01-CENTRO');
        $this->assertSame('', $this->llamadas[0][1][0]['negocioID']);

        $this->enviar([62], ['tipoInventario' => '1', 'tipoCompras' => '4', 'opcionInventario' => 'vehiculos', 'informeGlobal' => '3']);
        $this->assertSame('vehiculos', $this->llamadas[1][0]);
        $this->assertSame('13', $this->llamadas[1][1][0]['negocioID']);
    }

    public function test_acumulado_suma_por_subgrupo_y_el_por_cobrar_negativo_cuenta_cero(): void
    {
        $this->filas = [
            (object) ['negocio_globus' => '01', 'compra_compra' => '1', 'subgrupo_id' => '5', 'subgrupo_nombre' => 'ORO', 'articulos' => '1', 'valor' => '100', 'tcobrar' => '-30', 'pagado' => '10'],
            (object) ['negocio_globus' => '01', 'compra_compra' => '2', 'subgrupo_id' => '5', 'subgrupo_nombre' => 'ORO', 'articulos' => '2', 'valor' => '50', 'tcobrar' => '20', 'pagado' => '5'],
        ];
        $this->conSesion([61])->post('/inventario_acumulado', ['tipoInventario' => '1', 'tipoAcumulado' => '3', 'fechaAcumulado' => '2026-10-31', 'csrf_diamond' => $this->token])
            ->assertOk()->assertSee('Inventario Acumulado Compras Vigentes Mayores');

        [, [$p]] = $this->llamadas[0];
        $this->assertSame(['tipoCompras' => 3, 'fechaLimite' => '2026-10-31', 'opcionDescripcion' => 3], array_intersect_key($p, array_flip(['tipoCompras', 'fechaLimite', 'opcionDescripcion'])));
        $this->assertEquals([150, 3, 20, 15], [$this->filas[0]->valor, $this->filas[0]->articulos, $this->filas[0]->tcobrar, $this->filas[0]->pagado]);
    }

    /**
     * @param  list<int>  $permisos
     * @param  array<string, string>  $datos
     */
    public function test_app_movil_lista_los_inventarios_cerrados_del_negocio(): void
    {
        $this->conSesion([87])->get('/inventarios_app_movil')->assertOk()
            ->assertSee('<option value="2">Inventario 2: Fecha de inicio:2026-12-01 | Fecha de cierre: 2026-12-02</option>', false);
        $this->assertSame([['inventariosCerrados', ['13']]], $this->llamadas);

        $this->conSesion([60])->get('/inventarios_app_movil')->assertOk()->assertHeader('Refresh');
        $this->assertCount(1, $this->llamadas);
    }

    public function test_app_movil_cuenta_inventariados_y_faltantes_y_sin_inventario_responde_vacio(): void
    {
        $this->filas = [
            (object) ['compra_compra' => '101', 'tipoCompra' => 'CONTRATO', 'fecha' => '2026-12-02 10:15:30', 'estado' => 't'],
            (object) ['compra_compra' => '102', 'tipoCompra' => 'CONTRATO', 'fecha' => null, 'estado' => 'f'],
        ];
        $this->conSesion([87])->post('/informe_inventarios_app', ['inventariosCerrados' => '2', 'csrf_diamond' => $this->token])->assertOk()
            ->assertSee('<td>2026-12-02 10:15</td>', false)
            ->assertSee('<td class="font-weight-bold text-success">1</td>', false)
            ->assertSee('<td class="font-weight-bold text-danger">1</td>', false);
        $this->assertSame([['contratosInventario', ['2', '13']]], $this->llamadas);

        $this->assertSame('', $this->conSesion([87])->post('/informe_inventarios_app', ['csrf_diamond' => $this->token])->assertOk()->getContent());
        $this->assertCount(1, $this->llamadas);
    }

    private function enviar(array $permisos, array $datos): TestResponse
    {
        return $this->conSesion($permisos)->post('/inventario_detallado', $datos + ['csrf_diamond' => $this->token]);
    }

    /**
     * @param  list<int>  $permisos
     * @param  array<string, string>  $flash
     */
    private function conSesion(array $permisos, array $flash = []): static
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
        ] + $flash;
        if ($flash) {
            $datos['__ci_vars'] = array_fill_keys(array_keys($flash), 'new');
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => $this->token]);
    }

    private function flash(string $clave): mixed
    {
        $archivo = glob($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond*')[0];

        return (SesionCi::decodificar((string) file_get_contents($archivo)) ?? [])[$clave] ?? null;
    }
}
