<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ComprasService;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * WCD-DEMO-001: los contratos ficticios nunca se crean en una base que no sea de prueba. La creación completa se
 * comprueba en el laboratorio con PostgreSQL (docs/enterprise/DEMOSTRACION.md).
 */
class PrepararDemostracionTest extends TestCase
{
    public function test_no_escribe_en_una_base_que_no_termina_en_prueba(): void
    {
        config(['database.connections.'.config('database.default').'.database' => 'diamond_app']);
        DB::purge();
        $this->mock(ComprasService::class, fn (MockInterface $compras) => $compras->shouldNotReceive('guardarCompra', 'crearCliente'));

        $this->artisan('wolfcore:demostracion')
            ->expectsOutputToContain('no termina en _prueba')
            ->assertFailed();
        $this->artisan('wolfcore:demostracion', ['--desde-cero' => true])
            ->expectsOutputToContain('no termina en _prueba')
            ->assertFailed();
    }
}
