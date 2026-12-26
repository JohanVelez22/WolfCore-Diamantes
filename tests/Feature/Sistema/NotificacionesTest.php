<?php

namespace Tests\Feature\Sistema;

use App\Services\Movimientos\CierreCajaService;
use App\Services\Movimientos\CuentasSedesService;
use App\Services\Sistema\NotificacionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Campana de notificaciones (GET notificaciones, auditoría 2026-12-22: daba 404 en Laravel). Sin base de datos:
 * solo AJAX o JSON, grupos según permisos y texto escapado. Las consultas y el JSON completo se comparan contra
 * CodeIgniter en tests/Paridad/casos/0-notificaciones.php.
 */
class NotificacionesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_notif_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->app->instance(NotificacionesService::class, new class extends NotificacionesService
        {
            public function contratosPorVencer(int $negocio, array $tipos, string $desde, string $hasta, int $limite): array
            {
                return $desde === $hasta ? ['cantidad' => 7, 'items' => [(object) ['compra_compra' => '150922', 'fk_tipo_compra' => '1',
                    'compra_fecvenci' => $desde, 'compra_valactual' => '1500000.00', 'descripcion' => 'ANILLO <B> & "ORO"']]] : ['cantidad' => 0, 'items' => []];
            }

            public function separadosPorVencer(int $negocio, array $tipos, string $hasta, int $limite): array
            {
                return ['cantidad' => 0, 'items' => []];
            }

            public function mekanoDisponible(): bool
            {
                return false;
            }
        });
        $this->app->instance(CierreCajaService::class, new class extends CierreCajaService
        {
            public function diasSinCierre(int $negocio, string $desde, string $hasta, int $limite = 10): array
            {
                return [(object) ['fecha' => '2026-12-20', 'operaciones' => '3', 'neto' => '-25000.00']];
            }

            public function lista(int $negocio, string $desde, string $hasta): array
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

    public function test_sin_ajax_ni_json_responde_404(): void
    {
        $this->conSesion([52])->get('/notificaciones')->assertNotFound();
    }

    public function test_grupos_segun_permisos_con_texto_escapado(): void
    {
        $respuesta = $this->conSesion([52, 106])->get('/notificaciones', ['Accept' => 'application/json'])->assertOk();
        $this->assertStringContainsString('\u003CB\u003E \u0026 \u0022ORO\u0022', (string) $respuesta->getContent());
        $respuesta->assertJsonPath('total', 8)
            ->assertJsonPath('grupos.0.clave', 'vencen_hoy')
            ->assertJsonPath('grupos.0.items.0.url', 'http://wolfcore.test/consulta_compras?numero=150922')
            ->assertJsonPath('grupos.0.items.0.detalle', 'Vence 2026-12-21 · $1.500.000')
            ->assertJsonPath('grupos.1.clave', 'caja_sin_cerrar')
            ->assertJsonPath('grupos.1.items.0.detalle', '3 registros · neto $-25.000');
    }

    /** WCD-NOT-002 */
    public function test_dinero_pendiente_entre_sedes_solo_con_el_permiso_150(): void
    {
        $this->mock(CuentasSedesService::class, fn (MockInterface $m) => $m->shouldReceive('avisos')->once()->with(13)->andReturn([
            ['clave' => 'entregar', 'texto' => 'Tiene $80.000 de D04', 'detalle' => '1 prórroga', 'url' => 'http://wolfcore.test/cuentas_sedes?ver=entregar', 'icono' => 'fa-truck', 'urgente' => true]]));

        $this->conSesion([150])->get('/notificaciones', ['Accept' => 'application/json'])->assertJsonPath('total', 1)->assertJsonPath('grupos.0.clave', 'dinero_sedes')
            ->assertJsonPath('grupos.0.items.0', ['texto' => 'Tiene $80.000 de D04', 'detalle' => '1 prórroga', 'url' => 'http://wolfcore.test/cuentas_sedes?ver=entregar']);
        $this->conSesion([])->get('/notificaciones', ['Accept' => 'application/json'])->assertJsonPath('grupos', []);
    }

    public function test_sin_permisos_no_hay_grupos(): void
    {
        $this->conSesion([])->get('/notificaciones', ['X-Requested-With' => 'XMLHttpRequest'])->assertExactJson(['ok' => true, 'total' => 0, 'grupos' => []]);
    }

    /** @param list<int> $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'control' => $control, 'fechaUsuario' => '2026-12-21', 'fechaMin' => '2026-12-21',
            'fechaMax' => '2026-12-21', 'cajeroInvitado' => false, 'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
