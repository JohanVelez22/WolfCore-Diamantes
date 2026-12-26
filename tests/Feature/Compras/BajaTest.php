<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\BajaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

/**
 * Dar de baja (docs/modulos/4-baja.md): el permiso depende del tipo, la respuesta negativa de la base (otra operación
 * la cambió entre la consulta y la baja) vuelve con su aviso y el motivo llega en mayúsculas y sin espacios de más.
 * Pantallas y bajas reales se comparan contra CodeIgniter en tests/Paridad/casos/4-baja.php.
 */
class BajaTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_baja_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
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

    public function test_mayores_sin_permiso_41_responde_sin_permiso(): void
    {
        $bajas = $this->falso(-999);
        $this->darBaja('5')->assertStatus(403)->assertExactJson(['error' => 'Sin permiso']);
        $this->assertSame([], $bajas->motivos);
    }

    public function test_cambio_de_estado_en_la_base_vuelve_con_el_aviso(): void
    {
        $bajas = $this->falso(-999);
        $this->darBaja('2')->assertOk()->assertExactJson(['error' => 'La compra no está para venta']);
        $this->assertSame(['ARTÍCULO DAÑADO EN VITRINA'], $bajas->motivos);
    }

    public function test_baja_hecha_devuelve_la_compra_para_la_constancia(): void
    {
        $this->falso(321);
        $this->darBaja('2')->assertOk()->assertExactJson(['exito' => 'La compra 1234 fue dada de baja', 'compra_id' => 77]);
    }

    /** R-009: con la aprobación prendida la baja es una solicitud; el inventario no cambia. */
    public function test_con_aprobacion_la_baja_queda_como_solicitud(): void
    {
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }

            public function booleano(string $clave, bool $defecto = false): bool
            {
                return $clave === 'baja_con_aprobacion';
            }
        });
        $bajas = $this->falso(501);
        $this->darBaja('2')->assertOk()->assertJsonPath('solicitud', 501)->assertJsonMissingPath('compra_id');
        $this->assertSame(['ARTÍCULO DAÑADO EN VITRINA'], $bajas->solicitudes);
        $this->assertSame([], $bajas->motivos);

        $bajas->resultado = -995;
        $this->darBaja('2')->assertExactJson(['error' => 'Esa compra ya tiene una solicitud de baja por aprobar']);
    }

    private function darBaja(string $tipo): TestResponse
    {
        return $this->conSesion()->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/dar_baja_compra', ['csrf_diamond' => 'ficha',
            'compra' => '1234', 'tipo' => $tipo, 'observacion' => "  artículo   dañado\n en vitrina "]);
    }

    private function falso(int $resultado): BajaService
    {
        $bajas = new class($resultado) extends BajaService
        {
            /** @var list<string> */
            public array $motivos = [];

            /** @var list<string> */
            public array $solicitudes = [];

            public function __construct(public int $resultado) {}

            public function compra(mixed $numero, mixed $negocio, int $tipo): ?stdClass
            {
                return (object) ['compra_id' => '77', 'compra_compra' => '1234', 'estado_compra_id' => '3', 'compra_estado' => 't'];
            }

            public function darBaja(mixed $compra, mixed $negocio, mixed $usuario, string $observacion): int
            {
                $this->motivos[] = $observacion;

                return $this->resultado;
            }

            public function solicitar(mixed $compra, mixed $negocio, mixed $usuario, string $observacion): int
            {
                $this->solicitudes[] = $observacion;

                return $this->resultado;
            }
        };
        $this->app->instance(BajaService::class, $bajas);

        return $bajas;
    }

    private function conSesion(): static
    {
        $control = str_repeat('0', 140);
        $control[39] = '1'; // permiso 40: Dar de baja compras almacén
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'negocios' => [13 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
