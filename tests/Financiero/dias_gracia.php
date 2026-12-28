<?php

/**
 * WCD-FIN-019 y WCD-FIX-027 · Descuento por días de gracia (R-019) y descuentos de lo que se paga por banco.
 *
 * Con las funciones reales: el cajero lo pide, el administrador dice cuántos días da y la aprobación sirve una vez, hasta ese día
 * y mientras no cambie la deuda. La factura queda por el valor completo, el descuento sale como egreso y la caja cuadra en
 * efectivo, banco y mixto, también en los retiros. Anular la renovación anula el descuento.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/dias_gracia.php
 */

use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Imprimibles\TiquetesService;
use App\Services\Peticiones\PeticionesService;
use App\Support\Configuracion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const DUENO = 13;
const PERSONA = 990303;
const AVALUADOR = 990001;

// El corte fue hace pocos días: los que da el administrador también se cuentan contra la fecha de hoy. Se evita un corte en 29 a 31
define('LLEVA', (int) date('j', strtotime('-5 days')) > 28 ? 8 : 5);
define('DIAS', LLEVA + 3);
define('PAGO', date('Y-m-d'));
define('CORTE', date('Y-m-d', strtotime('-'.LLEVA.' days')));
define('INICIO', (new DateTimeImmutable(CORTE))->modify('-1 month')->format('Y-m-d'));

$raiz = dirname(__DIR__, 2);
$env = [];
foreach (is_file("$raiz/.env.paridad") ? file("$raiz/.env.paridad", FILE_IGNORE_NEW_LINES) : [] as $linea) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $linea, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$dsn = [];
parse_str(str_replace(';', '&', (string) preg_replace('/^pgsql:/', '', (string) ($env['PARIDAD_PG_DSN'] ?? ''))), $dsn);
if (! str_ends_with((string) ($dsn['dbname'] ?? ''), '_prueba')) {
    fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba.\n");
    exit(2);
}
require "$raiz/vendor/autoload.php";
$app = require "$raiz/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
// Un error que detiene la prueba termina con código 255; Laravel lo dejaba en 0, como si hubiera pasado (WCD-QA-010)
set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, $e."\n");
    exit(255);
});
config(['database.default' => 'pgsql', 'database.connections.pgsql' => ['url' => null, 'host' => $dsn['host'] ?? '127.0.0.1', 'port' => $dsn['port'] ?? '5432', 'database' => $dsn['dbname'],
    'username' => $env['PARIDAD_PG_USUARIO'] ?? '', 'password' => $env['PARIDAD_PG_CLAVE'] ?? ''] + (array) config('database.connections.pgsql')]);
DB::purge('pgsql');
DB::statement("SET TIME ZONE 'America/Bogota'");

$fallas = $hechas = 0;
function verificar(string $nombre, mixed $obtenido, mixed $esperado = true): void
{
    global $fallas, $hechas;
    $hechas++;
    $cumple = json_encode($obtenido, JSON_NUMERIC_CHECK) === json_encode($esperado, JSON_NUMERIC_CHECK);
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $cumple ? '' : '  (esperado '.json_encode($esperado).', obtenido '.json_encode($obtenido).')');
}
$uno = fn (string $sql, array $p = []): mixed => array_values((array) DB::selectOne($sql, $p))[0] ?? null;
$rechazo = function (callable $accion): string {
    DB::statement('SAVEPOINT intento');
    try {
        $accion();
        DB::statement('RELEASE SAVEPOINT intento');

        return '';
    } catch (QueryException $e) {
        DB::statement('ROLLBACK TO SAVEPOINT intento');

        return preg_match('/DL: ([^\r\n]+)/', $e->getMessage(), $m) ? $m[1] : $e->getMessage();
    }
};

