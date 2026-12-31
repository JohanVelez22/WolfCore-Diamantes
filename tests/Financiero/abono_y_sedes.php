<?php

/**
 * WCD-FIN-007, 008 y 009 · Abono a capital en el mismo contrato y prórrogas entre sedes.
 *
 * 1. Meses: para cada fecha de contrato de seis años (con dos bisiestos) compara el corte y los meses cobrados de la base
 *    con un cálculo propio en PHP, y comprueba que mover el vencimiento mes a mes no pierde el día (31-ene → 28-feb → 31-mar).
 * 2. Abono: interés, capital, artículos, caja, vencimiento, anulación y protecciones.
 * 3. Sedes (WCD-FIN-009): las dos cajas y el dinero en tránsito al pagar, entregar, recibir, reportar diferencia, corregir y anular.
 *
 * 4. Banco (WCD-FIN-011): lo pagado por banco no crea deuda ni movimientos; en un pago mixto se debe solo el efectivo.
 * 5. Diferencia cerrada por un administrador, con motivo y responsable (WCD-FIN-012).
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las dos migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/abono_y_sedes.php
 */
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
$dsn = (string) ($env['PARIDAD_PG_DSN'] ?? '');
if (! preg_match('/dbname=[A-Za-z0-9_]+_prueba(;|$)/', $dsn)) {
    fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba.\n");
    exit(2);
}
$pdo = new PDO($dsn, (string) ($env['PARIDAD_PG_USUARIO'] ?? ''), (string) ($env['PARIDAD_PG_CLAVE'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET TIME ZONE 'America/Bogota'");

$fallas = $hechas = 0;
function verificar(string $nombre, mixed $obtenido, mixed $esperado = true): void
{
    global $fallas, $hechas;
    $hechas++;
    $cumple = json_encode($obtenido, JSON_NUMERIC_CHECK) === json_encode($esperado, JSON_NUMERIC_CHECK);
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $cumple ? '' : '  (esperado '.json_encode($esperado).', obtenido '.json_encode($obtenido).')');
}
$fila = function (string $sql, array $p = []) use ($pdo): array {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetch(PDO::FETCH_ASSOC) ?: [];
};
$uno = fn (string $sql, array $p = []): mixed => array_values($fila($sql, $p))[0] ?? null;
/** Ejecuta en un punto de guardado y devuelve el motivo del rechazo ('' si lo aceptó). */
$rechazo = function (string $sql, array $p = []) use ($pdo, $uno): string {
    $pdo->exec('SAVEPOINT intento');
    try {
        $uno($sql, $p);
        $pdo->exec('RELEASE SAVEPOINT intento');

        return '';
    } catch (PDOException $e) {
        $pdo->exec('ROLLBACK TO SAVEPOINT intento');

        return preg_match('/DL: ([^\r\n]+)/', $e->getMessage(), $m) ? $m[1] : $e->getMessage();
    }
};
/** Mismo día n meses después, o el último del mes si no existe. */
$corte = function (DateTimeImmutable $desde, int $n): string {
    $mes = $desde->modify('first day of this month')->modify("+$n month");

    return $mes->format('Y-m-').sprintf('%02d', min((int) $desde->format('d'), (int) $mes->format('t')));
};
$saldo = fn (int $negocio): float => (float) $uno('SELECT coalesce(sum(caja_ingreso - caja_egreso), 0) FROM dipei.caja WHERE caja_activa AND fk_negocio = ?', [$negocio]);
$banco = fn (int $negocio): float => (float) $uno('SELECT coalesce(sum(caja_valor_banco), 0) FROM dipei.caja WHERE caja_activa AND fk_negocio = ?', [$negocio]);

$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'")->fetchAll(PDO::FETCH_ASSOC);
$pdo->beginTransaction();
try {
    // ---------------------------------------------------------------- 1. meses
    $malos = $casos = 0;
    $consulta = $pdo->query("SELECT f::date AS f, n, (f + make_interval(months => n))::date AS corte, dipei.fn_vencimiento(f::date, n) AS vence,
            dipei.fn_vencimiento_mover(f::date, dipei.fn_vencimiento(f::date, n - 1), 1) AS movido
        FROM generate_series(date '2023-01-01', date '2028-12-31', '1 day') f, generate_series(1, 14) n");
    foreach ($consulta as $r) {
        $casos++;
        $malos += $r['corte'] !== $corte(new DateTimeImmutable($r['f']), (int) $r['n']) || $r['vence'] !== $r['movido'];
    }
    verificar("cortes y vencimientos mes a mes sin perder el día ($casos casos)", $malos, 0);
    $malos = $casos = 0;
    $edad = 'age(h::date, f::date)';
    $consulta = $pdo->query("SELECT f::date AS f, h::date AS h, greatest(1, (date_part('year', $edad) * 12 + date_part('month', $edad) + CASE WHEN date_part('day', $edad) > 0 THEN 1 ELSE 0 END)::integer) AS m
        FROM generate_series(date '2023-12-01', date '2025-03-31', '1 day') f, generate_series(f, f + interval '200 day', '1 day') h");
    foreach ($consulta as $r) {
        $n = 1;
        while ($r['h'] > $corte(new DateTimeImmutable($r['f']), $n)) {
            $n++;
        }
        $casos++;
        $malos += $n !== (int) $r['m'];
    }
    verificar("meses cobrados = cortes empezados ($casos casos)", $malos, 0);

    // ---------------------------------------------------------------- datos sintéticos
    $pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    $pdo->exec('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $contrato = function (int $numero, string $fecha, int $tipo, int $valor, int $porcentaje, array $articulos) use ($uno, $pdo): int {
        $id = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, ?, 4, ?, ?, 'PRUEBA FIN-007', '47', 1, NULL, false, 0)",
            [PERSONA, DUENO, USUARIO, AVALUADOR, $numero, $tipo, $fecha, $valor, $porcentaje]);
        foreach ($articulos as $i => $v) {
            $pdo->exec('INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado)
                VALUES ('.($i + 1).", $id, 47, 'ARTICULO $i', 3, $v, $v, true)");
        }

        return $id;
    };
    $compra = fn (int $id): array => $fila('SELECT compra_fechaco, compra_fecvenci, compra_valactual::float AS capital, compra_valorico::float AS valorico, compra_valpro::float AS pagado, fk_estado_compra AS estado FROM dipei.compra WHERE compra_id = ?', [$id]);
    $debe = fn (int $id, string $fecha): array => array_map('floatval', $fila('SELECT meses, valor_mes, debe FROM dipei.fn_compra_liquidacion(?, ?)', [$id, $fecha]));

    // ---------------------------------------------------------------- 2. abono sobre un contrato del 31 de enero
    $c = $contrato(9907901, '2026-01-31', 1, 1000000, 10, [600000, 300000, 100000]);
    $original = $compra($c);
    $antes = $saldo(DUENO);
    $calculo = $fila("SELECT * FROM dipei.fn_abono_capital_calcular($c, ".DUENO.", '2026-02-15', 400000)");
    verificar('vista previa: 1 mes de interés + abono', [(int) $calculo['meses_cobrar'], (float) $calculo['interes'], (float) $calculo['total'], $calculo['vigente_desde']], [1, 100000.0, 500000.0, '2026-02-28']);
    $pdo->exec("SELECT set_config('dipei.medio_pago', 'MIXTO', true), set_config('dipei.pago_banco_restante', '150000', true)");
    $bancoAntes = $banco(DUENO);
    $abono = (int) $uno("SELECT dipei.fn_abono_capital_nuevo($c, ".DUENO.', '.USUARIO.", '2026-02-15', 400000)");
    $pdo->exec("SELECT set_config('dipei.medio_pago', '', true), set_config('dipei.pago_banco_restante', '', true)");
    $despues = $compra($c);
    verificar('el contrato conserva su fecha (y su día 31)', $despues['compra_fechaco'], '2026-01-31');
    verificar('baja el capital y sigue vigente', [$despues['capital'], $despues['valorico'], $despues['estado']], [600000.0, 600000.0, 1]);
    verificar('entra a caja el interés y el abono', $saldo(DUENO) - $antes, 500000.0);
    verificar('pago mixto: la parte de banco queda en banco', $banco(DUENO) - $bancoAntes, 150000.0);
    verificar('el abono va a la caja como capital, no como sobrecosto', $fila('SELECT k.caja_vinicial::float v, k.caja_vsobre::float s, t.caja_operacion o FROM dipei.abono_capital a JOIN dipei.caja k ON k.caja_id = a.fk_caja JOIN dipei.caja_tipo t ON t.caja_tipo_id = k.fk_caja_tipo WHERE abono_capital_id = ?', [$abono]), ['v' => 400000.0, 's' => 0.0, 'o' => 0]);
    verificar('artículos en la misma proporción', $uno("SELECT string_agg(deco_valor::integer::text, ',' ORDER BY deco_conse) FROM dipei.deco WHERE fk_compra = $c"), '360000,180000,60000');
    verificar('el vencimiento corre el mes cobrado', $despues['compra_fecvenci'], $uno("SELECT dipei.fn_vencimiento('2026-01-31', 5)"));
    verificar('hasta el 28 de febrero no debe nada', $debe($c, '2026-02-28')['debe'], 0.0);
    verificar('el 1 de marzo debe un mes sobre el capital nuevo', $debe($c, '2026-03-01'), ['meses' => 2.0, 'valor_mes' => 60000.0, 'debe' => 60000.0]);
    verificar('el 31 de marzo sigue debiendo un solo mes', $debe($c, '2026-03-31')['debe'], 60000.0);
    verificar('el 1 de abril debe dos', $debe($c, '2026-04-01')['debe'], 120000.0);
    // Protecciones con el abono activo
    verificar('otro abono antes de un mes: rechazado', str_contains($rechazo("SELECT dipei.fn_abono_capital_nuevo($c, ".DUENO.', '.USUARIO.", '2026-03-20', 100000)"), 'al menos 1 mes desde el 28/02/2026'));
    verificar('abono igual al capital: rechazado', str_contains($rechazo("SELECT dipei.fn_abono_capital_nuevo($c, ".DUENO.', '.USUARIO.", '2026-04-15', 600000)"), 'menor que el capital'));
    verificar('abono desde otra sede: rechazado', $rechazo("SELECT dipei.fn_abono_capital_nuevo($c, ".RECIBE.', '.USUARIO.", '2026-04-15', 100000)") !== '');
    $factura = (int) $uno("SELECT fk_factura FROM dipei.abono_capital WHERE abono_capital_id = $abono");
    verificar('anular la prórroga anterior al abono: rechazado', str_contains($rechazo('SELECT dipei.fn_prorroga_factura_inactivar(?, ?, ?, ?)', [$factura, USUARIO, DUENO, 'PRUEBA']), 'Anule primero el abono'));
    verificar('cambiar el capital por otra vía: rechazado', str_contains($rechazo("UPDATE dipei.compra SET compra_valactual = 1 WHERE compra_id = $c"), 'abono a capital'));
    verificar('anular el contrato por otra vía: rechazado', str_contains($rechazo("UPDATE dipei.compra SET fk_estado_compra = 7, compra_estado = false WHERE compra_id = $c"), 'abono a capital'));
    // Segundo abono y anulación en orden
    $abono2 = (int) $uno("SELECT dipei.fn_abono_capital_nuevo($c, ".DUENO.', '.USUARIO.", '2026-03-31', 333333)");
    verificar('segundo abono: interés del mes sobre 600.000 y rige desde el 31 de marzo', $fila("SELECT interes_cobrado::float i, vigente_desde v FROM dipei.abono_capital WHERE abono_capital_id = $abono2"), ['i' => 60000.0, 'v' => '2026-03-31']);
    verificar('los artículos suman el capital exacto', (float) $uno("SELECT sum(deco_valor) FROM dipei.deco WHERE fk_compra = $c"), 266667.0);
    verificar('tercer corte: 30 de abril', $debe($c, '2026-04-30'), ['meses' => 3.0, 'valor_mes' => 26666.7, 'debe' => 26666.7]);
    verificar('anular el primero antes que el último: rechazado', str_contains($rechazo("SELECT dipei.fn_abono_capital_anular($abono, ".USUARIO.', '.DUENO.", 'PRUEBA')"), 'Anule primero el último'));
    $antes = $saldo(DUENO);
    $uno("SELECT dipei.fn_abono_capital_anular($abono2, ".USUARIO.', '.DUENO.", 'PRUEBA')");
    verificar('anular el segundo: sale de caja solo el abono y vuelve el capital', [$antes - $saldo(DUENO), $compra($c)['capital']], [333333.0, 600000.0]);
    verificar('anular dos veces: rechazado', str_contains($rechazo("SELECT dipei.fn_abono_capital_anular($abono2, ".USUARIO.', '.DUENO.", 'PRUEBA')"), 'ya estaba anulado'));
    verificar('con una prórroga posterior no se anula el primero', str_contains($rechazo("SELECT dipei.fn_abono_capital_anular($abono, ".USUARIO.', '.DUENO.", 'PRUEBA')"), 'renovaciones posteriores'));
    $factura2 = (int) $uno("SELECT fk_factura FROM dipei.abono_capital WHERE abono_capital_id = $abono2");
    $uno('SELECT dipei.fn_prorroga_factura_inactivar(?, ?, ?, ?)', [$factura2, USUARIO, DUENO, 'PRUEBA']);
    $uno("SELECT dipei.fn_abono_capital_anular($abono, ".USUARIO.', '.DUENO.", 'PRUEBA')");
    $uno('SELECT dipei.fn_prorroga_factura_inactivar(?, ?, ?, ?)', [$factura, USUARIO, DUENO, 'PRUEBA']);
    verificar('anulado todo en orden, el contrato queda como al principio', $compra($c), $original);
    verificar('y sus artículos también', $uno("SELECT string_agg(deco_valor::integer::text, ',' ORDER BY deco_conse) FROM dipei.deco WHERE fk_compra = $c"), '600000,300000,100000');

    // Fechas atrasadas, caja cerrada y meses con centavos (WCD-FIX-060)
    $f = $contrato(9907906, '2026-08-30', 1, 540000, 5, [540000]);
    $abonarEn = fn (string $dia, int $valor): string => "SELECT dipei.fn_abono_capital_nuevo($f, ".DUENO.', '.USUARIO.", '$dia', $valor)";
    verificar('abono con fecha anterior al contrato: rechazado', str_contains($rechazo($abonarEn('2026-08-29', 100000)), 'es del 30/08/2026'));
    $pdo->exec('SAVEPOINT cierre');
    $cerrar = fn (string $dia): string => 'INSERT INTO dipei.caja_cierre (fk_negocio, cierre_fecha, cierre_saldo_inicial, cierre_ingresos, cierre_egresos, cierre_saldo_sistema, cierre_efectivo_esperado, cierre_efectivo_contado, cierre_diferencia, fk_usuario) VALUES ('.DUENO.", '$dia', 0, 0, 0, 0, 0, 0, 0, ".USUARIO.')';
    $pdo->exec($cerrar('2026-09-30'));
    $antes = [$compra($f), $saldo(DUENO)];
    verificar('caja de ese día cerrada: no deja abonar y no cambia nada', [str_contains($rechazo($abonarEn('2026-09-30', 77777)), 'cerr'), [$compra($f), $saldo(DUENO)] === $antes], [true, true]);
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    $abono = (int) $uno($abonarEn('2026-09-30', 77777));
    verificar('abono con fecha anterior al último abono: rechazado', str_contains($rechazo($abonarEn('2026-09-29', 100000)), 'ya tiene un abono del 30/09/2026'));
    $pdo->exec('SAVEPOINT cierre');
    $pdo->exec($cerrar('2026-09-30'));
    verificar('con la caja ya cerrada, el abono de ese día no se anula', str_contains($rechazo("SELECT dipei.fn_abono_capital_anular($abono, ".USUARIO.', '.DUENO.", 'PRUEBA')"), 'cerr'));
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    // El mes nuevo vale 23.111,15: se cobra 23.111 y a los 12 meses no debe aparecer un mes de más
    $deudas = [];
    for ($i = 2; $i <= 13; $i++) {
        $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?, 23111, 1)', [$f, DUENO, USUARIO, $corte(new DateTimeImmutable('2026-08-30'), $i)]);
        $deudas[] = $debe($f, $corte(new DateTimeImmutable('2026-08-30'), $i))['debe'];
    }
    verificar('mes con centavos: tras 12 renovaciones sigue al día', $deudas, array_fill(0, 12, 0.0));
    verificar('y el siguiente abono solo cobra el mes que corre', $fila("SELECT meses_cobrar m FROM dipei.fn_abono_capital_interes($f, '2027-10-15')"), ['m' => 1]);

    // Un abono en cada corte durante 14 meses: contratos del 28 al 31 que cruzan febrero (normal y bisiesto), abril y el año
    $numero = 9907910;
    $contratos = (int) $uno('SELECT count(*) FROM dipei.compra');
    foreach (['2026-12', '2027-01', '2027-08', '2028-01'] as $mes) {
        foreach ([28, 29, 30, 31] as $n) {
            $desde = new DateTimeImmutable("$mes-$n");
            $x = $contrato($numero++, $desde->format('Y-m-d'), 1, 2000000, 10, [2000000]);
            $fechas = $esperadas = $fallos = [];
            for ($i = 1; $i <= 14; $i++) {
                $dia = $corte($desde, $i);
                $id = (int) $uno("SELECT dipei.fn_abono_capital_nuevo($x, ".DUENO.', '.USUARIO.", '$dia', 100000)");
                $fechas[] = $uno("SELECT vigente_desde FROM dipei.abono_capital WHERE abono_capital_id = $id");
                $esperadas[] = $dia;
                $capital = 2000000 - $i * 100000;
                $sinDeuda = $debe($x, $dia)['debe'];
                $manana = $debe($x, (new DateTimeImmutable($dia))->modify('+1 day')->format('Y-m-d'));
                if ($sinDeuda !== 0.0 || $manana['debe'] !== $capital * 0.1 || $manana['meses'] !== (float) ($i + 1)) {
                    $fallos[] = $dia;
                }
            }
            $fin = $compra($x);
            verificar("contrato del {$desde->format('d/m/Y')} con 14 abonos seguidos: ".implode(' ', array_map(fn ($f) => date('d/m', strtotime($f)), array_slice($fechas, 0, 5))).'...',
                [$fechas === $esperadas, $fallos, $fin['compra_fechaco'], $fin['capital'], $fin['estado']], [true, [], $desde->format('Y-m-d'), 600000.0, 1]);
        }
    }
    verificar('224 abonos no crean ningún contrato: siguen los 16', (int) $uno('SELECT count(*) FROM dipei.compra') - $contratos, 16);
    verificar('el festivo mueve el vencimiento, no el corte', $fila("SELECT dipei.fn_vencimiento('2026-12-01', 1) <> date '2027-01-01' AS vence_otro_dia, (date '2026-12-01' + make_interval(months => 1))::date AS corte"), ['vence_otro_dia' => true, 'corte' => '2027-01-01']);

    // Abono, y luego la retroventa cobra el capital nuevo
    $m = $contrato(9907902, '2026-08-30', 3, 2000000, 5, [2000000]);
    $uno("SELECT dipei.fn_abono_capital_nuevo($m, ".DUENO.', '.USUARIO.", '2026-10-10', 500000)");
    $l = $debe($m, '2026-11-05');
    verificar('mayores: después del abono el mes vale 5 % de 1.500.000', [$l['valor_mes'], $l['debe']], [75000.0, 75000.0]);
    $antes = $saldo(DUENO);
    $uno("SELECT dipei.fn_retiro_nuevo($m, ".DUENO.', '.USUARIO.", '2026-11-05', 1500000, 1, 75000, NULL, 0)");
    verificar('retroventa después del abono: capital nuevo + interés', $saldo(DUENO) - $antes, 1575000.0);

    // Interés y abono en una sola operación, y los mínimos que configura el dueño (WCD-FIN-016 y 017, R-021 y R-022)
    $ajuste = fn (string $clave, int $valor) => $pdo->exec("UPDATE dipei.configuracion SET valor = '$valor' WHERE clave = '$clave'");
    $ajuste('abono_capital_minimo', 10000);
    $ajuste('abono_capital_restante_min', 20000);
    $j = $contrato(9907905, '2026-08-30', 1, 200000, 10, [200000]);
    verificar('lo que debe a la fecha: 2 meses, $40.000', $fila("SELECT meses_cobrar m, interes::float i FROM dipei.fn_abono_capital_interes($j, '2026-10-10')"), ['m' => 2, 'i' => 40000.0]);
    $abonar = fn (int $valor): string => $rechazo("SELECT dipei.fn_abono_capital_nuevo($j, ".DUENO.', '.USUARIO.", '2026-10-10', $valor)");
    $antes = $saldo(DUENO);
    verificar('abono de $9.999 con mínimo de $10.000: rechazado', str_contains($abonar(9999), 'mínimo es de $10.000'));
    verificar('dejar $19.999 de capital con mínimo de $20.000: rechazado', str_contains($abonar(180001), 'al menos $20.000 de capital'));
    verificar('los rechazos no mueven la caja ni el contrato', [$saldo(DUENO) - $antes, $compra($j)['capital']], [0.0, 200000.0]);
    verificar('trae $90.000: $40.000 de interés y $50.000 a capital en una operación', $abonar(50000), '');
    verificar('entra a caja lo que trajo y el capital queda en $150.000', [$saldo(DUENO) - $antes, $compra($j)['capital']], [90000.0, 150000.0]);
    $ajuste('abono_capital_minimo', 0);
    $ajuste('abono_capital_restante_min', 0);
    $k = $contrato(9907906, '2026-08-30', 1, 200000, 10, [200000]);
    verificar('con los mínimos en 0 se recibe cualquier abono', $rechazo("SELECT dipei.fn_abono_capital_nuevo($k, ".DUENO.', '.USUARIO.", '2026-10-10', 199999)"), '');

    // ---------------------------------------------------------------- 3. prórroga pagada en otra sede
    $hoy = (string) $uno('SELECT current_date');
    $s = $contrato(9907903, $hoy, 1, 1000000, 10, [1000000]);
    $s2 = $contrato(9907904, $hoy, 1, 1000000, 10, [1000000]);
    $pagar = function (string $medio, ?int $c = null) use ($pdo, $uno, $s, $hoy): array {
        $c ??= $s;
        $pdo->exec("SELECT set_config('dipei.medio_pago', '$medio', true)");
        $uno("SELECT dipei.fn_prorroga_nueva($c, ".DUENO.', '.USUARIO.", '$hoy', 100000, 1)");
        $prorroga = (int) $uno("SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = $c");
        $cuenta = (int) $uno("SELECT dipei.fn_prorroga_sede_nueva($prorroga, ".RECIBE.', '.USUARIO.')');
        $pdo->exec("SELECT set_config('dipei.medio_pago', '', true)");

        return [$prorroga, $cuenta];
    };
    [$d0, $r0, $b0, $bd0] = [$saldo(DUENO), $saldo(RECIBE), $banco(RECIBE), $banco(DUENO)];
    [$prorroga, $cuenta] = $pagar('EFECTIVO');
    verificar('al pagar: la plata queda en la sede que recibe', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0], [0.0, 100000.0]);
    verificar('en efectivo no hay nada de banco en ninguna de las dos', [$banco(DUENO) - $bd0, $banco(RECIBE) - $b0], [0.0, 0.0]);
    verificar('la caja de la sede del contrato dice dónde se pagó', str_ends_with((string) $uno("SELECT caja_descripcion FROM dipei.caja k JOIN dipei.prorroga p ON p.fk_caja = k.caja_id WHERE prorroga_id = $prorroga"), 'PAGADA EN D05'));
    verificar('la factura sigue siendo de la sede del contrato', (int) $uno("SELECT f.fk_negocio FROM dipei.prorroga p JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE prorroga_id = $prorroga"), DUENO);
    verificar('queda pendiente', $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta"), 'PENDIENTE');
    $movimiento = (int) $uno("SELECT fk_movimiento_recibe FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta");
    verificar('anular suelto uno de sus movimientos: rechazado', str_contains($rechazo('SELECT dipei.fn_movimiento_inactivar(?, ?, ?, ?)', [$movimiento, USUARIO, RECIBE, 'PRUEBA']), 'Dinero entre sucursales'));
    verificar('colgarle un egreso a mano: rechazado', str_contains($rechazo('SELECT dipei.fn_movimiento_nuevo(?, 1, ?, ?, 127, 100000, ?, ?, NULL, NULL, NULL, ?, (SELECT grupo FROM dipei.prorroga_sede WHERE prorroga_sede_id = ?))',
        [RECIBE, USUARIO, PERSONA, 'A MANO', $hoy, DUENO, $cuenta]), 'no a mano'));
    $contratoAlDia = $debe($s, $hoy);
    $entregar = fn (array $ids, int $sede = RECIBE, string $quien = 'MENSAJERO PRUEBA'): string => 'SELECT dipei.fn_traslado_sede_entregar(ARRAY['.implode(',', $ids)."], $sede, ".USUARIO.", '$hoy', '$quien', '')";
    $recibir = fn (int $t, int $contado, int $sede = DUENO, string $nota = ''): string => "SELECT dipei.fn_traslado_sede_recibir($t, $sede, ".USUARIO.", '$hoy', $contado, '$nota')";
    $deshacer = fn (int $t, int $sede): string => "SELECT dipei.fn_traslado_sede_deshacer($t, $sede, ".USUARIO.", 'PRUEBA')";
    $transito = fn (): float => (float) $uno("SELECT coalesce(sum(valor), 0) FROM dipei.traslado_sede WHERE estado = 'TRANSITO'");
    $t0 = $transito();
    $prorrogas = (int) $uno("SELECT count(*) FROM dipei.prorroga WHERE fk_compra = $s AND prorroga_activa");
    /** Lo que cambió: caja de la dueña, en tránsito, caja de la que recibe. */
    $donde = function () use ($saldo, $transito, $t0, &$d0, &$r0): array {
        return [$saldo(DUENO) - $d0, $transito() - $t0, $saldo(RECIBE) - $r0];
    };
    verificar('paso 0, pagado: los 100.000 están en la caja que cobró', $donde(), [0.0, 0.0, 100000.0]);
    verificar('la dueña no puede registrar la entrega de la otra', str_contains($rechazo($entregar([$cuenta], DUENO)), 'la sucursal que la cobró'));
    verificar('sin nombre del mensajero: rechazado', str_contains($rechazo($entregar([$cuenta], RECIBE, ' ')), 'quien lleva'));
    $traslado = (int) $uno($entregar([$cuenta]));
    verificar('paso 1, entregado: los 100.000 están en tránsito', $donde(), [0.0, 100000.0, 0.0]);
    verificar('entregar dos veces: rechazado', str_contains($rechazo($entregar([$cuenta])), 'ya se había entregado'));
    verificar('la sede que cobró no puede confirmar la recepción', str_contains($rechazo($recibir($traslado, 100000, RECIBE)), 'Solo la sucursal del contrato'));
    verificar('recibir más de lo enviado: rechazado', str_contains($rechazo($recibir($traslado, 100001)), 'no puede recibir más'));
    verificar('recibir menos sin explicar: rechazado', str_contains($rechazo($recibir($traslado, 80000)), 'explique'));
    verificar('anular la prórroga en tránsito: rechazado', str_contains($rechazo('SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)', [$prorroga, USUARIO, DUENO, 'PRUEBA']), "traslado $traslado"));
    verificar('recibir completo: conciliado', $uno($recibir($traslado, 100000)), 'CONCILIADO');
    verificar('paso 2, recibido: los 100.000 están en la sede del contrato', $donde(), [100000.0, 0.0, 0.0]);
    verificar('confirmar dos veces: rechazado', str_contains($rechazo($recibir($traslado, 100000)), 'ya no está en camino'));
    verificar('los cuatro movimientos suman cero', (float) $uno("SELECT sum(movimiento_valor * movimiento_tipo) FROM dipei.movimiento m JOIN dipei.prorroga_sede s ON s.grupo = m.movimiento_grupo_id WHERE prorroga_sede_id = $cuenta AND movimiento_activo"), 0.0);
    verificar('entregar y recibir no renuevan otra vez el contrato', [(int) $uno("SELECT count(*) FROM dipei.prorroga WHERE fk_compra = $s AND prorroga_activa"), $debe($s, $hoy)], [$prorrogas, $contratoAlDia]);
    verificar('la que cobró no corrige la recepción de la otra', str_contains($rechazo($deshacer($traslado, RECIBE)), 'la otra sucursal'));
    verificar('corregir la recepción: vuelve a tránsito', [$uno($deshacer($traslado, DUENO)), $donde()], ['TRANSITO', [0.0, 100000.0, 0.0]]);
    verificar('corregir la entrega: vuelve a la caja que cobró', [$uno($deshacer($traslado, RECIBE)), $donde()], ['DEVUELTO', [0.0, 0.0, 100000.0]]);
    $anular = fn (int $prorroga): mixed => $uno('SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)', [$prorroga, USUARIO, DUENO, 'PRUEBA']);
    $anular($prorroga);
    verificar('anular la prórroga sin entregar: todo queda como al principio', [$donde(), $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta")], [[0.0, 0.0, 0.0], 'ANULADA']);

    // Varias prórrogas en un traslado, con diferencia
    [[$p1, $c1], [$p2, $c2]] = [$pagar('EFECTIVO'), $pagar('EFECTIVO', $s2)];
    $traslado = (int) $uno($entregar([$c1, $c2]));
    verificar('un traslado con dos prórrogas', [(float) $uno("SELECT valor FROM dipei.traslado_sede WHERE traslado_sede_id = $traslado"), $donde()], [200000.0, [0.0, 200000.0, 0.0]]);
    verificar('llegan 150.000: diferencia', $uno($recibir($traslado, 150000, DUENO, 'FALTARON 50.000 AL CONTAR')), 'DIFERENCIA');
    verificar('solo entra a caja lo contado', $saldo(DUENO) - $d0, 150000.0);
    verificar('la prórroga cubierta queda entregada y la otra con diferencia', $uno("SELECT string_agg(estado, ',' ORDER BY prorroga_sede_id) FROM dipei.prorroga_sede WHERE fk_traslado = $traslado"), 'ENTREGADA,DIFERENCIA');
    verificar('corregir una diferencia: vuelve a tránsito', [$uno($deshacer($traslado, DUENO)), $donde()], ['TRANSITO', [0.0, 200000.0, 0.0]]);
    $uno($recibir($traslado, 0, DUENO, 'NO LLEGO NADA EN EL SOBRE'));
    verificar('no llegó nada: no entra nada a caja', $saldo(DUENO) - $d0, 0.0);
    $completar = "SELECT dipei.fn_traslado_sede_completar($traslado, ".DUENO.', '.USUARIO.", '$hoy', 'APARECIO EL SOBRE COMPLETO')";
    verificar('aparece lo que faltaba: entra una sola vez y queda conciliado', [(float) $uno($completar), $donde(), $uno("SELECT estado FROM dipei.traslado_sede WHERE traslado_sede_id = $traslado")], [200000.0, [200000.0, 0.0, 0.0], 'CONCILIADO']);
    verificar('completar dos veces: rechazado', str_contains($rechazo($completar), 'no tiene una diferencia'));
    $anular($p2);
    verificar('anular una prórroga ya recibida: la devuelve la sede del contrato', $donde(), [100000.0, 0.0, 0.0]);
    verificar('y ya no se puede deshacer ese traslado', str_contains($rechazo($deshacer($traslado, DUENO)), 'anulada después'));
    [$d0, $r0] = [$saldo(DUENO), $saldo(RECIBE)];

    $pdo->exec("SELECT set_config('dipei.pago_banco_restante', '30000', true)");
    [$b0, $bd0] = [$banco(RECIBE), $banco(DUENO)];
    [$prorroga, $cuenta] = $pagar('MIXTO', $s2);
    verificar('pago mixto: lo de banco queda en el contrato y se gasta una sola vez', [$banco(DUENO) - $bd0, $banco(RECIBE) - $b0, (float) $uno("SELECT current_setting('dipei.pago_banco_restante')")], [30000.0, 0.0, 0.0]);
    verificar('pago mixto: a la otra sede solo entra el efectivo', $donde(), [30000.0, 0.0, 70000.0]);
    verificar('pago mixto: se debe solo el efectivo', $fila("SELECT estado, valor::float v, valor_banco::float b FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta"), ['estado' => 'PENDIENTE', 'v' => 70000.0, 'b' => 30000.0]);
    $cerrar = fn (int $sede): string => "INSERT INTO dipei.caja_cierre (fk_negocio, cierre_fecha, cierre_saldo_inicial, cierre_ingresos, cierre_egresos, cierre_saldo_sistema, cierre_efectivo_esperado, cierre_efectivo_contado, cierre_diferencia, fk_usuario) VALUES ($sede, '$hoy', 0, 0, 0, 0, 0, 0, 0, ".USUARIO.')';
    $pdo->exec('SAVEPOINT cierre');
    $pdo->exec($cerrar(RECIBE));
    verificar('caja cerrada donde se cobró: no deja entregar ese día', $rechazo($entregar([$cuenta])) !== '');
    $manana = str_replace("'$hoy'", "date '$hoy' + 1", $entregar([$cuenta]));
    $traslado = (int) $uno($manana);
    verificar('al día siguiente sí: la plata cruzó el cierre', $donde(), [30000.0, 70000.0, 0.0]);
    verificar('recibir con fecha anterior a la entrega: rechazado', str_contains($rechazo($recibir($traslado, 70000)), 'anterior a la entrega'));
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    $traslado = (int) $uno($entregar([$cuenta]));
    $pdo->exec('SAVEPOINT cierre');
    $pdo->exec($cerrar(DUENO));
    verificar('caja cerrada en la sede del contrato: no deja recibir ese día', str_contains($rechazo($recibir($traslado, 70000)), 'cerr'));
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    $pdo->exec('SAVEPOINT cierre');
    $pdo->exec($cerrar(RECIBE));
    verificar('la caja cerrada de la que entregó no impide recibir', $uno($recibir($traslado, 70000)), 'CONCILIADO');
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    $uno($recibir($traslado, 70000));
    verificar('saldo consolidado: entre las dos sedes solo hay los 100.000 que pagó el cliente', array_sum($donde()), 100000.0);
    verificar('trazabilidad: cada paso del traslado queda en Eventos', (int) $uno("SELECT count(*) FROM dipei.evento WHERE evento_tabla = 'traslado_sede' AND evento_key = $traslado") >= 2);
    verificar('una prórroga de la misma sede no genera cuenta', str_contains($rechazo('SELECT dipei.fn_prorroga_sede_nueva((SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_nego = ? AND prorroga_activa), ?, ?)', [DUENO, DUENO, USUARIO]), 'misma sede'));

    // ---------------------------------------------------------------- 4. pagada toda por banco
    $s3 = $contrato(9907905, $hoy, 1, 1000000, 10, [1000000]);
    [$d0, $r0, $b0, $bd0] = [$saldo(DUENO), $saldo(RECIBE), $banco(RECIBE), $banco(DUENO)];
    [$prorroga, $cuenta] = $pagar('BANCO', $s3);
    $queda = fn (): array => $fila("SELECT s.estado, s.valor::float v, s.valor_banco::float b, s.fk_negocio_recibe r, s.fk_negocio_dueno d, (SELECT count(*) FROM dipei.movimiento m WHERE m.movimiento_grupo_id = s.grupo) m
        FROM dipei.prorroga_sede s WHERE prorroga_sede_id = $cuenta");
    verificar('banco: sin deuda ni movimientos, con las dos sedes anotadas', $queda(), ['estado' => 'BANCO', 'v' => 0.0, 'b' => 100000.0, 'r' => RECIBE, 'd' => DUENO, 'm' => 0]);
    verificar('banco: la caja que atendió no cambia y el efectivo de la del contrato tampoco', [$saldo(RECIBE) - $r0, $banco(RECIBE) - $b0, $saldo(DUENO) - $d0, $banco(DUENO) - $bd0], [0.0, 0.0, 100000.0, 100000.0]);
    verificar('banco: no se puede entregar', str_contains($rechazo($entregar([$cuenta])), 'se pagó por banco'));
    $anular($prorroga);
    verificar('banco: al anular la prórroga todo vuelve al principio', [$queda()['estado'], $saldo(DUENO) - $d0, $banco(DUENO) - $bd0], ['ANULADA', 0.0, 0.0]);

    // ---------------------------------------------------------------- 5. diferencia cerrada por un administrador
    [$prorroga, $cuenta] = $pagar('EFECTIVO', $s3);
    $traslado = (int) $uno($entregar([$cuenta]));
    $uno($recibir($traslado, 60000, DUENO, 'FALTARON 40.000 AL CONTAR'));
    $cajero = (int) $uno('SELECT min(usuario_id) FROM dipei.usuario WHERE NOT usuario_admin AND usuario_estado');
    $resolver = fn (int $quien, string $responde, string $motivo): string => "SELECT dipei.fn_traslado_sede_resolver($traslado, $quien, '$responde', '$motivo')";
    verificar('un cajero no cierra la diferencia', str_contains($rechazo($resolver($cajero, 'MENSAJERO', 'SE PERDIO EN EL CAMINO')), 'Solo un administrador'));
    verificar('sin responsable: rechazado', str_contains($rechazo($resolver(USUARIO, ' ', 'SE PERDIO EN EL CAMINO')), 'quién responde'));
    verificar('sin motivo: rechazado', str_contains($rechazo($resolver(USUARIO, 'MENSAJERO', 'NO SE')), 'Explique'));
    $cajas = [$saldo(DUENO), $saldo(RECIBE)];
    verificar('el administrador la cierra y dice cuánto faltó', (float) $uno($resolver(USUARIO, 'Mensajero', 'SE PERDIO EN EL CAMINO')), 40000.0);
    verificar('cerrar no mueve plata de ninguna caja', [$saldo(DUENO), $saldo(RECIBE)], $cajas);
    verificar('queda quién responde, el motivo y quién la cerró', $fila("SELECT estado, responsable, motivo_cierre, fk_usuario_resuelve u, valor_recibido::float v FROM dipei.traslado_sede WHERE traslado_sede_id = $traslado"),
        ['estado' => 'RESUELTO', 'responsable' => 'MENSAJERO', 'motivo_cierre' => 'SE PERDIO EN EL CAMINO', 'u' => USUARIO, 'v' => 60000.0]);
    verificar('cerrar dos veces: rechazado', str_contains($rechazo($resolver(USUARIO, 'OTRA PERSONA', 'OTRA EXPLICACION LARGA')), 'no tiene una diferencia'));
    verificar('si después aparece el dinero, entra a la caja', (float) $uno("SELECT dipei.fn_traslado_sede_completar($traslado, ".DUENO.', '.USUARIO.", '$hoy', 'APARECIO EL DINERO')"), 40000.0);
    verificar('y queda conciliado', [$saldo(DUENO) - $cajas[0], $uno("SELECT estado FROM dipei.traslado_sede WHERE traslado_sede_id = $traslado"), $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta")], [40000.0, 'CONCILIADO', 'ENTREGADA']);
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->prepare('SELECT setval(?::regclass, ?, ?::integer = 1)')->execute([$s['s'], $s['valor'], $s['usada']]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
