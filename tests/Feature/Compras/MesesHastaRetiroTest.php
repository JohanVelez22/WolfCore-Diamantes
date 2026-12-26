<?php

namespace Tests\Feature\Compras;

use App\Services\Compras\ConsultaComprasService;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FIX-025 (D-20): los meses de un contrato retirado salen de su propio retiro. El original unía el número del contrato
 * con el id interno y mostraba los de otro. Usa PostgreSQL real con una base sintética propia, como IntegridadTest.
 */
class MesesHastaRetiroTest extends TestCase
{
    private const BASE = 'wolfcore_meses_retiro_sintetica';

    protected function setUp(): void
    {
        parent::setUp();
        $host = getenv('WOLFCORE_PG_HOST') ?: '127.0.0.1';
        $puerto = getenv('WOLFCORE_PG_PUERTO') ?: '5432';
        $usuario = getenv('WOLFCORE_PG_USUARIO') ?: 'wolfcore_prueba';
        $clave = getenv('WOLFCORE_PG_CLAVE') ?: '';
        try {
            $pdo = new PDO("pgsql:host={$host};port={$puerto};dbname=postgres", $usuario, $clave, [PDO::ATTR_TIMEOUT => 2]);
            $pdo->exec('DROP DATABASE IF EXISTS '.self::BASE);
            $pdo->exec('CREATE DATABASE '.self::BASE);
        } catch (Throwable $e) {
            $this->markTestSkipped('Sin PostgreSQL para pruebas ('.$e->getMessage().')');
        }
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $host, 'port' => $puerto, 'database' => self::BASE,
                'username' => $usuario, 'password' => $clave, 'search_path' => 'dipei',
            ]),
        ]);
        DB::purge('pgsql');
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.compra (compra_id int, compra_compra int, compra_fechaco date);
            CREATE TABLE dipei.retiro (retiro_id int, fk_compra int, retiro_compra int, retiro_fecha date, retiro_estado boolean);

            INSERT INTO dipei.compra VALUES (500, 40, '2026-01-10'), (700, 500, '2025-01-10'), (800, 41, '2026-01-10');
            -- El retiro 1 es del contrato 500 (número 40); el 2 es de otro contrato cuyo número es 500
            INSERT INTO dipei.retiro VALUES (1, 500, 40, '2026-04-15', true), (2, 700, 500, '2026-12-01', true),
                -- Contrato 800: un retiro anulado y después el que vale
                (3, 800, 41, '2026-02-10', false), (4, 800, 41, '2026-06-10', true);
            SQL);
    }

    public function test_cuenta_hasta_el_retiro_activo_del_mismo_contrato(): void
    {
        $consultas = app(ConsultaComprasService::class);

        $this->assertSame(4, $consultas->mesesHastaRetiro(500), 'Del 10 de enero al 15 de abril: tres meses y uno empezado');
        $this->assertSame(5, $consultas->mesesHastaRetiro(800), 'El retiro anulado no cuenta');
        $this->assertSame(0, $consultas->mesesHastaRetiro(999), 'Sin retiro');
    }
}
