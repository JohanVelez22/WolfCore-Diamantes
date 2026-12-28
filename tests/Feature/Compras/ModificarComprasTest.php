<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ModificarComprasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use PDOException;
use stdClass;
use Tests\TestCase;

/**
 * Modificar compras y Corregir datos (docs/modulos/4-modificar-compras.md): el rechazo de dipei.fn_compra_modificar
 * vuelve a la pantalla del tipo con su aviso, la compra directa modificada vuelve con aviso de éxito y la corrección de
 * datos solo atiende peticiones AJAX de usuarios con el permiso del tipo. Pantallas, modificaciones y correcciones reales
 * se comparan contra CodeIgniter en tests/Paridad/casos/4-modificar-compras.php.
 */
class ModificarComprasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_modificar_'.bin2hex(random_bytes(4));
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

    public function test_rechazo_de_la_base_vuelve_a_la_pantalla_con_su_aviso(): void
    {
        $this->falso(new QueryException('pgsql', 'SELECT dipei.fn_compra_modificar(?)', [], new PDOException("ERROR:  DL: La compra ya fue renovada.\nCONTEXT: x")));
        $this->conSesion(46)->post('/actualizar_compras', $this->almacen())
            ->assertStatus(303)->assertRedirect('http://wolfcore.test/modificar_compras_almacen');
        $this->assertSame('La compra ya fue renovada. No se registró ningún cambio.', $this->flash('error'));
    }

    public function test_compra_directa_modificada_vuelve_con_aviso_de_exito(): void
    {
        $modificar = $this->falso(77);
        $this->conSesion(46)->post('/actualizar_compras', $this->almacen())
            ->assertStatus(303)->assertRedirect('http://wolfcore.test/modificar_compras_almacen');
        $this->assertSame('Compra modificada.', $this->flash('ok'));
        $this->assertSame(['1234', '13', '25', '166', '2026-12-21', '0', '450000', '0', 'ajuste', null, '305', '1'], $modificar->parametros);
    }

    /** Un contrato (tipo 1) enviado desde la pantalla de compra directa se rechaza: manda el tipo guardado (WCD-SEC-016). */
    public function test_el_tipo_del_formulario_debe_ser_el_guardado(): void
    {
        $modificar = $this->falso(77);
        foreach (['1235', '99', 'x'] as $compra) {
            $this->conSesion(46)->post('/actualizar_compras', ['idCompra' => $compra] + $this->almacen())->assertRedirect('http://wolfcore.test/modificar_compras_almacen');
            $this->assertSame('La compra no es del tipo de esta pantalla. No se registró ningún cambio.', $this->flash('error'));
        }
        $this->assertSame([], $modificar->parametros);
    }

    public function test_consultar_para_modificar_exige_el_permiso_del_tipo(): void
    {
        $this->falso(77);
        $this->conSesion(46)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/compras/C_ModificarCompras/consultarCompras', ['csrf_diamond' => 'ficha', 'compra' => '1', 'tipo' => '1'])
            ->assertStatus(403)->assertExactJson(['error' => 'Sin permiso']);
    }

    public function test_corregir_datos_sin_ajax_no_existe(): void
    {
        $this->falso(77);
        $this->conSesion(43)->post('/modificar_compras_datos', ['csrf_diamond' => 'ficha', 'compra' => '1234', 'tipo' => '1'])->assertNotFound();
    }

    public function test_corregir_datos_sin_el_permiso_del_tipo_responde_sin_permiso(): void
    {
        $this->falso(77);
        $this->conSesion(43)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/modificar_compras_datos', ['csrf_diamond' => 'ficha', 'compra' => '1234', 'tipo' => '4'])
            ->assertStatus(403)->assertExactJson(['error' => 'Sin permiso']);
    }

    /** @return array<string, string> */
    private function almacen(): array
    {
        return ['csrf_diamond' => 'ficha', 'idCompra' => '1234', 'tipo_compra' => '2', 'Avaluador_Articulo' => '166',
            'Fecha_Compra' => '2026-12-21', 'Valor_Compra' => '450,000', 'Observacion_Modifiacion' => 'ajuste',
            'cantidadDetalles' => '1', 'inactivarDetalles1' => '1', 'TotalFilas' => '0'];
    }

    private function falso(int|QueryException $resultado): ModificarComprasService
    {
        $modificar = new class($resultado) extends ModificarComprasService
        {
            /** @var list<?string> */
            public array $parametros = [];

            public function __construct(private int|QueryException $resultado) {}

            public function modificar(array $parametros, ?array $articulos, mixed $tipoCompra, mixed $idCompra): int|string
            {
                $this->parametros = $parametros;
                if ($this->resultado instanceof QueryException) {
                    throw $this->resultado;
                }

                return $this->resultado;
            }

            public function tipo(mixed $idCompra, mixed $negocio): ?int
            {
                return [1234 => 2, 1235 => 1][$idCompra] ?? null;
            }

            public function valorMinimoAdmin(mixed $idCompra): ?stdClass
            {
                return null;
            }
        };
        $this->app->instance(ModificarComprasService::class, $modificar);

        return $modificar;
    }

    private function flash(string $clave): mixed
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32)));

        return $datos[$clave] ?? null;
    }

    private function conSesion(int $permiso): static
    {
        $control = str_repeat('0', 140);
        $control[$permiso - 1] = '1';
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'negocioPer' => '305', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
