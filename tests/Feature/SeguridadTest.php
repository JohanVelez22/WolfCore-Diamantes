<?php

namespace Tests\Feature;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Tests\TestCase;

/**
 * Seguridad de las rutas migradas (sin base de datos): sesión, permisos, CSRF, CSP y cabeceras deben
 * comportarse igual que en CodeIgniter. La paridad completa contra CodeIgniter está en tests/Paridad.
 */
class SeguridadTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_feature_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        // Sin base: el Centro de Configuración devuelve los valores por defecto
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
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    /** Crea un archivo de sesión como el que deja C_Login y devuelve su id. */
    private function sesionComo(string $control, array $extra = []): string
    {
        $id = str_repeat('7', 32);
        $datos = array_merge([
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO <PRUEBA>',
            'negocioCodigo' => '01', 'admin' => 'f', 'control' => $control, 'fechaUsuario' => date('Y-m-d'),
            'fechaMin' => date('Y-m-d'), 'fechaMax' => date('Y-m-d'), 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ], $extra);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));

        return $id;
    }

    private function leer(string $id): array
    {
        return SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id)) ?? [];
    }

    public function test_sin_sesion_vuelve_al_inicio_con_refresh_como_codeigniter(): void
    {
        $r = $this->get('/acumulado_usuario');
        $r->assertStatus(200)->assertHeader('Refresh', '0;url=http://wolfcore.test/');
        $this->assertSame('', $r->getContent());
    }

    public function test_sin_sesion_por_ajax_responde_401_json(): void
    {
        $this->get('/acumulado_usuario', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
            ->assertExactJson(['error' => 'Sesión no válida']);
    }

    public function test_operacion_lista_dice_la_sucursal_de_la_sesion_o_401(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get('/operacion_lista', $ajax)->assertStatus(401);
        $id = $this->sesionComo(str_repeat('0', 130));
        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/operacion_lista', $ajax)
            ->assertOk()->assertExactJson(['ok' => true, 'negocio' => (int) $this->leer($id)['negocioId'], 'usuario' => (int) $this->leer($id)['usuarioId']]);
    }

    public function test_criptograma_alterado_no_es_sesion(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130), ['key' => md5('otro')]);
        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/acumulado_usuario')
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/');
    }

    public function test_sin_permiso_85_va_al_dashboard_y_deja_el_aviso(): void
    {
        $id = $this->sesionComo(str_repeat('0', 130));
        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/acumulado_usuario')
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame(['Error', 'No tiene permiso para esta opción.', 'error'], $this->leer($id)['dl_aviso_pendiente'] ?? null);
    }

    public function test_con_permiso_85_muestra_el_formulario_con_csp_nonce_y_escapado(): void
    {
        $id = $this->sesionComo(str_repeat('0', 84).'1'.str_repeat('0', 45));
        $r = $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/acumulado_usuario');
        $r->assertOk()->assertSee('Acumulado por Usuario');
        $html = (string) $r->getContent();
        $this->assertStringContainsString('NEGOCIO &lt;PRUEBA&gt;', $html, 'el nombre del negocio se escapa');
        $this->assertStringNotContainsString('NEGOCIO <PRUEBA>', $html);
        $nonce = $this->leer($id)['dl_csp_nonce'] ?? '';
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $nonce);
        $this->assertStringContainsString("'nonce-$nonce'", (string) $r->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("'unsafe-inline' 'unsafe-eval'", (string) $r->headers->get('Content-Security-Policy'));
        $this->assertSame(substr_count($html, '<script nonce="'.$nonce.'">'), substr_count($html, '<script nonce='), 'todos los script en línea con el nonce de la sesión');
        $this->assertStringContainsString('name="csrf_diamond" value="', $html);
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_post_sin_token_csrf_es_403(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $this->withUnencryptedCookie('ci_session_diamond', $id)
            ->post('/informe_usuarios', ['fechaDesde' => '2026-01-01'])
            ->assertStatus(403)->assertSee('Solicitud no permitida');
        $this->withUnencryptedCookie('ci_session_diamond', $id)
            ->post('/informe_usuarios', ['fechaDesde' => '2026-01-01'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403)->assertExactJson(['error' => 'La página expiró. Recárguela e intente de nuevo.']);
    }

    public function test_cambiar_el_metodo_con_method_no_evita_el_csrf(): void
    {
        config(['app.debug' => false]); // La página de error de depuración muestra este archivo y su texto se confundía con el informe (WCD-QA-016)
        $id = $this->sesionComo(str_repeat('1', 130));
        foreach (['PUT', 'PATCH', 'DELETE', 'GET'] as $metodo) {
            $r = $this->withUnencryptedCookie('ci_session_diamond', $id)
                ->call('POST', '/informe_usuarios', ['_method' => $metodo, 'propio' => '1', 'fechaDesde' => '2026-01-01']);
            $this->assertContains($r->getStatusCode(), [403, 405], "_method=$metodo no debe procesar el informe sin token");
            $this->assertStringNotContainsString('tblTotales', (string) $r->getContent());
        }
        $r = $this->withUnencryptedCookie('ci_session_diamond', $id)
            ->call('POST', '/informe_usuarios', ['propio' => '1', 'fechaDesde' => '2026-01-01'], [], [], ['HTTP_X_HTTP_METHOD_OVERRIDE' => 'PUT']);
        $this->assertContains($r->getStatusCode(), [403, 405]);
    }

    public function test_otros_metodos_no_llegan_a_las_rutas_migradas(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $this->withUnencryptedCookie('ci_session_diamond', $id)
            ->put('/informe_usuarios', ['propio' => '1', 'fechaDesde' => '2026-01-01'])
            ->assertStatus(405);
    }

    public function test_un_post_rechazado_por_csrf_no_toca_la_sesion(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130), ['alerta' => 'x', '__ci_vars' => ['alerta' => 'new']]);
        $antes = file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id);
        $this->withUnencryptedCookie('ci_session_diamond', $id)
            ->post('/informe_usuarios', ['fechaDesde' => '2026-01-01'])->assertStatus(403);
        $this->assertSame($antes, file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id));
    }

    public function test_los_campos_llegan_sin_recortar_como_en_codeigniter(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $token = str_repeat('e', 32);
        // fechaDesde con espacios: CodeIgniter (sin TrimStrings) la recibe tal cual y fecha_sql la acepta tras trim
        $r = $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])
            ->post('/informe_usuarios', ['propio' => '1', 'fechaDesde' => '', 'csrf_diamond' => $token]);
        $r->assertHeader('Refresh', '0;url=http://wolfcore.test/acumulado_usuario');
        $this->assertNotContains(TrimStrings::class, app(Kernel::class)->getGlobalMiddleware());
    }

    public function test_token_csrf_distinto_de_la_cookie_es_403(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => str_repeat('a', 32)])
            ->post('/informe_usuarios', ['fechaDesde' => '2026-01-01', 'csrf_diamond' => str_repeat('b', 32)])
            ->assertStatus(403);
    }

    public function test_informe_sin_fecha_vuelve_al_formulario(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $token = str_repeat('d', 32);
        $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])
            ->post('/informe_usuarios', ['propio' => '1', 'fechaDesde' => ' ', 'csrf_diamond' => $token])
            ->assertHeader('Refresh', '0;url=http://wolfcore.test/acumulado_usuario');
    }

    public function test_cerrar_sesion_por_get_no_cierra_y_vuelve_al_tablero(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $this->withUnencryptedCookie('ci_session_diamond', $id)->get('/cerrar_sesion')
            ->assertStatus(307)->assertHeader('Location', 'http://wolfcore.test/dashboard');
        $this->assertFileExists($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id);
    }

    public function test_cerrar_sesion_invalida_el_id_y_deja_el_aviso(): void
    {
        $id = $this->sesionComo(str_repeat('1', 130));
        $token = str_repeat('f', 32);
        $r = $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])
            ->post('/cerrar_sesion', ['csrf_diamond' => $token]);
        $r->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/');
        $this->assertFileDoesNotExist($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id);
        $nuevo = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === 'ci_session_diamond')?->getValue();
        $this->assertNotNull($nuevo);
        $datos = $this->leer($nuevo);
        $this->assertSame('sesion_terminada()', $datos['alerta'] ?? null);
        $this->assertArrayNotHasKey('usuarioId', $datos);
    }
}
