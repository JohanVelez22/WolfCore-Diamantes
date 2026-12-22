<?php

namespace Tests\Feature\Acceso;

use App\Support\CodeIgniter\SesionCi;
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
}
