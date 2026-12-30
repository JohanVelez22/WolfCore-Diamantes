<?php

namespace Tests\Unit;

use App\Support\Pagos\MedioPago;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MedioPagoTest extends TestCase
{
    public static function pagos(): array
    {
        return [
            'efectivo predeterminado' => [[], ['medio' => 'EFECTIVO', 'banco' => 0]],
            'banco sin saldo mixto' => [['medio_pago' => ' banco ', 'valor_banco' => '40000'], ['medio' => 'BANCO', 'banco' => 0]],
            'pesos colombianos' => [['medio_pago' => 'mixto', 'valor_banco' => '$ 1.200.000'], ['medio' => 'MIXTO', 'banco' => 1200000]],
            'un peso' => [['medio_pago' => 'MIXTO', 'valor_banco' => '1'], ['medio' => 'MIXTO', 'banco' => 1]],
            'medio desconocido' => [['medio_pago' => 'OTRO'], ['error' => 'Elija cómo pagó el cliente: efectivo, banco o mixto.']],
        ];
    }

    #[DataProvider('pagos')]
    public function test_interpreta_el_medio_y_los_pesos(array $entrada, array $esperado): void
    {
        $this->assertSame($esperado, MedioPago::leer(Request::create('/guardar_renovacion', 'POST', $entrada)));
    }

    public static function valoresInvalidos(): array
    {
        return [[null], [''], ['0'], ['-100'], ['mil'], ['$ .']];
    }

    #[DataProvider('valoresInvalidos')]
    public function test_mixto_exige_un_importe_bancario_positivo(?string $valor): void
    {
        $peticion = Request::create('/guardar_renovacion', 'POST', ['medio_pago' => 'MIXTO', 'valor_banco' => $valor]);
        $this->assertSame(['error' => 'En un pago mixto escriba cuánto pagó por banco.'], MedioPago::leer($peticion));
    }
}
