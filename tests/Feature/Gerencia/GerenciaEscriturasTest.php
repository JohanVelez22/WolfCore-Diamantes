<?php

namespace Tests\Feature\Gerencia;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Escrituras de Gerencia de la ola 3 (recalcular Score, metas de Indicadores, precios y purezas del Avalúo):
 * validaciones que responden antes de tocar la base y permisos. Lo escrito se compara contra CodeIgniter en
 * tests/Paridad/casos/3-gerencia-escrituras.php.
 */
class GerenciaEscriturasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_gerencia_'.bin2hex(random_bytes(4));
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
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_solo_por_ajax_y_con_su_permiso(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([115])->post('/score_recalcular', ['csrf_diamond' => 'ficha'])->assertNotFound();
        $this->conSesion([114])->post('/score_recalcular', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden()->assertExactJson(['error' => 'Sin permiso']);
        $this->conSesion([111])->post('/precios_oro_guardar', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden();
        $this->conSesion([111])->post('/precios_oro_subgrupo', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden();
        $this->conSesion([115])->post('/metas_guardar', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden();
        $this->conSesion([114])->post('/metas_guardar', ['csrf_diamond' => 'ficha', 'meta' => ['ventas' => '1']])->assertNotFound();
    }

    public function test_metas_invalidas_no_llegan_a_la_base(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([114])->post('/metas_guardar', ['csrf_diamond' => 'ficha', 'mes' => '2026-12'], $ajax)
            ->assertOk()->assertExactJson(['ok' => false, 'mensaje' => 'No llegaron metas.']);
        $this->conSesion([114])->post('/metas_guardar', ['csrf_diamond' => 'ficha', 'meta' => ['ventas' => '1.000', 'contratos' => '12a']], $ajax)
            ->assertExactJson(['ok' => false, 'mensaje' => 'Revise la meta de Contratos nuevos.']);
        $this->conSesion([114])->post('/metas_guardar', ['csrf_diamond' => 'ficha', 'meta' => ['cartera_vencida' => '1000,01']], $ajax)
            ->assertExactJson(['ok' => false, 'mensaje' => 'Revise la meta de Cartera vencida.']);
        $this->conSesion([114])->post('/metas_guardar', ['csrf_diamond' => 'ficha', 'meta' => ['ventas' => ['1']]], $ajax)
            ->assertExactJson(['ok' => false, 'mensaje' => 'Revise la meta de Ventas.']);
    }

    public function test_precios_invalidos_no_llegan_a_la_base(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $porGramo = ['ok' => false, 'mensaje' => 'Revise los valores por gramo: deben ser números entre $0 y $10.000.000.'];
        $this->conSesion([112])->post('/precios_oro_guardar', ['csrf_diamond' => 'ficha', 'contrato' => ['4' => 'abc']], $ajax)->assertExactJson($porGramo);
        $this->conSesion([112])->post('/precios_oro_guardar', ['csrf_diamond' => 'ficha', 'compra' => ['4' => '10.000.001']], $ajax)->assertExactJson($porGramo);
        $this->conSesion([112])->post('/precios_oro_guardar', ['csrf_diamond' => 'ficha', 'compra' => ['0' => '1']], $ajax)->assertExactJson($porGramo);
        $this->conSesion([112])->post('/precios_oro_guardar', ['csrf_diamond' => 'ficha', 'dolar' => '100.001,00'], $ajax)
            ->assertExactJson(['ok' => false, 'mensaje' => 'El dólar debe ser un número entre $0 y $100.000.']);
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
