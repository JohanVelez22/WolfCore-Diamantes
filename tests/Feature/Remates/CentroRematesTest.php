<?php

namespace Tests\Feature\Remates;

use App\Services\Imprimibles\TiquetesService;
use App\Services\Remates\ActasRemateService;
use App\Services\Remates\CentroRematesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * WCD-REQ-011 · Centro de Remates antes de llegar a la base: quién puede qué, qué se envía y cómo vuelven los rechazos.
 * Las reglas, el dinero y la compra posterior se prueban sobre la base real en tests/Financiero/remates.php.
 */
class CentroRematesTest extends TestCase
{
    private const CAJERA = [159, 160, 161, 162, 163, 164, 165, 169];

    private const GERENCIA = [...self::CAJERA, 166, 168];

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_centro_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'funciones.funciones.negocio_solo_consulta' => false]);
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

    /** WCD-FIX-062: el confirmado salía como una «R» y el cancelado decía «Confirmado». */
    public function test_el_historial_dice_en_palabras_si_el_remate_se_confirmo_o_se_cancelo(): void
    {
        $this->remates();
        $lote = ['fecha' => '2026-12-28', 'preparo' => 'ANA', 'creado' => '', 'cerro' => 'ANA', 'cerrado' => '', 'lote_contratos' => 1, 'rematados' => 1, 'acta_id' => null, 'numero' => null, 'capital' => null, 'aplazados' => 0, 'por_revisar' => 0];
        $this->mock(ActasRemateService::class)->shouldReceive('historial')->once()->andReturn([
            (object) (['lote_id' => 3, 'lote_estado' => 'A'] + $lote), (object) (['lote_id' => 2, 'lote_estado' => 'R'] + $lote), (object) (['lote_id' => 1, 'lote_estado' => 'C'] + $lote),
        ]);

        $this->leer('remates_historial', self::GERENCIA)->assertOk()->assertSeeInOrder(['>Abierto<', '>Confirmado<', '>Cancelado<'], false);
    }

    #[DataProvider('soloGerencia')]
    public function test_la_cajera_no_llega_a_lo_que_decide_la_gerencia(string $ruta): void
    {
        $this->remates();

        $this->enviar($ruta, ['lote' => 7, 'compras' => [10], 'aplazamientos' => [3], 'aprueba' => 1], self::CAJERA)->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function soloGerencia(): array
    {
        return ['confirmar' => ['centro_remates_confirmar'], 'autorizar' => ['centro_remates_autorizar'], 'cancelar' => ['centro_remates_cancelar'], 'comprar' => ['remates_comprar']];
    }

    /** WCD-REQ-015 · 35: Compras Vencidas Almacén. 170: permiso propio del perfil ADMINISTRADOR, que no abre esa otra pantalla. */
    #[TestWith([35])]
    #[TestWith([170])]
    public function test_compra_los_articulos_rematados_quien_tiene_cualquiera_de_los_dos_permisos(int $permiso): void
    {
        $this->remates();
        $this->mock(ActasRemateService::class)->shouldReceive('comprar')->once()->with(13, 25, '2026-12-28', [40 => 350000], false)->andReturn([]);

        $this->enviar('remates_comprar', ['articulo' => ['40'], 'precio' => ['40' => '350.000']], [164, $permiso])->assertRedirect();
    }

    public function test_el_permiso_de_comprar_rematados_no_abre_compras_vencidas_almacen(): void
    {
        $this->remates();

        $this->enviar('vencidas_compras_almacen', [], [...self::GERENCIA, 170])->assertForbidden();
    }

    public function test_confirmar_envia_solo_contratos_validos_y_sin_repetir(): void
    {
        $this->remates()->shouldReceive('confirmar')->once()->with(7, 13, 25, '2026-12-28', [10, 12], 'huella', 'Autorizado')->andReturn(5);

        $this->enviar('centro_remates_confirmar', ['lote' => 7, 'compras' => ['10', '10', 'x', '-3', '12'], 'huella' => 'huella', 'observacion' => 'Autorizado'], self::GERENCIA)
            ->assertOk()->assertJsonPath('acta', 5);
    }

    public function test_el_rechazo_de_la_base_vuelve_con_su_mensaje_y_el_fallo_interno_no(): void
    {
        $remates = $this->remates();
        $remates->shouldReceive('confirmar')->once()->andThrow($this->error('REMATE: algo cambió desde que se hizo el resumen'));
        $remates->shouldReceive('confirmar')->once()->andThrow($this->error('duplicate key value violates unique constraint'));

        $this->enviar('centro_remates_confirmar', ['lote' => 7, 'compras' => [10]], self::GERENCIA)->assertUnprocessable()->assertJsonPath('error', fn (string $m): bool => str_contains(mb_strtolower($m), 'algo cambió') && ! str_contains($m, 'REMATE:'));
        $this->enviar('centro_remates_confirmar', ['lote' => 7, 'compras' => [10]], self::GERENCIA)->assertStatus(500)->assertJsonPath('error', 'No se pudo completar. No se registró ningún cambio.');
    }

    public function test_aplazar_varios_exige_su_permiso_y_una_fecha_que_exista(): void
    {
        $this->remates()->shouldNotReceive('aplazar');

        $this->enviar('centro_remates_aplazar', ['compras' => [10, 11], 'plantilla' => 'AP02', 'fecha' => '2027-01-15'], [160])->assertForbidden();
        $this->enviar('centro_remates_aplazar', ['compras' => [10], 'plantilla' => 'AP02', 'fecha' => '2027-02-30'], self::CAJERA)->assertUnprocessable()->assertJsonPath('error', 'La fecha no es válida.');
    }

    public function test_lo_que_registra_la_cajera_dice_que_falta_autorizarlo(): void
    {
        $this->remates()->shouldReceive('aplazar')->twice()->andReturn([(object) ['compra_id' => 10, 'numero' => 500, 'guardado' => true, 'mensaje' => '']]);
        $datos = ['compras' => [10], 'plantilla' => 'AP06', 'fecha' => '2027-01-15'];

        $this->enviar('centro_remates_aplazar', $datos, self::CAJERA)->assertJsonPath('mensaje', '1 aplazamiento registrado. Falta que la gerencia lo autorice.');
        $this->enviar('centro_remates_aplazar', $datos, self::GERENCIA)->assertJsonPath('mensaje', '1 contrato aplazado.');
    }

    public function test_los_totales_cuentan_cada_cliente_una_vez_y_todos_los_articulos(): void
    {
        $articulo = fn (string $grupo, int $valor): array => ['grupo' => $grupo, 'valor' => $valor];
        $filas = [
            ['id' => 1, 'grupo' => 'CANDIDATO', 'documento' => '9', 'capital' => 300.0, 'articulos' => [$articulo('Joyería', 100), $articulo('Herramienta', 200)]],
            ['id' => 2, 'grupo' => 'CANDIDATO', 'documento' => '9', 'capital' => 50.0, 'articulos' => [$articulo('Joyería', 50)]],
            ['id' => 3, 'grupo' => 'APLAZADO', 'documento' => '8', 'capital' => 70.0, 'articulos' => [$articulo('Joyería', 70)]],
        ];

        $this->assertSame(['contratos' => 2, 'clientes' => 1, 'articulos' => 3, 'capital' => 350.0], CentroRematesService::resumen($filas)['CANDIDATO']);
        $this->assertSame([['contratos' => 1, 'categoria' => 'Herramienta', 'articulos' => 1, 'capital' => 200.0], ['contratos' => 2, 'categoria' => 'Joyería', 'articulos' => 2, 'capital' => 150.0]],
            CentroRematesService::porCategoria(array_slice($filas, 0, 2)));
    }

    /** WCD-REQ-019 · 36: Compras Vencidas Almacén Mayores. 56: su consulta. */
    #[TestWith([36])]
    #[TestWith([56])]
    public function test_el_libro_de_remate_mayores_no_suma_lo_anulado_y_se_imprime(int $permiso): void
    {
        $this->mock(TiquetesService::class)->shouldReceive('negocio')->andReturn((object) ['negocio' => 'NEGOCIO PRUEBA', 'nit' => '1', 'direccion' => 'Calle 1']);
        $compra = ['fecha' => '2026-12-18', 'numero' => 624567, 'contrato' => 236774, 'existe' => 't', 'articulos' => 'CADENA TORNEADA (6,1 g)', 'compra' => '2745000.00', 'venta' => '2928000.00', 'anulada' => 'f'];
        $this->mock(ActasRemateService::class)->shouldReceive('libroMayores')->twice()->with(13, '2026-12-01', '2026-12-28', null)
            ->andReturn([(object) $compra, (object) (['numero' => 624568, 'existe' => 'f', 'anulada' => 't'] + $compra)]);

        $this->leer('libro_remate_mayores?desde=2026-12-01&hasta=2026-12-28', [$permiso])->assertOk()->assertSeeInOrder(['624567', '236774', 'CADENA TORNEADA (6,1 g)', '624568', 'No existe en esta sucursal', 'Anulada, no suma', '1 compra', '$2.745.000', '$2.928.000']);
        $this->leer('libro_remate_mayores?formato=pdf&desde=2026-12-01&hasta=2026-12-28', [$permiso])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_el_libro_de_remate_mayores_exige_un_permiso_de_mayores(): void
    {
        $this->mock(ActasRemateService::class)->shouldNotReceive('libroMayores');

        $this->leer('libro_remate_mayores', [35, 55, 166])->assertForbidden();
    }

    private function remates(): Mockery\MockInterface
    {
        return $this->mock(CentroRematesService::class, function (Mockery\MockInterface $m): void {
            $m->shouldReceive('datos')->andReturn([])->byDefault();
            $m->shouldReceive('disponible')->andReturn(true)->byDefault();
        });
    }

    private function error(string $mensaje): QueryException
    {
        return new QueryException('pgsql', 'SELECT 1', [], new PDOException('SQLSTATE[P0001]: Raise exception: 7 ERROR:  '.$mensaje."\nCONTEXT:  PL/pgSQL function"));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<int>  $permisos
     */
    private function enviar(string $ruta, array $datos, array $permisos): TestResponse
    {
        return $this->conPermisos($permisos)->post('/'.$ruta, ['csrf_diamond' => 'ficha'] + $datos);
    }

    /** @param  list<int>  $permisos */
    private function leer(string $ruta, array $permisos): TestResponse
    {
        return $this->conPermisos($permisos)->get('/'.$ruta);
    }

    /** @param  list<int>  $permisos */
    private function conPermisos(array $permisos): static
    {
        $control = str_repeat('0', 180);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-28',
            'fechaMin' => '2026-12-28', 'fechaMax' => '2026-12-28', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha'])
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }
}
