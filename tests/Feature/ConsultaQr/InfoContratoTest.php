<?php

namespace Tests\Feature\ConsultaQr;

use App\Services\ConsultaQr\VistaClienteService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Qr\Metodos;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Consulta pública del contrato por QR (docs/modulos/2-impresiones.md): firma del QR, límite de cédulas erradas
 * y valor de retiro. El HTML completo y las redirecciones se comparan en tests/Paridad/casos/2-impresiones.php.
 */
class InfoContratoTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_qr_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'wolfcore.qr.llave' => 'llave-de-prueba',
            'wolfcore.qr.firma_desde' => '',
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

    public function test_el_qr_se_desencripta_y_su_firma_se_verifica(): void
    {
        $qr = Metodos::encriptar('CompraId=5');
        $get = Metodos::desencriptar('/consulta_vista_cliente?'.$qr);

        $this->assertSame('5', $get['CompraId']);
        $this->assertTrue(Metodos::estadoFirma($get));
        $this->assertFalse(Metodos::estadoFirma(['CompraId' => '6', 'f' => $get['f']]));
        $this->assertNull(Metodos::estadoFirma(['CompraId' => '5']));
        config(['wolfcore.qr.llave' => '']);
        $this->assertFalse(Metodos::estadoFirma($get));
    }

    public function test_solo_un_qr_bien_firmado_deja_la_compra_en_la_sesion(): void
    {
        $this->falso();
        $malo = base64_encode('semillada=7089&di=456&CompraId=5&f=0000000000000000semilla');
        $this->get('/consulta_vista_cliente?'.$malo)->assertOk()->assertSee('assets/img/D01/2.png', false);
        $this->get('/consulta_vista_cliente?'.Metodos::encriptar('CompraId=5'))->assertOk()
            ->assertSee('assets/img/D14/2.png', false)
            ->assertSee('action="http://wolfcore.test/consulta_vista_cedula"', false);
    }

    public function test_cinco_cedulas_erradas_bloquean_la_consulta(): void
    {
        $falso = $this->falso();
        for ($i = 0; $i < 5; $i++) {
            $this->enviarCedula('1')->assertOk()->assertSee('¡No hay resultado!');
        }
        $this->enviarCedula('15907975')->assertOk()->assertSee('Demasiados intentos. Intente de nuevo en 15 minutos.');
        $this->assertSame(5, $falso->consultas);
    }

    public function test_cedula_correcta_muestra_el_valor_de_retiro_a_la_fecha_de_trabajo(): void
    {
        $this->falso();
        // 2026-10-15 a 2026-12-20 (fecha de trabajo - 1 día): 2 meses y algo, cuenta 3; 3 x 5.000 - 5.000 pagados + 100.000
        $this->enviarCedula('15907975')->assertOk()
            ->assertSee('value="110,000"', false)
            ->assertSee('value="100,000"', false)
            ->assertSee('value="5"', false)
            ->assertSee('N° Factura 77', false)
            ->assertSee('wa.me/3103702153', false);
    }

    private function enviarCedula(string $cedula): TestResponse
    {
        $datos = ['__ci_last_regenerate' => time(), 'compra_id' => 5, 'fechaUsuario' => '2026-12-21'];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha'])
            ->post('/consulta_vista_cedula', ['csrf_diamond' => 'ficha', 'Cedula' => $cedula]);
    }

    private function falso(): VistaClienteService
    {
        $falso = new class extends VistaClienteService
        {
            public int $consultas = 0;

            public function infoBasica(int $compraId, mixed $cedula): array
            {
                $this->consultas++;

                return $cedula !== '15907975' ? [] : [(object) ['f_compra' => '2026-10-15', 'f_vencimiento' => '2026-11-15', 'valor_contrato' => '100000.00',
                    'porcentaje_compra' => '0.05', 'compra_plazo' => '1', 'compra_valpro' => '5000.00', 'id_compra' => '900', 'tipo_compra' => '1',
                    'estado_compra' => 'VIGENTE']];
            }

            public function articulos(int $compraId): array
            {
                return [(object) ['subgrupo' => 'ANILLO', 'descripcion' => 'ORO 18K', 'peso' => '2.5', 'valor' => '100000.00']];
            }

            public function prorrogasFacturadas(int $compraId): array
            {
                return [(object) ['factura_factura' => '77', 'prorroga_fecha' => '2026-11-15', 'prorroga_valor' => '5000.00', 'prorroga_meses' => '1']];
            }

            public function negocioGlobus(?int $compraId): ?string
            {
                return $compraId === null ? null : 'D14';
            }
        };
        $this->app->instance(VistaClienteService::class, $falso);

        return $falso;
    }
}
