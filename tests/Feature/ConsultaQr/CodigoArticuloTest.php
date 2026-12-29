<?php

namespace Tests\Feature\ConsultaQr;

use App\Support\Qr\CodigoArticulo;
use App\Support\Qr\Metodos;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** WCD-REQ-017: qué se entiende de una etiqueta (docs/modulos/9-conteo-qr.md). */
class CodigoArticuloTest extends TestCase
{
    /** @return array<string, array{string, array<string, int>|null}> */
    public static function codigos(): array
    {
        return [
            'etiqueta de hoy' => ['https://diamondpei.com/diamond_nuevo/i?c=475806', ['compra' => 475806]],
            'etiqueta con la dirección anterior' => ['diamondpei.com/i?c=12', ['compra' => 12]],
            'lector USB con teclado en español' => ['httpsÑ--diamondpei.com-diamond_nuevo-i_c¿475806', ['compra' => 475806]],
            'código de barras o digitado' => [" 34567\r\n", ['numero' => 34567]],
            'otra página' => ['https://otra.com/taxi?c=5', null],
            'número demasiado largo' => ['99999999999999', null],
            'id demasiado largo' => ['http://x/i?c=99999999999999', null],
            'vacío' => ['', null],
        ];
    }

    /** @param array<string, int>|null $esperado */
    #[DataProvider('codigos')]
    public function test_reconoce_las_etiquetas_del_programa(string $texto, ?array $esperado): void
    {
        $this->assertSame($esperado, CodigoArticulo::leer($texto));
    }

    public function test_el_qr_del_contrato_impreso_sirve_si_su_firma_es_correcta(): void
    {
        config(['wolfcore.qr.llave' => 'llave-de-prueba']);
        $base = 'https://diamondpei.com/diamond_nuevo/consulta_vista_cliente?';

        $this->assertSame(['compra' => 5], CodigoArticulo::leer($base.Metodos::encriptar('CompraId=5')));
        $this->assertNull(CodigoArticulo::leer($base.base64_encode('semillada=7089&di=456&CompraId=5&f=0000000000000000semilla')));
    }
}
