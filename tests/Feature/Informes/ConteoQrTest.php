<?php

namespace Tests\Feature\Informes;

use App\Services\Informes\ConteoQrService;
use App\Services\Informes\FaltantesInventarioService;
use App\Services\Informes\TrasladoArticulosService;
use App\Support\CodeIgniter\SesionCi;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-REQ-017: conteo del inventario leyendo el QR (docs/modulos/9-conteo-qr.md). Aplica los SQL reales sobre una base sintética
 * propia; nunca toca una base con datos. Sin PostgreSQL se omite y lo dice (variables WOLFCORE_PG_* de IntegridadTest).
 */
class ConteoQrTest extends TestCase
{
    private const BASE = 'wolfcore_conteo_sintetica';

    private const D1 = 13;

    private const D4 = 14;

    private const CAJERA = 25;

    private string $carpeta;

    private ConteoQrService $conteos;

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
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_conteo_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $host, 'port' => $puerto, 'database' => self::BASE,
                'username' => $usuario, 'password' => $clave, 'search_path' => 'dipei',
            ]),
            'wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        DB::purge('pgsql');
        $this->esquema();
        DB::unprepared((string) file_get_contents(database_path('sql/2026-12_inventario_traslados_faltantes.sql')));
        $sql = (string) file_get_contents(database_path('sql/2026-12_conteo_qr.sql'));
        DB::unprepared($sql);
        DB::unprepared($sql); // Se puede repetir
        $this->conteos = app(ConteoQrService::class);
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        File::deleteDirectory($this->carpeta ?? '');
        parent::tearDown();
    }

    public function test_el_conteo_de_almacen_trae_solo_el_almacen_de_la_sede_y_hay_uno_abierto_por_sede(): void
    {
        $id = $this->conteos->abrir(self::CAJERA, self::D1, 'ALMACEN');

        $this->assertSame([1, 2, 5], $this->pendientes($id));
        $this->assertRechaza('ya tiene un conteo abierto', fn () => $this->conteos->abrir(self::CAJERA, self::D1, 'TODO'));
        $this->assertRechaza('Elija qué se va a contar', fn () => $this->conteos->abrir(self::CAJERA, self::D4, 'NADA'));
        $this->assertSame([3], $this->pendientes($this->conteos->abrir(self::CAJERA, self::D4, 'TODO')), 'La otra sede cuenta aparte');
    }

    public function test_cada_lectura_dice_que_paso_y_solo_cuenta_lo_que_esta_en_la_sede(): void
    {
        $id = $this->conteos->abrir(self::CAJERA, self::D1, 'ALMACEN');
        $leer = fn (int $compra, bool $quitar = false): string => $this->conteos->leer($id, self::D1, $compra, $quitar);

        $this->assertSame(['CONTADO', 'REPETIDO', 'QUITADO', 'SIN_LEER', 'CONTADO'], [$leer(1), $leer(1), $leer(1, true), $leer(1, true), $leer(1)]);
        $this->assertSame(['OTRA_SEDE', 'YA_SALIO', 'NO_SE_CUENTA', 'NO_EXISTE'], [$leer(3), $leer(4), $leer(6), $leer(999)]);
        DB::update('UPDATE dipei.compra SET fk_estado_compra = 4 WHERE compra_id = 2');
        $this->assertSame('YA_SALIO', $leer(2), 'Se vendió después de abrir el conteo');
        app(TrasladoArticulosService::class)->entregar([1], self::D1, self::D4, self::CAJERA, 'Luis Mora', '');
        $leer(1, true);
        $this->assertSame('EN_CAMINO', $leer(1));
        DB::insert('INSERT INTO dipei.compra VALUES (7, 950, 13, 2, 3, 100000)');
        $this->assertSame('AGREGADO', $leer(7), 'Entró después de abrir el conteo');
        $this->assertSame(['leidos' => 1, 'total' => 4, 'salieron' => 1], $this->conteos->avance($id));
        $this->assertRechaza('ya no está abierto', fn () => $this->conteos->leer($id, self::D4, 3), 'Una sede no lee en el conteo de otra');
    }

    public function test_al_cerrar_lo_no_leido_pasa_a_faltantes_y_no_se_puede_leer_mas(): void
    {
        $id = $this->conteos->abrir(self::CAJERA, self::D1, 'ALMACEN');
        $this->assertRechaza('no se ha leído ningún artículo', fn () => $this->conteos->terminar($id, self::D1, self::CAJERA));
        $this->conteos->leer($id, self::D1, 1);

        $this->assertSame(2, $this->conteos->terminar($id, self::D1, self::CAJERA));
        $this->assertSame([2, 5], $this->faltantes());
        $this->assertSame([3, 5], DB::table('dipei.compra')->whereIn('compra_id', [2, 5])->orderBy('compra_id')->pluck('fk_estado_compra')->all(), 'Contar no saca nada del inventario');
        $this->assertRechaza('ya no está abierto', fn () => $this->conteos->leer($id, self::D1, 2));
        $this->assertRechaza('ya no está abierto', fn () => $this->conteos->terminar($id, self::D1, self::CAJERA));
    }

    public function test_un_conteo_de_almacen_no_borra_los_faltantes_de_contratos_y_descartar_no_deja_ninguno(): void
    {
        $todo = $this->conteos->abrir(self::CAJERA, self::D1, 'TODO');
        $this->conteos->leer($todo, self::D1, 1);
        $this->conteos->terminar($todo, self::D1, self::CAJERA);
        $this->assertSame([2, 5, 6], $this->faltantes());

        $almacen = $this->conteos->abrir(self::CAJERA, self::D1, 'ALMACEN');
        $this->assertRechaza('por qué se descarta', fn () => $this->conteos->terminar($almacen, self::D1, self::CAJERA, 'no'));
        $this->conteos->leer($almacen, self::D1, 2);
        $this->conteos->terminar($almacen, self::D1, self::CAJERA, 'Se abrió por equivocación');
        $this->assertSame([2, 5, 6], $this->faltantes(), 'El descartado no cuenta');

        $almacen = $this->conteos->abrir(self::CAJERA, self::D1, 'ALMACEN');
        $this->conteos->leer($almacen, self::D1, 2);
        $this->conteos->terminar($almacen, self::D1, self::CAJERA);
        $this->assertSame([1, 5, 6], $this->faltantes(), 'Almacén, del último conteo; el contrato, del que sí lo revisó');
    }

    public function test_la_pantalla_lee_la_etiqueta_el_numero_y_deja_elegir_si_hay_varios(): void
    {
        $this->conSesion([171])->post('/conteo_qr_abrir', ['csrf_diamond' => 'ficha', 'alcance' => 'TODO'])->assertRedirect('http://wolfcore.test/conteo_qr');
        $id = (int) $this->conteos->abierto(self::D1)->id;
        $leer = fn (array $datos) => $this->conSesion([171])->post('/conteo_qr_leer', $datos + ['csrf_diamond' => 'ficha', 'conteo' => $id])->assertOk();

        $leer(['codigo' => 'https://otra-direccion.com/i?c=1'])->assertJsonPath('resultado', 'CONTADO')->assertJsonPath('articulo.descripcion', 'ANILLO DE ORO')->assertJsonPath('avance.leidos', 1);
        $leer(['codigo' => '346'])->assertJsonPath('resultado', 'CONTADO')->assertJsonPath('articulo.id', 2);
        DB::update('UPDATE dipei.compra SET compra_compra = 348 WHERE compra_id = 6'); // El contrato y la compra directa llevan consecutivos distintos
        $leer(['codigo' => '348'])->assertJsonPath('resultado', 'ELEGIR')->assertJsonCount(2, 'opciones');
        $leer(['compra' => 6])->assertJsonPath('resultado', 'CONTADO');
        $leer(['codigo' => '777'])->assertJsonPath('resultado', 'NO_EXISTE');
        $leer(['codigo' => 'https://una-pagina.com/promocion'])->assertJsonPath('resultado', 'NO_EXISTE');
        $leer(['codigo' => 'http://x/i?c=3'])->assertJsonPath('resultado', 'OTRA_SEDE');
        $leer(['codigo' => 'http://x/i?c=1', 'conteo' => $id + 1])->assertJsonPath('resultado', 'CERRADO');

        $this->conSesion([171])->get('/conteo_qr_lista?ver=faltan')->assertJsonCount(1, 'filas')->assertJsonPath('filas.0.numero', '348');
        $this->conSesion([171])->get('/conteo_qr_lista?ver=leidos&q=anillo')->assertJsonCount(1, 'filas');
        $this->conSesion([171])->get('/conteo_qr')->assertOk()->assertSee('id="cqLeidos">3<', false);
        $this->conSesion([171])->post('/conteo_qr_terminar', ['csrf_diamond' => 'ficha', 'conteo' => $id, 'accion' => 'cerrar']);
        $this->assertSame([5], $this->faltantes());
        $this->conSesion([171])->get('/conteo_qr')->assertOk()->assertSee('Empezar un conteo');
    }

    public function test_sin_el_permiso_171_no_se_cuenta(): void
    {
        $this->conSesion([87, 158])->post('/conteo_qr_abrir', ['csrf_diamond' => 'ficha', 'alcance' => 'TODO']);

        $this->assertNull($this->conteos->abierto(self::D1));
    }

    public function test_venta_y_separar_reciben_el_numero_solo_si_el_articulo_esta_en_la_sede(): void
    {
        $leer = fn (string $codigo, int $tipo = 2) => $this->conSesion([18])->post('/qr_articulo', ['csrf_diamond' => 'ficha', 'codigo' => $codigo, 'tipo' => $tipo])->assertOk();

        $leer('http://x/i?c=1')->assertExactJson(['numero' => 345, 'recibido' => 0]);
        $leer('345')->assertExactJson(['numero' => 345]);
        $leer('http://x/i?c=3')->assertJsonMissingPath('numero')->assertJsonStructure(['error']);
        $leer('http://x/i?c=6')->assertExactJson(['error' => 'Ese código no es de un artículo del almacén.']);
        $leer('http://x/i?c=1', 5)->assertExactJson(['error' => 'La compra N.º 345 es COMPRA DIRECTA. Ábrala en la pantalla de ese tipo.']);
        $traslados = app(TrasladoArticulosService::class);
        $traslados->recibir($traslados->entregar([3], self::D4, self::D1, self::CAJERA, 'Luis Mora', ''), self::D1, self::CAJERA, [3], '');
        $leer('http://x/i?c=3')->assertExactJson(['numero' => 345, 'recibido' => 3]);
    }

    /** @return list<int> */
    private function pendientes(int $conteo): array
    {
        return array_map(fn ($f): int => (int) $f->id, $this->conteos->lista($conteo, false));
    }

    /** @return list<int> */
    private function faltantes(): array
    {
        $ids = array_map(fn ($f): int => (int) $f->compra_id, app(FaltantesInventarioService::class)->lista(self::D1, false));
        sort($ids);

        return $ids;
    }

    private function assertRechaza(string $motivo, callable $operacion): void
    {
        try {
            $operacion();
        } catch (QueryException $e) {
            $this->assertStringContainsString($motivo, $e->getMessage());

            return;
        }
        $this->fail("Debía rechazarse: $motivo");
    }

    /** @param list<int> $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 180);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        $this->app->forgetScopedInstances();
        foreach (Route::getRoutes() as $ruta) {
            $ruta->flushController();
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => (string) self::CAJERA, 'usuario' => 'cajera', 'negocioId' => (string) self::D1, 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-29',
            'fechaMin' => '2026-12-29', 'fechaMax' => '2026-12-29', 'cajeroInvitado' => false, 'negocios' => [self::D1 => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5(self::CAJERA.'230916'.self::D1),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }

    /** Lo mínimo de dipei que se usa. 1, 2 y 5: almacén de D1; 3: almacén de D4; 4: vendido; 6: contrato de D1. */
    private function esquema(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.negocio (negocio_id int PRIMARY KEY, negocio_globus varchar, negocio_estado boolean DEFAULT true, negocio_solo_consulta boolean NOT NULL DEFAULT false);
            CREATE TABLE dipei.perfil (perfil_id int PRIMARY KEY, perfil_control varchar);
            CREATE TABLE dipei.usuario (usuario_id int PRIMARY KEY, usuario_usuario varchar, usuario_nombre varchar, usuario_admin boolean, usuario_estado boolean DEFAULT true);
            CREATE SEQUENCE dipei.menu_id_seq;
            CREATE TABLE dipei.menu (menu_id int PRIMARY KEY, menu_id_padre int, menu_orden int, menu_nombre varchar, menu_referencia varchar,
                menu_icono varchar, menu_estado boolean, menu_nivel int, menu_nombre_largo varchar, menu_link boolean);
            CREATE TABLE dipei.configuracion (configuracion_id serial PRIMARY KEY, clave varchar UNIQUE, grupo varchar, orden int, nombre varchar, descripcion text, tipo varchar, valor text, valor_defecto text,
                minimo int, maximo int, unidad varchar, opciones text, variables text, actualizado timestamptz, fk_usuario int);
            CREATE TABLE dipei.peticion (peticion_tipo varchar, peticion_estado varchar, peticion_datos json);
            CREATE TABLE dipei.tipo_compra (tipo_compra_id int, descripcion_compra varchar);
            CREATE TABLE dipei.estado_compra (estado_compra_id int, estado_compra varchar);
            CREATE TABLE dipei.compra (compra_id int PRIMARY KEY, compra_compra int, fk_negocio int, fk_tipo_compra int, fk_estado_compra int, compra_valactual numeric(14,2), compra_estado boolean DEFAULT true,
                compra_valsal numeric(14,2) DEFAULT 180000, compra_valorico numeric(14,2) DEFAULT 100000);
            CREATE TABLE dipei.deco (deco_conse serial, fk_compra int, deco_descrip varchar, deco_estado boolean DEFAULT true);
            CREATE TABLE dipei.retiro (retiro_id serial, fk_negocio int, retiro_tipo varchar);
            CREATE TABLE dipei.retiro_detalle (fk_retiro int, fk_compra int, cod_compra int);
            CREATE TABLE dipei.inventario (inventario_id serial PRIMARY KEY, fk_negocio int, fk_usuario int, fk_usuario_cierre int, inv_fecha timestamptz DEFAULT now(), inv_estado boolean NOT NULL DEFAULT false, inv_fecha_cierre timestamptz);
            CREATE TABLE dipei.inventario_detalle (invdetalle_id serial PRIMARY KEY, fk_inventario int, fk_compra int, fk_compra_estado int, fk_compra_tipo int, invdetalle_estado boolean NOT NULL DEFAULT false, invdetalle_fecha timestamptz);
            CREATE FUNCTION dipei.fn_sede_nombre(sede integer) RETURNS varchar LANGUAGE sql AS 'SELECT negocio_globus FROM dipei.negocio WHERE negocio_id = $1';
            CREATE FUNCTION dipei.fn_usuario_administrador(usuario integer) RETURNS boolean LANGUAGE sql AS 'SELECT usuario_admin FROM dipei.usuario WHERE usuario_id = $1';
            CREATE FUNCTION dipei.fn_auditoria() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RETURN NULL; END';
            CREATE FUNCTION dipei.fn_nuevo_inventario(usu integer, nego integer) RETURNS integer LANGUAGE sql AS 'SELECT 0';
            CREATE FUNCTION dipei.fn_compra_bloquear(compraid integer, negocio integer, estados integer[]) RETURNS void LANGUAGE sql AS '';
            CREATE FUNCTION dipei.fn_separado_nuevo(compraid integer, negocio integer) RETURNS boolean LANGUAGE sql AS 'SELECT EXISTS (SELECT 1 FROM dipei.compra c WHERE c.compra_id = compraid AND c.fk_negocio = negocio)';
            CREATE FUNCTION dipei.fn_abono_nuevo(compraid integer, negocio integer) RETURNS boolean LANGUAGE sql AS 'SELECT dipei.fn_compra_bloquear(compraid, negocio, ARRAY[5]) IS NULL';

            INSERT INTO dipei.negocio VALUES (13, 'D1'), (14, 'D4');
            INSERT INTO dipei.usuario VALUES (25, 'cajera', 'CAJERA', false);
            INSERT INTO dipei.perfil VALUES (1, repeat('1', 170));
            INSERT INTO dipei.tipo_compra VALUES (1, 'CONTRATO'), (2, 'COMPRA DIRECTA'), (5, 'COMPRA DIRECTA MAYORES');
            INSERT INTO dipei.estado_compra VALUES (1, 'VIGENTE'), (3, 'PARA VENTA'), (4, 'VENDIDO'), (5, 'SEPARADO');
            INSERT INTO dipei.compra VALUES (1, 345, 13, 2, 3, 100000), (2, 346, 13, 2, 3, 200000), (3, 345, 14, 2, 3, 300000), (4, 347, 13, 2, 4, 100000),
                (5, 348, 13, 2, 5, 100000), (6, 900, 13, 1, 1, 500000);
            INSERT INTO dipei.deco (fk_compra, deco_descrip) VALUES (1, 'ANILLO DE ORO'), (2, 'CADENA'), (3, 'RELOJ DE D4'), (4, 'DIJE'), (5, 'PULSERA'), (6, 'ARETES');
        SQL);
    }
}
