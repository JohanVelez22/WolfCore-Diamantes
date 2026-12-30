<?php

namespace Tests\Feature\Acceso;

use App\Http\Middleware\EnvioUnico;
use App\Services\Acceso\IngresoService;
use App\Services\Compras\RenovacionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Pagos\MedioPago;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** WCD-QA-028 (caso preparado por Codex, WCD-QA-260). Peticiones reales al kernel, sin cuentas, pagos ni conexiones externas. */
class FlujosMostradorTest extends TestCase
{
    private string $carpeta;

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wcd_qa_'.bin2hex(random_bytes(8));
        mkdir($this->carpeta);
        $this->id = str_repeat('7', 32);
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.sesion.cookie' => 'ci_session_diamond', 'wolfcore.url_base' => 'http://wolfcore.test/',
            'wolfcore.integraciones_externas' => false, 'wolfcore.login.ip_modo' => 'deslizante',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        $this->partialMock(Configuracion::class)->shouldReceive('todos')->andReturn([]);
    }

    protected function tearDown(): void
    {
        if (isset($this->carpeta)) {
            File::deleteDirectory($this->carpeta);
        }
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function datos(string $id): array
    {
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id;
        $this->assertFileExists($archivo);

        return SesionCi::decodificar(file_get_contents($archivo)) ?? [];
    }

    private function prepararSesion(bool $autenticada = false): void
    {
        $datos = ['__ci_last_regenerate' => time()];
        if ($autenticada) {
            $datos += [
                'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'Prueba',
                'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => str_repeat('0', 8).'1'.str_repeat('0', 131),
                'fechaUsuario' => '2028-02-29', 'fechaMin' => '2028-02-01', 'fechaMax' => '2028-02-29',
                'cajeroInvitado' => false, 'negocios' => [13 => 'Prueba'], 'key' => md5('25'.'230916'.'13'),
            ];
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$this->id, SesionCi::codificar($datos));
        $this->withUnencryptedCookies(['ci_session_diamond' => $this->id, 'csrf_diamond' => 'ficha']);
    }

    public function test_ingreso_valido_abre_tablero_y_reemplaza_sesion(): void
    {
        $this->prepararSesion();
        $servicio = $this->mock(IngresoService::class);
        $servicio->expects('segundosBloqueoIp')->andReturn(0);
        $servicio->expects('verificarUsuario')->with('prueba', 'clave ficticia', \Mockery::type('string'))->andReturn('25');
        $servicio->expects('getUsuario')->with('25')->andReturn([(object) [
            'usuario_id' => '25', 'usuario_usuario' => 'prueba', 'negocio_id' => '13', 'negocio_globus' => '01',
            'negocio_nombre' => 'Prueba', 'negocio_propietario' => 'QA', 'negocio_nit' => '000',
            'negocio_direccion' => 'Prueba', 'negocio_telefono' => '000', 'usuario_admin' => 'f',
            'usuario_control' => '100', 'usuario_control_mayor' => '000', 'negocio_plazo' => 4, 'negocio_sobre' => 0,
            'negocio_manual' => 0, 'negocio_factura' => 0, 'fk_persona' => 1, 'rango_fechas' => 1, 'cajero_invitado' => 'f',
        ]]);
        $servicio->allows('getNegocios')->andReturn([13 => 'Prueba']);
        $servicio->expects('adquirirMenu')->with('100')->andReturn([]);
        $respuesta = $this->post('/iniciar_sesion', ['csrf_diamond' => 'ficha', 'usuario' => ' prueba ', 'password' => 'clave ficticia']);
        $respuesta->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/dashboard');
        $nuevo = $respuesta->getCookie('ci_session_diamond', false)?->getValue();
        $this->assertNotNull($nuevo);
        $this->assertNotSame($this->id, $nuevo);
        $datos = $this->datos($nuevo);
        $this->assertSame('25', $datos['usuarioId']);
        $this->assertSame('13', $datos['negocioId']);
        $this->assertArrayNotHasKey('password', $datos);
    }

    public function test_clave_incorrecta_no_abre_sesion(): void
    {
        $this->prepararSesion();
        $servicio = $this->mock(IngresoService::class);
        $servicio->expects('segundosBloqueoIp')->andReturn(0);
        $servicio->expects('verificarUsuario')->andReturn(null);
        $servicio->expects('segundosBloqueo')->andReturn(0);
        $this->post('/iniciar_sesion', ['csrf_diamond' => 'ficha', 'usuario' => 'prueba', 'password' => 'incorrecta'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/');
        $datos = $this->datos($this->id);
        $this->assertSame('error_usuario()', $datos['alerta']);
        $this->assertArrayNotHasKey('usuarioId', $datos);
    }

    public function test_bloqueo_temporal_impide_verificar_otra_clave(): void
    {
        $this->prepararSesion();
        $servicio = $this->mock(IngresoService::class);
        $servicio->expects('segundosBloqueoIp')->andReturn(61);
        $servicio->shouldNotReceive('verificarUsuario');
        $this->post('/iniciar_sesion', ['csrf_diamond' => 'ficha', 'usuario' => 'prueba', 'password' => 'prueba'])->assertStatus(303);
        $datos = $this->datos($this->id);
        $this->assertSame(61, $datos['bloqueo_segundos']);
        $this->assertStringContainsString('2 minutos', $datos['bloqueo_mensaje']);
        $this->assertArrayNotHasKey('usuarioId', $datos);
    }

    public static function operaciones(): array
    {
        return [['guardar_compras'], ['guardar_renovacion'], ['remate_decidir'], ['remate_retirar'], ['cancelar_remate']];
    }

    #[DataProvider('operaciones')]
    public function test_sesion_vencida_obliga_a_reingresar(string $ruta): void
    {
        $this->withUnencryptedCookie('csrf_diamond', 'ficha')->post('/'.$ruta, ['csrf_diamond' => 'ficha'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(401)->assertExactJson(['error' => 'Sesión no válida']);
    }

    #[DataProvider('operaciones')]
    public function test_formulario_vencido_no_procesa_la_operacion(string $ruta): void
    {
        $this->prepararSesion(true);
        $this->post('/'.$ruta, ['csrf_diamond' => 'anterior'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403)->assertExactJson(['error' => 'La página expiró. Recárguela e intente de nuevo.']);
    }

    public static function rechazos(): array
    {
        return [
            'otra sede' => [['negocio_id' => '14'], 'El negocio elegido no está disponible para su usuario.'],
            'sin contratos' => [['numeroContratos' => '0'], 'No hay contratos para renovar.'],
            'fecha imposible' => [['fechaProrroga' => '2028-02-30'], 'La fecha de la operación no es válida o está fuera de su rango de trabajo (2028-02-01 a 2028-02-29). Si necesita una fecha más antigua, pida a un administrador que amplíe los días.'],
            'fuera de rango' => [['fechaProrroga' => '2028-03-01'], 'La fecha de la operación no es válida o está fuera de su rango de trabajo (2028-02-01 a 2028-02-29). Si necesita una fecha más antigua, pida a un administrador que amplíe los días.'],
        ];
    }

    #[DataProvider('rechazos')]
    public function test_rechazo_de_renovacion_no_genera_cobro(array $cambios, string $aviso): void
    {
        $this->withoutMiddleware(EnvioUnico::class); // El envío único se prueba en EnvioUnicoTest
        $this->prepararSesion(true);
        $servicio = $this->mock(RenovacionesService::class);
        $servicio->allows('puedeFacturar')->andReturn(true);
        $servicio->shouldNotReceive('nueva');
        $this->mock(MedioPago::class)->expects('preparar')->andReturn('');
        $this->post('/guardar_renovacion', $cambios + [
            'csrf_diamond' => 'ficha', 'ruta' => 'renovacion_compras', 'negocio_id' => '13', 'fechaProrroga' => '2028-02-29',
            'numeroContratos' => '1', 'numContrato_1' => '7', 'valor_1' => '100000', 'numMeses_1' => '1', 'medio_pago' => 'EFECTIVO',
        ])->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/renovacion_compras');
        $this->assertSame($aviso, $this->datos($this->id)['error']);
        $this->assertSame(0, DB::transactionLevel());
    }
}
