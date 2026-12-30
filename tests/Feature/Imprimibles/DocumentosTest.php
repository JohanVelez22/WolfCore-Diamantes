<?php

namespace Tests\Feature\Imprimibles;

use App\Services\Imprimibles\DocumentosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** WCD-UX-013: los artículos van seguidos para que ORIGINAL y COPIA salgan en la misma hoja. */
    #[DataProvider('cantidadesDeArticulos')]
    public function test_original_y_copia_del_contrato_salen_en_una_hoja_con_todos_los_articulos(int $cantidad, int $hojas): void
    {
        $falso = $this->falso();
        $falso->contrato = $this->contratoConArticulos($cantidad);

        $pdf = (string) $this->conSesion([3])->get('/contrato?idCompra=9')->assertOk()->getContent();

        $this->assertSame($hojas, preg_match_all('/\/Type \/Page\b(?!s)/', $pdf));
        $texto = $this->textoPdf($pdf);
        for ($i = 1; $i <= $cantidad; $i++) {
            $this->assertSame(2, substr_count($texto, "$i.\xA0CADENA$i,"), "El artículo $i va en el original y en la copia");
        }
        $this->assertSame(2 * $cantidad, substr_count($texto, "12.50\xA0g"));
        $this->assertSame(2 * $cantidad, substr_count($texto, "11.80\xA0g"));
    }

    /** WCD-DOC-019: el cliente que viene el mismo día del contrato sabe que ese mes ya se cobra; tras un abono ve el capital que queda. */
    public function test_el_contrato_dice_desde_que_dia_se_cuentan_los_meses_y_el_capital_despues_de_un_abono(): void
    {
        $falso = $this->falso();
        $falso->contrato = $this->contratoConArticulos(1);
        $falso->contrato->fecha = '2026-08-30';
        $sinAbono = $this->textoPdf((string) $this->conSesion([3])->get('/contrato?idCompra=9')->assertOk()->getContent());
        $falso->contrato->capital_vigente = $falso->contrato->valor - 200000;
        $conAbono = $this->textoPdf((string) $this->conSesion([3])->get('/contrato?idCompra=9')->assertOk()->getContent());

        $this->assertMatchesRegularExpression('/DESDE EL D.A 30/s', $sinAbono);
        $this->assertStringContainsString('Si viene el mismo d', $sinAbono);
        $this->assertStringNotContainsString('ABONOS A CAPITAL', $sinAbono);
        $this->assertStringContainsString('ABONOS A CAPITAL: $200,000', $conAbono);
    }

    /** @return array<string, array{int, int}> */
    public static function cantidadesDeArticulos(): array
    {
        return [
            'un artículo' => [1, 1],
            'cuatro artículos' => [4, 1],
            'diez artículos' => [10, 1],
            'tantos que la copia pasa entera a otra hoja' => [40, 2],
        ];
    }

    private function contratoConArticulos(int $cantidad): stdClass
    {
        $articulos = array_map(
            fn (int $i): string => "CADENA$i, ORO 18K NACIONAL TEJIDO CARTIER 60 CM- PESO REAL: 12.50 GMS- PESO ESTIMADO: 11.80 GMS",
            range(1, $cantidad),
        );

        return (object) [
            'persona' => 'CLIENTE DE PRUEBA', 'documento' => '1000000001', 'telefono' => '3000000000', 'direccion' => 'CALLE 1 # 2-3',
            'compra' => '10000001', 'sufijo' => '1', 'fecha' => '2026-12-21', 'compra_fechaorig' => '2026-12-21', 'vence' => '2027-04-21',
            'valor' => '4850000', 'sobrecosto' => '0.1', 'plazo' => '4', 'descripcion' => '', 'descripcion_deco' => implode('.- ', $articulos),
            'ciudad' => 'PEREIRA', 'dpto' => 'RISARALDA', 'avaluador' => 'AVALUADOR DE PRUEBA', 'negocio_globus' => 'D01',
            'negocio_nombre' => 'NEGOCIO PRUEBA', 'negocio_nit' => '900', 'negocio_direccion' => 'CALLE 1', 'negocio_telefono' => '1',
        ];
    }

    /** Texto del PDF sin cortes de línea: une las cadenas (…) Tj de las páginas descomprimidas. */
    private function textoPdf(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $flujos);
        $contenido = implode('', array_map(fn (string $flujo): string => (string) @gzuncompress($flujo), $flujos[1]));
        preg_match_all('/\((.*?)(?<!\\\\)\) Tj/s', $contenido, $cadenas);

        return implode('', $cadenas[1]);
    }

    private function falso(): DocumentosService
    {
        $falso = new class extends DocumentosService
        {
            /** @var list<list<int>> */
            public array $negocios = [];

            public ?stdClass $contrato = null;

            public function contrato(mixed $idCompra, ?array $negocios = null): ?stdClass
            {
                $this->negocios[] = $negocios;

                return $this->contrato;
            }

            public function retiroCompraOrigen(mixed $compraId, int $negocio): ?string
            {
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
