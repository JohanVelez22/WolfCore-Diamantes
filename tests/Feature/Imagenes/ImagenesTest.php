<?php

namespace Tests\Feature\Imagenes;

use App\Services\Imagenes\ImagenesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Imágenes de las compras (docs/modulos/3-imagenes.md): subida con nombres consecutivos, rechazo de archivos que
 * no son imágenes y entrega de fotos solo con sesión. La paridad con CodeIgniter (fotos byte a byte, avisos y QR)
 * está en tests/Paridad/casos/3-imagenes.php.
 */
class ImagenesTest extends TestCase
{
    private string $carpeta;

    private string $publica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_imagenes_'.bin2hex(random_bytes(4));
        $this->publica = $this->carpeta.DIRECTORY_SEPARATOR.'ci';
        mkdir($this->publica, 0777, true);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'wolfcore.ruta_publica_ci' => $this->publica]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        // La compra 500 es del negocio 13 (sin tocar la base de pruebas)
        $this->app->instance(ImagenesService::class, new class extends ImagenesService
        {
            public function negocioCompra(int $idCompra): ?string
            {
                return $idCompra === 500 ? '13' : null;
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    public function test_sube_fotos_con_el_siguiente_numero_y_rechaza_lo_que_no_es_imagen(): void
    {
        $falsa = UploadedFile::fake()->createWithContent('falsa.jpg', '<?php echo 1; ?>');
        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha', 'idCompra' => '500',
            'imagen' => [UploadedFile::fake()->image('a.jpg', 20, 20), $falsa, UploadedFile::fake()->image('b.png', 20, 20)]])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/subir_imagenes?idCompra=500');
        $fotos = $this->publica.'/public/imagen/13/compras/500/';
        $this->assertFileExists($fotos.'500_.jpg');
        $this->assertFileExists($fotos.'500_1.jpg');
        $this->assertFileDoesNotExist($fotos.'500_2.jpg');
        $sesion = $this->archivoSesion();
        $this->assertStringContainsString('El archivo no es una imagen válida (jpg, png).', $sesion);
        $this->assertStringContainsString('Imagen almacenada correctamente.', $sesion);

        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha', 'idCompra' => '500',
            'imagen' => [UploadedFile::fake()->image('c.jpg', 20, 20)]]);
        $this->assertFileExists($fotos.'500_2.jpg');
    }

    /** El contrato nace con su foto en 500_.jpg: la que se sube después no la reemplaza (WCD-SEC-016). */
    public function test_la_foto_del_contrato_no_se_reemplaza_al_subir_otra(): void
    {
        $fotos = $this->publica.'/public/imagen/13/compras/500/';
        mkdir($fotos, 0777, true);
        file_put_contents($fotos.'500_.jpg', 'foto original');
        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha', 'idCompra' => '500',
            'imagen' => [UploadedFile::fake()->image('otra.jpg', 20, 20)]])->assertStatus(303);
        $this->assertSame('foto original', file_get_contents($fotos.'500_.jpg'));
        $this->assertFileExists($fotos.'500_1.jpg');
    }

    /** Otra persona subió una foto entre la cuenta y el guardado: cada una queda con su número (WCD-FIX-033). */
    public function test_dos_subidas_a_la_vez_no_se_tapan(): void
    {
        $fotos = $this->publica.'/public/imagen/13/compras/500';
        mkdir($fotos, 0777, true);
        $servicio = app(ImagenesService::class);
        $this->assertSame([0, '500_.jpg'], $servicio->apartarNombre($fotos, 500, -1));
        $this->assertSame([1, '500_1.jpg'], $servicio->apartarNombre($fotos, 500, -1));
        file_put_contents($fotos.'/500_2.jpg', 'foto de otra persona');
        $this->assertSame([3, '500_3.jpg'], $servicio->apartarNombre($fotos, 500, 1));
        $this->assertSame('foto de otra persona', file_get_contents($fotos.'/500_2.jpg'));
    }

    public function test_compra_ajena_o_sin_archivos_no_escribe(): void
    {
        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha', 'idCompra' => '77',
            'imagen' => [UploadedFile::fake()->image('a.jpg', 20, 20)]])->assertStatus(303);
        $this->assertStringContainsString('La compra no existe.', $this->archivoSesion());
        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha', 'idCompra' => '500'])->assertStatus(303);
        $this->assertStringContainsString('Seleccione al menos una imagen para subir.', $this->archivoSesion());
        $this->conSesion([1])->post('/imagenes/C_Imagenes/subirImagen', ['csrf_diamond' => 'ficha'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/dashboard');
        $this->assertDirectoryDoesNotExist($this->publica.'/public/imagen');
    }

    public function test_entrega_la_foto_solo_si_es_imagen_y_con_ids_enteros(): void
    {
        $fotos = $this->publica.'/public/imagen/13/compras/500/';
        mkdir($fotos, 0777, true);
        UploadedFile::fake()->image('x.jpg', 10, 10)->move($fotos, '500_2.jpg');
        file_put_contents($fotos.'500_.jpg', 'no es imagen');
        $this->conSesion([1])->get('/foto_compra?idCompra=500&n=2')->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->conSesion([1])->get('/foto_compra?idCompra=500')->assertNotFound();
        $this->conSesion([1])->get('/foto_compra?idCompra=500&n=../2')->assertNotFound();
        $this->conSesion([1])->get('/imagenes/C_Imagenes/contar?idCompra=500')->assertContent('2');
    }

    public function test_pantalla_sin_parametros_va_a_la_404_de_codeigniter(): void
    {
        $this->conSesion([1])->get('/subir_imagenes')->assertStatus(307)->assertHeader('Location', 'http://wolfcore.test/C_Error/error404');
    }

    private function archivoSesion(): string
    {
        return (string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32));
    }

    /**
     * @param  list<int>  $permisos
     */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA', 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
