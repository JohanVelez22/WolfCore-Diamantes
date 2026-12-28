<?php

/**
 * WCD-FIN-013 y WCD-FIN-014 · Meses adelantados y descuentos en retiros (R-001 y R-007).
 *
 * Con las funciones reales: el tope de 3 meses adelantados contando los que ya se pagaron, lo que ofrece la pantalla, lo que
 * dice el recibo, anular, abonar y retirar con meses adelantados, y el pago en otra sede. Después, que ningún descuento de un
 * retiro se guarde sin la aprobación de un administrador, que la aprobación sirva una vez y solo para lo aprobado.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/adelantos_y_descuentos.php
 */

use App\Services\Compras\AbonoCapitalService;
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
const RECIBE = 16;
const PERSONA = 990302;
const AVALUADOR = 990001;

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
/** Mismo día n meses después, o el último del mes si no existe. */
$corte = function (string $desde, int $n): string {
    $mes = (new DateTimeImmutable($desde))->modify('first day of this month')->modify("+$n month");

    return $mes->format('Y-m-').sprintf('%02d', min((int) substr($desde, 8), (int) $mes->format('t')));
};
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
        VALUES ('.PERSONA.", 66001, 'PARIDAD302', 'CLIENTE', 'DE PARIDAD', 'CALLE 302', '3020000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    DB::insert('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $contrato = function (int $numero, string $fecha, int $tipo = 1, int $valor = 1000000, int|float $porcentaje = 10) use ($uno, $cajero): int {
        $id = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, ?, 4, ?, ?, 'PRUEBA FIN-011', '47', 1, NULL, false, 0)", [PERSONA, DUENO, $cajero, AVALUADOR, $numero, $tipo, $fecha, $valor, $porcentaje]);
        if ($tipo !== 4) {
            DB::insert("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES (1, ?, 47, 'ANILLO', 3, ?, ?, true)", [$id, $valor, $valor]);
        }

        return $id;
    };
    $renovar = fn (int $id, string $fecha, int $meses, int $mes = 100000): string => (string) $uno('SELECT dipei.fn_prorroga_nueva(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer)::text', [$id, DUENO, $cajero, $fecha, $mes * $meses, $meses]);
    $anotado = fn (int $id): array => array_map(fn ($a) => [(int) $a->meses, (float) $a->valor], DB::select('SELECT a.meses, a.valor FROM dipei.prorroga_adelanto a JOIN dipei.prorroga p ON p.prorroga_id = a.fk_prorroga WHERE p.fk_compra = ? ORDER BY 1', [$id]));
    $liquidar = fn (int $numero, string $fecha, int $tipo = 1): array => app(LiquidacionRenovacionService::class)->liquidar($numero, DUENO, $tipo, $fecha);
    $ofrece = fn (array $l): array => array_map(fn ($o) => [$o['meses'], $o['adelanto'], $o['valor']], $l['opciones']);

    // ---------------------------------------------------------------- 1. tope de meses adelantados
    $poner('renovacion_meses_adelanto', 0);
    $numero = 990620001;
    $id = $contrato($numero, '2026-01-31');
    verificar('apagado: debe 1 mes y pagar 2 se rechaza como antes', $rechazo(fn () => $renovar($id, '2026-02-28', 2)), "El contrato $numero debe 1 mes(es); no se pueden renovar 2.");
    verificar('apagado: la pantalla ofrece solo lo que debe', $ofrece($liquidar($numero, '2026-02-28')), [[1, 0, 100000]]);

    $poner('renovacion_meses_adelanto', 3);
    $l = $liquidar($numero, '2026-02-28');
    verificar('con 3: debe 1 mes y la pantalla ofrece hasta 4, diciendo cuántos son adelantados', $ofrece($l), [[1, 0, 100000], [2, 1, 200000], [3, 2, 300000], [4, 3, 400000]]);
    verificar('5 meses se rechazan', str_starts_with($rechazo(fn () => $renovar($id, '2026-02-28', 5)), "El contrato $numero puede pagar hoy máximo 4 mes(es)"));
    verificar('un valor que no es capital por porcentaje por meses se rechaza', $rechazo(fn () => $renovar($id, '2026-02-28', 3, 90000)) !== '');
    $renovar($id, '2026-02-28', 3);
    verificar('paga 3: 1 que debía y 2 adelantados', $anotado($id), [[2, 200000]]);
    $guardado = DB::selectOne("SELECT to_char(compra_fecvenci, 'YYYY-MM-DD') AS vence, compra_valpro::float AS pagado FROM dipei.compra WHERE compra_id = ?", [$id]);
    verificar('el vencimiento corre los 3 meses que ofreció la pantalla', [$guardado->vence, $guardado->pagado], [$l['opciones'][2]['vence'], 300000]);
    $l = $liquidar($numero, '2026-02-28');
    verificar('después solo cabe 1 adelantado más', [$ofrece($l), $l['contrato']['adelantados'], $l['contrato']['meses_debe'], $l['contrato']['debe_neto']], [[[1, 1, 100000]], 2, 0, -200000]);
    verificar('2 más se rechazan', $rechazo(fn () => $renovar($id, '2026-02-28', 2)) !== '');
    $renovar($id, '2026-02-28', 1);
    verificar('completo: no ofrece ni recibe más', [$ofrece($liquidar($numero, '2026-02-28')), $rechazo(fn () => $renovar($id, '2026-02-28', 1)) !== ''], [[], true]);
    $l = $liquidar($numero, '2026-04-01');
    verificar('dos meses empezados después, quedan 1 adelantado y cupo para 2', [$l['contrato']['adelantados'], $l['contrato']['meses_debe'], count($l['opciones'])], [1, 0, 2]);
    foreach ([3 => 'mayores', 4 => 'vehículos'] as $tipo => $nombre) {
        $otro = $contrato(++$numero, '2026-01-30', $tipo, 2000000, 5);
        $renovar($otro, '2026-02-28', 4);
        verificar("$nombre: 1 mes que debe y 3 adelantados al 5 % de 2.000.000", [$anotado($otro), $rechazo(fn () => $renovar($otro, '2026-02-28', 1)) !== ''], [[[3, 300000]], true]);
    }

    // ---------------------------------------------------------------- 2. recibo, otra sede, anular
    $id = $contrato(++$numero, '2026-01-31');
    $partes = explode(',', trim((string) strstr($renovar($id, '2026-02-28', 3), '{'), '{}'));
    $tiquetes = app(TiquetesService::class);
    $deRecibo = fn (array $filas): array => array_map(fn ($a) => [(int) $a->numero, (int) $a->meses, (float) $a->valor], $filas);
    if (((int) ($partes[1] ?? 0)) > 0) {
        verificar('el recibo de la factura dice los 2 meses adelantados', $deRecibo($tiquetes->adelantos($partes[1])), [[$numero, 2, 200000]]);
    }
    verificar('y el comprobante por su número también', $deRecibo($tiquetes->adelantos(null, $partes[0], 1, DUENO)), [[$numero, 2, 200000]]);
    $prorroga = (int) $uno('SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = ?', [$id]);
    $uno('SELECT dipei.fn_prorroga_sede_nueva(?, ?, ?)', [$prorroga, RECIBE, $cajero]);
    verificar('pagada en otra sede: se debe la renovación completa, con lo adelantado', (float) $uno('SELECT valor FROM dipei.prorroga_sede WHERE fk_prorroga = ?', [$prorroga]), 300000);
    $uno('SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)::text', [$prorroga, $cajero, DUENO, 'PRUEBA DE ADELANTOS']);
    verificar('anulada: debe otra vez 1 mes, se ofrecen 4 y el recibo ya no sale', [count($liquidar($numero, '2026-02-28')['opciones']), $liquidar($numero, '2026-02-28')['contrato']['meses_debe'], $tiquetes->adelantos(null, $partes[0], 1, DUENO)], [4, 1, []]);

    // ---------------------------------------------------------------- 3. retirar y abonar con meses adelantados
    $retirar = fn (int $id, string $fecha, int $meses, int $sobrecosto, int $descuento, int $usuario): string => (string) $uno('SELECT dipei.fn_retiro_nuevo(?::integer, ?::integer, ?::integer, ?::date, 1000000, ?, ?, NULL, ?)::text', [$id, DUENO, $usuario, $fecha, $meses, $sobrecosto, $descuento]);
    $renovar($id, '2026-02-28', 4);
    $retirar($id, '2026-02-28', 0, 0, 0, $cajero);
    verificar('retira con 3 adelantados: paga el capital completo, sin devolución', (float) $uno('SELECT retiro_valor_total FROM dipei.retiro WHERE fk_compra = ? AND retiro_estado', [$id]), 1000000);
    $id = $contrato(++$numero, '2026-01-31');
    $renovar($id, '2026-02-28', 3);
    app(AbonoCapitalService::class)->nuevo($id, DUENO, $cajero, '2026-02-28', 400000);
    $c = $liquidar($numero, '2026-02-28')['contrato'];
    verificar('abona a capital con 2 adelantados: baja el capital y no debe nada', [$c['capital'], $c['debe'], $c['adelantados'] >= 2], [600000, 0, true]);

    // ---------------------------------------------------------------- 4. descuento en un retiro
    $poner('descuento_retiro_aprobado', 0);
    $id = $contrato(++$numero, '2026-01-31');
    $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero);
    verificar('apagado: el descuento se guarda como antes', (float) $uno('SELECT m.movimiento_valor FROM dipei.retiro r JOIN dipei.movimiento m ON m.movimiento_id = r.fk_movimiento WHERE r.fk_compra = ?', [$id]), 20000);
    $poner('descuento_retiro_aprobado', 1);
    $id = $contrato(++$numero, '2026-01-31');
    $gestor = ['id' => $admin, 'usuario' => 'p_admin', 'negocio' => DUENO, 'fechaMin' => '2026-01-01', 'fechaMax' => '2026-12-31'];
    $peticiones = app(PeticionesService::class);
    $pedir = function (int $id, int $valor, string $motivo = 'Cliente de varios años') use ($peticiones, $cajero): int|string {
        try {
            return $peticiones->crear(TipoPeticion::DescuentoRetiro, ['compra' => (string) $id, 'valor' => (string) $valor, 'fecha' => '2026-02-28'], $motivo, $cajero, 'p_cajero', DUENO, 'retroventa');
        } catch (PeticionInvalida $e) {
            return $e->getMessage();
        }
    };
    $sinRetirar = fn (int $id): bool => (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$id]) === 1 && (int) $uno('SELECT count(*) FROM dipei.retiro WHERE fk_compra = ?', [$id]) === 0;
    $falta = "El descuento del contrato $numero lo debe aprobar un administrador. Pídalo con el motivo y retire cuando esté aprobado.";
    verificar('un cajero sin aprobación: se rechaza y el contrato sigue vigente', [$rechazo(fn () => $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero)), $sinRetirar($id)], [$falta, true]);
    verificar('pedir sin motivo, en 0 o más que el sobrecosto no se acepta', [is_string($pedir($id, 20000, 'corto')), is_string($pedir($id, 0)), is_string($pedir($id, 100001))], [true, true, true]);
    $peticion = $pedir($id, 20000);
    verificar('la petición queda pendiente y no se repite', [is_int($peticion), $pedir($id, 30000)], [true, 'Ese contrato ya tiene un descuento en revisión.']);
    verificar('pendiente todavía no sirve', $rechazo(fn () => $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero)), $falta);
    $peticiones->rechazar((int) $peticion, $gestor, 'No aplica');
    verificar('rechazada tampoco', $rechazo(fn () => $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero)), $falta);
    $peticion = $pedir($id, 20000);
    verificar('aprobada: queda el descuento autorizado', [$peticiones->aprobar((int) $peticion, $gestor)['estado'], app(DescuentoRetiroService::class)->aprobado($id, 100000, '2026-02-28')], ['aprobada', 20000]);
    verificar('más de lo aprobado se rechaza', str_contains($rechazo(fn () => $retirar($id, '2026-02-28', 1, 100000, 25000, $cajero)), 'aprobó un descuento de 20000'));
    verificar('si el sobrecosto cambió, hay que pedirlo de nuevo', str_contains($rechazo(fn () => $retirar($id, '2026-03-15', 2, 200000, 20000, $cajero)), 'cambió desde que se aprobó'));
    $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero);
    $uso = DB::selectOne('SELECT d.fk_usuario_aprueba AS aprueba, d.fk_peticion AS peticion, d.descontado::float AS valor, m.movimiento_valor::float AS egreso FROM dipei.retiro_descuento d JOIN dipei.retiro r ON r.retiro_id = d.fk_retiro JOIN dipei.movimiento m ON m.movimiento_id = r.fk_movimiento WHERE d.fk_compra = ?', [$id]);
    verificar('aprobado: se guarda, sale de caja y queda quién lo aprobó', [$uso->aprueba, $uso->peticion, $uso->valor, $uso->egreso], [$admin, $peticion, 20000, 20000]);
    $retiro = (int) $uno('SELECT retiro_id FROM dipei.retiro WHERE fk_compra = ?', [$id]);
    $uno('SELECT dipei.fn_retiro_inactivar(?, ?, ?, ?)::text', [$retiro, $cajero, DUENO, 'PRUEBA DE DESCUENTOS']);
    verificar('anulado el retiro, la aprobación ya usada no sirve otra vez', $rechazo(fn () => $retirar($id, '2026-02-28', 1, 100000, 20000, $cajero)), $falta);
    $retirar($id, '2026-02-28', 1, 100000, 15000, $otroAdmin);
    verificar('un administrador descuenta directamente y queda a su nombre', (int) $uno('SELECT fk_usuario_aprueba FROM dipei.retiro_descuento WHERE fk_compra = ? ORDER BY retiro_descuento_id DESC LIMIT 1', [$id]), $otroAdmin);
    $id = $contrato(++$numero, '2026-01-31');
    $peticion = $pedir($id, 20000);
    $retirar($id, '2026-02-28', 1, 100000, 0, $cajero);
    verificar('sin descuento el retiro no espera a nadie, y la petición que quedó ya no se aprueba', $peticiones->aprobar((int) $peticion, $gestor)['estado'], 'fallida');
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
