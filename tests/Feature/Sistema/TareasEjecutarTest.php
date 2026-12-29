<?php

namespace Tests\Feature\Sistema;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FEAT-066: fotos_heredadas y remate_semanal con --ejecutar (docs/modulos/4-sistema.md §7).
 *
 * Base sintética propia `wolfcore_tareas_sintetica` (nunca una base con datos) y una carpeta pública temporal. La
 * comparación contra CodeIgniter sobre la copia de laboratorio está en tests/Paridad/tareas/. Sin PostgreSQL de
 * pruebas se omite y lo dice (variables WOLFCORE_PG_*; el usuario necesita CREATEDB).
 */
class TareasEjecutarTest extends TestCase
{
    private const BASE = 'wolfcore_tareas_sintetica';

    private string $sitio;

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
        $this->sitio = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_tareas_'.bin2hex(random_bytes(4));
        mkdir($this->sitio.'/public/imagen/19/compras/500', 0777, true);
        file_put_contents($this->sitio.'/public/imagen/19/compras/500/500_1.jpg', 'uno');
        file_put_contents($this->sitio.'/public/imagen/19/compras/500/500_2.jpg', 'dos');
        file_put_contents($this->sitio.'/public/imagen/19/compras/500/500_x.jpg', 'no es foto numerada');
        mkdir($this->sitio.'/public/imagen/19/compras/502', 0777, true);
        file_put_contents($this->sitio.'/public/imagen/19/compras/502/502_1.jpg', 'propia');
        config([
            'wolfcore.ruta_publica_ci' => $this->sitio,
            'wolfcore.sesion.ruta' => $this->sitio,
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $host, 'port' => $puerto, 'database' => self::BASE,
                'username' => $usuario, 'password' => $clave, 'search_path' => 'dipei',
            ]),
        ]);
        DB::purge('pgsql');
        // 501 viene del contrato número 7000, que es el id 500 (hereda 2 fotos); 502 ya tiene las suyas; 503 está anulada; 504 trae un número que
        // coincide con el id 500, que es de otro contrato: no hereda nada (WCD-FIX-042)
        DB::unprepared('CREATE SCHEMA dipei;
            CREATE TABLE dipei.compra (compra_id int, fk_compra_origen int, fk_negocio int, compra_estado boolean, compra_compra int, fk_tipo_compra int);
            INSERT INTO dipei.compra VALUES (500, NULL, 19, true, 7000, 1), (501, 7000, 19, true, 1, 2), (502, 7000, 19, true, 2, 2), (503, 7000, 19, false, 3, 2), (504, 500, 19, true, 4, 2);');
    }

    protected function tearDown(): void
    {
        if (isset($this->sitio)) {
            File::deleteDirectory($this->sitio);
        }
        parent::tearDown();
    }

    public function test_en_seco_no_copia_y_con_ejecutar_copia_las_fotos_del_contrato(): void
    {
        $this->artisan('wolfcore:tareas', ['tarea' => 'fotos_heredadas'])
            ->expectsOutput('Compras revisadas: 3; con fotos que se copiarían del contrato: 1 (2 fotos). OK (en seco)')
            ->assertExitCode(0);
        $this->assertDirectoryDoesNotExist($this->sitio.'/public/imagen/19/compras/501');

        $this->artisan('wolfcore:tareas', ['tarea' => 'fotos_heredadas', '--ejecutar' => true])
            ->expectsOutput('Compras revisadas: 3; con fotos copiadas del contrato: 1 (2 fotos). OK')
            ->assertExitCode(0);
        $this->assertSame('uno', file_get_contents($this->sitio.'/public/imagen/19/compras/501/501_1.jpg'));
        $this->assertSame('dos', file_get_contents($this->sitio.'/public/imagen/19/compras/501/501_2.jpg'));
        $this->assertCount(1, glob($this->sitio.'/public/imagen/19/compras/502/*.jpg'), 'la compra con fotos propias no se toca');

        // Segunda corrida: ya no hay nada que copiar
        $this->artisan('wolfcore:tareas', ['tarea' => 'fotos_heredadas', '--ejecutar' => true])
            ->expectsOutput('Compras revisadas: 3; con fotos copiadas del contrato: 0 (0 fotos). OK')
            ->assertExitCode(0);
    }
}
