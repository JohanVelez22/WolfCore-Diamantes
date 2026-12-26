<?php

namespace Tests\Feature\Peticiones;

use App\Services\Anular\AnularService;
use App\Services\Clientes\ClientesService;
use App\Services\Compras\ComprasService;
use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Compras\ModificarComprasService;
use App\Services\Imprimibles\DuplicadosService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\ReglasAprobacion;
use App\Support\Peticiones\TipoPeticion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use stdClass;
use Tests\TestCase;

/**
 * Bandeja de peticiones (docs/modulos/7-avisos-peticiones.md): un usuario pide, un administrador aprueba y el cambio
 * se aplica solo con la función de la pantalla de origen, en nombre del administrador; o rechaza y no cambia nada.
 * Las funciones de dipei son dobles de prueba: la tabla de peticiones vive en sqlite en memoria.
 */
class PeticionesTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<string, mixed>> */
    private array $eventos = [];

    /** @var list<array<string, mixed>> */
    private array $anulaciones = [];

    private ?string $operacionDistinta = null;

    /** @var list<array<string, mixed>> */
    private array $clientesActualizados = [];

    private int $valorMinimo = 500000;

    private string $fechaMovimiento = '2026-12-22';

    /** @var list<list<mixed>> */
    private array $modificaciones = [];

    private int $valpro = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_pet_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/',
            'wolfcore.peticiones.activo' => true, 'wolfcore.peticiones.tabla' => 'peticion', 'wolfcore.avisos.activo' => false,
            'funciones.funciones.negocio_solo_consulta' => false]);
        Schema::create('usuario', function (Blueprint $t): void {
            $t->integer('usuario_id')->primary();
            $t->string('usuario_usuario');
        });
        Schema::create('peticion', function (Blueprint $t): void {
            $t->increments('peticion_id');
            $t->integer('fk_negocio');
            $t->integer('fk_usuario_solicita');
            $t->string('peticion_tipo');
            $t->text('peticion_datos');
            $t->string('peticion_resumen');
            $t->string('peticion_motivo');
            $t->string('peticion_estado')->default('pendiente');
            $t->string('peticion_fecha');
            $t->integer('fk_usuario_resuelve')->nullable();
            $t->string('peticion_fecha_resuelve')->nullable();
            $t->string('peticion_respuesta')->nullable();
            $t->string('peticion_resultado')->nullable();
            $t->string('peticion_origen')->nullable();
            $t->boolean('peticion_visto')->default(false);
        });
        DB::table('usuario')->insert([['usuario_id' => 25, 'usuario_usuario' => 'cajera'], ['usuario_id' => 7, 'usuario_usuario' => 'gerente']]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->dobles();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_guarda_la_peticion_pendiente_con_fecha_y_hora_y_valida_lo_pedido(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650.000'],
            'El cliente ofreció más por la cadena', 25, 'cajera', 13);

        $fila = $this->fila($id);
        $this->assertSame('pendiente', $fila->peticion_estado);
        $this->assertSame('Contrato N.º 58114: valor mínimo de venta de $ 500.000 a $ 650.000', $fila->peticion_resumen);
        $this->assertSame(['compra_id' => 901, 'numero' => 58114, 'tipo_compra' => 1, 'valor_antiguo' => 500000, 'valor_nuevo' => 650000],
            json_decode($fila->peticion_datos, true));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}-05:00$/', $fila->peticion_fecha);

        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'corto', 25, 'cajera', 13), 'motivo');
        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '404', 'tipo_compra' => '1', 'valor' => '650000'], 'Motivo suficiente', 25, 'cajera', 13), 'No hay una compra');
        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '500000'], 'Motivo suficiente', 25, 'cajera', 13), 'ya es ese');
    }

    public function test_al_aprobar_aplica_el_cambio_en_nombre_del_administrador_y_guarda_quien_y_cuando(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'El cliente ofreció más', 25, 'cajera', 13);

        $resultado = $this->servicio()->aprobar($id, $this->admin(), 'De acuerdo');

        $this->assertSame('aprobada', $resultado['estado']);
        $this->assertCount(1, $this->eventos);
        $this->assertSame(7, $this->eventos[0]['fk_usuario']);
        $this->assertSame(650000, $this->eventos[0]['valor']);
        $detalle = json_decode($this->eventos[0]['evento']['evento_descripcion'], true)['Actualiza deco_valor_min_admin'][0];
        $this->assertSame("Petición N.º {$id} de cajera, aprobada por gerente: El cliente ofreció más", $detalle['Observacion']);
        $this->assertSame(500000, (int) $detalle['valor_antiguo']);
        $fila = $this->fila($id);
        $this->assertSame('aprobada', $fila->peticion_estado);
        $this->assertSame(7, (int) $fila->fk_usuario_resuelve);
        $this->assertNotNull($fila->peticion_fecha_resuelve);
        $this->assertSame('De acuerdo', $fila->peticion_respuesta);

        $this->assertInvalida(fn () => $this->servicio()->aprobar($id, $this->admin()), 'ya fue resuelta');
        $this->assertCount(1, $this->eventos);
    }

    public function test_no_aplica_si_el_dato_cambio_desde_que_se_pidio(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'El cliente ofreció más', 25, 'cajera', 13);
        $this->valorMinimo = 600000;

        $resultado = $this->servicio()->aprobar($id, $this->admin());

        $this->assertSame('fallida', $resultado['estado']);
        $this->assertStringContainsString('cambió desde que se pidió', $resultado['mensaje']);
        $this->assertSame([], $this->eventos);
        $this->assertSame('fallida', $this->fila($id)->peticion_estado);
    }

    public function test_un_administrador_no_aprueba_su_propia_peticion_ni_la_de_otra_sede(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'Lo pido yo mismo', 7, 'gerente', 13);

        $this->assertInvalida(fn () => $this->servicio()->aprobar($id, $this->admin()), 'otro administrador');
        $this->assertInvalida(fn () => $this->servicio()->aprobar($id, ['negocio' => 14] + $this->admin()), 'No existe esa petición');
        $this->assertSame('pendiente', $this->fila($id)->peticion_estado);
        $this->assertSame([], $this->eventos);
    }

    public function test_anular_movimiento_usa_la_funcion_de_anular_y_respeta_el_rango_de_fechas(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::AnularMovimiento, ['numero' => '4372', 'clase' => '2'], 'Egreso registrado dos veces', 25, 'cajera', 13);
        $this->assertSame('Anular EGRESO N.º 4372 del 2026-12-22 por $ 200.000', $this->fila($id)->peticion_resumen);

        $fuera = $this->servicio()->aprobar($id, ['fechaMin' => '2026-12-23'] + $this->admin());
        $this->assertSame('fallida', $fuera['estado']);
        $this->assertSame([], $this->anulaciones);

        $otra = $this->servicio()->crear(TipoPeticion::AnularMovimiento, ['numero' => '4372', 'clase' => '2'], 'Egreso registrado dos veces', 25, 'cajera', 13);
        $this->assertSame('aprobada', $this->servicio()->aprobar($otra, $this->admin())['estado']);
        $this->assertSame([['anulacion' => 'movimiento', 'id' => 271299, 'usuario' => 7, 'negocio' => 13,
            'observacion' => "Petición N.º {$otra} de cajera, aprobada por gerente: Egreso registrado dos veces"]], $this->anulaciones);
    }

    public function test_actualizar_cliente_no_repite_datos_personales_y_conserva_lo_que_no_cambia(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ActualizarCliente, ['cedula' => '1088123456', 'telefono' => '3001112233', 'direccion' => ''],
            'El cliente cambió de número', 25, 'cajera', 13);
        $fila = $this->fila($id);
        $this->assertSame('Cliente con documento terminado en 456: cambiar telefono', $fila->peticion_resumen);
        $this->assertStringNotContainsString('3001112233', $fila->peticion_resumen);

        $this->servicio()->aprobar($id, $this->admin());

        $this->assertSame(['persona_cedula' => '1088123456', 'persona_telefono' => '3001112233', 'persona_nombre' => 'ANA', 'persona_apellido' => 'PEREZ',
            'persona_direccion' => 'CALLE 1', 'persona_email' => 'ana@ejemplo.test', 'fk_ciudad' => 66001], $this->clientesActualizados[0]['datos']);
        $this->assertSame(7, $this->clientesActualizados[1]['evento']['fk_usuario']);
    }

    public function test_porcentaje_del_contrato_se_cambia_con_la_funcion_de_modificar_compras(): void
    {
        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::PorcentajeContrato, ['numero' => '58114', 'tipo_compra' => '1', 'porcentaje' => '10'],
            'Cliente frecuente de la sede', 25, 'cajera', 13), 'ya tiene ese porcentaje');
        // WCD-FIX-022: solo enteros del 4 al 10
        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::PorcentajeContrato, ['numero' => '58114', 'tipo_compra' => '1', 'porcentaje' => '7,5'],
            'Cliente frecuente de la sede', 25, 'cajera', 13), 'número entero del 4 al 10');
        $id = $this->servicio()->crear(TipoPeticion::PorcentajeContrato, ['numero' => '58114', 'tipo_compra' => '1', 'porcentaje' => '5'],
            'Cliente frecuente de la sede', 25, 'cajera', 13);
        $this->assertSame('Contrato N.º 58114: porcentaje de 10 % a 5 %', $this->fila($id)->peticion_resumen);

        $this->assertSame('aprobada', $this->servicio()->aprobar($id, $this->admin())['estado']);

        $this->assertSame([901, 13, 7, 44, '2026-12-01', 4, 0, 5.0, "Petición N.º {$id} de cajera, aprobada por gerente: Cliente frecuente de la sede", null, 55, ''],
            $this->modificaciones[0]);

        $this->valpro = 120000;
        $this->assertInvalida(fn () => $this->servicio()->crear(TipoPeticion::PorcentajeContrato, ['numero' => '58114', 'tipo_compra' => '1', 'porcentaje' => '4'],
            'Cliente frecuente de la sede', 25, 'cajera', 13), 'renovaciones');
    }

    public function test_descuento_de_un_retiro_queda_autorizado_solo_si_el_sobrecosto_no_cambio(): void
    {
        $descuentos = new class(app(ReglasAprobacion::class)) extends DescuentoRetiroService
        {
            public float $debe = 100000;

            /** @var list<list<int|float>> */
            public array $autorizados = [];

            public function exigeAprobacion(): bool
            {
                return true;
            }

            public function contrato(int $compra, int $negocio, string $fecha): ?stdClass
            {
                return $compra === 901 && $negocio === 13 ? (object) ['id' => 901, 'numero' => 58114, 'debe' => $this->debe] : null;
            }

            public function autorizar(int $compra, int $valor, float $sobrecosto, int $administrador, int $peticion, ?int $diasGracia = null, ?string $vence = null): void
            {
                $this->autorizados[] = func_get_args();
            }
        };
        $this->app->instance(DescuentoRetiroService::class, $descuentos);
        $pedir = fn (string $valor, int $negocio = 13): int => $this->servicio()->crear(TipoPeticion::DescuentoRetiro,
            ['compra' => '901', 'valor' => $valor, 'fecha' => '2026-12-22'], 'Cliente de varios años', 25, 'cajera', $negocio);

        $this->assertInvalida(fn () => $pedir('0'), 'mayor que cero');
        $this->assertInvalida(fn () => $pedir('100.001'), 'no pasar del sobrecosto');
        $this->assertInvalida(fn () => $pedir('20.000', 22), 'Consulte de nuevo');

        $id = $pedir('20.000');
        $this->assertSame([], $descuentos->autorizados);
        $this->assertInvalida(fn () => $pedir('10.000'), 'ya tiene un descuento en revisión');
        $this->assertSame('aprobada', $this->servicio()->aprobar($id, $this->admin())['estado']);
        $this->assertSame([[901, 20000, 100000.0, 7, $id, null, null]], $descuentos->autorizados);

        $otra = $pedir('30.000');
        $descuentos->debe = 200000;
        $this->assertNotSame('aprobada', $this->servicio()->aprobar($otra, $this->admin())['estado']);
        $this->assertCount(1, $descuentos->autorizados);
    }

    /** WCD-FIN-019 (R-019): los días los escribe el administrador y nunca son menos de los que el cliente ya lleva. */
    public function test_los_dias_de_gracia_los_decide_el_administrador(): void
    {
        $this->assertSame(8, DescuentoGraciaService::dias('8', 5));
        $this->assertSame('2026-12-29', DescuentoGraciaService::vence('2026-12-21', 8));
        foreach (['', '0', '-3', '2,5', '366', null] as $escrito) {
            $this->assertInvalida(fn () => DescuentoGraciaService::dias($escrito, 0), 'Escriba cuántos días');
        }
        $this->assertInvalida(fn () => DescuentoGraciaService::dias('4', 5), 'ya lleva 5 días');
    }

    public function test_rechazar_pide_motivo_y_no_cambia_nada(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'El cliente ofreció más', 25, 'cajera', 13);

        $this->assertInvalida(fn () => $this->servicio()->rechazar($id, $this->admin(), ''), 'por qué');
        $this->servicio()->rechazar($id, $this->admin(), 'El precio de la sede no lo permite');

        $fila = $this->fila($id);
        $this->assertSame('rechazada', $fila->peticion_estado);
        $this->assertSame('El precio de la sede no lo permite', $fila->peticion_respuesta);
        $this->assertSame([], $this->eventos);
    }

    public function test_la_pantalla_muestra_fechas_y_solo_un_administrador_aprueba(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'El cliente ofreció más', 25, 'cajera', 13);

        $cajera = $this->conSesion('25', 'cajera', 'f')->get('/peticiones');
        $cajera->assertOk()->assertSee('Mis solicitudes')->assertSee('por cajera')->assertDontSee('Aprobar y aplicar');
        $this->conSesion('25', 'cajera', 'f')->post('/peticiones/aprobar', ['csrf_diamond' => 'ficha', 'peticion' => $id])->assertRedirect();
        $this->assertSame('pendiente', $this->fila($id)->peticion_estado);

        $this->conSesion('7', 'gerente', 't')->get('/peticiones')->assertOk()->assertSee('Por resolver (1)')->assertSee('Aprobar y aplicar')
            ->assertSee('Pidió <strong>cajera</strong> el', false);

        config(['wolfcore.peticiones.activo' => false]);
        $this->conSesion('7', 'gerente', 't')->get('/peticiones')->assertNotFound();
    }

    public function test_sin_permiso_la_anulacion_se_envia_a_revision_solo_en_el_diseno_nuevo(): void
    {
        $sesion = ['dl_anulable' => ['movimiento|271299' => ['clase' => 'EGRESO', 'negocio' => 13, 'hasta' => time() + 600]],
            'wc_revision_anular' => ['movimiento|271299' => ['codigo' => '4372', 'fecha' => '2026-12-22', 'valor' => 200000.0]]];
        $envio = ['csrf_diamond' => 'ficha', 'operacionID' => '271299', 'operacionTipo' => 'movimiento', 'operacionClase' => 'EGRESO',
            'observacion' => 'Egreso registrado dos veces'];

        $this->conSesion('25', 'cajera', 'f', $sesion)->post('/anular_operacion', $envio);
        $this->assertSame(0, DB::table('peticion')->count(), 'Sin el diseño nuevo se niega igual que CodeIgniter');

        $this->conSesion('25', 'cajera', 'f', $sesion, true)->post('/anular_operacion', $envio)->assertRedirect();
        $fila = DB::table('peticion')->first();
        $this->assertSame('anular_operacion', $fila->peticion_tipo);
        $this->assertSame('Anular EGRESO N.º 4372 del 2026-12-22 por $ 200.000', $fila->peticion_resumen);
        $this->assertSame('anular', $fila->peticion_origen);
        $this->assertSame([], $this->anulaciones, 'No se anula nada hasta que un administrador apruebe');

        $this->assertSame('aprobada', $this->servicio()->aprobar((int) $fila->peticion_id, $this->admin())['estado']);
        $this->assertSame('movimiento', $this->anulaciones[0]['anulacion']);
        $this->assertSame('271299', (string) $this->anulaciones[0]['id']);
        $this->assertSame(7, $this->anulaciones[0]['usuario']);
    }

    /** WCD-FIX-019: una petición anterior sobre la factura de la otra operación no se aplica al aprobarla. */
    public function test_al_aprobar_no_anula_una_retroventa_pedida_como_renovacion(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::AnularOperacion, ['anulacion' => 'prorroga_factura', 'id' => '900', 'operacion' => 'renovacion',
            'clase' => 'PRORROGA', 'codigo' => '900', 'fecha' => '2026-12-22', 'valor' => 90000.0], 'Se cobró dos veces', 25, 'cajera', 13, 'anular');
        $this->operacionDistinta = 'Ese número es de una retroventa.';

        $this->assertSame('Ese número es de una retroventa.', $this->servicio()->aprobar($id, $this->admin())['mensaje']);
        $this->assertSame([], $this->anulaciones);
    }

    public function test_actualizar_cliente_sin_permiso_queda_en_revision(): void
    {
        $this->conSesion('25', 'cajera', 'f', [], true)->post('/modificar_clientes', ['csrf_diamond' => 'ficha', 'Cedula_Cliente' => '1088123456',
            'Telefono_Cliente' => '3001112233', 'Nombres_Cliente' => 'ANA', 'Apellidos_Cliente' => 'PEREZ', 'Direccion_Cliente' => 'CALLE 1',
            'Email_Cliente' => 'ana@ejemplo.test', 'Municipio_Cliente' => '66001', 'Observacion_Modifiacion' => 'El cliente cambió de número'])->assertRedirect();

        $fila = DB::table('peticion')->first();
        $this->assertSame('Cliente con documento terminado en 456: cambiar telefono', $fila->peticion_resumen);
        $this->assertSame([], $this->clientesActualizados);
    }

    public function test_la_campana_avisa_al_administrador_y_luego_al_usuario_hasta_que_abre_sus_solicitudes(): void
    {
        $id = $this->servicio()->crear(TipoPeticion::ValorMinimo, ['numero' => '58114', 'tipo_compra' => '1', 'valor' => '650000'], 'El cliente ofreció más', 25, 'cajera', 13);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $admin = $this->conSesion('7', 'gerente', 't', [], true)->get('/notificaciones', $ajax)->json('grupos');
        $this->assertSame('peticiones_pendientes', $admin[0]['clave']);

        $this->servicio()->rechazar($id, $this->admin(), 'El precio de la sede no lo permite');
        $grupos = $this->conSesion('25', 'cajera', 'f', [], true)->get('/notificaciones', $ajax)->json('grupos');
        $this->assertSame('peticiones_resueltas', $grupos[0]['clave']);
        $this->assertStringContainsString('rechazada', $grupos[0]['items'][0]['texto']);
        $this->assertSame([], $this->conSesion('25', 'cajera', 'f')->get('/notificaciones', $ajax)->json('grupos'), 'Sin el diseño nuevo, la campana no cambia');

        $this->conSesion('25', 'cajera', 'f', [], true)->get('/peticiones')->assertOk()->assertSee('El precio de la sede no lo permite');
        $this->assertSame([], $this->conSesion('25', 'cajera', 'f', [], true)->get('/notificaciones', $ajax)->json('grupos'));
    }

    private function fila(int $id): object
    {
        return DB::table('peticion')->where('peticion_id', $id)->first();
    }

    private function servicio(): PeticionesService
    {
        return app(PeticionesService::class);
    }

    /** @return array{id: int, usuario: string, negocio: int, fechaMin: string, fechaMax: string} */
    private function admin(): array
    {
        return ['id' => 7, 'usuario' => 'gerente', 'negocio' => 13, 'fechaMin' => '2026-12-20', 'fechaMax' => '2026-12-24'];
    }

    private function assertInvalida(callable $accion, string $texto): void
    {
        try {
            $accion();
            $this->fail('Se esperaba PeticionInvalida');
        } catch (PeticionInvalida $error) {
            $this->assertStringContainsString($texto, $error->getMessage());
        }
    }

    private function dobles(): void
    {
        $this->app->instance(ComprasService::class, new class extends ComprasService
        {
            public function __construct() {}
        });
        $this->mock(ModificarComprasService::class, function (MockInterface $m): void {
            $m->shouldReceive('compra')->andReturnUsing(fn ($numero) => $numero == '58114' ? (object) ['compra_id' => 901, 'compra_sobre' => '0.10',
                'estado_compra_id' => 1, 'compra_valpro' => $this->valpro, 'compra_valabon' => 0, 'avaluador_id' => 44, 'persona_id' => 55,
                'compra_fechaco' => '2026-12-01', 'compra_plazo' => 4] : null);
            $m->shouldReceive('modificar')->andReturnUsing(function ($parametros): int {
                $this->modificaciones[] = $parametros;

                return 901;
            });
            $m->shouldReceive('valorMinimoAdmin')->andReturnUsing(fn () => (object) ['valor_admin' => (string) $this->valorMinimo, 'deco_id' => 3001]);
            $m->shouldReceive('cambiarValorMinimoAdmin')->andReturnUsing(function ($compra, $valor, $evento): void {
                $this->eventos[] = ['compra' => $compra, 'valor' => $valor, 'fk_usuario' => $evento['fk_usuario'], 'evento' => $evento];
            });
        });
        $this->mock(DuplicadosService::class, function (MockInterface $m): void {
            $m->shouldReceive('movimiento')->andReturnUsing(fn ($numero, $negocio, $tipo, $tipoCompra) => $numero == '4372' && $tipo === -1 && $tipoCompra === 1
                ? (object) ['id' => 271299, 'valor' => '200000.00', 'fecha' => $this->fechaMovimiento, 'estado' => 'true'] : null);
        });
        $this->mock(AnularService::class, function (MockInterface $m): void {
            $m->shouldReceive('operacionDistinta')->andReturnUsing(fn () => $this->operacionDistinta);
            $m->shouldReceive('inactivar')->andReturnUsing(function ($anulacion, $id, $usuario, $negocio, $observacion): string {
                $this->anulaciones[] = compact('anulacion', 'id', 'usuario', 'negocio', 'observacion');

                return '1';
            });
        });
        $this->mock(ClientesService::class, function (MockInterface $m): void {
            $m->shouldReceive('porCedula')->andReturnUsing(fn ($cedula) => $cedula === '1088123456' ? [(object) [
                'persona_id' => 55, 'persona_cedula' => '1088123456', 'persona_nombre' => 'ANA', 'persona_apellido' => 'PEREZ',
                'persona_direccion' => 'CALLE 1', 'persona_telefono' => '3000000000', 'persona_email' => 'ana@ejemplo.test', 'ciudad_id' => 66001,
            ]] : []);
            $m->shouldReceive('documentoRegistrado')->andReturn(true);
            $m->shouldReceive('actualizarPorCedula')->andReturnUsing(function ($cedula, $datos): void {
                $this->clientesActualizados[] = ['datos' => $datos];
            });
            $m->shouldReceive('guardarEvento')->andReturnUsing(function ($evento): void {
                $this->clientesActualizados[] = ['evento' => $evento];
            });
        });
    }

    /** @param  array<string, mixed>  $extra */
    private function conSesion(string $usuarioId, string $usuario, string $admin, array $extra = [], bool $nueva = false): static
    {
        $id = str_repeat($usuarioId === '7' ? '8' : '9', 32);
        $datos = ['__ci_last_regenerate' => time(), 'usuarioId' => $usuarioId, 'usuario' => $usuario, 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => $admin, 'control' => str_repeat('0', 140), 'fechaUsuario' => '2026-12-22',
            'fechaMin' => '2026-12-20', 'fechaMax' => '2026-12-24', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5($usuarioId.'230916'.'13'), 'factura' => 't'] + $extra;
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));

        $this->unencryptedCookies = [];

        return $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => 'ficha'] + ($nueva ? ['wc_interfaz' => 'nueva'] : []));
    }
}
