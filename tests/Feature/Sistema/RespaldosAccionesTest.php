<?php

namespace Tests\Feature\Sistema;

use App\Services\Sistema\RespaldosPermisoService;
use App\Services\Sistema\RespaldosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

/**
 * Copias de Seguridad: conservar y descargar (docs/modulos/4-sistema.md §8), sin base de datos. Las respuestas y el
 * efecto en dipei.respaldo se comparan contra CodeIgniter en tests/Paridad/casos/4-sistema.php.
 */
class RespaldosAccionesTest extends TestCase
{
    private string $carpeta;

    /** @var list<array{0: int, 1: array<string, mixed>}> */
    public array $cambios = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_resp_acc_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        mkdir($this->carpeta.'/respaldos');
        file_put_contents($this->carpeta.'/respaldos/wc_1.dump', 'PGDMP prueba');
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'wolfcore.respaldos' => ['dir' => $this->carpeta.'/respaldos'],
        ]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(RespaldosService::class, new class($this) extends RespaldosService
        {
            public function __construct(private RespaldosAccionesTest $prueba) {}

            public function obtener(mixed $id): ?stdClass
            {
                return match ((string) $id) {
                    '1' => (object) ['respaldo_id' => 1, 'respaldo_estado' => 'OK', 'respaldo_archivo' => 'wc_1.dump', 'respaldo_archivos' => null,
                        'respaldo_sha256' => str_repeat('a', 64).' ', 'respaldo_archivos_sha256' => null, 'descargas' => '2'],
                    '2' => (object) ['respaldo_id' => 2, 'respaldo_estado' => 'ELIMINADO', 'respaldo_archivo' => 'wc_2.dump', 'descargas' => '0'],
                    default => null,
                };
            }

            public function actualizar(int $id, array $datos): void
            {
                $this->prueba->cambios[] = [$id, $datos];
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.'/respaldos/*') ?: []);
        rmdir($this->carpeta.'/respaldos');
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_conservar_solo_respaldos_con_archivos_y_solo_ajax(): void
    {
        $this->post_('respaldos_conservar', ['id' => '1', 'conservar' => '1'], [100])
            ->assertExactJson(['ok' => true, 'mensaje' => 'Respaldo #1 marcado para conservar: la retención no lo elimina.']);
        $this->post_('respaldos_conservar', ['id' => '2', 'conservar' => '1'], [100])
            ->assertExactJson(['ok' => false, 'mensaje' => 'El respaldo no existe o ya no tiene archivos.']);
        $this->post_('respaldos_conservar', ['id' => '1', 'conservar' => '1'], [100], false)->assertNotFound();
        $this->assertSame([[1, ['respaldo_conservar' => true]]], $this->cambios);
    }

    /** R-010: el permiso 102 ya no alcanza; decide la autorización personal y el intento también se anota. */
    public function test_descargar_exige_la_autorizacion_personal_y_registra_la_descarga(): void
    {
        $permiso = $this->permisoDescarga(false);
        $this->post_('respaldos_descargar', ['id' => '1'], [100, 102], false)->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([[25, 1, 'bd']], $permiso->registro);
        $this->assertSame([], $this->cambios);

        $permiso->si = true;
        $permiso->registro = [];
        $r = $this->post_('respaldos_descargar', ['id' => '1'], [100], false)->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="wc_1.dump"')
            ->assertHeader('X-Respaldo-SHA256', str_repeat('a', 64))
            ->assertHeader('Content-Length', '12');
        $this->assertSame('PGDMP prueba', $r->streamedContent());
        $this->assertSame([[25, 1, 'bd']], $permiso->registro);
        $this->assertSame(1, $this->cambios[0][0]);
        $this->assertSame(3, $this->cambios[0][1]['descargas']);
        $this->assertSame(25, $this->cambios[0][1]['descargado_por']);

        $this->post_('respaldos_descargar', ['id' => '1', 'parte' => 'archivos'], [100], false)->assertNotFound()->assertSee('El archivo del respaldo no existe.');
        $this->post_('respaldos_descargar', ['id' => '2'], [100], false)->assertNotFound();
        $this->assertCount(1, $this->cambios);
    }

    public function test_solo_un_administrador_da_el_permiso_de_descargar(): void
    {
        $permiso = $this->permisoDescarga(true);
        $datos = ['usuario' => '8', 'motivo' => 'Respaldo de la oficina'];
        $this->post_('respaldos_autorizar', $datos, [100, 102], false)->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $permiso->otorgados);

        $permiso->esAdministrador = true;
        $this->post_('respaldos_autorizar', $datos, [100], false);
        $this->assertSame([[25, 8, 'Respaldo de la oficina']], $permiso->otorgados);
    }

    private function permisoDescarga(bool $autorizado): RespaldosPermisoService
    {
        $permiso = new class($autorizado) extends RespaldosPermisoService
        {
            /** @var list<array{0: int, 1: int|null, 2: string}> */
            public array $registro = [];

            /** @var list<array{0: int, 1: int, 2: string}> */
            public array $otorgados = [];

            public bool $esAdministrador = false;

            public function __construct(public bool $si) {}

            public function autorizado(int $usuario): bool
            {
                return $this->si;
            }

            public function administra(int $usuario): bool
            {
                return $this->esAdministrador;
            }

            public function registrarDescarga(int $usuario, ?int $respaldo, string $parte, ?string $ip): bool
            {
                $this->registro[] = [$usuario, $respaldo, $parte];

                return $this->si;
            }

            public function autorizar(int $administrador, int $usuario, string $motivo): void
            {
                $this->otorgados[] = [$administrador, $usuario, $motivo];
            }
        };
        $this->app->instance(RespaldosPermisoService::class, $permiso);

        return $permiso;
    }

    /**
     * @param  array<string, string>  $datos
     * @param  list<int>  $permisos
     */
    private function post_(string $ruta, array $datos, array $permisos, bool $ajax = true): TestResponse
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $id = str_repeat('7', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));
        $token = str_repeat('c', 32);

        return $this->flushHeaders()->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])
            ->withHeaders($ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : [])
            ->post('/'.$ruta, $datos + ['csrf_diamond' => $token]);
    }
}
