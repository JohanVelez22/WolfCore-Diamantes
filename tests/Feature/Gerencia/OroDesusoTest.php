<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\OroDesusoService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Oro en Desuso (docs/modulos/1-oro-desuso.md): permiso, aviso sin permisos de Dar de Baja, búsqueda y
 * solo AJAX. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-oro-desuso.php.
 */
class OroDesusoTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_oro_'.bin2hex(random_bytes(4));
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
        $this->app->instance(OroDesusoService::class, new class($this) extends OroDesusoService
        {
            public function __construct(private OroDesusoTest $prueba) {}

            public function candidatos(int $negocio, string $fecha, string $q): array
            {
                $this->prueba->consultas[] = [$negocio, $fecha, $q];

                return [];
            }

            public function lotes(int $negocio): array
            {
                return [(object) ['lote_id' => '4', 'fecha' => '2026-12-10 10:15', 'usuario' => 'ana', 'observacion' => '<b>x</b>',
                    'articulos' => '1', 'peso' => '3.25', 'costo' => '400000', 'valor_venta' => '650000', 'codigos' => '123']];
            }
        });
    }

    public function test_exige_el_permiso_119(): void
    {
        $this->conSesion([40])->get('/oro_desuso')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([40])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/oro_desuso_datos')->assertForbidden();
        $this->assertSame([], $this->consultas);
    }

    public function test_historial_escapado_y_aviso_sin_permiso_de_baja(): void
    {
        $this->conSesion([119])->get('/oro_desuso')->assertOk()
            ->assertSee('no tiene permiso de Dar de Baja')
            ->assertSee('&lt;b&gt;x&lt;/b&gt;', false)
            ->assertSee('3,25 g');
        $this->conSesion([119, 40])->get('/oro_desuso')->assertOk()->assertDontSee('no tiene permiso de Dar de Baja');
    }

    public function test_busqueda_recortada_y_solo_ajax(): void
    {
        $this->conSesion([119])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/oro_desuso_datos?q='.rawurlencode('  '.str_repeat('a', 70)))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame([[13, '2026-12-21', str_repeat('a', 60)]], $this->consultas);
        $this->flushHeaders()->conSesion([119])->get('/oro_desuso_datos')->assertNotFound();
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
