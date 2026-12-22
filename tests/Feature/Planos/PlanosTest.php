<?php

namespace Tests\Feature\Planos;

use App\Services\Planos\PlanCuentasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Exportar a Plano, Parámetros Planos y Plan de Cuentas (docs/modulos/3-planos.md): validaciones que responden
 * antes de tocar la base, permisos, descarga del archivo y jerarquía del PUC. Los planos generados se comparan
 * byte a byte contra CodeIgniter en tests/Paridad/casos/3-planos.php.
 */
class PlanosTest extends TestCase
{
    private string $carpeta;

    private string $publica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_planos_'.bin2hex(random_bytes(4));
        $this->publica = $this->carpeta.DIRECTORY_SEPARATOR.'ci';
        mkdir($this->publica.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'planos', 0777, true);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'wolfcore.ruta_publica_ci' => $this->publica]);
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
        @unlink($this->publica.'/public/planos/13.csv');
        @rmdir($this->publica.'/public/planos');
        @rmdir($this->publica.'/public');
        @rmdir($this->publica);
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_sin_prefijo_no_genera_y_avisa(): void
    {
        $this->conSesion([73])->post('/contables', ['csrf_diamond' => 'ficha', 'fechaInicial' => '2026-12-01', 'fechaFinal' => '2026-12-19',
            'tipo' => '1', 'prefijo' => '   ', 'consecutivoInicial' => '1', 'negocioId' => ''])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/exportar_plano?generados');
        $this->assertStringContainsString('No ha ingresado un prefijo.', $this->archivoSesion());
        $this->assertFileDoesNotExist($this->publica.'/public/planos/13.csv');
    }

    public function test_otro_negocio_fuera_de_la_lista_se_niega(): void
    {
        $this->conSesion([73])->post('/contables', ['csrf_diamond' => 'ficha', 'fechaInicial' => '2026-12-01', 'fechaFinal' => '2026-12-19',
            'tipo' => '1', 'prefijo' => 'X', 'consecutivoInicial' => '1', 'negocioId' => '999'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
    }

    public function test_descarga_el_plano_del_negocio_de_la_sesion(): void
    {
        $this->conSesion([73])->get('/descargar_plano')->assertNotFound();
        file_put_contents($this->publica.'/public/planos/13.csv', "CD1,DTE1,1,20261201\r\n");
        $this->conSesion([73])->get('/descargar_plano')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="13.csv"')
            ->assertHeader('Content-Type', 'text/x-comma-separated-values; charset=utf-8')
            ->assertContent("CD1,DTE1,1,20261201\r\n");
    }

    public function test_acciones_de_parametros_y_cuentas_solo_por_ajax_y_con_permiso(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([81])->post('/parametros_guardar', ['csrf_diamond' => 'ficha'])->assertNotFound();
        $this->conSesion([73])->post('/parametros_guardar', ['csrf_diamond' => 'ficha'], $ajax)->assertForbidden()->assertExactJson(['error' => 'Sin permiso']);
        $this->conSesion([81])->post('/plan_cuentas_usos', ['csrf_diamond' => 'ficha', 'id' => '1'], $ajax)->assertForbidden();
        $this->conSesion([90])->post('/plan_cuentas_cuadre', ['csrf_diamond' => 'ficha'])->assertNotFound();
    }

    public function test_validaciones_de_cuenta_y_cuadre_antes_de_la_base(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([90])->post('/plan_cuentas_guardar', ['csrf_diamond' => 'ficha', 'codigo' => '051', 'nombre' => ' ', 'naturaleza' => 'x'], $ajax)
            ->assertOk()->assertExactJson(['ok' => false, 'avisos' => [],
                'mensaje' => 'El código PUC solo lleva dígitos y no empieza en 0. Escriba el nombre de la cuenta. Indique si la cuenta es de naturaleza débito o crédito.']);
        $this->conSesion([90])->post('/plan_cuentas_cuadre', ['csrf_diamond' => 'ficha', 'fechaInicial' => '2026-01-01', 'fechaFinal' => '2026-12-19'], $ajax)
            ->assertExactJson(['ok' => false, 'avisos' => [], 'mensaje' => 'El rango debe ser de hasta 92 días y la fecha final no puede ser anterior a la inicial.']);
        $this->conSesion([90])->post('/plan_cuentas_cuadre', ['csrf_diamond' => 'ficha', 'fechaInicial' => '2026-12-01', 'fechaFinal' => ''], $ajax)
            ->assertExactJson(['ok' => false, 'avisos' => [], 'mensaje' => 'Indique las dos fechas.']);
    }

    public function test_jerarquia_y_naturaleza_del_puc(): void
    {
        $this->assertSame([['1', 'Clase', 'ACTIVO'], ['11', 'Grupo', 'DISPONIBLE'], ['1105', 'Cuenta', 'CAJA'], ['110505', 'Subcuenta', 'MI CAJA']],
            PlanCuentasService::jerarquia('11050501', ['110505' => 'MI CAJA']));
        $this->assertSame('C', PlanCuentasService::naturalezaClase('42355501'));
        $this->assertSame('D', PlanCuentasService::naturalezaClase('61359501'));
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
