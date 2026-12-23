<?php

/**
 * WCD-FIN-007 y WCD-FIN-008 · Abono a capital en el mismo contrato y prórrogas entre sedes.
 *
 * 1. Meses: para cada fecha de contrato de seis años (con dos bisiestos) compara el corte y los meses cobrados de la base
 *    con un cálculo propio en PHP, y comprueba que mover el vencimiento mes a mes no pierde el día (31-ene → 28-feb → 31-mar).
 * 2. Abono: interés, capital, artículos, caja, vencimiento, anulación y protecciones.
 * 3. Sedes: las dos cajas al pagar, al confirmar, al deshacer y al anular.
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

$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, last_value FROM pg_sequences WHERE schemaname = 'dipei' AND last_value IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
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

    // Abono, y luego la retroventa cobra el capital nuevo
    $m = $contrato(9907902, '2026-08-30', 3, 2000000, 5, [2000000]);
    $uno("SELECT dipei.fn_abono_capital_nuevo($m, ".DUENO.', '.USUARIO.", '2026-10-10', 500000)");
    $l = $debe($m, '2026-11-05');
    verificar('mayores: después del abono el mes vale 5 % de 1.500.000', [$l['valor_mes'], $l['debe']], [75000.0, 75000.0]);
    $antes = $saldo(DUENO);
    $uno("SELECT dipei.fn_retiro_nuevo($m, ".DUENO.', '.USUARIO.", '2026-11-05', 1500000, 1, 75000, NULL, 0)");
    verificar('retroventa después del abono: capital nuevo + interés', $saldo(DUENO) - $antes, 1575000.0);

    // ---------------------------------------------------------------- 3. prórroga pagada en otra sede
    $hoy = (string) $uno('SELECT current_date');
    $s = $contrato(9907903, $hoy, 1, 1000000, 10, [1000000]);
    $pagar = function (string $medio) use ($pdo, $uno, $s, $hoy): array {
        $pdo->exec("SELECT set_config('dipei.medio_pago', 'EFECTIVO', true)");
        $uno("SELECT dipei.fn_prorroga_nueva($s, ".DUENO.', '.USUARIO.", '$hoy', 100000, 1)");
        $prorroga = (int) $uno("SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = $s");
        $pdo->exec("SELECT set_config('dipei.medio_pago', '$medio', true)");
        $cuenta = (int) $uno("SELECT dipei.fn_prorroga_sede_nueva($prorroga, ".RECIBE.', '.USUARIO.')');
        $pdo->exec("SELECT set_config('dipei.medio_pago', '', true)");

        return [$prorroga, $cuenta];
    };
    [$d0, $r0, $b0, $bd0] = [$saldo(DUENO), $saldo(RECIBE), $banco(RECIBE), $banco(DUENO)];
    [$prorroga, $cuenta] = $pagar('BANCO');
    verificar('al pagar: la plata queda en la sede que recibe', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0], [0.0, 100000.0]);
    verificar('el medio de pago queda en la sede que recibe', [$banco(DUENO) - $bd0, $banco(RECIBE) - $b0], [0.0, 100000.0]);
    verificar('la factura sigue siendo de la sede del contrato', (int) $uno("SELECT f.fk_negocio FROM dipei.prorroga p JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE prorroga_id = $prorroga"), DUENO);
    verificar('queda pendiente', $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta"), 'PENDIENTE');
    $movimiento = (int) $uno("SELECT fk_movimiento_recibe FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta");
    verificar('anular suelto uno de sus movimientos: rechazado', str_contains($rechazo('SELECT dipei.fn_movimiento_inactivar(?, ?, ?, ?)', [$movimiento, USUARIO, RECIBE, 'PRUEBA']), 'Cuentas entre sedes'));
    verificar('la sede que recibe no puede confirmar por la otra', str_contains($rechazo("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".RECIBE.', '.USUARIO.", '$hoy')"), 'Solo la sede del contrato'));
    verificar('confirmar: devuelve el total', (float) $uno("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".DUENO.', '.USUARIO.", '$hoy')"), 100000.0);
    verificar('al confirmar: la plata pasa a la sede del contrato', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0], [100000.0, 0.0]);
    verificar('los cuatro movimientos suman cero', (float) $uno("SELECT sum(movimiento_valor * movimiento_tipo) FROM dipei.movimiento m JOIN dipei.prorroga_sede s ON s.grupo = m.movimiento_grupo_id WHERE prorroga_sede_id = $cuenta AND movimiento_activo"), 0.0);
    verificar('confirmar dos veces: rechazado', str_contains($rechazo("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".DUENO.', '.USUARIO.", '$hoy')"), 'ya estaba entregada'));
    $uno("SELECT dipei.fn_prorroga_sede_deshacer($cuenta, ".DUENO.', '.USUARIO.", 'PRUEBA')");
    verificar('deshacer la confirmación: vuelve a deberse', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0], [0.0, 100000.0]);
    $anular = fn (int $prorroga): mixed => $uno('SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)', [$prorroga, USUARIO, DUENO, 'PRUEBA']);
    $anular($prorroga);
    verificar('anular la prórroga sin entregar: las dos cajas quedan como al principio', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0, $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = $cuenta")], [0.0, 0.0, 'ANULADA']);
    [$prorroga, $cuenta] = $pagar('EFECTIVO');
    $uno("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".DUENO.', '.USUARIO.", '$hoy')");
    $anular($prorroga);
    verificar('anular la prórroga ya entregada: la devuelve la sede del contrato', [$saldo(DUENO) - $d0, $saldo(RECIBE) - $r0], [0.0, 0.0]);
    $pdo->exec("SELECT set_config('dipei.pago_banco_restante', '30000', true)");
    [$b0, $bd0] = [$banco(RECIBE), $banco(DUENO)];
    [$prorroga, $cuenta] = $pagar('MIXTO');
    verificar('pago mixto: lo de banco queda en la sede que recibe', [$banco(DUENO) - $bd0, $banco(RECIBE) - $b0, (float) $uno("SELECT current_setting('dipei.pago_banco_restante')")], [0.0, 30000.0, 0.0]);
    $pdo->exec('SAVEPOINT cierre');
    $pdo->exec('INSERT INTO dipei.caja_cierre (fk_negocio, cierre_fecha, cierre_saldo_inicial, cierre_ingresos, cierre_egresos, cierre_saldo_sistema, cierre_efectivo_esperado, cierre_efectivo_contado, cierre_diferencia, fk_usuario) VALUES ('.RECIBE.", '$hoy', 0, 0, 0, 0, 0, 0, 0, ".USUARIO.')');
    verificar('caja cerrada en la otra sede: no deja confirmar ese día', $rechazo("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".DUENO.', '.USUARIO.", '$hoy')") !== '');
    $pdo->exec('ROLLBACK TO SAVEPOINT cierre');
    verificar('con la caja abierta sí', (float) $uno("SELECT dipei.fn_prorroga_sede_confirmar(ARRAY[$cuenta], ".DUENO.', '.USUARIO.", '$hoy')"), 100000.0);
    verificar('una prórroga de la misma sede no genera cuenta', str_contains($rechazo('SELECT dipei.fn_prorroga_sede_nueva((SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_nego = ? AND prorroga_activa), ?, ?)', [DUENO, DUENO, USUARIO]), 'misma sede'));
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->prepare('SELECT setval(?::regclass, ?)')->execute([$s['s'], $s['last_value']]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
