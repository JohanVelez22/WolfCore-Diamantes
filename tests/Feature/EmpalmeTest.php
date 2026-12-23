<?php

namespace Tests\Feature;

use App\Services\Auditoria\EmpalmeService;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FIN-009: comparación del programa actual con el nuevo sobre dos copias.
 *
 * Usa PostgreSQL real con dos bases sintéticas propias (nunca una base con datos). Sin servidor se omite y lo dice.
 * Variables: las mismas WOLFCORE_PG_* de IntegridadTest; el usuario necesita CREATEDB.
 */
class EmpalmeTest extends TestCase
{
    private const ACTUAL = 'wolfcore_empalme_actual_sintetica';

    private const NUEVA = 'wolfcore_empalme_nueva_sintetica';

    private const RANGO = ['--desde' => '2026-01-01', '--hasta' => '2026-12-31'];

    /** @var array<string, PDO> */
    private array $bases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $host = getenv('WOLFCORE_PG_HOST') ?: '127.0.0.1';
        $puerto = getenv('WOLFCORE_PG_PUERTO') ?: '5432';
        $usuario = getenv('WOLFCORE_PG_USUARIO') ?: 'wolfcore_prueba';
        $clave = getenv('WOLFCORE_PG_CLAVE') ?: '';
        try {
            $servidor = new PDO("pgsql:host={$host};port={$puerto};dbname=postgres", $usuario, $clave, [PDO::ATTR_TIMEOUT => 2]);
            foreach ([self::ACTUAL, self::NUEVA] as $base) {
                $servidor->exec("DROP DATABASE IF EXISTS {$base} WITH (FORCE)");
                $servidor->exec("CREATE DATABASE {$base}");
                $this->bases[$base] = new PDO("pgsql:host={$host};port={$puerto};dbname={$base}", $usuario, $clave);
                $this->bases[$base]->exec(self::ESQUEMA);
            }
        } catch (Throwable $e) {
            $this->markTestSkipped('Sin PostgreSQL para pruebas ('.$e->getMessage().')');
        }
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $host, 'port' => $puerto, 'username' => $usuario, 'password' => $clave, 'search_path' => 'dipei',
            ]),
        ]);
    }

    /** Contrato 1: $ 100.000 al 10 %, dos renovaciones y retroventa. Contrato 2: vigente, paga tres meses debiendo uno. */
    private const ESQUEMA = <<<'SQL'
        CREATE SCHEMA dipei;
        CREATE TABLE dipei.compra (compra_id int, fk_negocio int, compra_fechaco date, compra_valorico numeric(18,2),
            compra_valactual numeric(18,2), compra_sobre numeric(8,4), compra_valpro numeric(18,2), compra_estado boolean DEFAULT true);
        CREATE TABLE dipei.prorroga (prorroga_id int, fk_compra int, fk_nego int, fk_tipo_compra int DEFAULT 1, prorroga_fecha date,
            prorroga_valor numeric(18,2), prorroga_meses int, prorroga_activa boolean DEFAULT true, prorroga_fecha_vence date);
        CREATE TABLE dipei.retiro (retiro_id int, fk_compra int, fk_negocio int, fk_tipo_compra int DEFAULT 1, retiro_fecha date,
            retiro_valor_sobre numeric(16,2), retiro_valor_total numeric(16,2), retiro_tipo char(1), retiro_estado boolean DEFAULT true);
        CREATE TABLE dipei.separado (fk_negocio int, separado_fecha date, separado_valor numeric(16,2), separado_estado boolean);
        CREATE TABLE dipei.abono (fk_negocio int, abono_fecha date, abono_valor numeric(16,2), abono_estado boolean);
        CREATE TABLE dipei.movimiento (fk_negocio int, movimiento_fecha date, movimiento_valor numeric(16,2), movimiento_activo boolean);
        CREATE TABLE dipei.factura (fk_negocio int, factura_fecha date, factura_total numeric(16,2), factura_estado boolean);
        CREATE TABLE dipei.caja (fk_negocio int, caja_fecha date, caja_ingreso numeric(16,2), caja_egreso numeric(16,2), caja_activa boolean);
        CREATE FUNCTION dipei.fn_compra_liquidacion(comprax integer, fecha date, OUT meses integer, OUT valor_mes numeric,
            OUT pagado numeric, OUT debe numeric) LANGUAGE sql STABLE AS $f$
            SELECT x.m, c.compra_valactual * c.compra_sobre, COALESCE(c.compra_valpro, 0),
                   GREATEST(0, x.m * c.compra_valactual * c.compra_sobre - COALESCE(c.compra_valpro, 0))
              FROM dipei.compra c CROSS JOIN LATERAL (SELECT GREATEST(1, (date_part('year', age(fecha, c.compra_fechaco)) * 12
                   + date_part('month', age(fecha, c.compra_fechaco))
                   + CASE WHEN date_part('day', age(fecha, c.compra_fechaco)) > 0 THEN 1 ELSE 0 END)::integer) AS m) x
             WHERE c.compra_id = comprax $f$;
        CREATE FUNCTION dipei.fn_vencimiento_mover(fecha date, vence date, k integer) RETURNS date LANGUAGE sql AS $f$ SELECT vence + 1 $f$;
        INSERT INTO dipei.compra (compra_id, fk_negocio, compra_fechaco, compra_valorico, compra_valactual, compra_sobre, compra_valpro) VALUES
            (1, 13, '2026-01-10', 100000, 100000, 0.1, 20000), (2, 16, '2026-05-01', 200000, 200000, 0.05, 30000);
        INSERT INTO dipei.prorroga (prorroga_id, fk_compra, fk_nego, prorroga_fecha, prorroga_valor, prorroga_meses, prorroga_fecha_vence, prorroga_activa) VALUES
            (10, 1, 13, '2026-02-10', 10000, 1, '2026-03-10', true), (11, 1, 13, '2026-03-10', 10000, 1, '2026-04-10', true),
            (12, 2, 16, '2026-05-20', 30000, 3, '2026-08-01', true), (13, 2, 16, '2026-05-20', 99999, 9, '2027-02-01', false);
        INSERT INTO dipei.retiro VALUES (20, 1, 13, 1, '2026-05-05', 20000, 120000, 'C', true), (21, 9, 13, 2, '2026-05-05', 0, 50000, 'V', true);
        INSERT INTO dipei.caja VALUES (13, '2026-05-05', 120000, 0, true), (13, '2026-05-05', 0, 5000, true), (13, '2026-05-05', 777, 0, false);
        SQL;

    public function test_copias_iguales_cobran_lo_mismo_y_se_avisa_la_renovacion_por_adelantado(): void
    {
        $this->artisan('wolfcore:empalme', ['actual' => self::ACTUAL, 'nueva' => self::NUEVA, '--detalle' => true] + self::RANGO)
            ->expectsOutputToContain('8 comparados, 0 distintos')
            ->expectsTable(['Operación', 'Cobros', 'Cobrado', 'Distintos', 'Diferencia'], [
                ['Retroventas', 1, '20000.00', 0, '0'], ['Renovaciones', 3, '50000.00', 0, '0'],
            ])
            ->expectsTable(['Renovación', 'Sede', 'Fecha', 'Meses pagados', 'Meses que debía', 'Valor'], [
                [12, 16, '2026-05-20', 3, 1, '30000.00'],
            ])
            ->expectsTable(['Días', 'Renovaciones'], [[1, 3]])
            ->assertExitCode(0);
    }

    public function test_detecta_un_total_distinto_en_su_sede(): void
    {
        $this->bases[self::NUEVA]->exec("UPDATE dipei.caja SET caja_ingreso = 119999 WHERE caja_ingreso = 120000;
            INSERT INTO dipei.movimiento VALUES (29, '2026-05-05', 1000, true)");
        $empalme = app(EmpalmeService::class);
        $diferencias = $empalme->totales($empalme->conectar(self::ACTUAL), $empalme->conectar(self::NUEVA))['diferencias'];

        $this->assertSame([
            ['concepto' => 'Caja, ingresos', 'sede' => '13', 'cantidad_actual' => 2, 'cantidad_nuevo' => 2, 'valor_actual' => '120000.00', 'valor_nuevo' => '119999.00'],
            ['concepto' => 'Movimientos', 'sede' => '29', 'cantidad_actual' => 0, 'cantidad_nuevo' => 1, 'valor_actual' => '0.00', 'valor_nuevo' => '1000.00'],
        ], $diferencias);
        $this->artisan('wolfcore:empalme', ['actual' => self::ACTUAL, 'nueva' => self::NUEVA] + self::RANGO)->assertExitCode(1);
        $this->artisan('wolfcore:empalme', ['actual' => self::ACTUAL, 'nueva' => self::NUEVA, '--desde' => '2026-06-01', '--hasta' => '2026-12-31'])->assertExitCode(0);
    }

    public function test_detecta_un_cobro_que_el_programa_nuevo_calcula_distinto(): void
    {
        foreach ($this->bases as $base) {
            $base->exec('UPDATE dipei.retiro SET retiro_valor_sobre = 30000 WHERE retiro_id = 20');
        }
        $empalme = app(EmpalmeService::class);
        $cobros = $empalme->cobros($empalme->conectar(self::NUEVA), '2026-01-01', '2026-12-31');

        $this->assertSame([1, '-10000.00'], [$cobros[0]['distintos'], $cobros[0]['diferencia']]);
        $this->assertSame(0, $cobros[1]['distintos']);
        $this->artisan('wolfcore:empalme', ['actual' => self::ACTUAL, 'nueva' => self::NUEVA] + self::RANGO)->assertExitCode(1);
    }

    public function test_solo_acepta_copias_y_fechas_validas(): void
    {
        $this->artisan('wolfcore:empalme', ['actual' => 'diamond', 'nueva' => self::NUEVA])
            ->expectsOutputToContain('no es una copia')->assertExitCode(2);
        $this->artisan('wolfcore:empalme', ['actual' => self::ACTUAL, 'nueva' => self::NUEVA, '--desde' => '2026-02-31'])->assertExitCode(2);
        $this->artisan('wolfcore:empalme', ['actual' => 'no_existe_prueba', 'nueva' => self::NUEVA])->assertExitCode(2);
    }
}
