<?php

namespace Tests\Feature\Imprimibles;

use App\Services\Imprimibles\TiquetesService;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FIX-023: medios de pago del tiquete cuando la venta la guardó el programa original (el id que quedó es el del retiro) y
 * cuando la guardó este (el id es el de la compra). Usa PostgreSQL real con una base sintética propia, como IntegridadTest.
 */
class TiquetesMediosPagoTest extends TestCase
{
    private const BASE = 'wolfcore_tiquetes_sintetica';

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
            CREATE TABLE dipei.factura_detalle (factura_detalle_id int, fk_factura int, fk_compra int, detalle_factura_descripcion varchar,
                detalle_factura_meses int, detalle_factura_valor numeric, detalle_factura_iva numeric, globus_numero int, globus_negocio int,
                cod_compra int, globus_clase int, detalle_factura_importado boolean, cod_numero int, fk_numero int, fk_tipo_compra int);
            CREATE TABLE dipei.deco (fk_compra int, deco_descrip varchar);
            CREATE TABLE dipei.tipo_pago (tipo_pago_id int, tipo_pago varchar);
            CREATE TABLE dipei.facturas_medios_pago (fk_compra_id int, fk_tipo_pago int, valor numeric);
            CREATE TABLE dipei.retiro (retiro_id int, retiro_tipo varchar, retiro_valor_total numeric);
            CREATE TABLE dipei.retiro_detalle (fk_retiro int, retiro_detalle_valor numeric);

            INSERT INTO dipei.tipo_pago VALUES (1, 'EFECTIVO'), (2, 'BANCO');
            -- Factura 1: venta del programa original, compra 500 y retiro 900; guardó 900 en fk_compra_id
            INSERT INTO dipei.retiro VALUES (900, 'V', 150000);
            INSERT INTO dipei.facturas_medios_pago VALUES (900, 1, 150000);
            INSERT INTO dipei.factura_detalle (factura_detalle_id, fk_factura, fk_compra, detalle_factura_descripcion, detalle_factura_valor, fk_numero) VALUES
                (1, 1, 500, 'JOYERIA', 150000, 900),
                -- Factura 2: venta de la compra 900, guardada por este programa con el retiro 1200
                (2, 2, 900, 'JOYERIA', 80000, 1200),
                -- Factura 3: renovación del contrato 900, sin medios de pago propios
                (3, 3, 900, 'PRORROGA', 25000, 77);
            INSERT INTO dipei.retiro VALUES (1200, 'V', 80000);
            INSERT INTO dipei.facturas_medios_pago VALUES (900, 2, 80000);
            SQL);
    }

    public function test_cada_factura_muestra_solo_su_propio_medio_de_pago(): void
    {
        $medios = fn (int $factura) => array_map(fn ($linea) => $linea->medios_pago, app(TiquetesService::class)->detallesFactura($factura));

        $this->assertSame(['EFECTIVO:150000'], $medios(1), 'Venta guardada por el programa original');
        $this->assertSame(['BANCO:80000'], $medios(2), 'Venta guardada por este programa');
        $this->assertSame([null], $medios(3), 'Una renovación no toma el pago de una venta');
    }
}
