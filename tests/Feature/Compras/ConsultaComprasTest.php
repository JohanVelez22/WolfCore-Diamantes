<?php

namespace Tests\Feature\Compras;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Consultas › Compras (docs/modulos/1-consulta-compras.md): permiso por pantalla y lo que la página arma con los
 * parámetros de la URL. El HTML completo se compara contra CodeIgniter en tests/Paridad/casos/1-consulta-compras.php.
 */
class ConsultaComprasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_consulta_'.bin2hex(random_bytes(4));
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

    public function test_cada_pantalla_exige_su_permiso(): void
    {
        $this->conSesion([52])->get('/consulta_compras_mayores')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([56])->get('/consulta_compras_almacen_mayores')->assertOk()
            ->assertSee('Consulta de Compras Almacén Mayores')
            ->assertSee('consultaCompras.js', false);
    }

    public function test_numero_de_la_url_va_escapado(): void
    {
        $this->conSesion([55])->get('/consulta_compras_almacen?numero='.rawurlencode('"><b>x'))->assertOk()
            ->assertSee('id="compraCompraQr" value="&quot;&gt;&lt;b&gt;x"', false);
    }

    public function test_print_solo_abre_contratos_y_factura_codifica_los_parametros(): void
    {
        $this->conSesion([52])->get('/consulta_compras?print=contrato&idCompra=12')->assertOk()
            ->assertSee('window.open("contrato?idCompra=12"', false);
        $this->conSesion([52])->get('/consulta_compras?print=otra&idCompra=12')->assertOk()
            ->assertDontSee('window.open("otra', false)
            ->assertSee("Codigo.ajaxCodigo('12'", false);
        $this->conSesion([52])->get('/consulta_compras?clase=factura&idFactura='.rawurlencode('5&x').'&tipo=VENTA')->assertOk()
            ->assertSee('http://wolfcore.test/facturaPOS?idFactura=5%26x&tipo=VENTA', false);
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
