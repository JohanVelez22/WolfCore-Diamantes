<?php

namespace Tests\Feature\Sistema;

use App\Support\Sistema\RespaldosOperaciones;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;
use Throwable;
use ZipArchive;

/**
 * WCD-FEAT-064: copias de seguridad que escriben (RespaldosOperaciones, port de application/libraries/Respaldos.php).
 *
 * Usa PostgreSQL real con una base sintética propia (`wolfcore_respaldo_sintetica`, nunca la del laboratorio ni una
 * real): dipei.respaldo tal como la crea Proyectodiamantes y dipei.usuario vacía y dos tablas con filas inventadas. Hace el ciclo completo
 * con pg_dump/pg_restore de verdad: crear (con fotos y planos sintéticos), verificar, restaurar en una base
 * "_verif_" nueva, borrarla, eliminar y aplicar la retención. Sin PostgreSQL o sin pg_dump se marcan como omitidas.
 * Variables como en IntegridadTest (WOLFCORE_PG_* con el rol wolfcore_prueba, que tiene CREATEDB).
 */
class RespaldosOperacionesTest extends TestCase
{
    private const BASE = 'wolfcore_respaldo_sintetica';

    private string $carpeta;

    private PDO $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_resp_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta.'/sesion', 0777, true);
        mkdir($this->carpeta.'/respaldos');
        mkdir($this->carpeta.'/sitio/public/imagen/temp', 0777, true);
        mkdir($this->carpeta.'/sitio/public/planos', 0777, true);
        file_put_contents($this->carpeta.'/sitio/public/imagen/compra_1.jpg', str_repeat('j', 500));
        file_put_contents($this->carpeta.'/sitio/public/imagen/temp/camara.jpg', 'temporal');
        file_put_contents($this->carpeta.'/sitio/public/planos/plano.csv', "a;b\n1;2\n");
        config([
            'wolfcore.sesion.ruta' => $this->carpeta.'/sesion',
            'wolfcore.ruta_publica_ci' => $this->carpeta.'/sitio',
            'wolfcore.respaldos.dir' => $this->carpeta.'/respaldos',
            'wolfcore.respaldos.incluir_archivos' => 'no',
        ]);
        $pg = [
            'host' => getenv('WOLFCORE_PG_HOST') ?: '127.0.0.1',
            'puerto' => getenv('WOLFCORE_PG_PUERTO') ?: '5432',
            'usuario' => getenv('WOLFCORE_PG_USUARIO') ?: 'wolfcore_prueba',
            'clave' => getenv('WOLFCORE_PG_CLAVE') ?: '',
        ];
        try {
            $this->admin = new PDO("pgsql:host={$pg['host']};port={$pg['puerto']};dbname=postgres", $pg['usuario'], $pg['clave'], [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $this->borrarBasesDePrueba();
            $this->admin->exec('CREATE DATABASE '.self::BASE);
        } catch (Throwable $e) {
            $this->markTestSkipped('Sin PostgreSQL para pruebas ('.$e->getMessage().')');
        }
        $buscador = new ExecutableFinder;
        foreach (['pg_dump', 'pg_restore'] as $herramienta) {
            if ($buscador->find($herramienta) === null) {
                $this->markTestSkipped("No se encontró {$herramienta} en el PATH del equipo");
            }
        }
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $pg['host'], 'port' => $pg['puerto'], 'database' => self::BASE,
                'username' => $pg['usuario'], 'password' => $pg['clave'], 'search_path' => 'dipei',
            ]),
        ]);
        DB::purge('pgsql');
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.usuario (usuario_id serial PRIMARY KEY, usuario_nombre text, usuario_usuario text);
            CREATE TABLE dipei.respaldo (
                respaldo_id serial PRIMARY KEY,
                respaldo_fecha timestamp NOT NULL DEFAULT now(),
                respaldo_tipo varchar(12) NOT NULL,
                respaldo_estado varchar(12) NOT NULL DEFAULT 'EN_CURSO',
                respaldo_base varchar(63) NOT NULL,
                respaldo_esquema varchar(63),
                respaldo_archivo varchar(120),
                respaldo_tamano bigint,
                respaldo_sha256 char(64),
                respaldo_archivos varchar(120),
                respaldo_archivos_tamano bigint,
                respaldo_archivos_sha256 char(64),
                respaldo_archivos_cuenta integer,
                respaldo_duracion_ms integer,
                respaldo_mensaje text,
                respaldo_pg_version varchar(80),
                respaldo_conteos jsonb,
                respaldo_conservar boolean NOT NULL DEFAULT false,
                fk_usuario integer,
                respaldo_ip varchar(45),
                verificado_fecha timestamp,
                verificado_ok boolean,
                verificado_objetos integer,
                verificado_mensaje text,
                descargas integer NOT NULL DEFAULT 0,
                descargado_fecha timestamp,
                descargado_por integer,
                restaurado_base varchar(63),
                restaurado_fecha timestamp,
                restaurado_ok boolean,
                restaurado_detalle jsonb,
                restaurado_base_borrada timestamp,
                eliminado_fecha timestamp,
                eliminado_motivo varchar(12),
                eliminado_por integer,
                CONSTRAINT respaldo_estado_ck CHECK (respaldo_estado IN ('EN_CURSO', 'OK', 'ERROR', 'ELIMINADO'))
            );
            CREATE TABLE dipei.cliente_sintetico (id serial PRIMARY KEY, nombre text);
            INSERT INTO dipei.cliente_sintetico (nombre) SELECT 'Cliente '||g FROM generate_series(1, 25) g;
            CREATE TABLE dipei.caja_sintetica (id serial PRIMARY KEY, valor numeric(14,2));
            INSERT INTO dipei.caja_sintetica (valor) SELECT g * 1000 FROM generate_series(1, 7) g;
        SQL);
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        if (isset($this->admin)) {
            $this->borrarBasesDePrueba();
        }
        if (isset($this->carpeta) && is_dir($this->carpeta)) {
            $ruta = realpath($this->carpeta);
            if ($ruta !== false && dirname($ruta) === realpath(sys_get_temp_dir())
                && preg_match('/^wolfcore_resp_[a-f0-9]{8}$/D', basename($ruta)) && ! is_link($this->carpeta)) {
                (new Filesystem)->deleteDirectory($ruta);
            }
        }
        parent::tearDown();
    }

    private function borrarBasesDePrueba(): void
    {
        $bases = $this->admin->query("SELECT datname FROM pg_database WHERE datname = '".self::BASE."' OR datname LIKE '".self::BASE."\\_verif\\_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($bases as $base) {
            $this->admin->exec('DROP DATABASE IF EXISTS "'.$base.'" WITH (FORCE)');
        }
    }

    private function operaciones(): RespaldosOperaciones
    {
        return $this->app->make(RespaldosOperaciones::class);
    }

    public function test_ciclo_completo_crear_verificar_restaurar_borrar_base_y_eliminar(): void
    {
        $crear = $this->operaciones()->crear('MANUAL', true, null, '127.0.0.1');

        $this->assertTrue($crear['ok'], $crear['mensaje']);
        $this->assertMatchesRegularExpression('/^Copia de seguridad #\d+ creada \(.+ \+ fotos y planos .+\) en [\d.]+ s\. Verificado: SHA-256 correcta y pg_restore lee \d+ objetos\.$/', $crear['mensaje']);
        $r = DB::table('dipei.respaldo')->where('respaldo_id', $crear['id'])->first();
        $this->assertSame('OK', $r->respaldo_estado);
        $this->assertTrue($r->verificado_ok);
        $this->assertMatchesRegularExpression('/^wolfcore_'.self::BASE.'_\d{8}_\d{6}_manual\.dump$/', $r->respaldo_archivo);
        $conteos = json_decode($r->respaldo_conteos, true);
        $this->assertSame(25, $conteos['dipei.cliente_sintetico']);
        $this->assertSame(7, $conteos['dipei.caja_sintetica']);
        // La propia fila del respaldo estaba EN_CURSO cuando se contó: entra en el archivo
        $this->assertSame(1, $conteos['dipei.respaldo']);
        $this->assertSame(hash_file('sha256', $this->carpeta.'/respaldos/'.$r->respaldo_archivo), trim($r->respaldo_sha256));
        $this->assertFileDoesNotExist($this->carpeta.'/respaldos/'.$r->respaldo_archivo.'.parcial');
        $this->assertFileExists($this->carpeta.'/respaldos/.htaccess');

        // El comprimido lleva fotos y planos, sin la carpeta temporal de la cámara
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->carpeta.'/respaldos/'.$r->respaldo_archivos));
        $nombres = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombres[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($nombres);
        $this->assertSame(['public/imagen/compra_1.jpg', 'public/planos/plano.csv'], $nombres);
        $this->assertSame(2, (int) $r->respaldo_archivos_cuenta);

        // Restaurar en una base nueva: mismas filas por tabla
        $restaurar = $this->operaciones()->restaurarPrueba($crear['id']);
        $this->assertTrue($restaurar['ok'], $restaurar['mensaje']);
        $this->assertMatchesRegularExpression('/^'.self::BASE.'_verif_\d{14}$/', $restaurar['base']);
        $this->assertSame(4, $restaurar['detalle']['tablas']);
        $this->assertSame(33, $restaurar['detalle']['filas']);
        $this->assertSame(1, (int) $this->admin->query("SELECT count(*) FROM pg_database WHERE datname = '{$restaurar['base']}'")->fetchColumn());

        $borrar = $this->operaciones()->borrarBaseVerificacion($crear['id']);
        $this->assertSame(['ok' => true, 'mensaje' => 'Base de verificación '.$restaurar['base'].' borrada.'], $borrar);
        $this->assertSame(0, (int) $this->admin->query("SELECT count(*) FROM pg_database WHERE datname = '{$restaurar['base']}'")->fetchColumn());
        $this->assertSame('No hay una base de verificación pendiente para este respaldo.', $this->operaciones()->borrarBaseVerificacion($crear['id'])['mensaje']);

        // El último respaldo correcto no se elimina; con uno más nuevo, sí
        $this->assertSame('Es el último respaldo correcto: no se elimina. Cree uno nuevo antes.', $this->operaciones()->eliminar($crear['id'])['mensaje']);
        DB::table('dipei.respaldo')->where('respaldo_id', $crear['id'])->update(['respaldo_fecha' => now()->subDays(2)]);
        sleep(1); // nombre de archivo distinto (lleva los segundos)
        $segundo = $this->operaciones()->crear('MANUAL', false);
        $this->assertTrue($segundo['ok'], $segundo['mensaje']);
        $eliminar = $this->operaciones()->eliminar((string) $crear['id'], 'MANUAL', 7);
        $this->assertTrue($eliminar['ok']);
        $this->assertStringStartsWith('Respaldo #'.$crear['id'].' eliminado (', $eliminar['mensaje']);
        $this->assertFileDoesNotExist($this->carpeta.'/respaldos/'.$r->respaldo_archivo);
        $this->assertFileDoesNotExist($this->carpeta.'/respaldos/'.$r->respaldo_archivos);
        $fila = DB::table('dipei.respaldo')->where('respaldo_id', $crear['id'])->first();
        $this->assertSame(['ELIMINADO', 'MANUAL', 7], [$fila->respaldo_estado, $fila->eliminado_motivo, $fila->eliminado_por]);
    }

    public function test_verificar_detecta_archivo_cambiado_y_restaurar_no_sigue(): void
    {
        $crear = $this->operaciones()->crear('MANUAL', false);
        $this->assertTrue($crear['ok'], $crear['mensaje']);
        $archivo = DB::table('dipei.respaldo')->where('respaldo_id', $crear['id'])->value('respaldo_archivo');
        file_put_contents($this->carpeta.'/respaldos/'.$archivo, 'X', FILE_APPEND);

        $verificar = $this->operaciones()->verificar($crear['id']);

        $this->assertFalse($verificar['ok']);
        $this->assertStringStartsWith('La suma SHA-256 del archivo de la base no coincide: el archivo cambió o está dañado.', $verificar['mensaje']);
        $this->assertFalse(DB::table('dipei.respaldo')->where('respaldo_id', $crear['id'])->value('verificado_ok'));
        $restaurar = $this->operaciones()->restaurarPrueba($crear['id']);
        $this->assertFalse($restaurar['ok']);
        $this->assertStringStartsWith('No se restaura un respaldo que no pasa la verificación: ', $restaurar['mensaje']);
        $this->assertSame(0, (int) $this->admin->query("SELECT count(*) FROM pg_database WHERE datname LIKE '".self::BASE."\\_verif\\_%'")->fetchColumn());
    }

    public function test_un_respaldo_a_la_vez_y_nombres_de_base_que_no_se_borran(): void
    {
        $otro = $this->app->make(RespaldosOperaciones::class);
        $this->assertTrue($otro->bloquear());
        $r = $this->operaciones()->crear('MANUAL', false);
        $otro->desbloquear();
        $this->assertSame(['ok' => false, 'mensaje' => 'Ya hay una copia de seguridad en curso. Espere a que termine.', 'id' => null], $r);
        $this->assertSame(0, DB::table('dipei.respaldo')->count());

        // Solo "<base>_verif_<14 dígitos>" y nunca la base en uso
        foreach (['postgres', self::BASE, 'diamond_app_prueba_verif_x', 'x"; DROP DATABASE postgres; --_verif_20261222000000'] as $id => $nombre) {
            DB::table('dipei.respaldo')->insert(['respaldo_id' => 100 + $id, 'respaldo_tipo' => 'MANUAL', 'respaldo_estado' => 'OK',
                'respaldo_base' => self::BASE, 'restaurado_base' => mb_substr($nombre, 0, 63)]);
            $this->assertSame('Nombre de base no válido.', $this->operaciones()->borrarBaseVerificacion(100 + $id)['mensaje']);
        }
        $this->assertSame(1, (int) $this->admin->query("SELECT count(*) FROM pg_database WHERE datname = 'postgres'")->fetchColumn());
    }

    public function test_retencion_borra_lo_que_el_plan_no_conserva(): void
    {
        config(['wolfcore.respaldos.retener_diarios' => '1', 'wolfcore.respaldos.retener_semanales' => '0',
            'wolfcore.respaldos.retener_mensuales' => '0', 'wolfcore.respaldos.retener_manuales_dias' => '0']);
        $viejo = $this->operaciones()->crear('AUTOMATICO', false);
        $this->assertTrue($viejo['ok'], $viejo['mensaje']);
        DB::table('dipei.respaldo')->where('respaldo_id', $viejo['id'])->update(['respaldo_fecha' => now()->subDays(3)]);
        sleep(1);
        $nuevo = $this->operaciones()->crear('AUTOMATICO', false);
        $this->assertTrue($nuevo['ok'], $nuevo['mensaje']);

        $r = $this->operaciones()->retencion(9);

        $this->assertSame([$viejo['id']], $r['eliminados']);
        $this->assertGreaterThan(0, $r['liberado']);
        $this->assertSame(['ELIMINADO', 'RETENCION'], array_values((array) DB::table('dipei.respaldo')->where('respaldo_id', $viejo['id'])->first(['respaldo_estado', 'eliminado_motivo'])));
        $this->assertSame('OK', DB::table('dipei.respaldo')->where('respaldo_id', $nuevo['id'])->value('respaldo_estado'));
    }

    public function test_tareas_de_respaldo_con_ejecutar_escriben_y_sin_ella_no(): void
    {
        $this->artisan('wolfcore:tareas', ['tarea' => 'respaldo', 'argumentos' => ['sin_archivos']])
            ->expectsOutputToContain('(en seco) Se haría un respaldo AUTOMATICO')
            ->assertExitCode(0);
        $this->assertSame(0, DB::table('dipei.respaldo')->count());

        $this->artisan('wolfcore:tareas', ['tarea' => 'respaldo', 'argumentos' => ['sin_archivos'], '--ejecutar' => true])
            ->expectsOutputToContain('OK Copia de seguridad #1 creada (')
            ->assertExitCode(0);
        $this->assertSame(['AUTOMATICO', 'OK', true], array_values((array) DB::table('dipei.respaldo')->first(['respaldo_tipo', 'respaldo_estado', 'verificado_ok'])));

        $this->artisan('wolfcore:tareas', ['tarea' => 'verificar', '--ejecutar' => true])
            ->expectsOutputToContain('OK #1: Verificado: SHA-256 correcta y pg_restore lee ')
            ->assertExitCode(0);
        $this->artisan('wolfcore:tareas', ['tarea' => 'restaurar_prueba', '--ejecutar' => true])
            ->expectsOutputToContain('iguales al respaldo. Base de verificación '.self::BASE.'_verif_')
            ->assertExitCode(0);
        $this->assertSame(0, (int) $this->admin->query("SELECT count(*) FROM pg_database WHERE datname LIKE '".self::BASE."\\_verif\\_%'")->fetchColumn());
        $this->artisan('wolfcore:tareas', ['tarea' => 'retencion', '--ejecutar' => true])
            ->expectsOutputToContain('OK 0 respaldo(s) eliminado(s), 0 B liberados.')
            ->assertExitCode(0);
        $this->artisan('wolfcore:tareas', ['tarea' => 'verificar', 'argumentos' => ['999'], '--ejecutar' => true])
            ->expectsOutputToContain('ERROR #999: El respaldo no existe o no tiene archivos.')
            ->assertExitCode(1);
    }
}
