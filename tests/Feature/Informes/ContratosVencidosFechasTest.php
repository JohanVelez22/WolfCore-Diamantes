<?php

namespace Tests\Feature\Informes;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Vencidos › Imprimir contratos vencidos (docs/modulos/2-impresiones.md): permiso 37, fechas del negocio de la
 * sesión y enlace al PDF que sigue en CodeIgniter. El HTML completo se compara en tests/Paridad/casos/2-impresiones.php.
 */
class ContratosVencidosFechasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_fechas_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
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

    public function test_exige_el_permiso_37_y_lista_las_fechas_del_negocio_con_enlace_al_pdf(): void
    {
        $this->conSesion([69])->get('/contratos_vencidos_fechas')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');

        DB::shouldReceive('select')->once()
            ->withArgs(fn (string $sql, array $parametros): bool => str_contains($sql, "retiro_tipo = 'D'") && $parametros === [13])
            ->andReturn([(object) ['retiro_fecha' => '2026-12-20'], (object) ['retiro_fecha' => '2026-11-30']]);

        $this->conSesion([37])->get('/contratos_vencidos_fechas')->assertOk()
            ->assertSee('Imprimir Contratos Vencidos')
            ->assertSeeInOrder(['2026-12-20', '2026-11-30'])
            ->assertSee('href="http://wolfcore.test/imprimir_contratos_vencidos?fecha=2026-12-20"', false);
    }

    /** @param  list<int>  $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
