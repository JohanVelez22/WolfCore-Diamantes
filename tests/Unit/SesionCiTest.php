<?php

namespace Tests\Unit;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use stdClass;
use Tests\TestCase;

/**
 * El puente con la sesión de CodeIgniter: formato del archivo, flashdata, regeneración y validación del id.
 */
class SesionCiTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_sesion_test_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    private function sesion(bool $borrarRotados = false): SesionCi
    {
        return new SesionCi([
            'cookie' => 'ci_session_test', 'ruta' => $this->carpeta, 'expiracion' => 14400,
            'patron_id' => '[0-9a-v]{32}', 'bits_por_caracter' => 5, 'largo_id' => 32, 'samesite' => 'Lax',
            'borrar_rotados' => $borrarRotados,
        ]);
    }

    private function peticion(?string $id = null): Request
    {
        return Request::create('/', 'GET', [], $id ? ['ci_session_test' => $id] : []);
    }

    public function test_codifica_igual_que_session_encode_de_php(): void
    {
        $fila = new stdClass;
        $fila->menu_id = '85';
        $fila->menu_link = 'f';
        $datos = ['usuarioId' => '25', 'admin' => 't', 'cajeroInvitado' => false, 'menuNivel0' => [$fila], 'negocios' => null, 'n' => 1.5];

        $this->assertEquals($datos, SesionCi::decodificar(SesionCi::codificar($datos)));
        // Mismo texto que produce PHP con serialize_handler=php (el formato que lee CodeIgniter)
        $this->assertSame('a|s:1:"x";b|b:0;', SesionCi::codificar(['a' => 'x', 'b' => false]));
    }

    public function test_rechaza_contenido_invalido_y_clases_no_permitidas(): void
    {
        $this->assertNull(SesionCi::decodificar('basura sin barra'));
        $this->assertNull(SesionCi::decodificar('a|s:5:"x";'));
        $objeto = SesionCi::decodificar('a|O:8:"DateTime":0:{}');
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $objeto['a'] ?? null);
    }

    public function test_crea_sesion_con_id_valido_para_codeigniter_y_guarda_al_cerrar(): void
    {
        $s = $this->sesion();
        $s->iniciar($this->peticion());
        $this->assertFalse($s->existe());
        $s->put('usuarioId', '25');
        $respuesta = $s->cerrar(new Response('ok'));

        $this->assertMatchesRegularExpression('/^[0-9a-v]{32}$/', (string) $s->id());
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$s->id();
        $this->assertFileExists($archivo);
        $this->assertStringContainsString('usuarioId|s:2:"25";', (string) file_get_contents($archivo));
        $cookie = $respuesta->headers->getCookies()[0];
        $this->assertSame('ci_session_test', $cookie->getName());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_flashdata_dura_exactamente_una_peticion(): void
    {
        $s = $this->sesion();
        $s->iniciar($this->peticion());
        $s->flash('alerta', 'error_usuario()');
        $s->cerrar(new Response);
        $id = (string) $s->id();

        $s2 = $this->sesion();
        $s2->iniciar($this->peticion($id));
        $this->assertSame('error_usuario()', $s2->flashdata('alerta'));
        $s2->cerrar(new Response);

        $s3 = $this->sesion();
        $s3->iniciar($this->peticion($id));
        $this->assertNull($s3->flashdata('alerta'));
        $this->assertFalse($s3->has('alerta'));
        $s3->cerrar(new Response);
    }

    public function test_una_consulta_en_segundo_plano_no_se_lleva_el_aviso_de_la_siguiente_pantalla(): void
    {
        $id = str_repeat('h', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id, SesionCi::codificar(['__ci_last_regenerate' => time()]));
        $guardar = $this->sesion();
        $guardar->iniciar($this->peticion($id));
        $guardar->flash('error', 'No se guardó nada.');
        $guardar->cerrar(new Response);

        $ajax = $this->sesion();
        $ajax->iniciar(Request::create('/', 'GET', [], ['ci_session_test' => $id], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        $ajax->cerrar(new Response);

        $pantalla = $this->sesion();
        $pantalla->iniciar($this->peticion($id));
        $this->assertSame('No se guardó nada.', $pantalla->flashdata('error'));
        $pantalla->cerrar(new Response);

        $siguiente = $this->sesion();
        $siguiente->iniciar($this->peticion($id));
        $this->assertNull($siguiente->flashdata('error'));
        $siguiente->cerrar(new Response);
    }

    public function test_regenerar_cambia_el_id_borra_el_archivo_anterior_y_conserva_datos(): void
    {
        $s = $this->sesion();
        $s->iniciar($this->peticion());
        $s->put('x', '1');
        $s->cerrar(new Response);
        $anterior = (string) $s->id();

        $s2 = $this->sesion();
        $s2->iniciar($this->peticion($anterior));
        $s2->regenerar();
        $s2->cerrar(new Response);

        $this->assertNotSame($anterior, $s2->id());
        $this->assertFileDoesNotExist($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$anterior);
        $this->assertSame('1', $s2->get('x'));
    }

    public function test_no_adopta_ids_inventados_ni_vencidos(): void
    {
        $s = $this->sesion();
        $s->iniciar($this->peticion(str_repeat('a', 32)));
        $this->assertFalse($s->existe(), 'id con formato válido pero sin archivo');

        $s = $this->sesion();
        $s->iniciar($this->peticion('../../etc/passwd'));
        $this->assertFalse($s->existe(), 'id con formato inválido');

        $viejo = str_repeat('b', 32);
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$viejo;
        file_put_contents($archivo, 'usuarioId|s:1:"1";');
        touch($archivo, time() - 20000);
        $s = $this->sesion();
        $s->iniciar($this->peticion($viejo));
        $this->assertFalse($s->existe(), 'sesión vencida');
    }

    public function test_rota_el_id_cada_cinco_minutos_sin_borrar_el_anterior_salvo_en_ajax(): void
    {
        $id = str_repeat('d', 32);
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id;
        file_put_contents($archivo, SesionCi::codificar(['__ci_last_regenerate' => time() - 301, 'usuarioId' => '25']));

        $s = $this->sesion();
        $ajax = Request::create('/', 'GET', [], ['ci_session_test' => $id], [], ['HTTP_X_REQUESTED_WITH' => 'xmlhttprequest']);
        $s->iniciar($ajax);
        $s->cerrar(new Response);
        $this->assertSame($id, $s->id(), 'las peticiones AJAX no rotan el id');

        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $s->cerrar(new Response);
        $this->assertNotSame($id, $s->id(), 'navegación tras 5 minutos: id nuevo');
        $this->assertFileExists($archivo, 'sess_regenerate_destroy = FALSE: el archivo anterior queda');
        $this->assertSame('25', $s->get('usuarioId'));
        $this->assertGreaterThanOrEqual(time() - 1, $s->get('__ci_last_regenerate'));
    }

    public function test_cerrar_sesion_despues_de_cinco_minutos_borra_tambien_el_id_de_la_cookie(): void
    {
        $id = str_repeat('e', 32);
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id;
        file_put_contents($archivo, SesionCi::codificar(['__ci_last_regenerate' => time() - 301, 'usuarioId' => '25']));

        $s = $this->sesion();
        $s->iniciar($this->peticion($id)); // rota por tiempo y deja el archivo anterior
        $this->assertFileExists($archivo);
        $s->vaciar();
        $s->regenerar(); // cierre de sesión
        $s->cerrar(new Response);

        $this->assertFileDoesNotExist($archivo, 'la cookie anterior ya no abre la sesión');
        $this->assertCount(1, glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: [], 'solo queda la sesión nueva, vacía');
    }

    public function test_opcion_2_al_cerrar_sesion_borra_todos_los_ids_rotados_antes(): void
    {
        $viejo = str_repeat('f', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$viejo, SesionCi::codificar(['__ci_last_regenerate' => time() - 301, 'usuarioId' => '25']));
        $s = $this->sesion(true);
        $s->iniciar($this->peticion($viejo)); // primera rotación por tiempo: anota $viejo
        $s->cerrar(new Response);
        $intermedio = (string) $s->id();
        $this->assertSame([$viejo], $s->get(SesionCi::IDS_ROTADOS));

        // Cinco minutos después: segunda rotación desde el id intermedio
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$intermedio;
        $datos = SesionCi::decodificar((string) file_get_contents($archivo));
        $datos['__ci_last_regenerate'] = time() - 301;
        file_put_contents($archivo, SesionCi::codificar($datos));
        $s = $this->sesion(true);
        $s->iniciar($this->peticion($intermedio));
        $s->cerrar(new Response);
        $actual = (string) $s->id();
        $this->assertSame([$viejo, $intermedio], $s->get(SesionCi::IDS_ROTADOS));
        $this->assertCount(3, glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: [], 'sin cerrar sesión los tres archivos siguen');

        $s = $this->sesion(true);
        $s->iniciar($this->peticion($actual));
        $s->vaciar();
        $s->regenerar(); // cierre de sesión
        $s->cerrar(new Response);
        $this->assertCount(1, glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: [], 'solo queda la sesión nueva');
        $this->assertNull($s->get(SesionCi::IDS_ROTADOS));
    }

    public function test_sin_la_opcion_2_no_anota_ids_rotados(): void
    {
        $id = str_repeat('g', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id, SesionCi::codificar(['__ci_last_regenerate' => time() - 301]));
        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $s->cerrar(new Response);
        $this->assertNull($s->get(SesionCi::IDS_ROTADOS));
    }

    public function test_archivo_vacio_no_se_adopta(): void
    {
        $id = str_repeat('e', 32);
        touch($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id);
        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $this->assertFalse($s->existe());
    }

    public function test_contenido_ilegible_no_se_sobrescribe(): void
    {
        $id = str_repeat('c', 32);
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id;
        file_put_contents($archivo, 'esto no es una sesión');
        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $this->assertSame([], $s->todo());
        $s->put('x', '1');
        $s->cerrar(new Response);
        $this->assertSame('esto no es una sesión', file_get_contents($archivo));
    }

    public function test_reenvia_la_cookie_solo_en_ajax_o_al_regenerar_como_ci_session(): void
    {
        $id = str_repeat('f', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id, SesionCi::codificar(['__ci_last_regenerate' => time(), 'x' => 1]));

        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $this->assertSame([], $s->cerrar(new Response)->headers->getCookies(), 'navegación normal: sin Set-Cookie');

        $s = $this->sesion();
        $s->iniciar(Request::create('/', 'GET', [], ['ci_session_test' => $id], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        $cookies = $s->cerrar(new Response)->headers->getCookies();
        $this->assertCount(1, $cookies, 'AJAX: extiende el vencimiento');
        $this->assertSame($id, $cookies[0]->getValue());
    }

    public function test_destruir_borra_el_archivo_y_la_cookie(): void
    {
        $id = str_repeat('g', 32);
        $archivo = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_test'.$id;
        file_put_contents($archivo, SesionCi::codificar(['__ci_last_regenerate' => time(), 'alerta' => 'error_usuario()']));

        $s = $this->sesion();
        $s->iniciar($this->peticion($id));
        $s->destruir();
        $cookies = $s->cerrar(new Response)->headers->getCookies();

        $this->assertFileDoesNotExist($archivo);
        $this->assertFalse($s->existe());
        $this->assertCount(1, $cookies);
        $this->assertTrue($cookies[0]->isCleared(), 'cookie vacía y vencida, como _cookie_destroy()');
    }
}
