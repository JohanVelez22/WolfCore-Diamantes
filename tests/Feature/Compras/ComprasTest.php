<?php

namespace Tests\Feature\Compras;

use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

/**
 * Contratos (docs/modulos/4-contratos.md): lo que hace guardar_compras cuando la base rechaza la operación
 * (CodeIgniter en producción, db_debug apagado: vuelve con el motivo "DL: ..." o el aviso por defecto) y los
 * valores que CodeIgniter corta con un error 500. Pantallas, precontratos y escrituras se comparan contra
 * CodeIgniter en tests/Paridad/casos/4-contratos.php.
 */
class ComprasTest extends TestCase
{
    private string $carpeta;

    private string $fotos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_compras_'.bin2hex(random_bytes(4));
        $this->fotos = $this->carpeta.'_publica';
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'wolfcore.ruta_publica_ci' => $this->fotos]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(ClientesService::class, new class extends ClientesService
        {
            public function documentoRegistrado(string $documento): bool
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        File::deleteDirectory($this->fotos);
        parent::tearDown();
    }

    public function test_motivo_de_la_base_vuelve_a_la_pantalla_con_el_aviso_y_sin_fotos(): void
    {
        $falso = $this->falso(error: 'SQLSTATE[P0001]: Raise exception: 7 ERROR:  DL: El avaluador no es del negocio.'."\nCONTEXT: PL/pgSQL function");
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/compras');
        $this->assertSame('El avaluador no es del negocio. No se registró ningún cambio.', $this->aviso());
        $this->assertSame(['cliente', 'compra'], $falso->llamadas, 'El precontrato se conserva si el contrato no se guardó');
        $this->assertDirectoryDoesNotExist($this->fotos);
    }

    public function test_error_sin_motivo_usa_el_aviso_por_defecto(): void
    {
        $this->falso(error: 'SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "fk_avaluador"');
        $this->guardar(['Avaluador_Articulo' => ''])->assertStatus(303);
        $this->assertSame('No se pudo guardar la compra. No se registró ningún cambio; intente de nuevo.', $this->aviso());
    }

    public function test_contrato_guardado_abre_la_impresion_y_crea_la_carpeta_de_fotos(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/compras?print=contrato&idCompra=990500');
        $this->assertSame(['cliente', 'compra', 'precontrato'], $falso->llamadas);
        $this->assertDirectoryExists($this->fotos.'/public/imagen/13/compras/990500');
    }

    public function test_porcentaje_con_coma_corta_como_en_codeigniter_sin_guardar(): void
    {
        // validarCompra acepta "7,5" pero sql_numero lo rechaza: CodeIgniter responde 500 y no confirma nada.
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Porcentaje_Compra' => '7,5'])->assertStatus(500);
        $this->assertSame(['cliente'], $falso->llamadas);
        $this->assertDirectoryDoesNotExist($this->fotos);
    }

    public function test_no_crea_un_tipo_de_contrato_sin_el_permiso_de_su_pantalla(): void
    {
        $falso = $this->falso(resultado: 990500);
        foreach (['2', '3', '4', '5'] as $tipo) {
            $this->guardar(['tipo_compra' => $tipo])->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        }
        $this->assertSame([], $falso->llamadas);
    }

    public function test_aviso_de_validacion_conserva_el_precontrato(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Valor_Articulo1' => '0'])->assertStatus(303);
        $this->assertSame([], $falso->llamadas);
    }

    public function test_precontrato_de_vehiculo_guarda_su_valor_y_sus_datos(): void
    {
        $falso = $this->falso();
        $this->conSesion()->post('/compras/C_Compras/compraTemporal', ['csrf_diamond' => 'ficha', 'idCliente' => '5', 'tipoCompra' => '4', 'valor' => '3,500,000',
            'artVehiculo' => [['placa' => 'ABC123', 'motor' => 'M1', 'chasis' => 'C1']]], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(3500000, $falso->precontrato['compra_valactual']);
        $this->assertSame('{"Vehiculo":[{"placa":"ABC123","motor":"M1","chasis":"C1"}]}', $falso->precontrato['deco_tmp']);
    }

    /** @param array<string, string> $cambios */
    private function guardar(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/guardar_compras', $cambios + [
            'csrf_diamond' => 'ficha', 'idCliente' => '5', 'Cedula_Cliente' => '123', 'Nombres_Cliente' => 'ana', 'Apellidos_Cliente' => 'ruiz',
            'Municipio_Cliente' => '66001', 'Fecha_Compra' => '2026-12-21', 'Numero_Compra' => '100', 'Avaluador_Articulo' => '7', 'TotalFilas' => '1',
            'Subgrupo_Articulo1' => '47', 'Detalle_Articulo1' => 'anillo', 'Peso_Articulo1' => '2', 'Precioso_Oro1' => '2', 'Valor_Articulo1' => '100.000',
            'Meses_Plazo' => '4', 'Porcentaje_Compra' => '10', 'tipo_compra' => '1', 'rutaCompras' => 'compras', 'PreContratoId' => '8',
        ]);
    }

    private function falso(?string $error = null, int|string $resultado = 'Error'): ComprasService
    {
        $falso = new class($error, $resultado) extends ComprasService
        {
            /** @var list<string> */
            public array $llamadas = [];

            /** @var array<string, mixed> */
            public array $precontrato = [];

            public function __construct(private ?string $error, private int|string $resultado) {}

            public function guardarPrecontrato(array $datos): void
            {
                $this->precontrato = $datos;
            }

            public function eliminarPrecontrato(mixed $idTemporal, mixed $tipoCompra): void
            {
                $this->llamadas[] = 'precontrato';
            }

            public function actualizarCliente(mixed $idPersona, array $datos): void
            {
                $this->llamadas[] = 'cliente';
            }

            public function guardarCompra(array $parametros, ?array $articulos, mixed $tipoCompra): int|string
            {
                $this->llamadas[] = 'compra';
                if ($this->error !== null) {
                    throw new QueryException('pgsql', 'SELECT dipei.fn_compra_nueva(...)', [], new PDOException($this->error));
                }

                return $this->resultado;
            }
        };
        $this->app->instance(ComprasService::class, $falso);

        return $falso;
    }

    private function aviso(): ?string
    {
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];

        return $datos['error'] ?? null;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[2] = '1';
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'manual' => 'f',
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
