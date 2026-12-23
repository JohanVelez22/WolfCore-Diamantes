<?php

namespace Tests\Feature\Automatizaciones;

use App\Services\Automatizaciones\AutomatizacionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Centro de Automatizaciones (WCD-AUT-001, docs/modulos/7-automatizaciones.md): solo administradores, simulaciones
 * siempre en seco y con historial, próxima ejecución en hora de Colombia.
 */
class AutomatizacionesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_aut_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/',
            'wolfcore.automatizaciones.historial' => $this->carpeta.DIRECTORY_SEPARATOR.'historial.jsonl',
            'wolfcore.avisos.activo' => true, 'funciones.funciones.negocio_solo_consulta' => false]);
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

    public function test_solo_el_administrador_abre_el_centro(): void
    {
        $this->conSesion('f')->get('/automatizaciones')->assertHeader('Refresh');
        $this->conSesion('t')->get('/automatizaciones')->assertOk()
            ->assertSee('Centro de Automatizaciones')->assertSee('Copia de seguridad diaria')->assertSee('Requiere autorización');
    }

    public function test_simular_corre_en_seco_y_queda_en_el_historial(): void
    {
        Artisan::shouldReceive('call')->once()->withArgs(function (string $comando, array $parametros): bool {
            return $comando === 'wolfcore:tareas' && $parametros === ['tarea' => 'respaldo'];
        })->andReturn(0);

        $this->conSesion('t')->post('/automatizaciones/simular', ['csrf_diamond' => 'ficha', 'tarea' => 'respaldo'])->assertRedirect();

        $fila = app(AutomatizacionesService::class)->historial()[0];
        $this->assertSame(['respaldo', true, 'simulacion', 'gerente'], [$fila['clave'], $fila['ok'], $fila['origen'], $fila['usuario']]);
        $this->conSesion('t')->get('/automatizaciones')->assertSee('Simulación en seco');
    }

    public function test_lo_que_hace_envios_reales_no_se_simula_ni_lo_pide_un_cajero(): void
    {
        Artisan::shouldReceive('call')->never();

        $this->conSesion('t')->post('/automatizaciones/simular', ['csrf_diamond' => 'ficha', 'tarea' => 'prevencimientos']);
        $this->conSesion('f')->post('/automatizaciones/simular', ['csrf_diamond' => 'ficha', 'tarea' => 'respaldo']);

        $this->assertSame([], app(AutomatizacionesService::class)->historial(), 'Ni lo bloqueado ni lo que pide un cajero llega a ejecutarse');
    }

    public function test_proxima_ejecucion_en_hora_de_colombia_y_nada_si_esta_apagada(): void
    {
        $servicio = app(AutomatizacionesService::class);
        $ahora = new DateTimeImmutable('2026-12-23 08:15', new DateTimeZone('America/Bogota'));
        $catalogo = $servicio->catalogo();

        $this->assertSame('24/12/2026 2:00 a. m.', $servicio->proxima($catalogo['respaldo'], $ahora));
        $this->assertSame('23/12/2026 8:16 a. m.', $servicio->proxima($catalogo['avisos'], $ahora));
        $this->assertNull($servicio->proxima($catalogo['resumen_ai'], $ahora), 'El canal de Diamantes AI está apagado');
        $this->assertNull($servicio->proxima($catalogo['facturacion'], $ahora));
    }

    private function conSesion(string $admin): static
    {
        $id = str_repeat($admin === 't' ? '8' : '9', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => $admin === 't' ? '7' : '25', 'usuario' => $admin === 't' ? 'gerente' : 'cajera',
            'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA', 'negocioCodigo' => '01', 'admin' => $admin, 'control' => str_repeat('0', 140),
            'fechaUsuario' => '2026-12-23', 'fechaMin' => '2026-12-23', 'fechaMax' => '2026-12-23', 'cajeroInvitado' => false, 'factura' => 't',
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5(($admin === 't' ? '7' : '25').'230916'.'13'),
        ]));
        $this->unencryptedCookies = [];

        return $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => 'ficha']);
    }
}
