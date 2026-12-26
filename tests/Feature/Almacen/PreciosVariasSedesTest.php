<?php

namespace Tests\Feature\Almacen;

use App\Services\Almacen\PreciosAlmacenService;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * Precios Almacén en varias sedes a la vez, por rango de peso y dejando artículos por fuera (WCD-REQ-010,
 * docs/modulos/3-precios-almacen.md). Usa una base sintética propia; nunca toca una base con datos. Sin PostgreSQL se
 * omite y lo dice (mismas variables WOLFCORE_PG_* de IntegridadTest).
 */
class PreciosVariasSedesTest extends TestCase
{
    private const BASE = 'wolfcore_precios_sintetica';

    private const FILTROS = ['tipo' => 0, 'origen' => '', 'grupo' => 0, 'subgrupo' => 0, 'kilataje' => 0, 'desde' => '', 'hasta' => ''];

    private PreciosAlmacenService $precios;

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
        $this->esquema();
        $this->precios = app(PreciosAlmacenService::class);
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        parent::tearDown();
    }

    public function test_solo_ofrece_las_sedes_permitidas_activas_y_que_no_estan_en_consulta(): void
    {
        $sedes = $this->precios->sedes([13, 18, 20, 22]);

        $this->assertSame([22 => 1, 13 => 4], array_map(fn (array $s): int => $s['articulos'], $sedes));
        $this->assertSame([], $this->precios->sedes([]));
    }

    public function test_cambia_varias_sedes_juntas_y_respeta_lo_que_se_dejo_por_fuera(): void
    {
        $r = $this->aplicar([13, 22, 23], ['excluir' => [2]]);

        $this->assertSame(['ok' => true, 'mensaje' => 'Ajuste aplicado a 5 artículo(s) en 3 sedes.', 'ajuste_id' => 1, 'articulos' => 5, 'sedes' => 3], $r);
        $this->assertSame([1 => 110000, 2 => 200000, 3 => 330000, 4 => 440000, 5 => 550000, 6 => 660000], $this->ventas());
        $this->assertSame([99000, 99000], array_map('intval', array_values((array) DB::selectOne('SELECT deco_valor_min_admin, deco_valminven FROM dipei.deco WHERE fk_compra = 1'))));
        $this->assertSame([[13, 3, 800000, 880000], [22, 1, 500000, 550000], [23, 1, 600000, 660000]], array_map(fn (object $a): array => array_map('intval', array_values((array) $a)),
            DB::select('SELECT fk_negocio, ajuste_articulos, ajuste_total_antes, ajuste_total_despues FROM dipei.ajuste_precio ORDER BY ajuste_id')));
        $this->assertSame(1, (int) DB::scalar("SELECT count(DISTINCT ajuste_filtros ->> 'lote') FROM dipei.ajuste_precio"));
        $this->assertStringEndsWith('Se dejaron por fuera 1 artículo(s)', (string) DB::scalar('SELECT ajuste_criterio FROM dipei.ajuste_precio LIMIT 1'));
        $this->assertSame(0, (int) DB::scalar('SELECT count(*) FROM dipei.anotado WHERE sede_evento IS DISTINCT FROM sede::text'), 'Eventos debe decir la sede del artículo');
    }

    public function test_si_una_sede_no_admite_el_cambio_no_cambia_ninguna(): void
    {
        $antes = $this->ventas();
        $r = $this->aplicar([13, 18]);

        $this->assertSame(['ok' => false, 'mensaje' => 'No se pudo aplicar el ajuste; no se cambió ningún precio.'], $r);
        $this->assertSame($antes, $this->ventas());
        $this->assertSame(0, DB::table('dipei.ajuste_precio')->count());
    }

    public function test_si_algo_cambio_despues_de_la_vista_previa_no_aplica(): void
    {
        $firma = $this->firma([13, 22], self::FILTROS);
        DB::table('dipei.compra')->where('compra_id', 5)->update(['fk_estado_compra' => 4]);

        $this->assertStringContainsString('cambió desde la vista previa', $this->precios->aplicar([13, 22], 7, $this->parametros(), $firma)['mensaje']);
        $this->assertSame(100000, $this->ventas()[1]);
    }

    public function test_el_bajo_costo_solo_pide_confirmar_si_queda_marcado(): void
    {
        DB::table('dipei.compra')->where('compra_id', 1)->update(['compra_valorico' => 999999]);

        $this->assertStringContainsString('1 artículo(s) quedarían por debajo del costo', $this->aplicar([13])['mensaje']);
        $this->assertTrue($this->aplicar([13], ['excluir' => [1]])['ok']);
    }

    public function test_el_rango_de_peso_usa_el_peso_de_la_compra_y_deja_fuera_lo_que_no_tiene(): void
    {
        $ids = fn (array $f): array => array_map(fn (object $a): int => (int) $a->compra_id, $this->precios->articulos([13], $f + self::FILTROS));

        $this->assertSame([1, 2, 3, 4], $ids([]));
        $this->assertSame([1, 2], $ids(['peso_min' => 2.0, 'peso_max' => 5.5]));
        $this->assertSame([1, 2], $ids(['peso_max' => 5.5]), 'La compra 4 no tiene peso');
        $this->assertSame([3], $ids(['peso_min' => 5.51]));
        $this->assertSame([2], $ids(['peso_min' => 5.0, 'subgrupo' => 68, 'peso_max' => 6.0]));
    }

    public function test_marca_las_compras_que_tambien_tienen_articulos_de_otra_categoria(): void
    {
        $mixtas = fn (array $f): array => array_column(array_filter($this->precios->calcular($this->precios->articulos([13], $f + self::FILTROS), 'PORCENTAJE', 10.0, 1, true)['filas'],
            fn (array $fila): bool => $fila['mixta']), 'compra_id');

        $this->assertSame([], $mixtas([]));
        $this->assertSame([3], $mixtas(['subgrupo' => 68]));
        $this->assertSame([3], $mixtas(['grupo' => 3]));
        $this->assertSame([3], $mixtas(['kilataje' => 16]));
    }

    public function test_reversar_deshace_todas_las_sedes_menos_la_que_tiene_un_ajuste_posterior(): void
    {
        $antes = $this->ventas();
        $this->aplicar([13, 22, 23]);
        $this->aplicar([22]);
        $this->assertSame([[4, '1', 1], [1, '3', 2]], array_map(fn (object $h): array => [(int) $h->ajuste_id, $h->cuantas, (int) $h->reversables], $this->precios->historial([13, 22, 23])));

        $r = $this->precios->reversar([13, 22, 23], 7, 1);

        $this->assertTrue($r['ok']);
        $this->assertSame('Ajuste reversado en 2 sede(s): 5 artículo(s) volvieron al precio anterior. No se reversó en D04: tiene un ajuste posterior o no admite cambios.', $r['mensaje']);
        $this->assertSame([5 => 605000] + $antes, [5 => $this->ventas()[5]] + $antes);
        $this->assertSame(array_diff_key($antes, [5 => 0]), array_diff_key($this->ventas(), [5 => 0]));
        $this->assertSame('2', $this->precios->historial([13, 22, 23])[1]->reversados);

        // Al deshacer el posterior, el de esa sede vuelve a ser el último y se puede deshacer
        $this->assertTrue($this->precios->reversar([13, 22, 23], 7, 4)['ok']);
        $this->assertTrue($this->precios->reversar([13, 22, 23], 7, 1)['ok']);
        $this->assertSame($antes, $this->ventas());
        $this->assertSame('Solo se puede reversar el último ajuste aplicado.', $this->precios->reversar([13, 22, 23], 7, 1)['mensaje']);
    }

    public function test_no_reversa_en_una_sede_que_no_es_del_usuario(): void
    {
        $this->aplicar([22]);

        $this->assertFalse($this->precios->reversar([13], 7, 1)['ok']);
        $this->assertSame(550000, $this->ventas()[5]);
    }

    /** @param  list<int>  $sedes */
    private function firma(array $sedes, array $filtros): string
    {
        return $this->precios->calcular($this->precios->articulos($sedes, $filtros), 'PORCENTAJE', 10.0, 1, true)['firma'];
    }

    /** @return array<string, mixed> */
    private function parametros(): array
    {
        return ['modo' => 'PORCENTAJE', 'valor' => 10.0, 'redondeo' => 1, 'minimo' => true, 'filtros' => self::FILTROS, 'criterio' => 'Porcentaje +10%', 'bajo_costo' => false];
    }

    /**
     * @param  list<int>  $sedes
     * @param  array<string, mixed>  $otros
     * @return array<string, mixed>
     */
    private function aplicar(array $sedes, array $otros = []): array
    {
        return $this->precios->aplicar($sedes, 7, $otros + $this->parametros(), $this->firma($sedes, self::FILTROS));
    }

    /** @return array<int, int> precio de venta por compra, sin la de la sede en consulta */
    private function ventas(): array
    {
        return array_map('intval', DB::table('dipei.compra')->where('compra_id', '<', 7)->orderBy('compra_id')->pluck('compra_valsal', 'compra_id')->all());
    }

    /** Lo mínimo de dipei que usa Precios Almacén. dipei.anotado hace de Eventos: guarda la sede con la que quedaría cada cambio. */
    private function esquema(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.negocio (negocio_id int PRIMARY KEY, negocio_globus varchar, negocio_nombre_alias varchar, negocio_estado boolean, negocio_solo_consulta boolean, negocio_index int);
            INSERT INTO dipei.negocio VALUES (13, 'D01', 'UNO', true, false, 2), (18, 'D14', 'CATORCE', true, true, 4), (20, 'D18', 'CERRADA', false, false, 5),
                (22, 'D04', 'CUATRO', true, false, 1), (23, 'D21', NULL, true, false, 3);
            CREATE TABLE dipei.usuario (usuario_id int PRIMARY KEY, usuario_usuario varchar);
            INSERT INTO dipei.usuario VALUES (7, 'jefe');
            CREATE TABLE dipei.grupo (grupo_id int PRIMARY KEY, grupo_nombre varchar);
            CREATE TABLE dipei.subgrupo (subgrupo_id int PRIMARY KEY, subgrupo_nombre varchar, fk_grupo int);
            INSERT INTO dipei.grupo VALUES (3, 'JOYAS'), (2, 'HERRAMIENTAS');
            INSERT INTO dipei.subgrupo VALUES (68, 'ORO NAL 16 K', 3), (39, 'TALADRO', 2);
            CREATE TABLE dipei.compra (compra_id int PRIMARY KEY, fk_negocio int, compra_compra int, fk_tipo_compra int, compra_fechaco date, compra_valorico numeric(16,2),
                compra_valsal numeric(16,2), fk_compra_origen int, compra_estado boolean DEFAULT true, fk_estado_compra int DEFAULT 3);
            CREATE TABLE dipei.deco (deco_id serial PRIMARY KEY, fk_compra int, deco_conse int DEFAULT 1, deco_descrip varchar DEFAULT 'ANILLO', deco_peso numeric, deco_peso_oro numeric,
                deco_valor_min_admin numeric(16,2), deco_valminven numeric(16,2), fk_subgrupo int, deco_estado boolean DEFAULT true);
            INSERT INTO dipei.compra (compra_id, fk_negocio, compra_compra, fk_tipo_compra, compra_fechaco, compra_valorico, compra_valsal)
                SELECT v.id, v.sede, v.id, 2, '2026-10-01', 50000, v.id * 100000 FROM (VALUES (1, 13), (2, 13), (3, 13), (4, 13), (5, 22), (6, 23), (7, 18)) v(id, sede);
            INSERT INTO dipei.deco (fk_compra, deco_peso, deco_peso_oro, deco_valor_min_admin, deco_valminven, fk_subgrupo) VALUES
                (1, 2, 0, 90000, 90000, 68), (2, 9, 5.5, NULL, NULL, 68), (3, 4, 0, NULL, NULL, 68), (3, 6, 0, NULL, NULL, 39),
                (4, 0, 0, NULL, NULL, 39), (5, 3, 0, NULL, NULL, 68), (6, 3, 0, NULL, NULL, 68), (7, 3, 0, NULL, NULL, 68);
            CREATE TABLE dipei.ajuste_precio (ajuste_id serial PRIMARY KEY, ajuste_fecha timestamp NOT NULL DEFAULT now(), fk_usuario int, fk_negocio int NOT NULL, ajuste_modo varchar(10),
                ajuste_valor numeric(16,4), ajuste_redondeo int, ajuste_minimo boolean, ajuste_bajo_costo boolean, ajuste_filtros jsonb NOT NULL DEFAULT '{}', ajuste_criterio varchar(500),
                ajuste_articulos int, ajuste_total_antes numeric(18,2), ajuste_total_despues numeric(18,2), ajuste_estado varchar(10) NOT NULL DEFAULT 'APLICADO',
                ajuste_reversa_fecha timestamp, fk_usuario_reversa int, ajuste_reversa_omitidos int);
            CREATE TABLE dipei.ajuste_precio_detalle (ajuste_detalle_id serial PRIMARY KEY, fk_ajuste int NOT NULL REFERENCES dipei.ajuste_precio, fk_compra int NOT NULL,
                valsal_antes numeric(16,2) NOT NULL, valsal_despues numeric(16,2) NOT NULL, decos_antes jsonb NOT NULL, decos_despues jsonb NOT NULL, UNIQUE (fk_ajuste, fk_compra));
            CREATE TABLE dipei.anotado (sede int, sede_evento text);
            CREATE FUNCTION dipei.fn_vigila() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN
                IF (SELECT negocio_solo_consulta FROM dipei.negocio WHERE negocio_id = NEW.fk_negocio) THEN RAISE EXCEPTION 'NEGOCIO CERRADO'; END IF;
                INSERT INTO dipei.anotado VALUES (NEW.fk_negocio, current_setting('diamond.negocio_id', true));
                RETURN NEW; END $$;
            CREATE TRIGGER tr_vigila BEFORE UPDATE OF compra_valsal ON dipei.compra FOR EACH ROW EXECUTE FUNCTION dipei.fn_vigila();
        SQL);
    }
}
