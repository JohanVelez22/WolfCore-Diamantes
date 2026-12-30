<?php

namespace Tests\Feature\Sistema;

use App\Http\Middleware\EnvioUnico;
use App\Http\Middleware\FechaOperacion;
use App\Http\Middleware\ValidarDocumento;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PDO;
use Tests\TestCase;
use Throwable;

/**
 * WCD-FEAT-037 (E4): envío único (dl_envio), fecha de operación y turno de consecutivos; WCD-FIX-002: documento
 * del cliente (gancho Validar_documento).
 *
 * Usa PostgreSQL real con una base sintética propia (`wolfcore_e4_sintetica`): la tabla dipei.envio_formulario
 * y la función dipei.fn_consecutivo_esperar tal como las crea Proyectodiamantes (sql/2026-11_integridad_dinero.sql
 * y sql/2026-11_consecutivos.sql). Las pruebas de concurrencia lanzan procesos PHP en paralelo, cada uno con su
 * propia conexión. Sin servidor PostgreSQL se marcan como omitidas. Variables como en IntegridadTest.
 */
class EnvioUnicoTest extends TestCase
{
    private const BASE = 'wolfcore_e4_sintetica';

    private const TOKEN = '0f8fad5b-d9cb-469f-a165-70867728950e';

    private string $carpeta;

    /** @var array{host: string, puerto: string, usuario: string, clave: string} */
    private array $pg;

