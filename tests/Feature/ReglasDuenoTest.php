<?php

namespace Tests\Feature;

use App\Services\Compras\BajaService;
use App\Services\Informes\BajasService;
use App\Services\Movimientos\CierreCajaService;
use App\Services\Parametrizacion\DiasAtrasService;
use App\Services\Parametrizacion\SedesConsultaService;
use App\Services\Peticiones\PeticionesService;
use App\Services\Sistema\RespaldosPermisoService;
use App\Support\Peticiones\PeticionInvalida;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

/**
 * Reglas del dueño R-004, R-006, R-009, R-010 y R-057 (docs/modulos/7-reglas-caja-bajas-permisos.md): viven en la base para que
 * valgan igual en CodeIgniter y en Laravel. Aplica database/sql/2026-12_peticiones.sql y
 * 2026-12_reglas_caja_bajas_permisos.sql y 2026-12_dias_atras.sql sobre una base sintética propia; nunca toca una base con datos. Sin PostgreSQL se
 * omite y lo dice (mismas variables WOLFCORE_PG_* de IntegridadTest).
 */
class ReglasDuenoTest extends TestCase
{
    private const BASE = 'wolfcore_reglas_sintetica';

    private const CAJERA = 25;

    private const GERENTE = 7;

    private const OFICINA = 8;

