<?php

namespace Tests\Feature\Almacen;

use App\Services\Almacen\PreciosAlmacenService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Precios Almacén (docs/modulos/3-precios-almacen.md): el cálculo del precio nuevo y de los mínimos, la
 * validación del criterio, que las acciones sean solo AJAX y el permiso 91. Lo escrito en la base (ajuste,
 * detalle, compra, deco y la reversa) se compara contra CodeIgniter en tests/Paridad/casos/3-precios-almacen.php.
 */
class PreciosAlmacenTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_precios_'.bin2hex(random_bytes(4));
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

    public function test_porcentaje_redondea_y_ajusta_minimos_en_la_misma_proporcion(): void
    {
        $calculo = (new PreciosAlmacenService)->calcular([$this->articulo('1000000', '800000', '900000')], 'PORCENTAJE', 5.0, 1000, true);
        $fila = $calculo['filas'][0];
        $this->assertSame('aplica', $fila['estado']);
        $this->assertSame(1050000.0, $fila['nuevo']);
        $this->assertSame([['deco_id' => 7, 'admin' => 945000.0, 'minven' => 945000.0]], $fila['decos_nuevos']);
        $this->assertSame(['total' => 1, 'aplica' => 1, 'sin_cambio' => 0, 'sin_peso' => 0, 'bajo_minimo' => 0, 'bajo_costo' => 0,
            'total_antes' => 1000000.0, 'total_despues' => 1050000.0], $calculo['resumen']);
    }

    public function test_sin_ajustar_minimo_no_baja_por_debajo_de_el_y_marca_bajo_costo(): void
    {
        $servicio = new PreciosAlmacenService;
        $this->assertSame('bajo_minimo', $servicio->calcular([$this->articulo('1000000', '100000', '950000')], 'PORCENTAJE', -10.0, 1000, false)['filas'][0]['estado']);
        $fila = $servicio->calcular([$this->articulo('1000000', '950000', '500000')], 'PORCENTAJE', -10.0, 1000, false)['filas'][0];
        $this->assertSame('aplica', $fila['estado']);
        $this->assertTrue($fila['bajo_costo']);
        $this->assertSame('sin_peso', $servicio->calcular([$this->articulo('1000000', '1', '1', '0')], 'GRAMO', 250000.0, 1000, true)['filas'][0]['estado']);
        $this->assertSame(1000.0, PreciosAlmacenService::redondear(10.0, 1000));
    }

    public function test_criterio_fuera_de_rango_responde_el_error_sin_calcular(): void
    {
        $this->conSesion([91])->post('/precios_almacen_vista', ['csrf_diamond' => 'ficha', 'modo' => 'PORCENTAJE', 'valor' => '101'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertExactJson(['ok' => false, 'mensaje' => 'El porcentaje debe estar entre -50 y 100 y ser distinto de 0.']);
        $this->conSesion([91])->post('/precios_almacen_vista', ['csrf_diamond' => 'ficha', 'modo' => 'GRAMO', 'valor' => '1.000', 'desde' => '2026-05-01',
            'hasta' => '2026-01-01'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertExactJson(['ok' => false, 'mensaje' => 'La fecha final no puede ser anterior a la inicial.']);
        $this->conSesion([91])->post('/precios_almacen_vista', ['csrf_diamond' => 'ficha', 'modo' => 'PORCENTAJE', 'valor' => '5', 'pesoMin' => '5,5', 'pesoMax' => '2'],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertExactJson(['ok' => false, 'mensaje' => 'El peso «hasta» no puede ser menor que el peso «desde».']);
        $this->conSesion([91])->post('/precios_almacen_vista', ['csrf_diamond' => 'ficha', 'modo' => 'PORCENTAJE', 'valor' => '5', 'sedes' => ''],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertExactJson(['ok' => false, 'mensaje' => 'Escoja al menos una sede.']);
    }

    public function test_no_cambia_precios_en_una_sede_que_no_es_del_usuario(): void
    {
        $this->partialMock(PreciosAlmacenService::class, function ($servicio): void {
            $servicio->shouldReceive('sedes')->with([13])->andReturn([13 => ['nombre' => 'D01', 'corto' => 'D01', 'articulos' => 1]]);
            $servicio->shouldNotReceive('aplicar');
        });
        $this->conSesion([91])->post('/precios_almacen_aplicar', ['csrf_diamond' => 'ficha', 'modo' => 'PORCENTAJE', 'valor' => '5', 'sedes' => '13,22', 'firma' => 'x'],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['ok' => false, 'mensaje' => 'No puede cambiar precios en una de las sedes escogidas. Vuelva a cargar la página.']);
    }

    public function test_acciones_solo_por_ajax_y_con_permiso_91(): void
    {
        $this->conSesion([91])->post('/precios_almacen_reversar', ['csrf_diamond' => 'ficha', 'id' => '1'])->assertNotFound();
        $this->conSesion([3])->post('/precios_almacen_reversar', ['csrf_diamond' => 'ficha', 'id' => '1'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertForbidden();
    }

    private function articulo(string $valsal, string $costo, ?string $minimo, string $peso = '10.5'): object
    {
        return (object) ['compra_id' => '1', 'fk_negocio' => '13', 'mixta' => 'f', 'compra_compra' => '10', 'fk_tipo_compra' => '2', 'compra_fechaco' => '2026-01-01',
            'compra_valorico' => $costo, 'compra_valsal' => $valsal, 'rematado' => 'f', 'descripcion' => 'ANILLO', 'subgrupo' => 'ORO 18K NAL',
            'peso' => $peso, 'minimo' => $minimo, 'decos' => json_encode([['deco_id' => 7, 'admin' => $minimo === null ? null : (float) $minimo,
                'minven' => $minimo === null ? null : (float) $minimo]])];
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
