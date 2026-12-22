<?php

namespace Tests\Feature\Misc;

use App\Services\Acceso\IngresoService;
use App\Services\Misc\GlobalMiscService;
use App\Services\Parametrizacion\NegocioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

/**
 * Cambio de negocio y de fecha (docs/modulos/4-global-misc.md): un usuario que no es administrador ni cajero invitado no
 * cambia de punto; el cajero invitado recibe el perfil 11 (12 si es mayor) y su menú en el otro punto, y vuelve a sus
 * permisos al regresar al suyo; la fecha de trabajo solo cambia dentro de su rango. Las consultas con datos se comparan
 * contra CodeIgniter en tests/Paridad/casos/4-global-misc.php.
 */
class GlobalMiscTest extends TestCase
{
    private string $carpeta;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_misc_'.bin2hex(random_bytes(4));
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
        $this->app->instance(NegocioService::class, new class extends NegocioService
        {
            public function datos(int $negocio): ?stdClass
            {
                return (object) ['id' => (string) $negocio, 'nombre' => 'PUNTO '.$negocio, 'plazo' => '4', 'sobrecosto' => '0.10', 'consecutivo' => 'f',
                    'codigo' => '0'.$negocio, 'persona' => '305', 'factura' => 't', 'propietario' => 'P', 'nit' => '1', 'direccion' => 'D', 'telefono' => '3'];
            }
        });
        $this->app->instance(GlobalMiscService::class, new class extends GlobalMiscService
        {
            public function controlPerfil(string $perfil): ?string
            {
                return str_repeat('0', 47).'1'.str_repeat('0', 92).'|perfil '.$perfil;
            }
        });
        $this->app->instance(IngresoService::class, new class extends IngresoService
        {
            public function __construct() {}

            public function adquirirMenu(string $control): array
            {
                return [(object) ['menu_id' => '48', 'menu_nivel' => '1']];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    public function test_usuario_que_no_es_administrador_ni_invitado_no_cambia_de_negocio(): void
    {
        $this->cambiarNegocio(['admin' => 'f'], '22')->assertOk()->assertSee('location.reload();', false);
        $this->assertSame('13', $this->sesion()['negocioId']);
    }

    public function test_cajero_invitado_recibe_el_perfil_de_invitado_y_vuelve_a_sus_permisos(): void
    {
        $this->cambiarNegocio(['cajeroInvitado' => true, 'mayor' => '1'], '22')->assertOk();
        $sesion = $this->sesion();
        $this->assertSame(['22', 'PUNTO 22', md5('25'.'230916'.'22')], [$sesion['negocioId'], $sesion['negocio'], $sesion['key']]);
        $this->assertStringEndsWith('|perfil 12', $sesion['control']);
        $this->assertSame('48', $sesion['menuNivel1'][0]->menu_id);

        $this->cambiarNegocio([], '13', false)->assertOk();
        $this->assertSame('ORIGINAL', $this->sesion()['control']);
    }

    public function test_fecha_de_trabajo_solo_cambia_dentro_del_rango(): void
    {
        $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/misc/C_GlobalMisc/cambiarFecha', ['csrf_diamond' => 'ficha', 'fechaUsuario' => '2026-12-25'])->assertSee('error_fecha();', false);
        $this->assertSame('2026-12-21', $this->sesion()['fechaUsuario']);
        $this->conSesion([], false)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/misc/C_GlobalMisc/cambiarFecha', ['csrf_diamond' => 'ficha', 'fechaUsuario' => '2026-12-20'])->assertSee("cambiar_fecha('2026-12-20');", false);
        $this->assertSame('2026-12-20', $this->sesion()['fechaUsuario']);
    }

    /** @param  array<string, mixed>  $sesion */
    private function cambiarNegocio(array $sesion, string $negocio, bool $nueva = true): TestResponse
    {
        return $this->conSesion($sesion, $nueva)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/cambiar_negocio', ['csrf_diamond' => 'ficha', 'negocio' => $negocio]);
    }

    /** @return array<string, mixed> */
    private function sesion(): array
    {
        return (array) SesionCi::decodificar((string) file_get_contents($this->archivo));
    }

    /** @param  array<string, mixed>  $extra */
    private function conSesion(array $extra = [], bool $nueva = true): static
    {
        if ($nueva) {
            file_put_contents($this->archivo, SesionCi::codificar($extra + [
                '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocioIdOri' => '13',
                'negocio' => 'NEGOCIO PRUEBA', 'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => 'ORIGINAL', 'controlOri' => 'ORIGINAL',
                'fechaUsuario' => '2026-12-21', 'fechaMin' => '2026-12-19', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
                'negocios' => [13 => 'NEGOCIO PRUEBA', 22 => 'OTRO'], 'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
                'key' => md5('25'.'230916'.'13'),
            ]));
        }

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