$secuencias = DB::select("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'");
DB::beginTransaction();
try {
    $poner = function (string $clave, int $valor): void {
        DB::update('UPDATE dipei.configuracion SET valor = ? WHERE clave = ?', [(string) $valor, $clave]);
        app(Configuracion::class)->olvidar();
    };
    // Un cajero y dos administradores sintéticos: no dependen de los usuarios de la copia
    $crearUsuario = fn (string $nombre, bool $admin): int => (int) $uno('INSERT INTO dipei.usuario (usuario_usuario, usuario_password, usuario_admin, fk_negocio_id) VALUES (?, ?, ?, ?) RETURNING usuario_id', [$nombre, 'x', $admin ? 'true' : 'false', DUENO]);
    [$cajero, $admin, $otroAdmin] = [$crearUsuario('p_cajero', false), $crearUsuario('p_admin', true), $crearUsuario('p_admin2', true)];
    DB::insert('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD303', 'CLIENTE', 'DE PARIDAD', 'CALLE 302', '3020000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    DB::insert('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $contrato = function (int $numero, string $fecha, int $tipo = 1, int $valor = 1000000, int|float $porcentaje = 10) use ($uno, $cajero): int {
        $id = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, ?, 4, ?, ?, 'PRUEBA FIN-019', '47', 1, NULL, false, 0)", [PERSONA, DUENO, $cajero, AVALUADOR, $numero, $tipo, $fecha, $valor, $porcentaje]);
        if ($tipo !== 4) {
            DB::insert("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES (1, ?, 47, 'ANILLO', 3, ?, ?, true)", [$id, $valor, $valor]);
        }

        return $id;
    };
    $renovar = fn (int $id, string $fecha, int $meses, int $mes = 100000): string => (string) $uno('SELECT dipei.fn_prorroga_nueva(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer)::text', [$id, DUENO, $cajero, $fecha, $mes * $meses, $meses]);
    $gestor = ['id' => $admin, 'usuario' => 'p_admin', 'negocio' => DUENO, 'fechaMin' => '2026-01-01', 'fechaMax' => '2026-12-31'];
    $peticiones = app(PeticionesService::class);
    $gracia = app(DescuentoGraciaService::class);
    $intentar = function (callable $accion): mixed {
        try {
            return $accion();
        } catch (PeticionInvalida $e) {
            return $e->getMessage();
        }
    };
    $pedir = fn (int $id, int $valor, string $fecha = PAGO, TipoPeticion $tipo = TipoPeticion::DescuentoGracia): int|string => $intentar(fn () => $peticiones->crear($tipo,
        ['compra' => (string) $id, 'valor' => (string) $valor, 'fecha' => $fecha, 'gracia' => '1'], 'Días de gracia. Avisó por teléfono', $cajero, 'p_cajero', DUENO, 'renovacion'));
    $aprobar = fn (int|string $peticion, string $dias): mixed => $intentar(fn () => $peticiones->aprobar((int) $peticion, $gestor, '', $dias)['estado']);
    $descontar = fn (int $id, int $valor): string => $rechazo(fn () => $gracia->descontar($id, $cajero, $valor));
    /** Entradas menos salidas del contrato: [efectivo, banco]. */
    $caja = fn (int $id): array => array_map(floatval(...), array_values((array) DB::selectOne('SELECT COALESCE(sum(caja_ingreso - caja_egreso - caja_valor_banco), 0) AS efectivo, COALESCE(sum(caja_valor_banco), 0) AS banco
        FROM dipei.caja WHERE fk_compra = ? AND caja_activa AND caja_id > ?', [$id, $GLOBALS['desde']])));
    $medio = function (string $medio, int $banco = 0): void {
        DB::select("SELECT set_config('dipei.medio_pago', ?, true), set_config('dipei.pago_banco_restante', ?, true)", [$medio, (string) $banco]);
    };
    $marcar = function () use ($uno): void {
        $GLOBALS['desde'] = (int) $uno('SELECT max(caja_id) FROM dipei.caja');
    };
    $vence = date('Y-m-d', strtotime(CORTE.' +'.DIAS.' days'));
    $listo = function (int $numero, int $valor = 20000) use ($contrato, $pedir, $aprobar, $marcar): int {
        $id = $contrato($numero, INICIO);
        $aprobar($pedir($id, $valor), (string) DIAS);
        $marcar();

        return $id;
    };

    // ---------------------------------------------------------------- 1. pedir y aprobar
    $numero = 990630001;
    $id = $contrato($numero, INICIO);
    verificar('en el primer mes no hay días de gracia', $gracia->contrato($id, DUENO, date('Y-m-d', strtotime(INICIO.' +20 days'))), null);
    $c = $gracia->contrato($id, DUENO, PAGO);
    verificar('pasado un corte: debe 2 meses, desde cuándo y cuántos días lleva', [$c->debe, $c->corte, $c->dias], [200000, CORTE, LLEVA]);
    verificar('en otra sede no se ofrece', $gracia->contrato($id, 16, PAGO), null);
    verificar('en 0 o más de lo que debe no se acepta', [is_string($pedir($id, 0)), is_string($pedir($id, 200001))], [true, true]);
    $peticion = $pedir($id, 20000);
    verificar('queda pendiente y no se repite', [is_int($peticion), $pedir($id, 30000)], [true, 'Ese contrato ya tiene un descuento por días de gracia en revisión.']);
    verificar('sin días, o con menos de los que ya lleva, no se aprueba y sigue pendiente', [$aprobar($peticion, ''), str_contains($aprobar($peticion, (string) (LLEVA - 1)), 'ya lleva'), $peticiones->ultimaDeGracia($id, DUENO)->peticion_estado],
        ['Escriba cuántos días de gracia le da al cliente, contados desde el corte.', true, 'pendiente']);
    verificar('el cajero no la resuelve ni directo en la base', $rechazo(fn () => DB::update("UPDATE dipei.peticion SET peticion_estado = 'aprobada', fk_usuario_resuelve = ? WHERE peticion_id = ?", [$cajero, $peticion])) !== '');
    verificar('aprobada: vence al terminar los días que dio', [$aprobar($peticion, (string) DIAS), $gracia->aprobado($id, 200000, PAGO)], ['aprobada', ['valor' => 20000, 'vence' => $vence, 'dias' => DIAS]]);
    verificar('no sirve después de ese día ni si cambió la deuda', [$gracia->aprobado($id, 200000, date('Y-m-d', strtotime($vence.' +1 day'))), $gracia->aprobado($id, 100000, PAGO)], [null, null]);

    // ---------------------------------------------------------------- 2. usarlo
    $marcar();
    verificar('sin renovar no descuenta', str_starts_with($descontar($id, 20000), 'No hay una renovación nueva'));
    DB::statement('SAVEPOINT parcial');
    $renovar($id, PAGO, 1);
    verificar('si no queda al día no descuenta', str_contains($descontar($id, 20000), 'es para dejar al día'));
    DB::statement('ROLLBACK TO SAVEPOINT parcial');
    $renovar($id, PAGO, 2);
    verificar('más de lo aprobado se rechaza', str_contains($descontar($id, 25000), 'aprobó un descuento de $ 20.000'));
    verificar('lo aprobado se descuenta una sola vez', [$descontar($id, 20000), str_starts_with($descontar($id, 20000), 'No hay una renovación nueva')], ['', true]);
    $p = DB::selectOne('SELECT p.prorroga_id AS id, p.prorroga_valor::float AS valor, f.factura_total::float AS factura, p.fk_factura, d.fk_movimiento AS egreso, d.fk_usuario_aprueba AS aprueba, m.fk_movimiento_tipo AS tipo
        FROM dipei.prorroga p JOIN dipei.prorroga_descuento d ON d.fk_prorroga = p.prorroga_id JOIN dipei.movimiento m ON m.movimiento_id = d.fk_movimiento LEFT JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE p.fk_compra = ?', [$id]);
    verificar('la renovación y la factura quedan completas y el descuento sale aparte, con quien aprobó', [$p->valor, $p->factura ?? 200000, $p->tipo, $p->aprueba, $caja($id)], [200000, 200000, 68, $admin, [180000, 0]]);
    verificar('el contrato queda al día', app(LiquidacionRenovacionService::class)->liquidar($numero, DUENO, 1, PAGO)['contrato']['meses_debe'], 0);
    verificar('el historial dice el descuento', app(LiquidacionRenovacionService::class)->historial($id)[0]['descuento'], 20000);
    if ($p->fk_factura) {
        $pago = app(TiquetesService::class)->pagoRenovacion($p->fk_factura);
        verificar('el recibo dice el descuento y lo que pagó', [$pago['descuento'], $pago['efectivo'], $pago['banco']], [20000, 180000, 0]);
    }
    verificar('ese egreso no se anula solo', str_contains($rechazo(fn () => DB::update('UPDATE dipei.movimiento SET movimiento_activo = false WHERE movimiento_id = ?', [$p->egreso])), 'Anule la renovación'));
    if ($p->fk_factura) {
        $uno('SELECT dipei.fn_prorroga_factura_inactivar(?, ?, ?, ?)::text', [$p->fk_factura, $cajero, DUENO, 'PRUEBA DE GRACIA']);
        verificar('anular la renovación anula el descuento y la caja queda en cero', [(bool) $uno('SELECT movimiento_activo FROM dipei.movimiento WHERE movimiento_id = ?', [$p->egreso]), $caja($id)], [false, [0, 0]]);
        verificar('y la aprobación usada no sirve otra vez', $gracia->aprobado($id, 200000, PAGO), null);
    }

    // ---------------------------------------------------------------- 3. vencida, reemplazada, cambió la deuda
    $id = $listo(++$numero);
    $tarde = date('Y-m-d', strtotime($vence.' +1 day'));
    $renovar($id, $tarde, 2);
    verificar('después del último día se rechaza y dice hasta cuándo servía', str_contains($descontar($id, 20000), 'servía hasta el '.date('d/m/Y', strtotime($vence))));
    $id = $listo(++$numero);
    $gracia->autorizar($gracia->contrato($id, DUENO, PAGO), 30000, DIAS, $otroAdmin, null);
    $renovar($id, PAGO, 2);
    verificar('un administrador lo da directamente y reemplaza el anterior', [$descontar($id, 30000), (int) $uno('SELECT fk_usuario_aprueba FROM dipei.prorroga_descuento WHERE fk_compra = ? AND fk_prorroga IS NOT NULL', [$id])], ['', $otroAdmin]);

    // ---------------------------------------------------------------- 4. banco y mixto
    $id = $listo(++$numero);
    $medio('BANCO');
    $renovar($id, PAGO, 2);
    $descontar($id, 20000);
    verificar('por banco: al banco entran 180.000 y el efectivo no se mueve', $caja($id), [0, 180000]);
    $id = $listo(++$numero);
    $medio('MIXTO', 50000);
    $renovar($id, PAGO, 2);
    $descontar($id, 20000);
    verificar('mixto: 50.000 por banco y 130.000 en efectivo', $caja($id), [130000, 50000]);
    [$a, $b] = [$contrato(++$numero, INICIO), $contrato(++$numero, INICIO)];
    $aprobar($pedir($a, 20000), (string) DIAS);
    $marcar();
    $medio('MIXTO', 250000);
    $renovar($a, PAGO, 2);
    $descontar($a, 20000);
    $renovar($b, PAGO, 2);
    verificar('mixto con dos contratos: 250.000 por banco y 130.000 en efectivo, sin sobrante', [array_map(fn ($x, $y) => $x + $y, $caja($a), $caja($b)), (float) $uno("SELECT current_setting('dipei.pago_banco_restante')")], [[130000, 250000], 0]);
    $medio('EFECTIVO');

    // ---------------------------------------------------------------- 5. retiros
    $retirar = fn (int $id, string $fecha, int $descuento): string => (string) $uno('SELECT dipei.fn_retiro_nuevo(?::integer, ?::integer, ?::integer, ?::date, 1000000, 2, 200000, NULL, ?)::text', [$id, DUENO, $cajero, $fecha, $descuento]);
    $deRetiro = app(DescuentoRetiroService::class);
    $id = $contrato(++$numero, INICIO);
    $peticion = $pedir($id, 20000, PAGO, TipoPeticion::DescuentoRetiro);
    verificar('retiro por días de gracia: también pide los días', $aprobar($peticion, ''), 'Escriba cuántos días de gracia le da al cliente, contados desde el corte.');
    verificar('aprobado: sirve hasta el último día y no después', [$aprobar($peticion, (string) DIAS), $deRetiro->aprobado($id, 200000, $vence), $deRetiro->aprobado($id, 200000, $tarde)], ['aprobada', 20000, 0]);
    verificar('la base tampoco lo recibe vencido', str_contains($rechazo(fn () => $retirar($id, $tarde, 20000)), 'servía hasta el'));
    $marcar();
    $medio('BANCO');
    $retirar($id, PAGO, 20000);
    verificar('retiro por banco con descuento: al banco entra lo que pagó y el efectivo no se mueve', $caja($id), [0, 1180000]);
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
