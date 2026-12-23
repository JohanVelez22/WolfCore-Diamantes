<?php

namespace Tests\Feature\Acceso;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Pantalla de inicio de sesión (docs/modulos/1-inicio.md): crea la sesión, pinta solo las alertas fijas y destruye la
 * sesión cuando hubo alerta. El HTML se compara contra CodeIgniter en tests/Paridad/casos/1-inicio.php.
 */
class InicioTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_inicio_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $flash */
    private function sesionConFlash(array $flash): string
    {
        $id = bin2hex(random_bytes(16));
        $datos = $flash + ['__ci_last_regenerate' => time(), '__ci_vars' => array_fill_keys(array_keys($flash), 'new')];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));

        return $id;
    }

    public function test_sin_sesion_crea_una_y_muestra_el_formulario(): void
    {
        foreach (['/', '/inicio'] as $ruta) {
            $r = $this->get($ruta)->assertOk()
                ->assertSee('<title>Iniciar sesión · WolfCore Diamantes</title>', false)
                ->assertSee('action="http://wolfcore.test/iniciar_sesion"', false)
                ->assertCookie('ci_session_diamond', null, false);
            $this->assertMatchesRegularExpression('/^[0-9a-v]{32}$/', (string) $r->getCookie('ci_session_diamond', false)?->getValue());
        }
    }

    public function test_sin_la_cookie_el_inicio_de_sesion_queda_igual_que_codeigniter(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('</head><body class="dl-login">', false)
            ->assertDontSee('wc-login', false);
    }

    public function test_diseno_nuevo_del_inicio_conserva_el_formulario(): void
    {
        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/')->assertOk()
            ->assertSee('<body class="dl-login wc-nueva wc-login wc-fondo-b">', false)
            ->assertSee('class="wc-login-capa" aria-hidden="true"', false)
            ->assertSee('action="http://wolfcore.test/iniciar_sesion"', false)
            ->assertSee('id="usuario"', false)
            ->assertSee('id="password"', false)
            ->assertSee('id="dl-bloqueo"', false);
    }

    /**
     * WCD-UX-006/007: por omisión el fondo elegido (B); ?fondo=original|a|b los compara y un valor inválido vuelve al de omisión.
     */
    public function test_fondos_del_inicio_en_revision_sin_tocar_el_formulario(): void
    {
        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/?fondo=a')->assertOk()
            ->assertSee('<body class="dl-login wc-nueva wc-login wc-fondo-a">', false)
            ->assertDontSee('class="wc-login-capa"', false);

        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/?fondo=b')->assertOk()
            ->assertSee('<body class="dl-login wc-nueva wc-login wc-fondo-b">', false)
            ->assertSee('class="wc-login-capa" aria-hidden="true"', false)
            ->assertSee('id="wc-login-mov" aria-pressed="false"', false)
            ->assertSee('Activar movimiento suave', false)
            ->assertSee('id="password"', false);

        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/?fondo=%3Cscript%3E')->assertOk()
            ->assertSee('wc-fondo-b', false)
            ->assertDontSee('<script>"', false);

        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/?fondo=original')->assertOk()
            ->assertSee('<body class="dl-login wc-nueva wc-login wc-fondo-original">', false)
            ->assertDontSee('class="wc-login-capa"', false);

        config(['wolfcore.fondo_login' => 'a']);
        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/')->assertOk()
            ->assertSee('wc-fondo-a', false);

        $this->unencryptedCookies = [];
        $this->get('/?fondo=b')->assertOk()->assertDontSee('wc-login', false);
    }

    public function test_diseno_nuevo_apagado_por_configuracion_deja_el_inicio_actual(): void
    {
        config(['wolfcore.interfaz_nueva' => false]);

        $this->withUnencryptedCookie('wc_interfaz', 'nueva')->get('/')->assertOk()
            ->assertSee('</head><body class="dl-login">', false)
            ->assertDontSee('wc-login', false);
    }

    public function test_alerta_fija_se_pinta_y_destruye_la_sesion(): void
    {
        $id = $this->sesionConFlash(['alerta' => 'error_password();']);

        $r = $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/inicio')->assertOk()->assertSee('error_password();', false);

        $this->assertFileDoesNotExist($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id);
        $this->assertTrue($r->getCookie('ci_session_diamond', false)?->isCleared());
    }

    public function test_alerta_desconocida_no_se_pinta(): void
    {
        $id = $this->sesionConFlash(['alerta' => 'alert(document.cookie)']);

        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/inicio')->assertOk()->assertDontSee('alert(document.cookie)', false);
    }

    public function test_bloqueo_muestra_la_cuenta_regresiva_escapada_y_conserva_la_sesion(): void
    {
        $id = $this->sesionConFlash(['bloqueo_segundos' => 90, 'bloqueo_mensaje' => 'Espere <b>']);

        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/inicio')->assertOk()
            ->assertSee('data-segundos="90"', false)
            ->assertSee('Espere &lt;b&gt;', false)
            ->assertCookieMissing('ci_session_diamond');
        $this->assertFileExists($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id);
    }

    public function test_sesion_actividad_responde_los_minutos_y_exige_sesion(): void
    {
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return ['sesion_inactividad_min' => (object) ['clave' => 'sesion_inactividad_min', 'valor' => '15', 'tipo' => 'entero', 'minimo' => '0', 'maximo' => '480', 'opciones' => []]];
            }
        });
        $token = str_repeat('c', 32);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->withUnencryptedCookie('csrf_diamond', $token)->withHeaders($ajax)->post('/sesion_actividad', ['csrf_diamond' => $token])->assertUnauthorized();

        $id = $this->sesionConFlash([]);
        $control = str_repeat('0', 140);
        $datos = SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id)) + [
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA', 'admin' => 'f', 'mayor' => 0,
            'control' => $control, 'fechaUsuario' => '2026-12-21', 'cajeroInvitado' => false, 'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));
        $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])->withHeaders($ajax)
            ->post('/sesion_actividad', ['csrf_diamond' => $token])->assertOk()->assertExactJson(['ok' => true, 'minutos' => 15]);
        $this->withUnencryptedCookies(['ci_session_diamond' => $id])->withHeaders($ajax)->get('/sesion_actividad')->assertNotFound();
    }
}
