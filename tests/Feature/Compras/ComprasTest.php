<?php

namespace Tests\Feature\Compras;

use App\Http\Middleware\EnvioUnico;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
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

    /** WCD-FIX-037: el contrato ya está guardado; un error de la carpeta no puede parecer que no se guardó. */
    public function test_si_la_carpeta_de_fotos_falla_el_contrato_se_imprime_y_se_avisa(): void
    {
        $falso = $this->falso(resultado: 990500);
        file_put_contents($this->fotos, 'un archivo donde va la carpeta');
        $this->guardar()->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/compras?print=contrato&idCompra=990500');
        $this->assertSame(['cliente', 'compra', 'precontrato'], $falso->llamadas);
        $this->assertStringContainsString('sí quedó guardada', (string) ($this->sesionGuardada()['alerta'] ?? ''));
        unlink($this->fotos);
    }

    /** WCD-FIX-022: las tasas son enteras, del 4 al 10. */
    #[DataProvider('porcentajesNoPermitidos')]
    public function test_un_porcentaje_fuera_de_la_regla_no_se_guarda(string $porcentaje): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Porcentaje_Compra' => $porcentaje])->assertRedirect();
        $this->assertSame([], $falso->llamadas);
        $this->assertStringContainsString('número entero del 4 al 10', (string) $this->aviso());
    }

    /** @return array<string, array{string}> */
    public static function porcentajesNoPermitidos(): array
    {
        return ['punto' => ['7.5'], 'coma' => ['5,4'], 'menor' => ['3'], 'mayor' => ['11'], 'cero' => ['0'], 'vacío' => [''], 'negativo' => ['-5'], 'texto' => ['1e1']];
    }

    #[DataProvider('porcentajesPermitidos')]
    public function test_un_porcentaje_entero_del_4_al_10_se_guarda(string $escrito, string $llega): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Porcentaje_Compra' => $escrito]);
        $this->assertSame(['cliente', 'compra', 'precontrato'], $falso->llamadas);
        $this->assertSame($llega, $falso->parametros[9]);
    }

    /** @return array<string, array{string, string}> */
    public static function porcentajesPermitidos(): array
    {
        return ['mínimo' => ['4', '4'], 'intermedio' => ['8', '8'], 'máximo' => ['10', '10'], 'con ceros' => ['7,0', '7.0']];
    }

    /** Un contrato antiguo al 3 % se puede corregir sin cambiarle el porcentaje, pero no pasar a otro fuera de la regla. */
    public function test_al_modificar_se_acepta_el_porcentaje_que_el_contrato_ya_tenia(): void
    {
        $falso = $this->falso();
        $falso->guardado = 3.0;
        $this->assertSame('', $falso->porcentajeNoPermitido('3', '990150'));
        $this->assertNotSame('', $falso->porcentajeNoPermitido('2', '990150'));
        $this->assertNotSame('', $falso->porcentajeNoPermitido('3'));
    }

    public function test_no_crea_un_tipo_de_contrato_sin_el_permiso_de_su_pantalla(): void
    {
        $falso = $this->falso(resultado: 990500);
        foreach (['2', '3', '4', '5'] as $tipo) {
            $this->guardar(['tipo_compra' => $tipo])->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        }
        $this->assertSame([], $falso->llamadas);
    }

    /** El número automático lo pone el sistema; el contrato de origen solo existe en las compras vencidas (WCD-SEC-016). */
    public function test_el_numero_y_el_origen_no_se_toman_del_formulario(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Numero_Compra' => '5000000', 'Compra_Origen' => '12']);
        $this->assertSame(['777', null, 'false'], [$falso->parametros[4], $falso->parametros[13], $falso->parametros[14]]);
    }

    public function test_un_contrato_no_entra_como_compra_vencida_para_saltarse_la_fecha(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['compraVencida' => 'true', 'Fecha_Compra' => '2020-01-01']);
        $this->assertSame('Su usuario no puede registrar compras vencidas de este tipo.', $this->aviso());
        $this->assertSame([], $falso->llamadas);
    }

    public function test_el_id_de_otro_cliente_no_cambia_sus_datos(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['idCliente' => '9']);
        $this->assertSame(['5'], $falso->actualizados);
        $this->assertSame('5', $falso->parametros[0]);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion()->post('/compras/C_GuardarCompras/actualizarDatosCliente', ['csrf_diamond' => 'ficha', 'idCliente' => '9', 'cedula' => '123', 'nombre' => 'X'], $ajax)
            ->assertStatus(422);
        $this->assertSame(['5'], $falso->actualizados);
        $this->conSesion()->post('/compras/C_GuardarCompras/actualizarDatosCliente', ['csrf_diamond' => 'ficha', 'idCliente' => '9', 'cedula' => '999', 'nombre' => 'X'], $ajax)
            ->assertOk()->assertExactJson(['respuesta' => 'ok']);
        $this->assertSame(['5', '9'], $falso->actualizados);
    }

    public function test_aviso_de_validacion_conserva_el_precontrato(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['Valor_Articulo1' => '0'])->assertStatus(303);
        $this->assertSame([], $falso->llamadas);
    }

    public function test_si_lo_guardado_no_cuadra_se_deshace_y_lo_escrito_vuelve(): void
    {
        $this->falso(resultado: 'Error');
        $this->guardar()->assertRedirect(base_url('compras'));
        $this->assertStringContainsString('No se guardó la compra', (string) $this->aviso());
        $this->assertSame('anillo', $this->sesionGuardada()['compra_devuelta']['Detalle_Articulo1']);
    }

    /** Quitar el artículo del medio sin renumerar deja las filas 1 y 3: se guardan las dos. */
    public function test_una_numeracion_con_hueco_guarda_todos_los_articulos(): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar(['TotalFilas' => '2'] + $this->articulo(3, 'cadena', '300.000'));
        $this->assertSame([1 => 100000, 3 => 300000], array_column($falso->articulos, 'deco_valor', 'deco_conse'));
        $this->assertNull($this->aviso());
    }

    /** @param array<string, string> $cambios */
    #[DataProvider('comprasQueNoCoinciden')]
    public function test_una_compra_que_no_coincide_con_la_pantalla_no_guarda_y_devuelve_lo_escrito(array $cambios, string $aviso): void
    {
        $falso = $this->falso(resultado: 990500);
        $this->guardar($cambios)->assertRedirect(base_url('compras'));
        $this->assertSame([], $falso->llamadas);
        $this->assertStringContainsString($aviso, (string) $this->aviso());
        $devuelta = $this->sesionGuardada()['compra_devuelta'];
        $this->assertSame(['ANA', 'anillo', '8'], [strtoupper($devuelta['Nombres_Cliente']), $devuelta['Detalle_Articulo1'], $devuelta['PreContratoId']]);
        $this->assertArrayNotHasKey('csrf_diamond', $devuelta);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function comprasQueNoCoinciden(): array
    {
        return [
            'la página vieja repitió un número de fila' => [['TotalFilas' => '3'], 'llegaron 1 artículos por $ 100.000 y en la pantalla había 3'],
            'el conteo del pie es otro' => [['Conteo_Articulos' => '2', 'Conteo_Total' => '100000'], 'en la pantalla había 2 por $ 100.000'],
            'el total del pie es otro' => [['Conteo_Articulos' => '1', 'Conteo_Total' => '480000'], 'en la pantalla había 1 por $ 480.000'],
            'un artículo sin valor' => [['TotalFilas' => '2', 'Detalle_Articulo2' => 'televisor', 'Subgrupo_Articulo2' => '11'], 'El artículo 2 no tiene valor'],
        ];
    }

    public function test_la_pantalla_vuelve_a_mostrar_la_compra_devuelta_sin_ejecutar_lo_escrito(): void
    {
        $this->falso(resultado: 990500);
        $this->guardar(['TotalFilas' => '3', 'Detalle_Articulo1' => '</script><b>anillo']);
        $html = view('compras.script', ['sesion' => $this->sesionConFlash()])->render();
        $this->assertStringContainsString('restaurarCompraDevuelta({', $html);
        $this->assertStringNotContainsString('</script><b>anillo', $html);
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('precontratosQueNoCoinciden')]
    public function test_un_precontrato_que_no_coincide_no_se_guarda(array $cambios): void
    {
        $falso = $this->falso();
        $this->precontrato($cambios)->assertStatus(409);
        $this->assertSame([], $falso->precontrato);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function precontratosQueNoCoinciden(): array
    {
        return [
            'faltan artículos' => [['totalFilas' => '3']],
            'un artículo sin valor' => [['valorArticulos' => ['100,000', '']]],
            'una cifra a medias' => [['valorArticulos' => ['100.00', '300,000'], 'articulos' => [['valor' => '100.00'], ['valor' => '300,000']]]],
            'el detalle y el total no cuadran' => [['valorArticulos' => ['100,000', '900,000']]],
        ];
    }

    public function test_precontrato_suma_los_articulos_que_llegan(): void
    {
        $falso = $this->falso();
        $this->precontrato()->assertOk();
        $this->assertSame(400000, $falso->precontrato['compra_valactual']);
    }

    /** WCD-FIX-028: con punto de miles, 1.200.000 se guardaba como 1. */
    public function test_precontrato_entiende_los_miles_con_punto(): void
    {
        $falso = $this->falso();
        $this->precontrato(['valorArticulos' => ['1.200.000', '80.000'], 'articulos' => [['valor' => '1.200.000'], ['valor' => '80.000']]])->assertOk();
        $this->assertSame(1280000, $falso->precontrato['compra_valactual']);
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('vehiculosIncompletos')]
    public function test_precontrato_de_vehiculo_sin_datos_o_sin_valor_no_se_guarda(array $cambios): void
    {
        $falso = $this->falso();
        $this->precontrato($cambios + ['tipoCompra' => '4', 'valor' => '3,500,000', 'artVehiculo' => [['placa' => 'ABC123']]])->assertStatus(409);
        $this->assertSame([], $falso->precontrato);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function vehiculosIncompletos(): array
    {
        return ['sin datos' => [['artVehiculo' => '']], 'sin valor' => [['valor' => '0']], 'valor que no es cifra' => [['valor' => '3.5']]];
    }

    /** @param array<string, mixed> $cambios */
    private function precontrato(array $cambios = []): TestResponse
    {
        return $this->conSesion()->post('/compras/C_Compras/compraTemporal', $cambios + ['csrf_diamond' => 'ficha', 'idCliente' => '5', 'tipoCompra' => '1',
            'totalFilas' => '2', 'valorArticulos' => ['100,000', '300,000'],
            'articulos' => [['detalle' => 'anillo', 'valor' => '100,000'], ['detalle' => 'cadena', 'valor' => '300,000']]], ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** @return array<string, string> */
    private function articulo(int $numero, string $detalle, string $valor): array
    {
        return ['Subgrupo_Articulo'.$numero => '47', 'Detalle_Articulo'.$numero => $detalle, 'Peso_Articulo'.$numero => '2', 'Precioso_Oro'.$numero => '2', 'Valor_Articulo'.$numero => $valor];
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

            public ?float $guardado = null;

            /** @var array<int, ?string> */
            public array $parametros = [];

            /** @var array<int, array<string, mixed>> */
            public array $articulos = [];

            public function __construct(private ?string $error, private int|string $resultado) {}

            protected function porcentajeGuardado(int $idCompra): ?float
            {
                return $this->guardado;
            }

            public function guardarPrecontrato(array $datos): void
            {
                $this->precontrato = $datos;
            }

            /** @var array<int|string, string> cédulas guardadas por persona_id */
            public array $cedulas = ['5' => '123', '9' => '999'];

            /** @var list<mixed> */
            public array $actualizados = [];

            public function numeroContrato(int $tipoCompra, mixed $negocio): int
            {
                return 777;
            }

            public function cedulaCliente(mixed $idPersona): ?string
            {
                return $this->cedulas[$idPersona] ?? null;
            }

            public function idCliente(mixed $cedula): ?string
            {
                $id = array_search($cedula, $this->cedulas, true);

                return $id === false ? null : (string) $id;
            }

            public function eliminarPrecontrato(mixed $idTemporal, mixed $tipoCompra): void
            {
                $this->llamadas[] = 'precontrato';
            }

            public function actualizarCliente(mixed $idPersona, array $datos): void
            {
                $this->llamadas[] = 'cliente';
                $this->actualizados[] = (string) $idPersona;
            }

            public function guardarCompra(array $parametros, ?array $articulos, mixed $tipoCompra): int|string
            {
                $this->llamadas[] = 'compra';
                $this->articulos = $articulos ?? [];
                $this->parametros = $parametros;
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
        return $this->sesionGuardada()['error'] ?? null;
    }

    /** @return array<string, mixed> */
    private function sesionGuardada(): array
    {
        return SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32))) ?? [];
    }

    /** Sesión de la petición siguiente, con lo que dejó la anterior en flashdata. */
    private function sesionConFlash(): SesionCi
    {
        $devuelta = $this->sesionGuardada()['compra_devuelta'];

        return new class($devuelta) extends SesionCi
        {
            /** @param array<string, string> $devuelta */
            public function __construct(private array $devuelta) {}

            public function __destruct() {}

            public function flashdata(string $clave): mixed
            {
                return $clave === 'compra_devuelta' ? $this->devuelta : null;
            }
        };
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
