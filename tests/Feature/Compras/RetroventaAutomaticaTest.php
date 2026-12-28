<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\RetroventasService;
use App\Services\Imprimibles\TiquetesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use stdClass;
use Tests\TestCase;

/**
 * Retiro automático de vencidos (docs/modulos/4-retroventa-automatica.md): sin retiros marcados vuelve a Imprimir
 * vencidos sin tocar la base, los ids marcados llegan a la función en el orden del formulario y el arreglo de facturas
 * que devuelve ("[0:n]={...}") se imprime factura por factura; sin el permiso 37 no entra. Las escrituras reales se
 * comparan contra CodeIgniter en tests/Paridad/casos/4-retroventa-automatica.php.
 */
class RetroventaAutomaticaTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_auto_'.bin2hex(random_bytes(4));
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

    public function test_sin_retiros_marcados_vuelve_sin_tocar_la_base(): void
    {
        $retroventas = $this->falsos();
        $this->guardar([])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/imprimir_vencidos?respuesta=0');
        $this->assertSame([], $retroventas->listas);
    }

    public function test_retiros_marcados_imprimen_cada_factura_devuelta(): void
    {
        $retroventas = $this->falsos();
        $this->guardar(['idRetiro2' => '55', 'idRetiro1' => '44'])->assertOk()
            ->assertSeeInOrder(['Factura de Venta No.', 'SV-101', 'Factura de Venta No.', 'SV-102'], false);
        $this->assertSame(['55,44'], $retroventas->listas);
    }

    public function test_un_retiro_que_la_base_rechaza_vuelve_con_su_motivo(): void
    {
        $this->falsos()->rechazo = 'ERROR:  DL: Uno de los retiros no es de esta sede. Vuelva a buscarlos.';
        $this->guardar(['idRetiro1' => '44'])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/imprimir_vencidos');
        $sesion = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32)));
        $this->assertSame('Uno de los retiros no es de esta sede. Vuelva a buscarlos. No se registró ningún cambio.', $sesion['error'] ?? null);
    }

    public function test_sin_permiso_37_no_entra(): void
    {
        $retroventas = $this->falsos();
        $this->guardar(['idRetiro1' => '44'], '31')->assertOk()->assertHeader('Refresh');
        $this->assertSame([], $retroventas->listas);
    }

    /** @param  array<string, string>  $retiros */
    private function guardar(array $retiros, string $permiso = '37'): TestResponse
    {
        $control = str_repeat('0', 140);
        $control[(int) $permiso - 1] = '1';
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha'])
            ->post('/guardar_retroventa_vencida_auto', ['csrf_diamond' => 'ficha'] + $retiros + ['fechaVencidos' => '2026-12-21', 'tiposVencidos' => '1']);
    }

    private function falsos(): RetroventasService
    {
        $retroventas = new class extends RetroventasService
        {
            /** @var list<string> */
            public array $listas = [];

            public ?string $rechazo = null;

            public function vencidosAutomatica(string $retiros, mixed $negocio, mixed $usuario, mixed $fecha, string $iva): ?string
            {
                $this->listas[] = $retiros;
                if ($this->rechazo !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_retiro_vencidos_tico1(...)', [], new PDOException($this->rechazo));
                }

                return '[0:1]={101,102}';
            }
        };
        $this->app->instance(RetroventasService::class, $retroventas);
        $this->app->instance(TiquetesService::class, new class extends TiquetesService
        {
            public function __construct() {}

            public function factura(mixed $idFactura, ?array $negocios): ?stdClass
            {
                return (object) ['negocio' => 'PUNTO', 'propietario' => 'P', 'nit' => '1', 'direccion' => 'D', 'prefijo' => 'SV', 'factura' => (string) $idFactura,
                    'fecha' => '2026-12-21', 'documento' => '1', 'persona' => 'C', 'tipo_pago' => 'EFECTIVO', 'regimen' => 'R', 'resolucion' => 'X',
                    'res_fecha' => '2026-01-01', 'resolucion_fecha_fin' => '2027-01-01', 'inicio' => '1', 'fin' => '9', 'resolucion_tipo' => 'S',
                    'pie_legal_gravados' => '', 'pie_legal_no_gravados' => '', 'pie_comercial' => ''];
            }

            public function detallesFactura(mixed $idFactura): array
            {
                return [(object) ['cod_compra' => '7', 'detalle_factura_descripcion' => 'ORO', 'detalle_factura_meses' => '3', 'detalle_factura_valor' => '300000', 'detalle_factura_iva' => '0']];
            }
        });

        return $retroventas;
    }
}
