<?php

/**
 * WCD-QA-011 · Cierre de Contratos: el día del contrato a 12, 24 y 36 meses, los intereses con cada tasa permitida y los controles de la base (WCD-SEC-016).
 *
 * Contratos sintéticos del 29, 30 y 31 de enero (años bisiestos y no) y del 29 de febrero, renovados cada mes durante 36 meses y
 * con abonos a capital seguidos: el corte vuelve siempre al día original y el vencimiento solo se corre por domingo o festivo.
 * Después, lo que la base rechaza en el retiro de vencidos, en su factura y al modificar, y que lo correcto sí se guarda.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/cierre_contratos.php
 */

use App\Services\Compras\LiquidacionRenovacionService;
use App\Services\Compras\ModificarComprasService;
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

$servicio = app(LiquidacionRenovacionService::class);
$secuencias = DB::select("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'");
DB::beginTransaction();
try {
    DB::update("UPDATE dipei.configuracion SET valor = '0' WHERE clave = 'renovacion_meses_adelanto'");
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

    $festivos = array_flip(array_map(fn ($f) => $f->d, DB::select("SELECT to_char(d, 'YYYY-MM-DD') AS d FROM generate_series('2024-01-01'::date, '2031-12-31'::date, '1 day') d WHERE dipei.fn_vencimiento(d::date, 0) <> d::date AND extract(dow FROM d) <> 0")));
    // Vencimiento propio: el corte, o el día siguiente mientras sea domingo o festivo
    $habil = function (string $dia) use ($festivos): string {
        $d = new DateTimeImmutable($dia);
        while ($d->format('w') === '0' || isset($festivos[$d->format('Y-m-d')])) {
            $d = $d->modify('+1 day');
        }

        return $d->format('Y-m-d');
    };

    // ---------------------------------------------------------------- 1. el día original a 12, 24 y 36 meses, con abonos a capital seguidos
    $numero = 990620000;
    verificar('hay festivos que corren el vencimiento', count($festivos) > 50);
    $cortes = ['2026-01-31' => ['02-28', '03-31', '04-30', '05-31'], '2026-01-30' => ['02-28', '03-30', '04-30', '05-30'], '2026-01-29' => ['02-28', '03-29', '04-29', '05-29'],
        '2024-01-31' => ['02-29', '03-31', '04-30', '05-31'], '2024-02-29' => ['03-29', '04-29', '05-29', '06-29']];
    foreach ($cortes as $fecha => $primeros) {
        verificar("del $fecha, los primeros cortes", array_map(fn (int $n): string => substr($corte($fecha, $n), 5), [1, 2, 3, 4]), $primeros);
        foreach ([[], [5, 6, 7, 18, 30]] as $abonos) {
            $id = $contrato(++$numero, $fecha);
            $capital = 1000000;
            $malos = [];
            $corridos = 0;
            for ($n = 1; $n <= 36; $n++) {
                $hoy = $corte($fecha, $n);
                $l = $servicio->liquidar($numero, DUENO, 1, $hoy);
                $o = $l['opciones'][0] ?? null;
                $dia = $corte($fecha, 4 + $n);
                if (! $o || $l['contrato']['meses_debe'] !== 1 || [$o['valor'], $o['corte'], $o['vence']] != [$capital / 10, $dia, $habil($dia)]) {
                    $malos[] = [$n, $hoy, $l['contrato'], $o, $dia, $habil($dia)];

                    break;
                }
                $renovar($id, $hoy, $o['valor'], 1);
                $corridos += $o['vence'] === $dia ? 0 : 1;
                if (in_array($n, $abonos, true)) {
                    $uno('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, 100000)', [$id, DUENO, USUARIO, $hoy]);
                    $capital -= 100000;
                }
                if (in_array($n, [12, 24, 36], true)) {
                    $c = (array) DB::selectOne("SELECT to_char(compra_fechaco, 'YYYY-MM-DD') AS fecha, to_char(compra_fecvenci, 'YYYY-MM-DD') AS vence, compra_valactual::float AS capital FROM dipei.compra WHERE compra_id = ?", [$id]);
                    if ($c != ['fecha' => $fecha, 'vence' => $habil($dia), 'capital' => $capital]) {
                        $malos[] = [$n, $c];
                    }
                }
            }
            verificar("del $fecha, 36 renovaciones".($abonos ? ' con 5 abonos a capital' : '').": conserva el día a 12, 24 y 36 meses ($corridos vencimientos corridos por domingo o festivo)", $malos, []);
        }
    }
    $id = $contrato(++$numero, '2026-01-31');
    $l = $servicio->liquidar($numero, DUENO, 1, '2029-01-31');
    verificar('36 meses sin pagar: debe 36 y la última opción vuelve al día 31', [$l['contrato']['meses_debe'], count($l['opciones']), $l['opciones'][35]['valor'], $l['opciones'][35]['corte']], [36, 36, 3600000, '2029-05-31']);

    // ---------------------------------------------------------------- 1b. intereses con las tasas permitidas, enteras del 4 al 10 %
    // El primer mes escrito a mano, no calculado, para no repetir en la prueba la misma cuenta del programa
    $unMes = [[100000, 4, 4000], [300000, 5, 15000], [500000, 6, 30000], [1000000, 7, 70000], [2000000, 8, 160000], [3000000, 9, 270000], [5000000, 10, 500000]];
    foreach ($unMes as [$capital, $tasa, $interes]) {
        $id = $contrato(++$numero, '2026-01-31', 1, $capital, $tasa);
        $opciones = $servicio->liquidar($numero, DUENO, 1, '2027-01-31')['opciones'];
        verificar(sprintf('$%s al %d %%: $%s al mes, y 2, 3, 6 y 12 meses', number_format($capital, 0, ',', '.'), $tasa, number_format($interes, 0, ',', '.')),
            array_map(fn (int $n): float => (float) $opciones[$n - 1]['valor'], [1, 2, 3, 6, 12]), [$interes, $interes * 2, $interes * 3, $interes * 6, $interes * 12]);
        $renovar($id, '2027-01-31', $interes * 2, 2);
        $u = $ultima($id);
        verificar('  al pagar dos meses la caja recibe esa suma y el corte sigue en 31', [$u['valor'], $u['vence']], [$interes * 2, $habil('2026-07-31')]);
    }
    // Cada tasa con valores pequeños, impares y grandes: el valor de n meses es n veces el de uno, sin perder pesos por redondear cada mes
    $malos = [];
    foreach (range(4, 10) as $tasa) {
        foreach ([10000, 33333, 87650, 1280000, 48750500] as $capital) {
            $contrato(++$numero, '2026-01-31', 1, $capital, $tasa);
            foreach ($servicio->liquidar($numero, DUENO, 1, '2027-01-31')['opciones'] as $i => $o) {
                $exacto = $capital * $tasa * ($i + 1) / 100;
                if (abs($o['valor'] - $exacto) > 1) {
                    $malos[] = [$capital, $tasa, $i + 1, $o['valor'], $exacto];
                }
            }
        }
    }
    verificar('35 combinaciones de capital y tasa, de 1 a 12 meses: nunca más de un peso de diferencia', $malos, []);

    // ---------------------------------------------------------------- 2. retiro manual de vencidos (WCD-SEC-016)
    $manual = fn (int $id, int $valor, int $meses, int $sobre, int $sede = DUENO, string $fecha = '2026-07-31'): mixed => $uno(
        'SELECT dipei.fn_compra_vencida_retiro_manual(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer, ?::numeric)::text', [$id, $sede, USUARIO, $fecha, $valor, $meses, $sobre]);
    $id = $contrato(++$numero, '2026-01-31');
    $casos = ['un peso de capital' => [1, 6, 600000, DUENO], 'sin sobrecosto' => [1000000, 6, 0, DUENO], 'sobrecosto a medias' => [1000000, 6, 300000, DUENO], 'más meses' => [1000000, 7, 600000, DUENO], 'otra sede' => [1000000, 6, 600000, RECIBE]];
    foreach ($casos as $nombre => [$valor, $meses, $sobre, $sede]) {
        verificar("retiro de vencido: $nombre: rechazado y sin rastro", [$rechazo(fn () => $manual($id, $valor, $meses, $sobre, $sede)) !== '',
            (int) $uno('SELECT count(*) FROM dipei.retiro WHERE fk_compra = ?', [$id]), (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$id])], [true, 0, 1]);
    }
    $manual($id, 1000000, 6, 600000);
    $retiro = (int) $uno("SELECT retiro_id FROM dipei.retiro WHERE fk_compra = ? AND retiro_tipo = 'R'", [$id]);
    verificar('con los valores de la base: queda retirado por 1.600.000', [(float) $uno('SELECT retiro_valor_total FROM dipei.retiro WHERE retiro_id = ?', [$retiro]), (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$id])], [1600000, 2]);
    verificar('retirarlo otra vez: rechazado', str_contains($rechazo(fn () => $manual($id, 1000000, 6, 600000)), 'no admite esta operación'));
    $directa = $contrato(++$numero, '2026-07-31', 2, 500000, 0);
    verificar('una compra directa no se retira', str_contains($rechazo(fn () => $manual($directa, 500000, 0, 0)), 'no es un contrato'));

    // ---------------------------------------------------------------- 3. factura de los vencidos retirados
    $facturar = fn (int $retiro, int $sede = DUENO, string $fecha = '2026-07-31'): mixed => $uno('SELECT dipei.fn_retiro_vencidos_tico1(?, ?::integer, ?::integer, ?::date, 0)::text', [(string) $retiro, $sede, USUARIO, $fecha]);
    verificar('facturar desde otra sede: rechazado', str_contains($rechazo(fn () => $facturar($retiro, RECIBE)), 'no es de esta sede'));
    verificar('facturar con otra fecha: rechazado', str_contains($rechazo(fn () => $facturar($retiro, DUENO, '2026-08-01')), 'Busque los retiros con su fecha'));
    $facturar($retiro);
    verificar('se factura por el sobrecosto', (float) $uno('SELECT f.factura_total FROM dipei.retiro r JOIN dipei.factura f ON f.factura_id = r.fk_factura WHERE r.retiro_id = ?', [$retiro]), 600000);
    verificar('facturarlo otra vez: rechazado', str_contains($rechazo(fn () => $facturar($retiro)), 'ya se facturó'));

    // ---------------------------------------------------------------- 4. la fecha del contrato no se modifica
    $id = $contrato(++$numero, '2026-01-31');
    $modificar = fn (string $fecha): mixed => $uno("SELECT dipei.fn_compra_modificar(?::integer, ?::integer, ?::integer, ?::integer, ?::date, 4, 1000000, 10, 'PRUEBA', NULL, ?, '')::text", [$id, DUENO, USUARIO, AVALUADOR, $fecha, PERSONA]);
    verificar('modificar con otra fecha: rechazado', str_contains($rechazo(fn () => $modificar('2026-06-30')), 'no se puede cambiar'));
    verificar('modificar con su fecha: se guarda', $rechazo(fn () => $modificar('2026-01-31')), '');

    // ---------------------------------------------------------------- 5. Corregir datos: todo o nada (WCD-FIX-038)
    $id = $contrato(++$numero, '2026-01-31');
    $modificarServicio = app(ModificarComprasService::class);
    $foto = fn (): array => (array) DB::selectOne('SELECT c.compra_obser, p.persona_telefono, d.deco_descrip, d.fk_subgrupo, (SELECT count(*) FROM dipei.evento e WHERE e.evento_compra = c.compra_id AND e.evento_descripcion = \'CORRIGE DATOS COMPRA\') AS eventos
        FROM dipei.compra c JOIN dipei.persona p ON p.persona_id = c.fk_persona JOIN dipei.deco d ON d.fk_compra = c.compra_id WHERE c.compra_id = ?', [$id]);
    $corregir = function (int $subgrupo, string $telefono) use ($modificarServicio, $numero): array {
        $c = $modificarServicio->compraCorregible(DUENO, $numero, 1);

        return $modificarServicio->corregir($c, ['avaluador' => (int) $c->fk_avaluador, 'observacion' => 'OTRA OBSERVACION', 'vehiculo' => null, 'motivo' => 'PRUEBA DE CORRECCION',
            'cliente' => ['persona_telefono' => $telefono, 'persona_direccion' => 'CALLE 301', 'persona_email' => 'cliente@prueba.local', 'fk_ciudad' => 66001], 'usuario' => USUARIO, 'negocio' => DUENO,
            'articulos' => [(int) $modificarServicio->articulos($c->compra_id)[0]->deco_id => ['descrip' => 'ANILLO', 'subgrupo' => $subgrupo, 'peso' => '3', 'peso_oro' => null]]]);
    };
    $antes = $foto();
    verificar('corregir con un subgrupo de otro grupo: rechazado', $corregir(10, '3019999999')['ok'], false);
    verificar('  y no cambió la observación, el teléfono ni el artículo', $foto(), $antes);
    verificar('corregir con datos válidos: se guarda', $corregir(47, '3019999999')['ok'], true);
    verificar('  con su registro de cambios', [$foto()['compra_obser'], $foto()['persona_telefono'], $foto()['eventos'] - $antes['eventos']], ['OTRA OBSERVACION', '3019999999', 1]);
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
