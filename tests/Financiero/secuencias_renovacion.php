<?php

/**
 * WCD-QA-020 · Renovaciones, abonos y anulaciones mezclados al azar, contra una cuenta propia.
 *
 * Contratos de los días 28 a 31, en años normales y bisiestos y cruzando el año. En cada uno se hacen, en orden al azar (con semilla),
 * renovaciones de uno o varios meses, abonos a capital y anulaciones de lo último, mientras corre el tiempo. Después de cada paso se
 * compara con un modelo aparte: capital, meses que debe, valor del mes, vencimiento, día de corte y dinero en caja.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos, copia _prueba, .env.paridad.
 *   php tests/Financiero/secuencias_renovacion.php [semilla] [pasos]
 */
const SEDE = 13;
const USUARIO = 101;
const PERSONA = 990303;
const AVALUADOR = 990001;

$env = [];
foreach (file(dirname(__DIR__, 2).'/.env.paridad', FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $linea, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$dsn = (string) ($env['PARIDAD_PG_DSN'] ?? '');
if (! preg_match('/dbname=[A-Za-z0-9_]+_prueba(;|$)/', $dsn)) {
    fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba.\n");
    exit(2);
}
$pdo = new PDO($dsn, $env['PARIDAD_PG_USUARIO'] ?? '', $env['PARIDAD_PG_CLAVE'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET TIME ZONE 'America/Bogota'");
mt_srand((int) ($argv[1] ?? 20261229));
$pasos = (int) ($argv[2] ?? 30);
$fallas = 0;
$verificar = function (string $nombre, mixed $obtenido, mixed $esperado) use (&$fallas): void {
    $cumple = $obtenido === $esperado;
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $cumple ? '' : '  (esperado '.json_encode($esperado).', obtenido '.json_encode($obtenido).')');
};
$fila = fn (string $sql): array => $pdo->query($sql)->fetch(PDO::FETCH_NUM) ?: [];
/** Mismo día n meses después, o el último del mes si no existe. */
$corte = function (string $desde, int $n): string {
    $mes = (new DateTimeImmutable($desde))->modify('first day of this month')->modify("+$n month");

    return $mes->format('Y-m-').sprintf('%02d', min((int) substr($desde, 8), (int) $mes->format('t')));
};
/** Meses empezados a la fecha: el primero cuenta desde el día en que se hace el contrato. */
$empezados = function (string $desde, string $hoy) use ($corte): int {
    for ($n = 1; $hoy > $corte($desde, $n); $n++);

    return $n;
};

$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'")->fetchAll(PDO::FETCH_ASSOC);
$pdo->beginTransaction();
try {
    $pdo->exec("UPDATE dipei.configuracion SET valor = '0' WHERE clave IN ('renovacion_meses_adelanto', 'abono_capital_minimo', 'abono_capital_restante_min')");
    $pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD303', 'CLIENTE', 'DE PARIDAD', 'CALLE 303', '3010000000', 'cliente@prueba.local', '2023-01-01') ON CONFLICT (persona_id) DO NOTHING");
    $pdo->exec('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2023-01-01', ".SEDE.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $numero = 990620000;
    foreach (['2023-10-28', '2023-11-29', '2023-11-30', '2023-12-31', '2024-02-29', '2024-10-31', '2025-08-31', '2025-12-28', '2025-12-29', '2025-12-30', '2025-12-31', '2027-01-31'] as $fecha) {
        $tasa = mt_rand(4, 10);
        $capital = 3000000;
        [$id] = $fila('SELECT dipei.fn_compra_nueva('.PERSONA.', '.SEDE.', '.USUARIO.', '.AVALUADOR.', '.++$numero.", 1, '$fecha', 4, $capital, $tasa, 'PRUEBA QA-020', '47', 1, NULL, false, 0)");
        $pdo->exec("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES (1, $id, 47, 'ANILLO', 3, $capital, $capital, true)");
        $e = ['capital' => $capital, 'pagados' => 0, 'caja' => 0, 'abono' => 0];
        $pila = $hechos = $malos = [];
        $hoy = $fecha;
        for ($k = 1; $k <= $pasos && ! $malos; $k++) {
            // El tiempo corre entre 0 y 70 días, y una de cada tres veces cae exactamente en un corte
            $hoy = mt_rand(0, 2) ? (new DateTimeImmutable($hoy))->modify('+'.mt_rand(0, 70).' day')->format('Y-m-d') : max($hoy, $corte($fecha, $empezados($fecha, $hoy)));
            $van = $empezados($fecha, $hoy);
            $mes = intdiv($e['capital'] * $tasa, 100);
            $op = ['renovar', 'renovar', 'abonar', 'anular'][mt_rand(0, 3)];
            if ($op === 'renovar' && $van > $e['pagados']) {
                $n = mt_rand(1, min(4, $van - $e['pagados']));
                $pdo->query("SELECT dipei.fn_prorroga_nueva($id, ".SEDE.', '.USUARIO.", '$hoy', ".$n * $mes.", $n)");
                [$factura] = $fila("SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = $id ORDER BY prorroga_id DESC LIMIT 1");
                $pila[] = ['renovar', $factura, $e];
                $e['pagados'] += $n;
                $e['caja'] += $n * $mes;
            } elseif ($op === 'abonar' && $van > $e['abono'] && $hoy >= $corte($fecha, $e['abono'] + 1) && $e['capital'] > 400000) {
                $valor = 10000 * mt_rand(1, 30);
                [$abono] = $fila("SELECT dipei.fn_abono_capital_nuevo($id, ".SEDE.', '.USUARIO.", '$hoy', $valor)");
                [$factura] = $fila("SELECT fk_factura FROM dipei.abono_capital WHERE abono_capital_id = $abono");
                $interes = max(0, $van - $e['pagados']) * $mes;
                if ($interes) {
                    $pila[] = ['renovar', $factura, $e];
                }
                $e = ['capital' => $e['capital'], 'pagados' => max($van, $e['pagados']), 'caja' => $e['caja'] + $interes, 'abono' => $e['abono']];
                $pila[] = ['abonar', $abono, $e];
                $e = ['capital' => $e['capital'] - $valor, 'pagados' => $e['pagados'], 'caja' => $e['caja'] + $valor, 'abono' => $van];
            } elseif ($op === 'anular' && $pila) {
                [$que, $cual, $e] = array_pop($pila);
                $pdo->query($que === 'abonar'
                    ? "SELECT dipei.fn_abono_capital_anular($cual, ".USUARIO.', '.SEDE.", 'PRUEBA QA-020')"
                    : "SELECT dipei.fn_prorroga_factura_inactivar($cual, ".USUARIO.', '.SEDE.", 'PRUEBA QA-020')");
            } else {
                $op = 'esperar';
            }
            $hechos[$op] = ($hechos[$op] ?? 0) + 1;
            $mes = intdiv($e['capital'] * $tasa, 100);
            $debe = max(0, $van - $e['pagados']);
            $queda = $fila("SELECT c.compra_fechaco::text, c.compra_valactual::integer, (c.compra_fecvenci = dipei.fn_vencimiento('$fecha', ".(4 + $e['pagados'])."))::integer, l.valor_mes::integer, l.debe::integer,
                (SELECT coalesce(sum(caja_ingreso), 0)::integer - coalesce(sum(caja_egreso), 0)::integer FROM dipei.caja WHERE fk_compra = $id AND caja_activa),
                (SELECT sum(deco_valor)::integer FROM dipei.deco WHERE fk_compra = $id AND deco_estado) FROM dipei.compra c, dipei.fn_compra_liquidacion($id, '$hoy') l WHERE c.compra_id = $id");
            $espera = [$fecha, $e['capital'], 1, $mes, $debe * $mes, $e['caja'] - $capital, $e['capital']];
            if ($queda !== $espera) {
                $malos[] = ['paso' => $k, 'op' => $op, 'hoy' => $hoy, 'espera' => $espera, 'queda' => $queda];
            }
        }
        $verificar("contrato del $fecha al $tasa %, hasta el $hoy ".json_encode($hechos), $malos, []);
    }
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->exec("SELECT setval('{$s['s']}', {$s['valor']}, ".($s['usada'] ? 'true' : 'false').')');
    }
}
echo $fallas === 0 ? "\nTODO CUADRA\n" : "\n$fallas FALLA(S)\n";
exit($fallas === 0 ? 0 : 1);
