<?php

namespace Tests\Feature\Sistema;

use App\Services\Gerencia\PrevencimientosService;
use App\Services\Sistema\ConfiguracionService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Centro de Configuración, acciones AJAX (docs/modulos/3-configuracion.md): validación de las reglas de vencidos
 * antes de tocar la base, texto del aviso de vencimiento y permisos 128 / 129. Lo escrito en la base se compara
 * contra CodeIgniter en tests/Paridad/casos/3-configuracion.php.
 */
class ConfiguracionTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_configuracion_'.bin2hex(random_bytes(4));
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

    public function test_reglas_de_vencidos_invalidas_no_llegan_a_la_base(): void
    {
        $servicio = app(ConfiguracionService::class);
        $this->assertSame('Escriba números enteros en meses pagados (desde y hasta) y meses vencidos.',
            $servicio->guardarParametroVencido(0, 1, '1', '1000', '3', 13)['mensaje']);
        $this->assertSame('Elija el tipo de contrato (Normal, Mayores o Vehículos).', $servicio->guardarParametroVencido(0, 2, '1', '2', '3', 13)['mensaje']);
        $this->assertSame('Meses pagados: «hasta» no puede ser menor que «desde».', $servicio->guardarParametroVencido(0, 1, '5', '2', '3', 13)['mensaje']);
        $this->assertSame('Meses vencidos: de 1 a 120.', $servicio->guardarParametroVencido(0, 1, '1', '2', '0', 13)['mensaje']);
    }

    public function test_texto_del_aviso_con_plantilla_y_con_la_de_siempre(): void
    {
        $contrato = (object) ['cliente' => '  MARÍA   GÓMEZ ', 'numero' => '58110', 'vence' => '2026-12-18', 'dias' => -3, 'valor_prorroga' => 45000];
        $this->assertSame('María Gómez 58110 venció el 18/12/2026 (hace 3 días) $ 45.000 Acérquese pronto para evitar el remate. Informes: 300.',
            PrevencimientosService::textoAviso($contrato, 'PUNTO', ' 300 ', '{cliente} {contrato} {cuando} {valor} {remate}{informes}'));
        $this->assertStringStartsWith('Hola María Gómez, le recordamos que su contrato No. 58110 en PUNTO venció',
            PrevencimientosService::textoAviso($contrato, ' PUNTO ', '', ''));
    }

    public function test_modificar_exige_129_ademas_de_128_y_solo_por_ajax(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([128])->post('/configuracion_conceptos_activo', ['csrf_diamond' => 'ficha', 'id' => '2', 'activo' => '0'], $ajax)
            ->assertForbidden()->assertExactJson(['error' => 'Sin permiso']);
        $this->conSesion([128, 129])->post('/configuracion_guardar', ['csrf_diamond' => 'ficha'], $ajax)
            ->assertOk()->assertExactJson(['ok' => false, 'mensaje' => 'No llegó ningún ajuste para guardar.']);
        $this->conSesion([128, 129])->post('/configuracion_guardar', ['csrf_diamond' => 'ficha'])->assertNotFound();
        $this->conSesion([129])->post('/configuracion_guardar', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden();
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
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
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
