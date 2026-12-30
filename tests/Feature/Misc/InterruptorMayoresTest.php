<?php

namespace Tests\Feature\Misc;

use App\Services\Acceso\IngresoService;
use App\Services\Misc\GlobalMiscService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Mayores;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * WCD-UX-040 · Interruptor «M»: apagado quita lo de mayores y vehículos; encendido da lo del perfil propio más su perfil de mayores, lo
 * mismo que entrar con el usuario en MAYÚSCULAS, y nunca más que eso. El recorrido en pantalla está en tests/Interfaz/interruptor_mayores.cjs.
 */
class InterruptorMayoresTest extends TestCase
{
    /** Permisos de ejemplo: 1 y 6 son de lo menor; 7 y 36, de mayores; 5, de vehículos. */
    private const CAJERO = [1, 6];

    private const MAYORES = [1, 7, 36];

    private string $carpeta;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_mayores_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        $this->archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(GlobalMiscService::class, new class extends GlobalMiscService
        {
            public function controlPerfil(string $perfil): ?string
            {
                return 'INVITADO '.$perfil;
            }
        });
        $this->app->instance(IngresoService::class, new class extends IngresoService
        {
            public function __construct() {}

            public function adquirirMenu(string $control): array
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

    public function test_encendido_suma_el_perfil_de_mayores_y_apagado_deja_solo_lo_menor(): void
    {
        $juegos = Mayores::juegos('CAJERO', self::control(self::CAJERO), 'CAJERO MAYORES', self::control(self::MAYORES));

        $this->assertSame([[1, 6, 7, 36], [1, 6], false, false], [self::permisos($juegos['si']), self::permisos($juegos['no']), $juegos['propio'], $juegos['otro']]);
    }

    public function test_el_perfil_de_otro_cargo_no_se_suma(): void
    {
        $juegos = Mayores::juegos('CONSULTA', self::control(self::CAJERO), 'ADMINISTRADOR', self::control([1, 6, 7, 90, 120]));

        $this->assertSame([[1, 6], true], [self::permisos($juegos['si']), $juegos['otro']]);
    }

    public function test_quien_no_tiene_mayores_no_tiene_interruptor_ni_puede_encenderlo(): void
    {
        $this->perfil('CONSULTA', self::CAJERO, 'ADMINISTRADOR', [1, 6, 7, 90]);

        $this->cambiar(['control' => self::control(self::CAJERO)], '1');

        $this->assertSame(self::CAJERO, self::permisos($this->sesion()['control']));
    }

    public function test_enciende_y_apaga_y_vuelve_solo_a_una_pantalla_permitida(): void
    {
        $this->perfil('CAJERO', self::CAJERO, 'CAJERO MAYORES', self::MAYORES);

        $this->cambiar(['control' => self::control(self::CAJERO)], '1', 'https://otro.sitio/')->assertRedirect('http://wolfcore.test/dashboard');
        $sesion = $this->sesion();
        $this->assertSame([[1, 6, 7, 36], '1'], [self::permisos($sesion['control']), $sesion['mayor']]);

        $this->cambiar(null, '0');
        $sesion = $this->sesion();
        $this->assertSame([[1, 6], [1, 6], '0'], [self::permisos($sesion['control']), self::permisos($sesion['controlOri']), $sesion['mayor']]);
    }

    public function test_el_cajero_invitado_en_otra_sede_sigue_con_el_perfil_de_invitado(): void
    {
        $this->perfil('CAJERO', self::CAJERO, 'CAJERO MAYORES', self::MAYORES);

        $this->cambiar(['control' => 'INVITADO 11', 'cajeroInvitado' => true, 'negocioId' => '22', 'key' => md5('25'.'230916'.'22')], '1');

        $sesion = $this->sesion();
        $this->assertSame(['INVITADO 12', [1, 6, 7, 36]], [$sesion['control'], self::permisos($sesion['controlOri'])]);
    }

    public function test_al_ingresar_empieza_segun_como_se_escribio_el_usuario(): void
    {
        $this->assertSame([1, 6, 7, 36], $this->ingresar('CAJERO', 'CAJERO MAYORES', true));
        $this->assertSame([1, 6], $this->ingresar('CAJERO', 'CAJERO MAYORES', false));
    }

    public function test_un_perfil_que_ya_es_de_mayores_empieza_encendido(): void
    {
        $this->assertSame([1, 5, 7, 36], $this->ingresar('CAJERO MAYORES', 'JEFE', false, [1, 5, 7, 36]));
    }

    /** @return list<int> permisos de la sesión después de ingresar */
    private function ingresar(string $perfil, string $anterior, bool $mayusculas, array $propios = self::CAJERO): array
    {
        $sesion = $this->mock(SesionCi::class);
        $datos = ['usuarioId' => '25'];
        $sesion->shouldReceive('get')->andReturnUsing(function (string $clave) use (&$datos): mixed {
            return $datos[$clave] ?? null;
        });
        $sesion->shouldReceive('put')->andReturnUsing(function (mixed $clave, mixed $valor = null) use (&$datos): void {
            $datos = (is_array($clave) ? $clave : [$clave => $valor]) + $datos;
        });
        $this->mayores($sesion, $perfil, $propios, $anterior, self::MAYORES)->iniciar($mayusculas);

        return self::permisos($datos['control']);
    }

    /**
     * @param  list<int>  $propios
     * @param  list<int>  $anteriores
     */
    private function perfil(string $nombre, array $propios, string $anterior, array $anteriores): void
    {
        $this->app->bind(Mayores::class, fn ($app): Mayores => $this->mayores($app->make(SesionCi::class), $nombre, $propios, $anterior, $anteriores));
    }

    /**
     * @param  list<int>  $propios
     * @param  list<int>  $anteriores
     */
    private function mayores(SesionCi $sesion, string $nombre, array $propios, string $anterior, array $anteriores): Mayores
    {
        $fila = ['nombre' => $nombre, 'control' => self::control($propios), 'nombre_anterior' => $anterior, 'control_anterior' => self::control($anteriores)];

        return new class($sesion, $fila) extends Mayores
        {
            /** @param array{nombre: string, control: string, nombre_anterior: ?string, control_anterior: ?string} $fila */
            public function __construct(SesionCi $sesion, private array $fila)
            {
                parent::__construct($sesion);
            }

            protected function perfil(string $usuario): ?array
            {
                return $this->fila;
            }
        };
    }

    /** @param  array<string, mixed>|null  $sesion  null sigue con la sesión que ya está */
    private function cambiar(?array $sesion, string $encender, string $pantalla = 'dashboard'): TestResponse
    {
        if ($sesion !== null) {
            file_put_contents($this->archivo, SesionCi::codificar($sesion + [
                '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocioIdOri' => '13',
                'negocio' => 'NEGOCIO PRUEBA', 'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'controlOri' => '',
                'fechaUsuario' => '2026-12-21', 'fechaMin' => '2026-12-19', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
                'negocios' => [13 => 'NEGOCIO PRUEBA', 22 => 'OTRO'], 'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
                'key' => md5('25'.'230916'.'13'),
            ]));
        }

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha'])
            ->post('/ver_mayores', ['csrf_diamond' => 'ficha', 'encender' => $encender, 'pantalla' => $pantalla]);
    }

    /** @return array<string, mixed> */
    private function sesion(): array
    {
        return (array) SesionCi::decodificar((string) file_get_contents($this->archivo));
    }

    /** @param  list<int>  $permisos */
    private static function control(array $permisos): string
    {
        $control = str_repeat('0', 180);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }

        return $control;
    }

    /** @return list<int> */
    private static function permisos(string $control): array
    {
        return array_values(array_map(fn (int $i): int => $i + 1, array_keys(str_split($control), '1')));
    }
}