    protected function setUp(): void
    {
        parent::setUp();
        // Antes de conectar: ContextoAuditoria lee la sesión al abrir la conexión y deja SesionCi creada
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_e4_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
        $this->pg = [
            'host' => getenv('WOLFCORE_PG_HOST') ?: '127.0.0.1',
            'puerto' => getenv('WOLFCORE_PG_PUERTO') ?: '5432',
            'usuario' => getenv('WOLFCORE_PG_USUARIO') ?: 'wolfcore_prueba',
            'clave' => getenv('WOLFCORE_PG_CLAVE') ?: '',
        ];
        try {
            $pdo = new PDO("pgsql:host={$this->pg['host']};port={$this->pg['puerto']};dbname=postgres", $this->pg['usuario'], $this->pg['clave'], [PDO::ATTR_TIMEOUT => 2]);
            $pdo->exec('DROP DATABASE IF EXISTS '.self::BASE.' WITH (FORCE)');
            $pdo->exec('CREATE DATABASE '.self::BASE);
        } catch (Throwable $e) {
            $this->markTestSkipped('Sin PostgreSQL para pruebas ('.$e->getMessage().')');
        }
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_merge(config('database.connections.pgsql'), [
                'host' => $this->pg['host'], 'port' => $this->pg['puerto'], 'database' => self::BASE,
                'username' => $this->pg['usuario'], 'password' => $this->pg['clave'], 'search_path' => 'dipei',
            ]),
        ]);
        DB::purge('pgsql');
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.envio_formulario (
                envio_token uuid PRIMARY KEY,
                fk_usuario integer,
                envio_ruta varchar(120) NOT NULL,
                envio_fecha timestamptz NOT NULL DEFAULT now()
            );
            CREATE OR REPLACE FUNCTION dipei.fn_consecutivo_esperar(negocio integer) RETURNS void LANGUAGE plpgsql AS $f$
            DECLARE espera_anterior text = current_setting('lock_timeout');
            BEGIN
                PERFORM set_config('lock_timeout', '30s', true);
                PERFORM pg_advisory_xact_lock(20261103, COALESCE(negocio, 0));
                PERFORM set_config('lock_timeout', espera_anterior, true);
            END;
            $f$;
            CREATE TABLE dipei.numeracion (fk_negocio integer, numero integer);
            CREATE TABLE dipei.persona (persona_cedula varchar(50));
            INSERT INTO dipei.persona VALUES ('10/88270640');
        SQL);

        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        Route::middleware(['ci', 'ci.sesion'])->group(function (): void {
            Route::post('prueba_envio', fn (Request $r) => response((string) json_encode($r->request->all())));
            Route::post('guardar_compras', fn (Request $r) => response((string) json_encode($r->request->all())));
            Route::post('prueba_fecha', fn (Request $r) => response((string) json_encode($r->request->all())))
                ->middleware('ci.fecha_operacion:fechaVenta');
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->carpeta)) {
            array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
            rmdir($this->carpeta);
        }
        DB::disconnect('pgsql');
        parent::tearDown();
    }

    private function sesion(): string
    {
        $id = str_repeat('4', 32);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar([
            '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13',
            'negocio' => 'NEGOCIO PRUEBA', 'negocioCodigo' => '01', 'admin' => 'f', 'control' => '1',
            'fechaUsuario' => '2026-12-21', 'fechaMin' => '2026-12-01', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
        ]));

        return $id;
    }

    /** @return array<string, mixed> */
    private function leerSesion(string $id): array
    {
        return SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id)) ?? [];
    }

    /** @param array<string, string> $datos */
    private function enviar(string $id, string $ruta, array $datos, bool $ajax = false): TestResponse
    {
        $token = str_repeat('c', 32);
        $cabeceras = ['Referer' => 'http://wolfcore.test/ventas?x=1'];
        if ($ajax) {
            $cabeceras['X-Requested-With'] = 'XMLHttpRequest';
        }

        return $this->withUnencryptedCookies(['ci_session_diamond' => $id, 'csrf_diamond' => $token])
            ->withHeaders($cabeceras)
            ->post('/'.$ruta, $datos + ['csrf_diamond' => $token]);
    }

    public function test_el_primer_envio_pasa_sin_el_campo_y_queda_registrado(): void
    {
        $id = $this->sesion();
        $this->enviar($id, 'prueba_envio', ['valor' => '10', 'dl_envio' => strtoupper(self::TOKEN)])
            ->assertOk()->assertExactJson(['valor' => '10']);

        $fila = DB::selectOne('SELECT envio_token::text AS token, fk_usuario, envio_ruta FROM dipei.envio_formulario');
        $this->assertSame([self::TOKEN, 25, 'prueba_envio'], [$fila->token, $fila->fk_usuario, $fila->envio_ruta]);
    }

    public function test_el_mismo_formulario_otra_vez_vuelve_con_el_aviso_sin_llegar_al_controlador(): void
    {
        $id = $this->sesion();
        DB::insert('INSERT INTO dipei.envio_formulario (envio_token, fk_usuario, envio_ruta) VALUES (?, 25, ?)', [self::TOKEN, 'compras']);

        $r = $this->enviar($id, 'prueba_envio', ['valor' => '10', 'dl_envio' => self::TOKEN]);

        $r->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/ventas');
        $this->assertSame('', $r->getContent());
        $this->assertSame(EnvioUnico::AVISO, $this->leerSesion($id)['error'] ?? null);
        $this->assertSame(1, DB::selectOne('SELECT count(*) AS n FROM dipei.envio_formulario')->n);
    }

    public function test_una_ruta_de_dinero_sin_el_campo_no_se_atiende_y_por_ajax_tampoco_se_repite(): void
    {
        $id = $this->sesion();
        foreach ([[], ['dl_envio' => ''], ['dl_envio' => 'no-es-uuid']] as $campo) {
            $this->enviar($id, 'guardar_compras', ['valor' => '1'] + $campo)->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/ventas');
            $this->assertSame(EnvioUnico::AVISO_SIN_CAMPO, $this->leerSesion($id)['error'] ?? null);
        }
        $this->enviar($id, 'guardar_compras', ['valor' => '1', 'dl_envio' => self::TOKEN], ajax: true)->assertOk()->assertExactJson(['valor' => '1']);
        $this->enviar($id, 'guardar_compras', ['valor' => '1', 'dl_envio' => self::TOKEN], ajax: true)->assertStatus(303);
    }

    /** WCD-FIX-049: lo rechazado sin guardar se puede corregir y enviar otra vez; lo guardado, no. */
    public function test_solo_lo_que_no_se_guardo_libera_el_identificador(): void
    {
        $id = $this->sesion();
        Route::middleware(['ci', 'ci.sesion'])->post('prueba_liberar', function (Request $r) {
            if ($r->request->get('valor') === '0') {
                EnvioUnico::liberar($r);
            }

            return response('atendido '.$r->request->get('valor'));
        });

        $this->enviar($id, 'prueba_liberar', ['valor' => '0', 'dl_envio' => self::TOKEN])->assertOk()->assertSee('atendido 0');
        $this->enviar($id, 'prueba_liberar', ['valor' => '5', 'dl_envio' => self::TOKEN])->assertOk()->assertSee('atendido 5');
        $this->enviar($id, 'prueba_liberar', ['valor' => '5', 'dl_envio' => self::TOKEN])->assertStatus(303);
        $this->assertSame(EnvioUnico::AVISO, $this->leerSesion($id)['error'] ?? null);
    }

    public function test_ajax_o_un_valor_que_no_es_uuid_no_se_registran_pero_el_campo_se_quita(): void
    {
        $id = $this->sesion();
        $this->enviar($id, 'prueba_envio', ['valor' => '1', 'dl_envio' => self::TOKEN], ajax: true)->assertOk()->assertExactJson(['valor' => '1']);
        $this->enviar($id, 'prueba_envio', ['valor' => '2', 'dl_envio' => 'no-es-uuid'])->assertOk()->assertExactJson(['valor' => '2']);

        $this->assertSame(0, DB::selectOne('SELECT count(*) AS n FROM dipei.envio_formulario')->n);
    }

    public function test_envios_simultaneos_del_mismo_formulario_solo_aceptan_uno(): void
    {
        $sql = "INSERT INTO dipei.envio_formulario (envio_token, fk_usuario, envio_ruta) VALUES ('".self::TOKEN."', 25, 'compras') ON CONFLICT (envio_token) DO NOTHING";
        $resultados = $this->enParalelo(8, '$n = $pdo->exec("'.$sql.'"); echo $n;');

        $this->assertSame(1, array_sum(array_map('intval', $resultados)), 'Aceptados: '.implode(',', $resultados));
    }

    public function test_el_turno_del_negocio_evita_consecutivos_repetidos_en_paralelo(): void
    {
        // Cada proceso toma el turno, lee el máximo, espera un poco (para forzar el cruce) y guarda máximo + 1
        $codigo = '$pdo->beginTransaction(); $pdo->query("SELECT dipei.fn_consecutivo_esperar(13)");'
            .' $n = (int) $pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM dipei.numeracion WHERE fk_negocio = 13")->fetchColumn();'
            .' usleep(50000); $pdo->exec("INSERT INTO dipei.numeracion VALUES (13, $n)"); $pdo->commit(); echo $n;';
        $resultados = array_map('intval', $this->enParalelo(6, $codigo));
        sort($resultados);

        $this->assertSame([1, 2, 3, 4, 5, 6], $resultados);
    }

    public function test_fecha_de_operacion_valida_pasa_y_fuera_de_rango_vuelve_con_el_aviso(): void
    {
        $id = $this->sesion();
        $this->enviar($id, 'prueba_fecha', ['fechaVenta' => ' 2026-12-05 '])->assertOk()->assertExactJson(['fechaVenta' => '2026-12-05']);

        $this->enviar($id, 'prueba_fecha', ['fechaVenta' => '2026-11-30', 'ruta' => 'ventas_almacen'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/ventas_almacen');
        $this->assertSame('La fecha de la operación no es válida o está fuera de su rango de trabajo (2026-12-01 a 2026-12-21). Si necesita una fecha más antigua, pida a un administrador que amplíe los días.', $this->leerSesion($id)['error'] ?? null);

        $this->enviar($id, 'prueba_fecha', ['fechaVenta' => '2026-02-30'], ajax: true)
            ->assertStatus(422)->assertJsonPath('error', 'La fecha de la operación no es válida o está fuera de su rango de trabajo (2026-12-01 a 2026-12-21). Si necesita una fecha más antigua, pida a un administrador que amplíe los días.');
    }

    public function test_documento_nuevo_se_limpia_y_uno_heredado_pasa_tal_cual(): void
    {
        $id = $this->sesion();
        $this->enviar($id, 'prueba_envio', ['Cedula_Cliente' => "  1088 \t 270640 ", 'cedula' => '10/88270640'])
            ->assertOk()->assertExactJson(['Cedula_Cliente' => '1088 270640', 'cedula' => '10/88270640']);
    }

    public function test_documento_nuevo_invalido_no_llega_al_controlador(): void
    {
        $id = $this->sesion();
        // Como Validar_documento: no quita la consulta del Referer (ventas?x=1), así que vuelve al tablero
        $this->enviar($id, 'prueba_envio', ['Cedula_Cliente' => '<b>1</b>', 'dl_envio' => self::TOKEN])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/dashboard');
        $this->assertSame(ValidarDocumento::AVISO, $this->leerSesion($id)['error'] ?? null);
        // Rechazado antes del envío único: el formulario se puede corregir y enviar con el mismo UUID
        $this->assertSame(0, DB::selectOne('SELECT count(*) AS n FROM dipei.envio_formulario')->n);

        $this->enviar($id, 'prueba_envio', ['cedula' => '10/88270641'], ajax: true)
            ->assertStatus(422)->assertExactJson(['error' => ValidarDocumento::AVISO, 'mensaje' => ValidarDocumento::AVISO]);
    }

    public function test_validar_fecha_como_verificar_de_codeigniter(): void
    {
        $this->assertSame('2026-12-21', FechaOperacion::validar('2026-12-21', '2026-12-01', '2026-12-21'));
        $this->assertSame('2020-01-01', FechaOperacion::validar('2020-01-01', '', ''));
        $this->assertNull(FechaOperacion::validar('2026-12-22', '2026-12-01', '2026-12-21'));
        $this->assertNull(FechaOperacion::validar('21/12/2026', '', ''));
        $this->assertNull(FechaOperacion::validar(['2026-12-21'], '', ''));
    }

    /**
     * Ejecuta $codigo en $cuantos procesos PHP a la vez (cada uno con su conexión $pdo) y devuelve lo que imprime cada uno.
     *
     * @return list<string>
     */
    private function enParalelo(int $cuantos, string $codigo): array
    {
        $salida = microtime(true) + 3; // Todos arrancan juntos (margen para Windows, donde abrir procesos es lento)
        $dsn = "pgsql:host={$this->pg['host']};port={$this->pg['puerto']};dbname=".self::BASE;
        $script = '$pdo = new PDO('.var_export($dsn, true).', '.var_export($this->pg['usuario'], true).', '.var_export($this->pg['clave'], true)
            .', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); if (microtime(true) < '.$salida.') { time_sleep_until('.$salida.'); } '.$codigo;
        $procesos = [];
        for ($i = 0; $i < $cuantos; $i++) {
            $proceso = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubos);
            $procesos[] = [$proceso, $tubos];
        }
        $resultados = [];
        foreach ($procesos as [$proceso, $tubos]) {
            $resultados[] = trim((string) stream_get_contents($tubos[1])).trim((string) stream_get_contents($tubos[2]));
            proc_close($proceso);
        }

        return $resultados;
    }
}
