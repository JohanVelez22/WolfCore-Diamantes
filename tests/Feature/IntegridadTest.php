<?php

namespace Tests\Feature;

use App\Services\Auditoria\IntegridadService;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FIN-001: auditoría de integridad de solo lectura.
 *
 * Usa PostgreSQL real (las consultas usan intervalos, EXTRACT y transacciones READ ONLY que SQLite no tiene).
 * Crea una base sintética propia, `wolfcore_integridad_sintetica`, con las columnas mínimas de dipei y casos
 * fabricados; nunca toca una base con datos. Sin servidor PostgreSQL la prueba se marca como omitida y lo dice.
 *
 * Variables: WOLFCORE_PG_HOST (127.0.0.1), WOLFCORE_PG_PUERTO (5432), WOLFCORE_PG_USUARIO (wolfcore_prueba),
 * WOLFCORE_PG_CLAVE. El usuario necesita CREATEDB.
 */
class IntegridadTest extends TestCase
{
    private const BASE = 'wolfcore_integridad_sintetica';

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
        $this->crearEsquemaSintetico();
    }

    private function crearEsquemaSintetico(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.factura (factura_id serial, fk_resolucion int, factura_factura int, factura_fecha date);
            CREATE TABLE dipei.prorroga (prorroga_id serial, fk_compra int, fk_nego int, fk_tipo_compra int,
                prorroga_numero int, prorroga_fecha date, prorroga_valor numeric, prorroga_meses int,
                prorroga_activa boolean, prorroga_fecha_creacion timestamptz);
            CREATE TABLE dipei.caja (caja_id serial, fk_negocio int, caja_fecha date, caja_ingreso numeric,
                caja_egreso numeric, caja_activa boolean, fk_numero int, fk_compra int, fk_caja_tipo int);
            CREATE TABLE dipei.compra (compra_id int, compra_compra int, fk_negocio int, fk_estado_compra int DEFAULT 1,
                compra_estado boolean DEFAULT true, compra_fechaco date);
            CREATE TABLE dipei.separado (separado_id int, fk_compra int, fk_negocio int, separado_fecha date, separado_abono numeric,
                separado_estado boolean, cancelado_tipo int, separado_cancelado timestamptz);
            CREATE TABLE dipei.abono (abono_id int, fk_separado int, fk_caja int, abono_valor numeric, abono_fecha date, abono_estado boolean);
            CREATE TABLE dipei.retiro (retiro_id int, fk_compra int, fk_negocio int, fk_tipo_compra int, retiro_fecha date,
                retiro_valor_total numeric, retiro_estado boolean);
            CREATE TABLE dipei.movimiento (movimiento_id serial, fk_negocio int, fk_movimiento_tipo int, movimiento_descripcion varchar);
            CREATE TABLE dipei.compra_rel_abono (compra_fk_origen int, compra_fk_abono int, total_abono numeric);

            -- Factura 435 repetida (carrera del MAX()+1) y 436 única
            INSERT INTO dipei.factura (fk_resolucion, factura_factura, factura_fecha) VALUES
                (178, 435, '2026-05-30'), (178, 435, '2026-05-30'), (178, 436, '2026-05-30'), (179, 435, '2026-05-30');
            -- Contrato 10: doble clic (3 s). Contrato 11: dos pagos legítimos con 2 h de diferencia.
            -- Contrato 12: segunda prórroga anulada. Prórroga sin número en el negocio 29.
            INSERT INTO dipei.prorroga (fk_compra, fk_nego, fk_tipo_compra, prorroga_numero, prorroga_fecha,
                    prorroga_valor, prorroga_meses, prorroga_activa, prorroga_fecha_creacion) VALUES
                (10, 16, 1, 100, '2026-06-01', 50000, 1, true, '2026-06-01 10:00:00'),
                (10, 16, 1, 101, '2026-06-01', 50000, 1, true, '2026-06-01 10:00:03'),
                (11, 16, 1, 102, '2026-06-01', 50000, 1, true, '2026-06-01 10:00:00'),
                (11, 16, 1, 103, '2026-06-01', 50000, 1, true, '2026-06-01 12:00:00'),
                (12, 16, 1, 104, '2026-06-01', 50000, 1, true, '2026-06-01 10:00:00'),
                (12, 16, 1, 104, '2026-06-01', 50000, 1, false, '2026-06-01 10:00:02'),
                (13, 29, 1, NULL, '2026-06-02', 30000, 1, true, '2026-06-02 09:00:00');
            INSERT INTO dipei.caja (fk_negocio, caja_fecha, caja_ingreso, caja_egreso, caja_activa) VALUES
                (16, '9416-04-13', 80000, 0, true), (16, '2026-06-01', 50000, 0, true), (16, '7758-01-01', 1, 0, false);
            INSERT INTO dipei.compra (compra_id) VALUES (20), (21);
            -- WCD-FIN-006. Compras 30 a 34 de almacén; 35 vehículo; 36 marcada SEPARADO sin separado.
            INSERT INTO dipei.compra (compra_id, compra_compra, fk_negocio, fk_estado_compra, compra_fechaco) VALUES
                (30, 3000, 16, 5, '2026-06-01'), (31, 3100, 16, 3, '2026-06-01'), (32, 3200, 16, 3, '2026-06-01'),
                (33, 3300, 16, 3, '2026-06-01'), (34, 3400, 16, 5, '2026-06-01'), (35, 3500, 16, 1, '2026-06-01'),
                (36, 3600, 16, 5, '2026-06-01');
            -- 40: activo y cuadrado (compra 30). 41: activo con abonado 300 y abonos activos que suman 200 (descuadrado; compra 34).
            -- 42: anulado (A-1) con un abono de caja activa. 43: cancelado con su egreso. 44: cancelado sin egreso.
            INSERT INTO dipei.separado VALUES
                (40, 30, 16, '2026-06-01', 100, true, NULL, NULL), (41, 34, 16, '2026-06-01', 300, true, NULL, NULL),
                (42, 31, 16, '2026-06-01', 0, false, NULL, NULL), (43, 32, 16, '2026-06-01', 50, false, 1, '2026-06-05'),
                (44, 33, 16, '2026-06-01', 70, false, 1, '2026-06-05');
            INSERT INTO dipei.caja (caja_id, fk_negocio, caja_fecha, caja_ingreso, caja_egreso, caja_activa, fk_numero, fk_compra, fk_caja_tipo) VALUES
                (500, 16, '2026-06-01', 100, 0, true, 50, 30, 2), (501, 16, '2026-06-01', 80, 0, true, 51, 31, 2),
                (502, 16, '2026-06-01', 60, 0, false, 52, 31, 2), (503, 16, '2026-06-02', 900, 0, true, 60, 35, 21),
                (504, 16, '2026-06-02', 800, 0, false, 61, 35, 21);
            INSERT INTO dipei.abono VALUES (50, 40, NULL, 100, '2026-06-01', true), (51, 42, NULL, 80, '2026-06-01', false),
                (52, 42, 502, 60, '2026-06-01', false), (53, 41, NULL, 200, '2026-06-01', true);
            -- Retiro 60 de vehículo anulado con su ingreso activo (falla); 61 anulado con el ingreso anulado (bien)
            INSERT INTO dipei.retiro VALUES (60, 35, 16, 4, '2026-06-02', 900, false), (61, 35, 16, 4, '2026-06-02', 800, false);
            INSERT INTO dipei.movimiento (fk_negocio, fk_movimiento_tipo, movimiento_descripcion) VALUES (16, 126, 'CANCELADO CLIENTE SEP. COMPRA 3200');
            INSERT INTO dipei.compra_rel_abono VALUES (20, 21, 100000), (20, 99, 100000);
        SQL);
    }

    public function test_detecta_cada_inconsistencia_sembrada(): void
    {
        $r = app(IntegridadService::class)->auditar('2026-01-01');

        $this->assertSame([['resolucion' => 178, 'numero' => 435, 'veces' => 2, 'fecha' => '2026-05-30']], $r['facturas_numero_repetido']['casos']);
        // La 104 está repetida aunque una de las dos esté anulada: el consecutivo igual se imprimió dos veces
        $this->assertSame([104], array_column($r['prorrogas_numero_repetido']['casos'], 'numero'));
        $this->assertSame([29], array_column($r['prorrogas_sin_numero']['casos'], 'negocio'));
        // Solo el doble clic del contrato 10; ni el pago de 2 h después (11) ni la prórroga anulada (12)
        $this->assertSame([[10, 3]], array_map(fn ($c) => [$c['compra'], $c['segundos']], $r['prorrogas_probable_doble_clic']['casos']));
        $this->assertSame(['9416-04-13'], array_column($r['caja_fecha_futura']['casos'], 'fecha'));
        $this->assertSame([99], array_column($r['abono_capital_sin_contrato_nuevo']['casos'], 'contrato_nuevo'));
    }

    /** WCD-FIN-006: separados, abonos y anulación de vehículos (sección 7 de la orden maestra). */
    public function test_detecta_separados_abonos_y_vehiculos_inconsistentes(): void
    {
        $r = app(IntegridadService::class)->auditar('2026-01-01');

        $this->assertSame([[41, '300', '200']], array_map(fn ($c) => [$c['separado'], (string) $c['abonado'], (string) $c['suma_abonos']], $r['separado_abono_descuadrado']['casos']));
        // Solo el abono 51 (su caja por número sigue activa); el 52 tiene la caja anulada
        $this->assertSame([51], array_column($r['abono_de_separado_anulado_con_caja_activa']['casos'], 'abono'));
        $this->assertSame([60], array_column($r['retiro_vehiculo_anulado_con_caja_activa']['casos'], 'retiro'));
        $this->assertSame([44], array_column($r['separado_cancelado_sin_egreso']['casos'], 'separado'));
        $this->assertSame([36], array_column($r['compra_separada_sin_separado_activo']['casos'], 'compra'));
    }

    public function test_el_filtro_de_fecha_excluye_lo_anterior(): void
    {
        $r = app(IntegridadService::class)->auditar('2026-06-02');

        $this->assertSame([], $r['facturas_numero_repetido']['casos']);
        $this->assertSame([], $r['prorrogas_probable_doble_clic']['casos']);
    }

    public function test_no_puede_escribir_y_sigue_si_falta_una_tabla(): void
    {
        DB::unprepared('DROP TABLE dipei.compra_rel_abono');

        $r = app(IntegridadService::class)->auditar('2026-01-01');

        $this->assertStringContainsString('compra_rel_abono', (string) $r['abono_capital_sin_contrato_nuevo']['error']);
        $this->assertCount(1, $r['facturas_numero_repetido']['casos']);
        $this->assertSame(4, DB::table('dipei.factura')->count(), 'la auditoría no modifica datos');
    }

    public function test_el_comando_sale_con_error_si_hay_casos_p0(): void
    {
        $this->artisan('wolfcore:integridad', ['--desde' => '2026-01-01'])->assertExitCode(1);
        $this->artisan('wolfcore:integridad', ['--desde' => 'ayer'])->assertExitCode(2);
    }
}
