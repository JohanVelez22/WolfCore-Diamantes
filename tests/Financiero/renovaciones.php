<?php

/**
 * WCD-REN-001 · Renovaciones: lo que la pantalla ofrece es lo que la base cobra.
 *
 * Usa el servicio real (LiquidacionRenovacionService) y renueva con dipei.fn_prorroga_nueva contratos sintéticos de los
 * días 28 a 31, de años bisiestos y no bisiestos. En cada mes compara valor, corte y vencimiento con un cálculo propio
 * en PHP y con lo que quedó guardado. También meses juntos, abono a capital intermedio, los tres tipos de contrato,
 * búsqueda, historial, otra sede y rechazos.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/renovaciones.php
 * Con database/sql/2026-12_porcentaje_decimal.sql aplicado antes a la copia, prueba además 4,5, 7,5, 8,25 y 9,75 %.
 */

use App\Services\Compras\ComprasService;
use App\Services\Compras\ConsultaComprasService;
use App\Services\Compras\ConsultaContratoService;
use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Compras\RenovacionesService;
use App\Services\Imprimibles\TiquetesService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const DUENO = 13;
const RECIBE = 16;
const USUARIO = 101;
const PERSONA = 990301;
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

$servicio = app(LiquidacionRenovacionService::class);
$secuencias = DB::select("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'");
DB::beginTransaction();
try {
    $decimales = (int) $uno("SELECT numeric_scale FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'compra' AND column_name = 'compra_sobre'") >= 4;
    DB::insert('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    DB::insert('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $contrato = function (int $numero, string $fecha, int $tipo = 1, int $valor = 1000000, int|float $porcentaje = 10) use ($uno): int {
        $id = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, ?, 4, ?, ?, 'PRUEBA REN-001', '47', 1, NULL, false, 0)", [PERSONA, DUENO, USUARIO, AVALUADOR, $numero, $tipo, $fecha, $valor, $porcentaje]);
        if ($tipo !== 4) {
            DB::insert("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES (1, ?, 47, 'ANILLO', 3, ?, ?, true)", [$id, $valor, $valor]);
        }

        return $id;
    };
    $renovar = fn (int $id, string $fecha, float $valor, int $meses): mixed => $uno('SELECT dipei.fn_prorroga_nueva(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer)::text', [$id, DUENO, USUARIO, $fecha, $valor, $meses]);
    $ultima = fn (int $id): array => (array) DB::selectOne("SELECT p.prorroga_valor::float AS valor, to_char(p.prorroga_fecha_vence, 'YYYY-MM-DD') AS vence, to_char(c.compra_fecvenci, 'YYYY-MM-DD') AS contrato, k.caja_ingreso::float AS caja
        FROM dipei.prorroga p JOIN dipei.compra c ON c.compra_id = p.fk_compra JOIN dipei.caja k ON k.caja_id = p.fk_caja WHERE p.fk_compra = ? ORDER BY p.prorroga_id DESC LIMIT 1", [$id]);

    // ---------------------------------------------------------------- 1. tabla de días, mes a mes durante 14 meses
    $numero = 990610000;
    foreach (['2026-01-28', '2026-01-29', '2026-01-30', '2026-01-31', '2024-01-29', '2024-01-30', '2024-01-31', '2023-12-31', '2024-02-29', '2026-08-31'] as $fecha) {
        $id = $contrato(++$numero, $fecha);
        $malos = [];
        for ($n = 1; $n <= 14; $n++) {
            $hoy = $corte($fecha, $n);
            $l = $servicio->liquidar($numero, DUENO, 1, $hoy);
            $o = $l['opciones'][0] ?? [];
            // El contrato nace con 4 meses de plazo: cada mes pagado corre el vencimiento uno más
            $espera = ['meses' => 1, 'valor' => 100000, 'corte' => $corte($fecha, 4 + $n)];
            if ($l['contrato']['meses_debe'] !== 1 || array_intersect_key($o, $espera) != $espera) {
                $malos[] = [$hoy, $o];

                break;
            }
            $renovar($id, $hoy, $o['valor'], 1);
            $guardado = $ultima($id);
            $manana = (new DateTimeImmutable($hoy))->modify('+1 day')->format('Y-m-d');
            if ($guardado != ['valor' => 100000, 'vence' => $o['vence'], 'contrato' => $o['vence'], 'caja' => 100000]
                || $servicio->liquidar($numero, DUENO, 1, $hoy)['contrato']['debe'] != 0 || $servicio->liquidar($numero, DUENO, 1, $manana)['contrato']['meses_debe'] !== 1) {
                $malos[] = [$hoy, $guardado];
            }
        }
        verificar("contrato del $fecha: 14 renovaciones seguidas conservan el día (".implode(', ', array_map(fn ($n) => substr($corte($fecha, $n), 5), [1, 2, 3, 4])).'…)', $malos, []);
    }

    // ---------------------------------------------------------------- 2. varios meses juntos
    $id = $contrato(++$numero, '2026-01-31');
    $l = $servicio->liquidar($numero, DUENO, 1, '2026-04-30');
    verificar('del 31 de enero al 30 de abril debe 3 meses', [$l['contrato']['meses_debe'], $l['contrato']['debe']], [3, 300000]);
    verificar('opciones de 1, 2 y 3 meses', array_map(fn ($o) => [$o['meses'], $o['valor'], $o['corte']], $l['opciones']), [[1, 100000, '2026-06-30'], [2, 200000, '2026-07-31'], [3, 300000, '2026-08-31']]);
    verificar('el 1 de mayo ya debe 4', $servicio->liquidar($numero, DUENO, 1, '2026-05-01')['contrato']['meses_debe'], 4);
    verificar('pagar más meses de los que debe: rechazado', str_contains($rechazo(fn () => $renovar($id, '2026-04-30', 400000, 4)), 'no se pueden renovar 4'));
    verificar('cobrar un valor distinto: rechazado', str_contains($rechazo(fn () => $renovar($id, '2026-04-30', 150000, 2)), 'vale 200000'));
    $renovar($id, '2026-04-30', 300000, 3);
    verificar('los 3 meses quedan como los ofreció la pantalla', $ultima($id), ['valor' => 300000, 'vence' => $l['opciones'][2]['vence'], 'contrato' => $l['opciones'][2]['vence'], 'caja' => 300000]);
    // WCD-FIX-017: el vencimiento que vio la pantalla ya no es el del contrato (se renovó en otra pestaña)
    $cambio = fn (?string $visto): string => app(RenovacionesService::class)->contratoCambiado(['numContrato_1' => (string) $id] + ($visto === null ? [] : ['vencia_1' => $visto]), 1, DUENO);
    verificar('la pantalla vio el vencimiento actual, o no lo envía: sigue', [$cambio($ultima($id)['contrato']), $cambio(null)], ['', '']);
    verificar('la pantalla vio un vencimiento viejo: avisa y no cobra', str_contains($cambio($l['contrato']['vence']), 'cambió después de que lo buscó'));
    verificar('repetir la misma renovación: rechazado', str_contains($rechazo(fn () => $renovar($id, '2026-04-30', 300000, 3)), 'no tiene renovaciones pendientes'));

    // ---------------------------------------------------------------- 3. renovar después de un abono a capital
    $uno('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, 400000)', [$id, DUENO, USUARIO, '2026-04-30']);
    $l = $servicio->liquidar($numero, DUENO, 1, '2026-05-31');
    verificar('con el abono, el mes vale el 10 % del capital nuevo y sigue el día 31', [$l['contrato']['capital'], $l['opciones'][0]['valor'], $l['contrato']['fecha'], count($l['opciones'])], [600000, 60000, '2026-01-31', 1]);
    $renovar($id, '2026-05-31', 60000, 1);
    verificar('la renovación siguiente entra a caja por el valor nuevo', [$ultima($id)['caja'], $ultima($id)['vence']], [60000, $l['opciones'][0]['vence']]);
    $h = $servicio->liquidar($numero, DUENO, 1, '2026-05-31')['historial'];
    verificar('historial: renovación, abono y renovación, del más nuevo al más viejo', array_map(fn ($x) => [$x['clase'], $x['fecha'], $x['valor']], $h), [['RENOVACION', '2026-05-31', 60000], ['ABONO', '2026-04-30', 400000], ['RENOVACION', '2026-04-30', 300000]]);
    $inicio = collect(app(ConsultaContratoService::class)->ficha($numero, DUENO, 1, '2026-05-31')['historial'])->last();
    verificar('la historia del contrato muestra por cuánto se hizo, no el capital ya abonado', [$inicio['clase'], $inicio['valor']], ['CONTRATO', 1000000]);

    // ---------------------------------------------------------------- 4. meses a otra fecha (WCD-FIX-007)
    $consultas = app(ConsultaComprasService::class);
    verificar('del 31 de enero: 28 de febrero, 1 mes; 1 al 31 de marzo, 2; 1 de abril, 3',
        array_map(fn ($f) => $consultas->mesesALaFecha($id, $f), ['2026-02-28', '2026-03-01', '2026-03-03', '2026-03-31', '2026-04-01']), [1, 2, 2, 2, 3]);

    // ---------------------------------------------------------------- 5. otros tipos, búsqueda y sede
    foreach ([3 => 'mayores', 4 => 'vehículos'] as $tipo => $nombre) {
        $otro = $contrato(++$numero, '2026-01-30', $tipo, 2000000, 5);
        $o = $servicio->liquidar($numero, DUENO, $tipo, '2026-02-28')['opciones'][0];
        $renovar($otro, '2026-02-28', $o['valor'], 1);
        verificar("$nombre: 5 % de 2.000.000 y el mismo vencimiento", [$ultima($otro)['caja'], $ultima($otro)['vence']], [100000, $o['vence']]);
    }
    $numeros = fn (string $q, int $sede = DUENO): array => array_column($servicio->buscar($q, $sede, 1, '2026-05-31'), 'numero');
    $buscado = 990610001;
    verificar('busca por número', $numeros((string) $buscado), [$buscado]);
    verificar('busca por documento y por nombre', [count($numeros('PARIDAD301')) > 1, count($numeros('paridad cliente')) > 1], [true, true]);
    verificar('un signo % no trae todo', $numeros('%%%'), []);
    verificar('en otra sede no aparece', [$numeros((string) $buscado, RECIBE), $servicio->liquidar($buscado, RECIBE, 1, '2026-05-31')], [[], null]);
    $l = $servicio->liquidar($buscado, DUENO, 1, '2027-06-30');
    verificar('ofrece los otros contratos del cliente que deben meses, sin repetir el elegido', [count($l['otros']) > 0, in_array($buscado, array_column($l['otros'], 'numero'), true)], [true, false]);

    // ---------------------------------------------------------------- 6. pagada en otra sede y anulada
    $id = $contrato(++$numero, '2026-01-31');
    $renovar($id, '2026-02-28', 100000, 1);
    $prorroga = (int) $uno('SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = ?', [$id]);
    DB::select("SELECT set_config('dipei.medio_pago', 'MIXTO', true), set_config('dipei.pago_banco_restante', '60000', true)");
    $uno('SELECT dipei.fn_prorroga_sede_nueva(?, ?, ?)', [$prorroga, RECIBE, USUARIO]);
    DB::select("SELECT set_config('dipei.medio_pago', '', true), set_config('dipei.pago_banco_restante', '', true)");
    $pago = app(TiquetesService::class)->pagoRenovacion($uno('SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?', [$prorroga]));
    verificar('el comprobante dice cómo se pagó en la otra sede y hasta cuándo queda', [$pago['efectivo'], $pago['banco'], $pago['contratos'][0]->vence], [40000, 60000, '30/06/2026']);
    verificar('el historial dice en qué sede se pagó', $servicio->liquidar($numero, DUENO, 1, '2026-02-28')['historial'][0]['sede'], $uno('SELECT dipei.fn_sede_nombre(?)', [RECIBE]));
    $uno('SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)::text', [$prorroga, USUARIO, DUENO, 'PRUEBA DE RENOVACIONES']);
    $l = $servicio->liquidar($numero, DUENO, 1, '2026-02-28');
    verificar('anulada: vuelve a deber el mes y queda marcada en el historial', [$l['contrato']['meses_debe'], $l['historial'][0]['activo']], [1, false]);
    $uno('SELECT dipei.fn_retiro_nuevo(?::integer, ?::integer, ?::integer, ?::date, 1000000, 1, 100000, NULL, 0)::text', [$id, DUENO, USUARIO, '2026-02-28']);
    $l = $servicio->liquidar($numero, DUENO, 1, '2026-02-28');
    verificar('un contrato retirado no se ofrece para renovar', [$l['renovable'], $l['opciones'], $numeros((string) $numero)], [false, [], []]);

    // ---------------------------------------------------------------- 7. tasas enteras y decimales (WCD-FIX-018)
    // Cuentas propias en enteros: capital × centésimas de porcentaje × meses, redondeado a pesos una sola vez
    $vale = fn (int $capital, int|float $tasa, int $meses): int => intdiv($capital * (int) round($tasa * 100) * $meses + 5000, 10000);
    $guardada = fn (int $id): float => (float) $uno('SELECT compra_sobre * 100 FROM dipei.compra WHERE compra_id = ?', [$id]);
    if (! $decimales) {
        verificar('hoy la base guardaría 7,5 % como 8 %: 80.000 al mes en vez de 75.000', [$guardada($id = $contrato(++$numero, '2026-01-31', 1, 1000000, 7.5)), $servicio->liquidar($numero, DUENO, 1, '2026-02-28')['opciones'][0]['valor']], [8, 80000]);
        $aviso = app(ComprasService::class)->porcentajeQueNoCabe('7.5');
        verificar('  por eso el programa lo rechaza con un aviso', str_contains($aviso, '7,5 % quedaría en 8 %'));
    }
    foreach ([4, 5, 7, 8, 10, ...($decimales ? [7.5, 4.5, 8.25, 9.75] : [])] as $tasa) {
        $malos = [];
        foreach ([1000000, 580000, 1234567] as $capital) {
            $id = $contrato(++$numero, '2026-01-31', 1, $capital, $tasa);
            $pagado = 0;
            // Cuatro meses de deuda al 31 de mayo: se pagan 1, 2 y 1
            foreach ([[1, 4, '2026-06-30'], [2, 3, '2026-08-31'], [1, 1, '2026-09-30']] as [$meses, $debe, $dia]) {
                $l = $servicio->liquidar($numero, DUENO, 1, '2026-05-31');
                $valores = array_map(fn (int $n): int => $vale($capital, $tasa, $n), range(1, $debe));
                $espera = [$debe, $valores, $valores, $dia, (float) $tasa];
                $da = [$l['contrato']['meses_debe'], array_column($l['opciones'], 'valor'), $l['contrato']['valores'], $l['opciones'][$meses - 1]['corte'] ?? null, $l['contrato']['porcentaje']];
                $resultado = (string) $renovar($id, '2026-05-31', $valores[$meses - 1], $meses);
                $pagado += $valores[$meses - 1];
                $u = $ultima($id);
                $factura = (int) (explode(',', trim((string) strstr($resultado, '{'), '{}'))[1] ?? 0);
                $papel = $factura > 0 ? app(TiquetesService::class)->pagoRenovacion($factura) : null;
                $espera[] = [$valores[$meses - 1], $valores[$meses - 1], $l['opciones'][$meses - 1]['vence'], $valores[$meses - 1], $valores[$meses - 1], date('d/m/Y', (int) strtotime($u['vence']))];
                $da[] = [$u['valor'], $u['caja'], $u['vence'], (float) $uno('SELECT factura_total FROM dipei.factura WHERE factura_id = ?', [$factura]), $papel['efectivo'] ?? null, $papel['contratos'][0]->vence ?? null];
                if (json_encode($da, JSON_NUMERIC_CHECK | JSON_PRESERVE_ZERO_FRACTION) !== json_encode($espera, JSON_NUMERIC_CHECK | JSON_PRESERVE_ZERO_FRACTION) && $da != $espera) {
                    $malos[] = [$capital, $meses, $da, $espera];
                }
            }
            if ((float) $uno('SELECT compra_valpro FROM dipei.compra WHERE compra_id = ?', [$id]) != $pagado || $servicio->liquidar($numero, DUENO, 1, '2026-05-31')['contrato']['meses_debe'] !== 0) {
                $malos[] = [$capital, 'al final', $pagado, $servicio->liquidar($numero, DUENO, 1, '2026-05-31')['contrato']];
            }
        }
        verificar(str_replace('.', ',', (string) $tasa).' %: 1, 2 y 1 meses de tres capitales; valor, corte, vencimiento, caja, factura y comprobante', $malos, []);
    }
    if ($decimales) {
        $id = $contrato(++$numero, '2026-01-31', 1, 1000000, 7.5);
        $renovar($id, '2026-02-28', 75000, 1);
        verificar('7,5 %: cobrar 75 % u 8 % se rechaza', [str_contains($rechazo(fn () => $renovar($id, '2026-03-31', 750000, 1)), 'vale 75000'), str_contains($rechazo(fn () => $renovar($id, '2026-03-31', 80000, 1)), 'vale 75000')], [true, true]);
        $uno('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, 400000)', [$id, DUENO, USUARIO, '2026-02-28']);
        $o = $servicio->liquidar($numero, DUENO, 1, '2026-03-31')['opciones'];
        verificar('7,5 % después de abonar 400.000: el mes vale 45.000 y conserva el día 31', [count($o), $o[0]['valor'], $o[0]['corte']], [1, 45000, '2026-07-31']);
        $renovar($id, '2026-03-31', 45000, 1);
        $uno('SELECT dipei.fn_retiro_nuevo(?::integer, ?::integer, ?::integer, ?::date, 600000, 1, 45000, NULL, 0)::text', [$id, DUENO, USUARIO, '2026-04-30']);
        verificar('7,5 %: se retira pagando 600.000 y un mes de 45.000', (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$id]) !== 1);
        foreach ([3, 4] as $tipo) {
            $id = $contrato(++$numero, '2026-01-30', $tipo, 2000000, 7.5);
            $renovar($id, '2026-02-28', $servicio->liquidar($numero, DUENO, $tipo, '2026-02-28')['opciones'][0]['valor'], 1);
            verificar(($tipo === 3 ? 'mayores' : 'vehículos').': 7,5 % de 2.000.000 son 150.000 en caja', $ultima($id)['caja'], 150000);
        }
    }
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