    private const JEFE = 9;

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
            'wolfcore.avisos.activo' => false,
        ]);
        DB::purge('pgsql');
        $this->esquema();
        DB::unprepared((string) file_get_contents(database_path('sql/2026-12_peticiones.sql')));
        DB::unprepared((string) file_get_contents(database_path('sql/2026-12_reglas_caja_bajas_permisos.sql')));
        DB::unprepared((string) file_get_contents(database_path('sql/2026-12_dias_atras.sql')));
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        parent::tearDown();
    }

    public function test_solo_un_administrador_habilita_la_sede_de_consulta_y_queda_registrado(): void
    {
        $sedes = app(SedesConsultaService::class);

        $this->assertRechaza('Solo un administrador', fn () => $sedes->cambiar(18, self::CAJERA, false, 'Hay que entregar un artículo'));
        $this->assertRechaza('Escriba el motivo', fn () => $sedes->cambiar(18, self::GERENTE, false, 'corto'));
        $this->assertRechaza('no es de solo consulta', fn () => $sedes->cambiar(13, self::GERENTE, true, 'Cerrar una sede normal'));
        $this->assertTrue($this->soloConsulta(18));

        $sedes->cambiar(18, self::GERENTE, false, 'Hay que entregar un artículo');
        $this->assertFalse($this->soloConsulta(18));
        $this->assertRechaza('ya estaba así', fn () => $sedes->cambiar(18, self::GERENTE, false, 'Hay que entregar un artículo'));
        $sedes->cambiar(18, self::OFICINA, true, 'Se entregó el artículo');

        $this->assertTrue($this->soloConsulta(18));
        $this->assertSame([['oficina', 't', 'Se entregó el artículo'], ['gerente', 'f', 'Hay que entregar un artículo']],
            array_map(fn ($h) => [$h->usuario, $h->solo_consulta, $h->cambio_motivo], $sedes->historial()));
        $this->assertCount(1, $sedes->sedes());
    }

    #[TestWith(['-25500', 'Cierre de caja del 26/12/2026: faltante de $ 25.500'])]
    #[TestWith(['1', 'Cierre de caja del 26/12/2026: sobrante de $ 1'])]
    public function test_toda_diferencia_de_caja_pide_aprobacion(string $diferencia, string $resumen): void
    {
        $this->cierre($diferencia);

        $peticion = DB::table('dipei.peticion')->sole();
        $this->assertSame(['diferencia_caja', 'pendiente', $resumen, self::CAJERA],
            [$peticion->peticion_tipo, $peticion->peticion_estado, $peticion->peticion_resumen, $peticion->fk_usuario_solicita]);
    }

    public function test_sin_diferencia_o_con_la_regla_apagada_no_pide_aprobacion(): void
    {
        $this->cierre('0');
        DB::table('dipei.configuracion')->where('clave', 'cierre_diferencia_aprueba')->update(['valor' => '0']);
        $this->cierre('-25500');

        $this->assertSame(0, DB::table('dipei.peticion')->count());
    }

    public function test_la_diferencia_la_aprueba_un_administrador_de_la_sede_o_de_la_oficina(): void
    {
        $this->cierre('-25500');
        $id = $this->peticion();
        $servicio = app(PeticionesService::class);

        $this->assertInvalida('No existe esa petición', fn () => $servicio->aprobar($id, $this->admin(self::OFICINA, 14)));
        $this->assertSame('aprobada', $servicio->aprobar($id, $this->admin(self::OFICINA, 14, [13, 14]))['estado']);
        $this->assertSame(1, DB::table('dipei.caja_cierre')->where('cierre_activo', true)->count());
    }

    public function test_un_administrador_aprueba_su_propia_diferencia_solo_con_motivo_y_queda_anotado(): void
    {
        $cierre = $this->cierre('-25500', self::GERENTE);
        $id = $this->peticion();
        $servicio = app(PeticionesService::class);

        $this->assertInvalida('Escriba por qué', fn () => $servicio->aprobar($id, $this->admin(self::GERENTE, 13), '  corto   '));
        $this->assertSame('pendiente', DB::table('dipei.peticion')->sole()->peticion_estado);

        $this->assertSame('aprobada', $servicio->aprobar($id, $this->admin(self::GERENTE, 13), 'Se contó dos veces con la cajera')['estado']);
        $aprobacion = app(CierreCajaService::class)->aprobaciones([$cierre])[$cierre];
        $this->assertSame(['gerente', 'Aprobada por quien la pidió: Se contó dos veces con la cajera'], [$aprobacion->resuelve, $aprobacion->peticion_respuesta]);
    }

    public function test_un_administrador_aprueba_su_propia_baja_con_motivo(): void
    {
        $id = $this->solicitarBaja(self::GERENTE);

        $this->assertSame('aprobada', app(PeticionesService::class)->aprobar($id, $this->admin(self::GERENTE, 13), 'Lo revisé con el joyero')['estado']);

        $this->assertSame(6, $this->estadoCompra());
        $this->assertSame('Aprobada por quien la pidió: Lo revisé con el joyero', app(BajaService::class)->solicitud(77)->peticion_respuesta);
    }

    /** La base exige lo mismo a quien escriba directo, y las demás peticiones siguen sin poder aprobarse por quien las pidió. */
    public function test_la_base_exige_motivo_para_lo_propio_y_solo_lo_admite_en_caja_y_bajas(): void
    {
        $this->cierre('-25500', self::GERENTE);
        $aprobar = fn (?string $nota) => DB::table('dipei.peticion')->update(['peticion_estado' => 'aprobada', 'fk_usuario_resuelve' => self::GERENTE, 'peticion_respuesta' => $nota]);
        $this->assertRechaza('Escriba por qué', fn () => $aprobar(null));
        DB::unprepared('DROP TRIGGER tr_peticion_resuelve_admin ON dipei.peticion;
            CREATE TRIGGER tr_peticion_resuelve_admin BEFORE UPDATE OF peticion_estado ON dipei.peticion FOR EACH ROW EXECUTE FUNCTION dipei.fn_peticion_resuelve_admin()');
        DB::table('dipei.peticion')->update(['peticion_tipo' => 'descuento_retiro']);

        $this->assertRechaza('otro administrador', fn () => $aprobar('Lo apruebo yo mismo'));
    }

    public function test_rechazar_la_diferencia_reabre_el_cierre(): void
    {
        $cierre = $this->cierre('-25500');

        app(PeticionesService::class)->rechazar($this->peticion(), $this->admin(self::GERENTE, 13), 'Vuelva a contar los billetes');

        $fila = DB::table('dipei.caja_cierre')->where('cierre_id', $cierre)->sole();
        $this->assertFalse($fila->cierre_activo);
        $this->assertSame(self::GERENTE, $fila->fk_usuario_reabre);
        $this->assertStringContainsString('VUELVA A CONTAR LOS BILLETES', $fila->cierre_motivo_reabre);
        $this->assertSame('rechazada', DB::table('dipei.peticion')->sole()->peticion_estado);
    }

    public function test_reabrir_el_cierre_por_otro_camino_cancela_su_peticion(): void
    {
        $cierre = $this->cierre('-25500');
        DB::table('dipei.caja_cierre')->where('cierre_id', $cierre)->update(['cierre_activo' => false, 'fk_usuario_reabre' => self::GERENTE]);

        $this->assertSame('fallida', DB::table('dipei.peticion')->sole()->peticion_estado);
    }

    /** CodeIgniter u otro programa que escriba directo tampoco se salta la regla. */
    public function test_la_base_no_deja_que_resuelva_quien_no_es_administrador_ni_cambiar_lo_resuelto(): void
    {
        $this->cierre('-25500');
        $resolver = fn (int $usuario, string $estado) => DB::table('dipei.peticion')->update(['peticion_estado' => $estado, 'fk_usuario_resuelve' => $usuario]);

        $this->assertRechaza('Solo un administrador', fn () => $resolver(self::CAJERA, 'aprobada'));
        $resolver(self::GERENTE, 'aprobada');
        $this->assertRechaza('ya fue resuelta', fn () => $resolver(self::GERENTE, 'rechazada'));
    }

    public function test_la_baja_espera_la_aprobacion_y_sale_en_el_informe(): void
    {
        $id = $this->solicitarBaja();
        $this->assertGreaterThan(0, $id);
        $this->assertSame(-995, $this->solicitarBaja());
        $this->assertSame(3, $this->estadoCompra());
        $informe = app(BajasService::class);
        $hoy = (string) DB::scalar("SELECT to_char(now(), 'YYYY-MM-DD')");
        $this->assertSame([], $informe->lista([13], $hoy, $hoy));

        $this->assertSame('aprobada', app(PeticionesService::class)->aprobar($id, $this->admin(self::GERENTE, 13))['estado']);

        $this->assertSame(6, $this->estadoCompra());
        $baja = $informe->lista([13], $hoy, $hoy)[0];
        $this->assertSame(['1234', 'CADENA ROTA', '100000.00', '180000.00', 'Dañado en la vitrina', 'cajera', 'gerente'],
            [$baja->compra_compra, $baja->articulos, $baja->costo, $baja->venta, $baja->motivo, $baja->solicito, $baja->aprobo]);
        $this->assertSame([], $informe->lista([14], $hoy, $hoy));
        $this->assertSame([], $informe->lista([13], '2020-01-01', '2020-01-31'));
    }

    public function test_si_el_articulo_se_vendio_antes_de_aprobar_la_baja_no_se_aplica(): void
    {
        $id = $this->solicitarBaja();
        DB::table('dipei.compra')->update(['fk_estado_compra' => 4]);

        $this->assertSame('fallida', app(PeticionesService::class)->aprobar($id, $this->admin(self::GERENTE, 13))['estado']);
        $this->assertSame(4, $this->estadoCompra());
    }

    #[TestWith([77, 13, 'corto', -996])]
    #[TestWith([99, 13, 'Dañado en la vitrina', -997])]
    #[TestWith([77, 14, 'Dañado en la vitrina', -997])]
    public function test_la_solicitud_de_baja_valida_motivo_compra_y_sede(int $compra, int $sede, string $motivo, int $codigo): void
    {
        $this->assertSame($codigo, DB::scalar('SELECT dipei.fn_baja_solicitar(?, ?, ?, ?)', [$compra, $sede, self::CAJERA, $motivo]));
        $this->assertSame(0, DB::table('dipei.peticion')->count());
    }

    public function test_descargan_copias_los_administradores_y_a_quien_ellos_autoricen_y_cada_intento_queda_anotado(): void
    {
        $permiso = app(RespaldosPermisoService::class);
        $this->assertTrue($permiso->registrarDescarga(self::GERENTE, 1, 'bd', '10.0.0.1'));
        $this->assertFalse($permiso->registrarDescarga(self::JEFE, 1, 'bd', '10.0.0.2'));
        $this->assertRechaza('Solo un administrador', fn () => $permiso->autorizar(self::JEFE, self::JEFE, 'Me autorizo yo mismo'));
        $this->assertRechaza('no entra a Copias', fn () => $permiso->autorizar(self::GERENTE, self::CAJERA, 'Respaldo de la oficina'));
        $this->assertRechaza('ya puede descargar', fn () => $permiso->autorizar(self::GERENTE, self::OFICINA, 'Respaldo de la oficina'));

        $permiso->autorizar(self::GERENTE, self::JEFE, 'Respaldo de la oficina');
        $this->assertTrue($permiso->registrarDescarga(self::JEFE, 1, 'bd', '10.0.0.2'));
        $this->assertFalse($permiso->administra(self::JEFE), 'Descargar no deja dar el permiso a otros');
        $permiso->retirar(self::OFICINA, self::JEFE, 'Ya no lo necesita');
        $this->assertFalse($permiso->autorizado(self::JEFE));

        DB::table('dipei.usuario')->where('usuario_id', self::OFICINA)->update(['usuario_estado' => false]);
        $this->assertFalse($permiso->autorizado(self::OFICINA), 'Un administrador desactivado no descarga');
        $this->assertSame([['jefe', 't'], ['jefe', 'f'], ['gerente', 't']], array_map(fn ($d) => [$d->usuario, $d->permitida], $permiso->descargas()));
    }

    public function test_nadie_pasa_del_maximo_de_dias_y_quien_tiene_menos_conserva_los_suyos(): void
    {
        $this->assertSame([$this->dia(-3), $this->dia(-3), $this->dia(0)], array_map($this->minima(...), [self::GERENTE, self::JEFE, self::CAJERA]));

        DB::table('dipei.configuracion')->where('clave', 'dias_atras_maximo')->update(['valor' => '5', 'fk_usuario' => self::GERENTE]);
        $this->assertSame([$this->dia(-5), $this->dia(-3)], array_map($this->minima(...), [self::GERENTE, self::JEFE]));
        $this->assertRechaza('Solo un administrador', fn () => DB::table('dipei.configuracion')->where('clave', 'dias_atras_maximo')->update(['valor' => '30', 'fk_usuario' => self::JEFE]));
    }

    public function test_la_ampliacion_vale_para_la_persona_la_sede_o_todas_y_se_puede_quitar(): void
    {
        $dias = app(DiasAtrasService::class);
        $motivo = 'Una semana sin internet';

        $dias->ampliar(self::GERENTE, null, 13, 7, $this->dia(1), $motivo);
        $this->assertSame($this->dia(-7), $this->minima(self::CAJERA, 13));
        $this->assertSame($this->dia(0), $this->minima(self::CAJERA, 14), 'Otra sede sigue igual');
        $dias->ampliar(self::GERENTE, self::JEFE, null, 9, $this->dia(0), $motivo);
        $this->assertSame([$this->dia(-9), $this->dia(-7)], [$this->minima(self::JEFE, 13), $this->minima(self::GERENTE, 13)]);
        $dias->ampliar(self::OFICINA, null, null, 20, $this->dia(0), $motivo);
        $this->assertSame($this->dia(-20), $this->minima(self::CAJERA, 14));

        [$todas] = $dias->ampliaciones();
        $this->assertSame(['Todas las sedes', 'oficina', $motivo, 't'], [$todas->para, $todas->otorgo, $todas->motivo, $todas->vigente]);
        $this->assertRechaza('Solo un administrador', fn () => $dias->quitar(self::JEFE, (int) $todas->ampliacion_id));
        $dias->quitar(self::GERENTE, (int) $todas->ampliacion_id);
        $this->assertSame($this->dia(0), $this->minima(self::CAJERA, 14));
        $this->assertRechaza('ya no está vigente', fn () => $dias->quitar(self::GERENTE, (int) $todas->ampliacion_id));
    }

    public function test_la_ampliacion_no_se_corre_con_los_dias_y_se_acaba_al_vencer(): void
    {
        app(DiasAtrasService::class)->ampliar(self::GERENTE, null, 13, 7, $this->dia(1), 'Una semana sin internet');
        $pasa = fn (int $dias) => DB::statement('UPDATE dipei.dias_atras_ampliacion SET ampliacion_desde = ampliacion_desde - ?::integer, ampliacion_vence = ampliacion_vence - ?::integer', [$dias, $dias]);

        $pasa(1);
        $this->assertSame($this->dia(-8), $this->minima(self::CAJERA, 13), 'Al día siguiente sigue la misma fecha');
        $pasa(1);
        $this->assertSame($this->dia(0), $this->minima(self::CAJERA, 13), 'Vencida, vuelven los días normales');
    }

    #[TestWith([self::JEFE, 13, 7, 1, 'Una semana sin internet', 'Solo un administrador'])]
    #[TestWith([self::GERENTE, 13, 3, 1, 'Una semana sin internet', 'más de 3 y hasta 365'])]
    #[TestWith([self::GERENTE, 13, 366, 1, 'Una semana sin internet', 'más de 3 y hasta 365'])]
    #[TestWith([self::GERENTE, 13, 7, -1, 'Una semana sin internet', 'hasta cuándo'])]
    #[TestWith([self::GERENTE, 13, 7, 31, 'Una semana sin internet', 'hasta cuándo'])]
    #[TestWith([self::GERENTE, 13, 7, 1, 'corto', 'Escriba el motivo'])]
    #[TestWith([self::GERENTE, 99, 7, 1, 'Una semana sin internet', 'Elija una sede'])]
    public function test_la_ampliacion_valida_quien_dias_vencimiento_motivo_y_sede(int $quien, int $sede, int $dias, int $vence, string $motivo, string $error): void
    {
        $this->assertRechaza($error, fn () => app(DiasAtrasService::class)->ampliar($quien, null, $sede, $dias, $this->dia($vence), $motivo));
        $this->assertSame(0, DB::table('dipei.dias_atras_ampliacion')->count());
    }

    private function minima(int $usuario, int $sede = 13): ?string
    {
        return app(DiasAtrasService::class)->fechaMinima($usuario, $sede);
    }

    /** Fecha de hoy en Colombia más $dias, según la base. */
    private function dia(int $dias): string
    {
        return (string) DB::scalar("SELECT ((now() AT TIME ZONE 'America/Bogota')::date + ?::integer)::text", [$dias]);
    }

    private function cierre(string $diferencia, int $usuario = self::CAJERA): int
    {
        return (int) DB::scalar("INSERT INTO dipei.caja_cierre (fk_negocio, cierre_fecha, fk_usuario, cierre_diferencia, cierre_observacion)
            VALUES (13, '2026-12-26', ?, ?, 'FALTÓ UN BILLETE') RETURNING cierre_id", [$usuario, $diferencia]);
    }

    private function peticion(): int
    {
        return (int) DB::table('dipei.peticion')->sole()->peticion_id;
    }

    private function solicitarBaja(int $usuario = self::CAJERA): int
    {
        return (int) DB::scalar('SELECT dipei.fn_baja_solicitar(77, 13, ?, ?)', [$usuario, 'Dañado en la vitrina']);
    }

    private function estadoCompra(): int
    {
        return (int) DB::table('dipei.compra')->where('compra_id', 77)->value('fk_estado_compra');
    }

    private function soloConsulta(int $sede): bool
    {
        return (bool) DB::table('dipei.negocio')->where('negocio_id', $sede)->value('negocio_solo_consulta');
    }

    /**
     * @param  list<int>  $sedes
     * @return array{id: int, usuario: string, negocio: int, fechaMin: string, fechaMax: string, sedes: list<int>}
     */
    private function admin(int $id, int $negocio, array $sedes = []): array
    {
        return ['id' => $id, 'usuario' => $id === self::GERENTE ? 'gerente' : 'oficina', 'negocio' => $negocio,
            'fechaMin' => '2026-12-26', 'fechaMax' => '2026-12-26', 'sedes' => $sedes];
    }

    private function assertRechaza(string $texto, callable $accion): void
    {
        try {
            $accion();
        } catch (QueryException $error) {
            $this->assertStringContainsString($texto, $error->getMessage());

            return;
        }
        $this->fail('La base aceptó lo que debía rechazar: '.$texto);
    }

    private function assertInvalida(string $texto, callable $accion): void
    {
        try {
            $accion();
        } catch (PeticionInvalida $error) {
            $this->assertStringContainsString($texto, $error->getMessage());

            return;
        }
        $this->fail('Se esperaba PeticionInvalida: '.$texto);
    }

    /** Lo mínimo de dipei que usan las reglas; fn_compra_baja y fn_auditoria son dobles de las de la base real. */
    private function esquema(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA dipei;
            CREATE TABLE dipei.negocio (negocio_id int PRIMARY KEY, negocio_globus varchar, negocio_solo_consulta boolean NOT NULL DEFAULT false);
            CREATE TABLE dipei.perfil (perfil_id int PRIMARY KEY, perfil_control varchar);
            CREATE TABLE dipei.usuario (usuario_id int PRIMARY KEY, usuario_usuario varchar, usuario_nombre varchar, usuario_admin boolean,
                usuario_estado boolean DEFAULT true, fk_perfil int, rango_fechas int);
            CREATE SEQUENCE dipei.menu_id_seq;
            CREATE TABLE dipei.menu (menu_id int PRIMARY KEY, menu_id_padre int, menu_orden int, menu_nombre varchar, menu_referencia varchar,
                menu_icono varchar, menu_estado boolean, menu_nivel int, menu_nombre_largo varchar, menu_link boolean);
            CREATE TABLE dipei.configuracion (clave varchar UNIQUE, grupo varchar, orden int, nombre varchar, descripcion text, tipo varchar, valor text, valor_defecto text,
                minimo int, maximo int, unidad varchar, fk_usuario int);
            CREATE TABLE dipei.respaldo (respaldo_id serial);
            CREATE TABLE dipei.caja_cierre (cierre_id serial PRIMARY KEY, fk_negocio int, cierre_fecha date, fk_usuario int, cierre_diferencia numeric(16,2),
                cierre_observacion varchar(300), cierre_activo boolean NOT NULL DEFAULT true, fk_usuario_reabre int, cierre_reabierto timestamptz, cierre_motivo_reabre varchar(300));
            CREATE TABLE dipei.tipo_compra (tipo_compra_id int, descripcion_compra varchar);
            CREATE TABLE dipei.compra (compra_id int PRIMARY KEY, compra_compra int, fk_negocio int, fk_tipo_compra int, fk_estado_compra int,
                compra_estado boolean DEFAULT true, compra_valorico numeric(14,2), compra_valsal numeric(14,2));
            CREATE TABLE dipei.deco (deco_conse serial, fk_compra int, deco_descrip varchar, deco_estado boolean DEFAULT true);
            CREATE TABLE dipei.evento (evento_id bigserial, fk_usuario int, fk_negocio int, evento_key int, evento_tabla varchar, evento_descripcion varchar,
                evento_fecha timestamptz DEFAULT now(), evento_observacion varchar(200));
            CREATE TABLE dipei.historial_estado_compra (id serial, compra_id int, estado_nuevo varchar, fecha_hora_modificacion timestamp DEFAULT now());
            CREATE FUNCTION dipei.fn_sede_nombre(sede integer) RETURNS varchar LANGUAGE sql AS 'SELECT negocio_globus FROM dipei.negocio WHERE negocio_id = sede';
            CREATE FUNCTION dipei.fn_auditoria() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RETURN NULL; END';
            CREATE FUNCTION dipei.fn_compra_baja(compraid integer, negocioid integer, usuarioid integer, obs varchar) RETURNS integer LANGUAGE plpgsql AS $f$
            BEGIN
                UPDATE dipei.compra SET fk_estado_compra = 6 WHERE compra_id = compraid AND fk_negocio = negocioid AND fk_estado_compra = 3;
                IF NOT FOUND THEN RETURN -999; END IF;
                INSERT INTO dipei.evento (fk_usuario, fk_negocio, evento_key, evento_tabla, evento_descripcion, evento_observacion)
                VALUES (usuarioid, negocioid, compraid, 'compra', '{"baja compra":[{"compra":"' || compraid || '"}]}', obs);
                RETURN 1;
            END $f$;

            INSERT INTO dipei.negocio VALUES (13, 'D4', false), (14, 'D9', false), (18, 'D14', true);
            INSERT INTO dipei.perfil VALUES (1, repeat('1', 152)), (2, rpad(repeat('0', 39) || '1', 152, '0'));
            INSERT INTO dipei.usuario VALUES (25, 'cajera', 'CAJERA', false, true, 2, 0), (7, 'gerente', 'GERENTE', true, true, 1, 10950),
                (8, 'oficina', 'OFICINA', true, true, 1, 3), (9, 'jefe', 'JEFE', false, true, 1, 3);
            INSERT INTO dipei.tipo_compra VALUES (2, 'COMPRA DIRECTA');
            INSERT INTO dipei.compra VALUES (77, 1234, 13, 2, 3, true, 100000, 180000);
            INSERT INTO dipei.deco (fk_compra, deco_descrip) VALUES (77, 'CADENA ROTA');
        SQL);
    }
}
