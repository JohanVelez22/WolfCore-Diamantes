<?php

namespace Tests\Feature\Informes;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Vencidos › Imprimir vencidos e Informes › Facturación (docs/modulos/1-imprimir-vencidos-facturas.md): permiso de
 * cada pantalla y a dónde envían. El HTML completo se compara contra CodeIgniter en
 * tests/Paridad/casos/1-imprimir-vencidos-facturas.php.
 */
class ImprimirVencidosFacturasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_imprimir_'.bin2hex(random_bytes(4));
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

    public function test_imprimir_vencidos_exige_el_permiso_37_y_envia_a_codeigniter(): void
    {
        $this->conSesion([69])->get('/imprimir_vencidos')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([37])->get('/imprimir_vencidos')->assertOk()
            ->assertSee('Imprimir Compras Vencidas Vigentes')
            ->assertSee('action="http://wolfcore.test/guardar_retroventa_vencida_auto"', false)
            ->assertSee('name="tipoVencidos" value="1"', false)
            ->assertSee('name="ruta" value="consulta_compras"', false)
            ->assertSee('value="2026-12-21"', false);
    }

    public function test_facturas_exige_el_permiso_69_y_abre_zeta_y_ventas(): void
    {
        $this->conSesion([37])->get('/facturas')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([69])->get('/facturas')->assertOk()
            ->assertSee('Informe de Facturas')
            ->assertSee('http://wolfcore.test/zeta?fechaFacturas=', false)
            ->assertSee('http://wolfcore.test/comprobante_ventas?fechaFacturas=', false);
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
