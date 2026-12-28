<?php

namespace Tests\Feature\Imprimibles;

use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\MesesContratoService;
use App\Services\Imprimibles\TiquetesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use stdClass;
use Tests\TestCase;

/**
 * Tiquetes POS (docs/modulos/2-impresiones.md): permiso operativo, negocio del comprobante, avisos que quedan para
 * la pantalla siguiente y el texto que el informe diario deja antes del tiquete. El HTML y el SQL se comparan contra
 * CodeIgniter en tests/Paridad/casos/2-impresiones.php.
 */
class TiquetesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_tiquetes_'.bin2hex(random_bytes(4));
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

    public function test_exigen_un_permiso_operativo(): void
    {
        $this->conSesion([84])->get('/facturaPOS?idFactura=1')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([131])->get('/facturaPOS')->assertOk()->assertContent('');
    }

    public function test_factura_inexistente_deja_el_aviso_y_responde_vacio(): void
    {
        $falso = $this->falso();
        $this->conSesion([3], ['negocios' => [14 => 'OTRO']])->get('/facturaPOS?idFactura=9&tipo=VENTA')->assertOk()->assertContent('');
        $this->assertSame([[13, 14]], $falso->negociosConsultados);
        $this->assertStringContainsString('No se encuentran registros.', $this->archivoSesion());
    }

    public function test_comprobante_usa_el_negocio_pedido_solo_si_esta_permitido(): void
    {
        $falso = $this->falso();
        $this->conSesion([3], ['negocios' => [14 => 'OTRO']])->get('/comprobantePOS?idTipo=5&tipo=PRORROGA&tico=1&n=14')->assertOk();
        $this->conSesion([3])->get('/comprobantePOS?idTipo=5&tipo=PRORROGA&tico=1&n=14')->assertOk();
        $this->assertSame([14, 13], $falso->negociosProrroga);
        $this->conSesion([3])->get('/comprobantePOS?idTipo=5x&tipo=PRORROGA')->assertOk()->assertContent('No se encuentran registros.');
    }

    public function test_el_comprobante_de_una_renovacion_dice_como_se_pago_solo_en_el_diseno_nuevo(): void
    {
        $this->app->instance(TiquetesService::class, new class(app(DescuentoGraciaService::class), app(MesesContratoService::class)) extends TiquetesService
        {
            public function prorroga(mixed $llave, mixed $tipoCompra, int $negocio): ?stdClass
            {
                return (object) ['negocio' => 'NEGOCIO', 'comprobante' => $llave, 'fecha' => '2026-12-23', 'valor' => '500000'];
            }

            public function detallesProrroga(mixed $llave, mixed $tipoCompra, int $negocio): array
            {
                return [(object) ['compra' => '1', 'numero' => '2', 'meses' => '5', 'valor' => '500000', 'hasta' => '2026-12-30', 'vence' => '2027-04-30']];
            }

            public function pagoRenovacion(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): ?array
            {
                return ['descuento' => 0.0, 'efectivo' => 300000.0, 'banco' => 200000.0, 'contratos' => []];
            }

            public function adelantos(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): array
            {
                return [(object) ['numero' => '1', 'meses' => '2', 'valor' => '200000']];
            }

            public function salidasRemate(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): array
            {
                return [(object) ['numero' => '1', 'pendientes' => '3', 'habiles' => '3', 'remate_desde' => '23/04/2027']];
            }
        });
        $ruta = '/comprobantePOS?idTipo=5&tipo=PRORROGA&tico=3';
        $this->conSesion([3])->get($ruta)->assertOk()->assertDontSee('Efectivo:')
            ->assertSeeInOrder(['SALIÓ DE REMATE', 'debe 3 meses', 'Meses hábiles: 3', 'puede volver a remate desde el 23/04/2027'])
            ->assertSee('Contrato 1: 2 meses ($200.000)', false)->assertSee('Los meses adelantados no se devuelven.');
        $this->conSesion([3])->withUnencryptedCookie('wc_interfaz', 'nueva')->get($ruta)->assertOk()
            ->assertSee('Efectivo: $300.000')->assertSee('Banco: $200.000');
    }

    public function test_diario_con_venta_sin_lineas_antepone_el_aviso_y_deja_comprobante_impreso(): void
    {
        $this->falso();
        $this->conSesion([3])->get('/comprobante_ventas?fechaFacturas=2026-12-17&tipoFacturas=&estadoFacturas=T')->assertOk()
            ->assertSee('Sin Datos para Imprimir', false)
            ->assertSeeInOrder(['Sin Datos para Imprimir', '<!DOCTYPE html>'], false);
        $this->assertStringContainsString('Comprobante impreso.', $this->archivoSesion());
        $this->conSesion([3])->get('/comprobante_ventas?fechaFacturas=2026-12-17&estadoFacturas=F')->assertOk()
            ->assertContent('Estado anulados genera sumas en cero.');
    }

    private function falso(): TiquetesService
    {
        $falso = new class(app(DescuentoGraciaService::class), app(MesesContratoService::class)) extends TiquetesService
        {
            /** @var list<list<int>> */
            public array $negociosConsultados = [];

            /** @var list<int> */
            public array $negociosProrroga = [];

            public function factura(mixed $idFactura, ?array $negocios): ?stdClass
            {
                $this->negociosConsultados[] = $negocios;

                return null;
            }

            public function prorroga(mixed $llave, mixed $tipoCompra, int $negocio): ?stdClass
            {
                $this->negociosProrroga[] = $negocio;

                return null;
            }

            public function resolucionesDelDia(mixed $fecha, int $negocio, mixed $tipoResolucion, mixed $estado): array
            {
                return [(object) ['id' => '7', 'resolucion' => '187', 'minima' => '1', 'maxima' => '2', 'registros' => '2', 'anulados' => '0',
                    'fecha' => '2026-12-17 10:00:00', 'rt' => 'V']];
            }

            public function sumaAgrupadaDelDia(mixed $fecha, mixed $resolucion, mixed $estado): array
            {
                return [];
            }

            public function negocio(int $negocio): ?stdClass
            {
                return (object) ['negocio' => 'NEGOCIO', 'propietario' => 'DUEÑO', 'nit' => '900', 'pie_comercial' => 'Gracias'];
            }
        };
        $this->app->instance(TiquetesService::class, $falso);

        return $falso;
    }

    private function archivoSesion(): string
    {
        return (string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32));
    }

    /**
     * @param  list<int>  $permisos
     * @param  array<string, mixed>  $extra
     */
    private function conSesion(array $permisos, array $extra = []): static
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
        ] + $extra;
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
