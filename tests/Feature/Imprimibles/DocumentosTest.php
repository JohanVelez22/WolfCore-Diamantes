<?php

namespace Tests\Feature\Imprimibles;

use App\Services\Imprimibles\DocumentosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use stdClass;
use Tests\TestCase;

/**
 * PDF con la misma FPDF de CodeIgniter (docs/modulos/2-impresiones.md): permisos, negocios permitidos, 404 sin datos
 * y la respuesta en línea. Los PDF completos se comparan byte a byte contra CodeIgniter en
 * tests/Paridad/casos/2-impresiones.php (salvo la fecha de creación).
 */
class DocumentosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_documentos_'.bin2hex(random_bytes(4));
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

    public function test_sin_datos_responde_la_pagina_de_error_404(): void
    {
        $falso = $this->falso();
        $this->conSesion([3], ['negocios' => [14 => 'OTRO']])->get('/contrato?idCompra=9')
            ->assertNotFound()->assertSee('No se encontraron los datos del contrato para imprimir.');
        $this->conSesion([3])->get('/movimiento?idMovimiento=9')
            ->assertNotFound()->assertSee('No se encontraron los datos del movimiento para imprimir.');
        $this->conSesion([3])->get('/estiquer?idCompra=9&tipoCompra=9')->assertNotFound();
        $this->assertSame([[13, 14], [13]], $falso->negocios);
        $this->conSesion([3])->get('/estiquer')->assertOk()->assertContent('No hay datos');
    }

    public function test_contratos_vencidos_exige_37_u_80_y_entrega_el_pdf_en_linea(): void
    {
        $this->falso();
        $this->conSesion([3])->get('/imprimir_contratos_vencidos?fecha=2026-12-01')
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $respuesta = $this->conSesion([80])->get('/imprimir_contratos_vencidos?fecha=2026-12-01')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Pragma', 'public');
        $this->assertMatchesRegularExpression('/^inline; filename="Contrato_\d{12}\.pdf"$/', (string) $respuesta->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-1.3', (string) $respuesta->getContent());
    }

    private function falso(): DocumentosService
    {
        $falso = new class extends DocumentosService
        {
            /** @var list<list<int>> */
            public array $negocios = [];

            public function contrato(mixed $idCompra, ?array $negocios = null): ?stdClass
            {
                $this->negocios[] = $negocios;

                return null;
            }

            public function movimiento(mixed $idMovimiento, array $negocios): ?stdClass
            {
                $this->negocios[] = $negocios;

                return null;
            }

            public function contratosVencidos(int $negocio, mixed $fecha): array
            {
                return [];
            }

            public function tipoImprimible(int $negocio): ?stdClass
            {
                return (object) ['tipo_impresion' => '1'];
            }
        };
        $this->app->instance(DocumentosService::class, $falso);

        return $falso;
    }

    /**
     * @param  list<int>  $permisos
     * @param  array<string, mixed>  $extra
     */
    private function conSesion(array $permisos, array $extra = []): static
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
        ] + $extra;
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
