<?php

namespace Tests\Feature\Informes;

use App\Services\Compras\SeparadosService;
use App\Services\Compras\VentasService;
use App\Services\Informes\FaltantesInventarioService;
use App\Services\Informes\TrasladoArticulosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * Reglas del dueño R-018 (traslado de artículos con entrega y recibido) y R-017 (faltantes del conteo), docs/modulos/8-traslados-y-faltantes.md.
 * Aplica database/sql/2026-12_inventario_traslados_faltantes.sql sobre una base sintética propia; nunca toca una base con datos. Sin
 * PostgreSQL se omite y lo dice (mismas variables WOLFCORE_PG_* de IntegridadTest).
 */
class TrasladosFaltantesTest extends TestCase
{
    private const BASE = 'wolfcore_traslados_sintetica';

    private const D1 = 13;

    private const D4 = 14;

    private const D7 = 15;

    private const CAJERA = 25;

    private const JEFE = 7;

    private string $carpeta;

    private TrasladoArticulosService $traslados;

    private FaltantesInventarioService $faltantes;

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
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_traslados_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $host, 'port' => $puerto, 'database' => self::BASE,
                'username' => $usuario, 'password' => $clave, 'search_path' => 'dipei',
            ]),
            'wolfcore.avisos.activo' => false, 'wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        DB::purge('pgsql');
        $this->esquema();
        $sql = (string) file_get_contents(database_path('sql/2026-12_inventario_traslados_faltantes.sql'));
        DB::unprepared($sql);
        $this->encender();
        DB::unprepared($sql); // Se puede repetir y conserva encendido lo que se encendió
        $this->traslados = app(TrasladoArticulosService::class);
        $this->faltantes = app(FaltantesInventarioService::class);
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        File::deleteDirectory($this->carpeta ?? '');
        parent::tearDown();
    }

    public function test_el_traslado_nace_apagado_y_solo_deja_devolver_lo_que_ya_estaba_fuera(): void
    {
        $this->traslados->recibir($this->entregar([1]), self::D4, self::JEFE, [1], '');
        DB::table('dipei.menu')->delete();
        DB::unprepared((string) file_get_contents(database_path('sql/2026-12_inventario_traslados_faltantes.sql')));

        $this->assertFalse($this->traslados->activo());
        $this->assertTrue((bool) DB::table('dipei.menu')->where('menu_id', 158)->value('menu_estado'), 'Los faltantes del conteo siguen encendidos');
        $this->assertRechaza('está apagado', fn () => $this->entregar([2]));
        $this->assertRechaza('está apagado', fn () => $this->traslados->entregar([1], self::D4, self::D7, self::JEFE, 'Luis Mora', ''));
        $this->conSesion([157], self::D7)->get('/traslado_articulos')->assertRedirect('http://wolfcore.test/dashboard');
        $this->assertSame([2], $this->paraVender([2], self::D1), 'Cada sede vende lo suyo');

        $this->traslados->recibir($this->traslados->entregar([1], self::D4, self::D1, self::JEFE, 'Luis Mora', ''), self::D1, self::CAJERA, [1], '');
        $this->assertSame([1], $this->paraVender([1], self::D1), 'Lo que estaba fuera pudo volver');
    }

    public function test_en_camino_nadie_lo_usa_y_al_recibirlo_lo_vende_la_sede_que_lo_tiene(): void
    {
        $id = $this->entregar([1, 2]);

        foreach ([self::D1, self::D4] as $sede) {
            $this->assertSame([], $this->paraVender([1], $sede));
            $this->assertRechaza('en camino', fn () => $this->vender(1, $sede));
        }
        $this->assertRechaza('va en camino a D4', fn () => $this->estado(1, 5));
        $this->assertRechaza('va en camino a D4', fn () => $this->estado(1, 6));

        $this->assertSame(0, $this->traslados->recibir($id, self::D4, self::JEFE, [1, 2], ''));
        $this->assertSame([], $this->paraVender([1], self::D1));
        $this->assertSame([1], $this->paraVender([1], self::D4));
        $this->assertRechaza('no está en esta sede: lo tiene D4', fn () => $this->vender(1, self::D1));
        $this->assertRechaza('Primero hay que devolverlo', fn () => $this->estado(1, 6));
        $this->vender(1, self::D4);
        $this->assertSame([self::D1, 345, 4], $this->compra(1), 'La compra conserva su sede y su número');
    }

    public function test_lo_que_no_llega_sigue_en_camino_con_novedad_y_la_sede_que_entrego_puede_anular(): void
    {
        $id = $this->entregar([1, 2]);

        $this->assertRechaza('no viene para esta sede', fn () => $this->traslados->recibir($id, self::D7, self::JEFE, [1], ''));
        $this->assertRechaza('escriba qué pasó', fn () => $this->traslados->recibir($id, self::D4, self::JEFE, [1], 'no'));
        $this->assertRechaza('ya no viene en camino', fn () => $this->traslados->recibir($id, self::D4, self::JEFE, [1, 3], ''));
        $this->assertSame(1, $this->traslados->recibir($id, self::D4, self::JEFE, [1], 'El mensajero no traía la cadena'));
        $this->assertSame(['llegan' => 1, 'salen' => 0, 'novedad' => 1, 'aqui' => 1], $this->traslados->resumen(self::D4));

        $this->assertRechaza('Solo la sede que entregó', fn () => $this->traslados->anular($id, self::D4, self::JEFE, 'La cadena no salió'));
        $this->assertRechaza('Escriba el motivo', fn () => $this->traslados->anular($id, self::D1, self::CAJERA, 'nada'));
        $this->assertSame(1, $this->traslados->anular($id, self::D1, self::CAJERA, 'La cadena no salió de la sede'));
        $this->assertSame([2], $this->paraVender([2], self::D1));
        $this->assertSame([1], $this->paraVender([1], self::D4));
        $this->assertRechaza('ya no tiene artículos en camino', fn () => $this->traslados->anular($id, self::D1, self::CAJERA, 'La cadena no salió de la sede'));
    }

    public function test_de_la_segunda_sede_pasa_a_otra_y_al_volver_a_la_suya_queda_como_antes(): void
    {
        $this->traslados->recibir($this->entregar([1]), self::D4, self::JEFE, [1], '');
        $this->assertRechaza('no está en esta sede', fn () => $this->entregar([1]));

        $segundo = $this->traslados->entregar([1], self::D4, self::D7, self::JEFE, 'Luis Mora', '');
        $this->assertRechaza('no está en esta sede', fn () => $this->traslados->entregar([1], self::D4, self::D1, self::JEFE, 'Luis Mora', ''));
        $this->traslados->anular($segundo, self::D4, self::JEFE, 'El mensajero no pudo ir');
        $this->assertSame([1], $this->paraVender([1], self::D4), 'Vuelve a la sede que lo tenía, no a la de la compra');

        $this->traslados->recibir($this->traslados->entregar([1], self::D4, self::D1, self::JEFE, 'Luis Mora', ''), self::D1, self::CAJERA, [1], '');
        $this->assertSame([1], $this->paraVender([1], self::D1));
        $this->assertSame(0, DB::table('dipei.articulo_fuera')->count());
        $this->estado(1, 6);
        $this->assertSame(6, $this->compra(1)[2]);
    }

    public function test_solo_se_traslada_lo_que_esta_para_la_venta_en_la_sede(): void
    {
        $this->assertRechaza('Marque los artículos', fn () => $this->entregar([]));
        $this->assertRechaza('no está en esta sede', fn () => $this->entregar([3]));
        $this->assertRechaza('ya no está para la venta', fn () => $this->entregar([4]));
        $this->assertRechaza('ya no está para la venta', fn () => $this->entregar([1, 5]));
        $this->assertRechaza('Uno de los artículos no existe', fn () => $this->entregar([1, 999]));
        $this->assertRechaza('Elija la sede', fn () => $this->traslados->entregar([1], self::D1, self::D1, self::CAJERA, 'Luis Mora', ''));
        $this->assertRechaza('Escriba quién lleva', fn () => $this->traslados->entregar([1], self::D1, self::D4, self::CAJERA, ' ', ''));
        DB::insert("INSERT INTO dipei.peticion (peticion_tipo, peticion_estado, peticion_datos) VALUES ('baja_articulo', 'pendiente', '{\"compra_id\": 1}')");
        $this->assertRechaza('baja por aprobar', fn () => $this->entregar([1]));
        $this->assertSame(0, DB::table('dipei.articulo_traslado')->count(), 'Un rechazo no deja nada a medias');
    }

    public function test_se_separa_y_se_abona_en_la_sede_que_lo_tiene(): void
    {
        $this->traslados->recibir($this->entregar([1]), self::D4, self::JEFE, [1], '');
        $separados = app(SeparadosService::class);

        $this->assertFalse($separados->separable(1, self::D1));
        $this->assertTrue($separados->separable(1, self::D4));
        $this->assertFalse(DB::selectOne('SELECT dipei.fn_separado_nuevo(1, 13) AS ok')->ok);
        $this->assertTrue(DB::selectOne('SELECT dipei.fn_separado_nuevo(1, 14) AS ok')->ok);
        $this->assertTrue(DB::selectOne('SELECT dipei.fn_abono_nuevo(1, 14) AS ok')->ok);
        $this->assertRechaza('otro negocio', fn () => DB::selectOne('SELECT dipei.fn_abono_nuevo(1, 15)'));
        $this->assertTrue($separados->separable(2, self::D1), 'Lo que no se trasladó funciona como siempre');
    }

    public function test_cada_sede_cuenta_lo_que_tiene(): void
    {
        $this->assertSame([1, 2, 5, 6], $this->contar(self::D1));
        $id = $this->entregar([1, 2]);
        $this->assertSame([5, 6], $this->contar(self::D1));
        $this->assertSame([3], $this->contar(self::D4), 'Lo que va en camino no lo cuenta nadie');
        $this->traslados->recibir($id, self::D4, self::JEFE, [1, 2], '');
        $this->assertSame([1, 2, 3], $this->contar(self::D4));
    }

    public function test_un_faltante_lo_cierra_un_administrador_y_no_cambia_el_articulo(): void
    {
        $this->conteo(self::D1, contados: [2, 5], cerrado: false);
        $this->assertSame([], $this->faltantes->lista(self::D1, false), 'Un conteo abierto no tiene faltantes');
        $this->conteo(self::D1, contados: [2, 5]);
        $faltante = fn (bool $cerrados = false) => array_map(fn ($f) => (int) $f->compra_id, $this->faltantes->lista(self::D1, $cerrados));
        $this->assertSame([6, 1], $faltante());
        $id = (int) $this->faltantes->lista(self::D1, false)[1]->id;

        $this->faltantes->registrar(self::CAJERA, $id, 'NOTA', 'Se llamó a la sede y están buscando');
        $this->assertRechaza('Solo un administrador', fn () => $this->faltantes->registrar(self::CAJERA, $id, 'CIERRE', 'Apareció en la vitrina', 'APARECIO', 'Ana'));
        $this->assertRechaza('quién dio la explicación', fn () => $this->faltantes->registrar(self::JEFE, $id, 'CIERRE', 'Apareció en la vitrina', 'APARECIO', ''));
        $this->assertRechaza('Escriba qué pasó', fn () => $this->faltantes->registrar(self::JEFE, $id, 'CIERRE', 'ok', 'APARECIO', 'Ana'));
        $this->faltantes->registrar(self::JEFE, $id, 'CIERRE', 'Está en el taller de reparación', 'EXPLICADO', 'Ana, encargada');
        $this->assertRechaza('Otra persona ya cambió', fn () => $this->faltantes->registrar(self::JEFE, $id, 'NOTA', 'Una nota después de cerrar'));
        $this->assertSame([[6], [1]], [$faltante(), $faltante(true)]);
        $this->assertSame([self::D1, 345, 3], $this->compra(1), 'El artículo sigue igual y se puede vender');
        $this->assertSame([1], $this->paraVender([1], self::D1));

        $this->faltantes->registrar(self::JEFE, $id, 'REABRE', 'El taller dice que no lo tiene');
        $this->assertSame([6, 1], $faltante());
        $this->assertCount(3, $this->faltantes->lista(self::D1, false)[1]->bitacora);

        $this->conteo(self::D1, contados: [1, 2, 5]);
        $this->assertSame([6], $faltante(), 'Si el siguiente conteo lo encuentra, deja de estar pendiente');
        $this->assertRechaza('ya no está en los faltantes', fn () => $this->faltantes->registrar(self::JEFE, $id, 'NOTA', 'Una nota de un conteo viejo'));
    }

    public function test_el_recordatorio_de_contar_sale_a_los_30_dias_y_se_puede_apagar(): void
    {
        $toca = function (): bool {
            app(Configuracion::class)->olvidar();

            return app(FaltantesInventarioService::class)->resumen([self::D1])[self::D1]->toca;
        };
        $this->conteo(self::D1, contados: [1, 2, 5, 6]);
        $this->assertFalse($toca());
        DB::update("UPDATE dipei.inventario SET inv_fecha_cierre = now() - interval '31 days'");
        $this->assertTrue($toca());
        DB::update("UPDATE dipei.configuracion SET valor = '0' WHERE clave = 'conteo_inventario_dias'");
        $this->assertFalse($toca());
    }

    public function test_pantallas_de_traslado_de_la_entrega_al_recibido(): void
    {
        $datos = ['csrf_diamond' => 'ficha', 'articulos' => ['1', '2', 'x'], 'sede' => '14', 'mensajero' => 'Luis Mora'];
        $this->conSesion([158], self::D1)->post('/traslado_articulos_entregar', $datos);
        $this->assertSame(0, DB::table('dipei.articulo_traslado')->count(), 'Sin el permiso 157 no entrega');

        $this->conSesion([157], self::D1)->get('/traslado_articulos?ver=entregar')->assertOk()->assertSee('ANILLO DE ORO')->assertDontSee('RELOJ DE D4');
        $this->conSesion([157], self::D1)->post('/traslado_articulos_entregar', $datos)->assertRedirect('http://wolfcore.test/traslado_articulos?ver=camino');
        $id = (int) DB::table('dipei.articulo_traslado')->sole()->traslado_id;
        $this->conSesion([157], self::D7)->get('/traslado_articulos_comprobante?id='.$id)->assertNotFound();
        $this->conSesion([157], self::D1)->get('/traslado_articulos_comprobante?id='.$id)->assertOk()->assertSee('2 artículos');

        $this->conSesion([157], self::D4)->get('/traslado_articulos')->assertOk()->assertSee('solo los que tiene en la mano');
        $this->conSesion([157], self::D4)->post('/traslado_articulos_recibir', ['csrf_diamond' => 'ficha', 'traslado' => $id, 'articulos' => ['1'], 'nota' => 'La cadena no venía en la bolsa']);
        $this->conSesion([157], self::D4)->get('/traslado_articulos?ver=aqui')->assertOk()->assertSee('ANILLO DE ORO')->assertDontSee('CADENA');
        $this->conSesion([157], self::D1)->get('/traslado_articulos?ver=camino')->assertOk()->assertSee('La cadena no venía en la bolsa');
    }

    public function test_dos_sedes_con_el_mismo_numero_no_se_confunden_al_vender(): void
    {
        $consulta = fn (int $sede, array $mas = []) => $this->conSesion([17], $sede)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/consultarCompras', ['csrf_diamond' => 'ficha', 'compra' => '345', 'tipo' => '2'] + $mas)->json();
        $this->assertArrayNotHasKey('otros', $consulta(self::D1));
        $this->traslados->recibir($this->entregar([1]), self::D4, self::JEFE, [1], '');

        $propia = $consulta(self::D4);
        $this->assertSame([3, 1], [(int) $propia['compra_id'], $propia['otros'][0]['id']]);
        $recibida = $consulta(self::D4, ['recibido' => '1']);
        $this->assertSame([1, 1, 0], [(int) $recibida['compra_id'], $recibida['recibido'], $recibida['otros'][0]['id']]);
        $this->assertSame(3, (int) $consulta(self::D4, ['recibido' => '2'])['compra_id'], 'No se puede pedir uno que no está aquí');
        $origen = $consulta(self::D1);
        $this->assertTrue($origen['noDisponible']);
        $this->assertStringContainsString('está en D4', $origen['avisoTraslado']);
    }

    public function test_los_faltantes_solo_se_ven_y_se_anotan_en_las_sedes_del_usuario(): void
    {
        $this->conteo(self::D1, contados: [2, 5, 6]);
        $id = (int) $this->faltantes->lista(self::D1, false)[0]->id;
        $nota = ['csrf_diamond' => 'ficha', 'articulo' => $id, 'tipo' => 'NOTA', 'texto' => 'Lo tiene el joyero desde ayer'];

        $this->conSesion([158], self::D1)->get('/faltantes_inventario')->assertOk()->assertSee('ANILLO DE ORO')->assertDontSee('Escribir la explicación y cerrar');
        $this->conSesion([158], self::D1, 't')->get('/faltantes_inventario')->assertOk()->assertSee('Escribir la explicación y cerrar');
        $this->conSesion([158], self::D7)->get('/faltantes_inventario?sede=13')->assertDontSee('ANILLO DE ORO');
        $this->conSesion([158], self::D7)->post('/faltante_registrar', $nota);
        $this->conSesion([157], self::D1)->post('/faltante_registrar', $nota);
        $this->assertSame(0, DB::table('dipei.inventario_seguimiento')->count());
        $this->conSesion([158], self::D1)->post('/faltante_registrar', $nota)->assertRedirect('http://wolfcore.test/faltantes_inventario?sede=13');
        $this->assertSame('NOTA', DB::table('dipei.inventario_seguimiento')->sole()->tipo);
    }

    private function encender(): void
    {
        DB::update('UPDATE dipei.menu SET menu_estado = true WHERE menu_id = 157');
    }

    /** @param list<int> $compras */
    private function entregar(array $compras): int
    {
        return $this->traslados->entregar($compras, self::D1, self::D4, self::CAJERA, 'Luis Mora', '');
    }

    /**
     * @param  list<int>  $compras
     * @return list<int>
     */
    private function paraVender(array $compras, int $sede): array
    {
        $ventas = new class extends VentasService
        {
            /** @param list<int> $compras */
            public function disponibles(array $compras, int $negocio): array
            {
                return array_map(fn ($a) => (int) $a->compra_id, $this->articulosParaVender($compras, $negocio));
            }
        };

        return $ventas->disponibles($compras, $sede);
    }

    /** Lo que hace dipei.fn_venta_nueva con el artículo: retiro V, detalle y estado 4. */
    private function vender(int $compra, int $sede): void
    {
        DB::transaction(function () use ($compra, $sede): void {
            $retiro = DB::selectOne("INSERT INTO dipei.retiro (fk_negocio, retiro_tipo) VALUES (?, 'V') RETURNING retiro_id", [$sede])->retiro_id;
            DB::insert('INSERT INTO dipei.retiro_detalle (fk_retiro, fk_compra, cod_compra) SELECT ?, compra_id, compra_compra FROM dipei.compra WHERE compra_id = ?', [$retiro, $compra]);
            $this->estado($compra, 4);
        });
    }

    private function estado(int $compra, int $estado): void
    {
        DB::update('UPDATE dipei.compra SET fk_estado_compra = ? WHERE compra_id = ?', [$estado, $compra]);
    }

    /** @return array{0: int, 1: int, 2: int} sede, número y estado */
    private function compra(int $id): array
    {
        $c = DB::table('dipei.compra')->where('compra_id', $id)->sole();

        return [(int) $c->fk_negocio, (int) $c->compra_compra, (int) $c->fk_estado_compra];
    }

    /** @return list<int> */
    private function contar(int $sede): array
    {
        $id = DB::selectOne('SELECT dipei.fn_nuevo_inventario(?, ?) AS id', [self::CAJERA, $sede])->id;

        return DB::table('dipei.inventario_detalle')->where('fk_inventario', $id)->orderBy('fk_compra')->pluck('fk_compra')->all();
    }

    /** @param list<int> $contados */
    private function conteo(int $sede, array $contados, bool $cerrado = true): void
    {
        $id = DB::selectOne('SELECT dipei.fn_nuevo_inventario(?, ?) AS id', [self::CAJERA, $sede])->id;
        DB::table('dipei.inventario_detalle')->where('fk_inventario', $id)->whereIn('fk_compra', $contados)->update(['invdetalle_estado' => true]);
        if ($cerrado) {
            DB::update('UPDATE dipei.inventario SET inv_estado = true, inv_fecha_cierre = now() WHERE inventario_id = ?', [$id]);
        }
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
    private function conSesion(array $permisos, int $sede, string $admin = 'f'): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $permiso) {
            $control[$permiso - 1] = '1';
        }
        $this->app->forgetScopedInstances();
        foreach (Route::getRoutes() as $ruta) {
            $ruta->flushController(); // Cada petición de la prueba es de otra persona: el controlador no conserva la sesión anterior
        }
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => (string) self::CAJERA, 'usuario' => 'cajera', 'negocioId' => (string) $sede, 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => $admin, 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-26',
            'fechaMin' => '2026-12-26', 'fechaMax' => '2026-12-26', 'cajeroInvitado' => false, 'negocios' => [$sede => 'NEGOCIO PRUEBA'],
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5(self::CAJERA.'230916'.$sede),
        ]));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }

    /** Lo mínimo de dipei que se usa. fn_separado_nuevo y fn_abono_nuevo son dobles con la condición de las reales. */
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
            CREATE TABLE dipei.estado (estado_id int);
            CREATE TABLE dipei.ciudad (ciudad_id int, fk_estado int);
            CREATE TABLE dipei.persona (persona_id int, fk_ciudad int, persona_cedula varchar, persona_nombre varchar, persona_apellido varchar, persona_direccion varchar, persona_telefono varchar, persona_email varchar);
            CREATE TABLE dipei.avaluador (avaluador_id int, avaluador_nombre varchar);
            CREATE TABLE dipei.tipo_compra (tipo_compra_id int, descripcion_compra varchar);
            CREATE TABLE dipei.estado_compra (estado_compra_id int, estado_compra varchar);
            CREATE TABLE dipei.compra (compra_id int PRIMARY KEY, compra_compra int, fk_negocio int, fk_tipo_compra int, fk_estado_compra int, compra_valactual numeric(14,2),
                compra_estado boolean DEFAULT true, compra_valsal numeric(14,2) DEFAULT 180000, compra_valorico numeric(14,2) DEFAULT 100000, fk_persona int DEFAULT 1, fk_avaluador int DEFAULT 1, fk_usuario int,
                compra_sobre numeric DEFAULT 0, compra_valabon numeric DEFAULT 0, compra_valpro numeric DEFAULT 0, compra_fechaco date DEFAULT '2026-12-01', compra_fechaorig date, compra_plazo int, compra_fecvenci date,
                compra_feculpago date, compra_obser varchar, fk_compra_origen int);
            CREATE TABLE dipei.compra_rel_abono (compra_fk_origen int, compra_fk_abono int, compra_fk_negocio int);
            CREATE TABLE dipei.deco (deco_conse serial, fk_compra int, deco_descrip varchar, deco_estado boolean DEFAULT true, deco_peso numeric(8,2), deco_peso_oro numeric(8,2), deco_valor_min_admin numeric(16,2));
            CREATE TABLE dipei.retiro (retiro_id serial, fk_negocio int, retiro_tipo varchar);
            CREATE TABLE dipei.retiro_detalle (fk_retiro int, fk_compra int, cod_compra int);
            CREATE TABLE dipei.inventario (inventario_id serial PRIMARY KEY, fk_negocio int, fk_usuario int, inv_estado boolean NOT NULL DEFAULT false, inv_fecha_cierre timestamptz);
            CREATE TABLE dipei.inventario_detalle (invdetalle_id serial PRIMARY KEY, fk_inventario int, fk_compra int, fk_compra_estado int, fk_compra_tipo int, invdetalle_estado boolean NOT NULL DEFAULT false);
            CREATE FUNCTION dipei.fn_sede_nombre(sede integer) RETURNS varchar LANGUAGE sql AS 'SELECT negocio_globus FROM dipei.negocio WHERE negocio_id = $1';
            CREATE FUNCTION dipei.fn_usuario_administrador(usuario integer) RETURNS boolean LANGUAGE sql AS 'SELECT usuario_admin FROM dipei.usuario WHERE usuario_id = $1';
            CREATE FUNCTION dipei.fn_auditoria() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RETURN NULL; END';
            CREATE FUNCTION dipei.fn_nuevo_inventario(usu integer, nego integer) RETURNS integer LANGUAGE sql AS 'SELECT 0';
            CREATE FUNCTION dipei.fn_compra_bloquear(compraid integer, negocio integer, estados integer[]) RETURNS void LANGUAGE plpgsql AS $f$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM dipei.compra c WHERE c.compra_id = compraid AND c.fk_negocio = negocio) THEN
                    RAISE EXCEPTION 'DL: El contrato pertenece a otro negocio.' USING ERRCODE = 'P0001';
                END IF;
            END $f$;
            CREATE FUNCTION dipei.fn_separado_nuevo(compraid integer, negocio integer) RETURNS boolean LANGUAGE plpgsql AS $f$
            BEGIN
                RETURN EXISTS (SELECT 1 FROM dipei.compra c WHERE c.compra_id = compraid AND c.fk_negocio = negocio AND c.fk_estado_compra = 3);
            END $f$;
            CREATE FUNCTION dipei.fn_abono_nuevo(compraid integer, negocio integer) RETURNS boolean LANGUAGE plpgsql AS $f$
            BEGIN
                PERFORM dipei.fn_compra_bloquear(compraid, negocio, ARRAY[5]);
                RETURN true;
            END $f$;

            INSERT INTO dipei.negocio VALUES (13, 'D1'), (14, 'D4'), (15, 'D7');
            INSERT INTO dipei.usuario VALUES (25, 'cajera', 'CAJERA', false), (7, 'jefe', 'JEFE', true);
            INSERT INTO dipei.perfil VALUES (1, repeat('1', 156)), (2, rpad(repeat('0', 86) || '1', 156, '0'));
            INSERT INTO dipei.estado VALUES (1);
            INSERT INTO dipei.ciudad VALUES (1, 1);
            INSERT INTO dipei.persona VALUES (1, 1);
            INSERT INTO dipei.avaluador VALUES (1, 'AVALUADOR');
            INSERT INTO dipei.tipo_compra VALUES (1, 'CONTRATO'), (2, 'COMPRA DIRECTA');
            INSERT INTO dipei.estado_compra VALUES (1, 'VIGENTE'), (3, 'PARA VENTA'), (4, 'VENDIDO'), (5, 'SEPARADO'), (6, 'DADO DE BAJA');
            INSERT INTO dipei.compra VALUES (1, 345, 13, 2, 3, 100000), (2, 346, 13, 2, 3, 200000), (3, 345, 14, 2, 3, 300000), (4, 347, 13, 2, 4, 100000),
                (5, 348, 13, 2, 5, 100000), (6, 900, 13, 1, 1, 500000);
            INSERT INTO dipei.deco (fk_compra, deco_descrip) VALUES (1, 'ANILLO DE ORO'), (2, 'CADENA'), (3, 'RELOJ DE D4'), (4, 'DIJE'), (5, 'PULSERA'), (6, 'ARETES');
        SQL);
    }
}
