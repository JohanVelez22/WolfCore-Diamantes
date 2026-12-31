<?php

/**
 * WCD-QA-033 · Historias al azar con abonos a capital, comparadas con una cuenta hecha aparte en PHP.
 *
 *   php tests/Financiero/abono_situaciones.php [historias=300] [semilla=1]
 *
 * Cada historia es un contrato (menor o mayor, del 1 al 31, del 4 al 10 %, capital redondo o no, de uno a cinco artículos) con más de un año
 * de renovaciones, abonos, anulaciones y a veces la retroventa. La cuenta aparte es la de papel: cada mes empezado vale el porcentaje del
 * capital que había al empezar ese mes, y lo ya pagado no se vuelve a cobrar. Al final se pregunta por cada fecha pasada: el capital y los
 * artículos deben ser los que se anotaron ese día.
 *
 * Todo pasa en una transacción que se deshace y las secuencias vuelven a su valor. Solo bases _prueba (lee .env.paridad).
 */
const NEGOCIO = 13;
const USUARIO = 101;
const PERSONA = 990302;
const AVALUADOR = 990002;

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
$historias = (int) ($argv[1] ?? 300);
$semilla = (int) ($argv[2] ?? 1);
mt_srand($semilla);
$pdo = new PDO($dsn, (string) ($env['PARIDAD_PG_USUARIO'] ?? ''), (string) ($env['PARIDAD_PG_CLAVE'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET TIME ZONE 'America/Bogota'");

$fila = function (string $sql, array $p = []) use ($pdo): array {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetch(PDO::FETCH_ASSOC) ?: [];
};
$uno = fn (string $sql, array $p = []): mixed => array_values($fila($sql, $p))[0] ?? null;
/** Mismo día n meses después, o el último del mes si no existe. */
$corte = function (string $desde, int $n): string {
    $mes = (new DateTimeImmutable($desde))->modify('first day of this month')->modify("+$n month");

    return $mes->format('Y-m-').sprintf('%02d', min((int) substr($desde, 8), (int) $mes->format('t')));
};
$azar = fn (array $opciones): mixed => $opciones[mt_rand(0, count($opciones) - 1)];

$comprobadas = $operaciones = 0;
$fallas = [];
$comprobar = function (string $regla, string $caso, mixed $obtenido, mixed $esperado, float $margen = 0.0) use (&$comprobadas, &$fallas): void {
    $comprobadas++;
    $bien = $margen > 0 ? abs((float) $obtenido - (float) $esperado) <= $margen : $obtenido == $esperado;
    if (! $bien) {
        $fallas[$regla][] = $caso.': obtenido '.json_encode($obtenido).', esperado '.json_encode($esperado);
    }
};

$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'")->fetchAll(PDO::FETCH_ASSOC);
$pdo->beginTransaction();
try {
    $pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD302', 'CLIENTE', 'DE ABONOS', 'CALLE 302', '3020000000', 'abonos@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    $pdo->exec('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".NEGOCIO.", 'AVALUADOR ABONOS', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");

    for ($h = 1; $h <= $historias; $h++) {
        // ---------------------------------------------------------------- el contrato
        $tipo = $azar([1, 1, 3]);
        $porcentaje = mt_rand(4, 10);
        $capital = $azar([mt_rand(5, 60) * 10000, mt_rand(10, 90) * 100000, mt_rand(50000, 3000000), mt_rand(21000, 90000)]);
        $fecha = sprintf('%d-%02d-%02d', $azar([2027, 2028]), $mes = mt_rand(1, 12), min(mt_rand(1, 34), [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$mes - 1]));
        $id = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, ?, 4, ?, ?, 'PRUEBA', '47', 1, NULL, false, 0)",
            [PERSONA, NEGOCIO, USUARIO, AVALUADOR, 9910000 + $h, $tipo, $fecha, $capital, $porcentaje]);
        $articulos = mt_rand(1, 5);
        for ($i = 1, $queda = $capital; $i <= $articulos; $i++) {
            $valor = $i === $articulos ? $queda : intdiv($queda, 2);
            $queda -= $valor;
            $pdo->exec("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES ($i, $id, 47, 'ARTICULO $i', 3, $valor, $valor, true)");
        }
        $decos = fn (): string => (string) $uno("SELECT string_agg(deco_valor::text, ',' ORDER BY deco_conse) FROM dipei.deco WHERE fk_compra = $id");
        $estado = fn (): array => $fila("SELECT compra_compra, compra_fechaco, compra_fecvenci, compra_feculpago, compra_valactual, compra_valorico, compra_valpro, fk_estado_compra FROM dipei.compra WHERE compra_id = $id");
        $caja = fn (): float => (float) $uno("SELECT sum(caja_ingreso) FROM dipei.caja WHERE caja_activa AND fk_compra = $id");

        // ---------------------------------------------------------------- la cuenta de papel
        $original = $capital;
        $pagados = 0;                      // meses pagados
        $interes = 0;                      // pesos de interés recibidos
        $abonado = 0;
        $diario = [$fecha => [$capital, $decos()]];
        $pasos = "h$h tipo $tipo $fecha $capital al $porcentaje%";
        $dia = $fecha;
        $ultimoAbono = null;
        for ($n = mt_rand(3, 14); $n > 0; $n--) {
            $dia = (new DateTimeImmutable($dia))->modify('+'.$azar([1, 7, 15, 28, 30, 31, 33, 45, 62]).' day')->format('Y-m-d');
            if ($azar([true, false, false])) {     // justo en un corte
                for ($k = 1; $corte($fecha, $k) < $dia; $k++);
                $dia = $corte($fecha, $k);
            }
            for ($debidos = 1; $corte($fecha, $debidos) < $dia; $debidos++);
            $debe = max(0, $debidos - $pagados);
            $operaciones++;
            $l = $fila("SELECT meses, valor_mes, debe FROM dipei.fn_compra_liquidacion($id, '$dia')");
            $comprobar('Meses transcurridos', "$pasos | $dia", (int) $l['meses'], $debidos);
            $comprobar('Valor del mes sobre el capital que queda', "$pasos | $dia", $l['valor_mes'], $capital * $porcentaje / 100, 0.01);
            $comprobar('Lo que debe', "$pasos | $dia", $l['debe'], $debe * $capital * $porcentaje / 100, max(0, $pagados) * 0.5 + 1);
            $i = $fila("SELECT meses_cobrar, interes FROM dipei.fn_abono_capital_interes($id, '$dia')");
            $comprobar('Meses que cobra el abono', "$pasos | $dia pagados $pagados", (int) $i['meses_cobrar'], $debe);
            if ((int) $i['meses_cobrar'] !== $debe) {
                break;
            }
            $antes = [$estado(), $decos(), $caja()];
            $accion = $azar(['abono', 'abono', 'abono', 'renovar', 'renovar', 'anular']);
            if ($accion === 'renovar' && $debe > 0) {
                $m = mt_rand(1, $debe);
                $valor = (int) round($capital * $porcentaje * $m / 100);
                $uno('SELECT dipei.fn_prorroga_nueva('.$id.', '.NEGOCIO.', '.USUARIO.", '$dia', $valor, $m)");
                $pagados += $m;
                $interes += $valor;
                $pasos .= " | $dia renueva $m";
            } elseif ($accion !== 'renovar') {
                $abono = min($azar([mt_rand(1, 30) * 10000, mt_rand(10000, 400000), intdiv($capital, 2), $capital - 10000]), $capital - 10000);
                if ($abono < 10000) {
                    continue;
                }
                $desde = $ultimoAbono;
                // El mes se cumple en el corte siguiente o al mes de calendario, lo que llegue primero (WCD-FIX-006)
                $puede = $desde === null || $dia >= min($corte($fecha, $desde + 1), $corte($corte($fecha, $desde), 1));
                $pdo->exec('SAVEPOINT abono');
                try {
                    $a = (int) $uno('SELECT dipei.fn_abono_capital_nuevo('.$id.', '.NEGOCIO.', '.USUARIO.", '$dia', $abono)");
                } catch (PDOException $e) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT abono');
                    $comprobar('Rechazo solo por el mes entre abonos', "$pasos | $dia abona $abono", $puede, false);
                    $comprobar('Un rechazo no deja nada a medias', "$pasos | $dia", [$estado(), $decos(), $caja()], $antes);

                    continue;
                }
                $comprobar('No acepta otro abono antes del mes', "$pasos | $dia abona $abono", $puede, true);
                $cobro = (int) round($capital * $porcentaje * $debe / 100);
                $comprobar('Entra a caja el interés y el abono', "$pasos | $dia abona $abono", $caja() - $antes[2], $cobro + $abono);
                if ($accion === 'anular') {
                    $uno("SELECT dipei.fn_abono_capital_anular($a, ".USUARIO.', '.NEGOCIO.", 'PRUEBA')");
                    $comprobar('Al anular salen de caja solo los pesos del abono', "$pasos | $dia", $caja() - $antes[2], $cobro);
                    $comprobar('Al anular vuelven capital y artículos', "$pasos | $dia", [(float) $estado()['compra_valactual'], $decos()], [(float) $capital, $antes[1]]);
                    $comprobar('Al anular no queda debiendo el mes que ya pagó', "$pasos | $dia", (int) $uno("SELECT meses_cobrar FROM dipei.fn_abono_capital_interes($id, '$dia')"), 0);
                    $pasos .= " | $dia abona $abono y anula";
                } else {
                    $capital -= $abono;
                    $abonado += $abono;
                    $ultimoAbono = max($debidos, 0);
                    $pasos .= " | $dia abona $abono";
                }
                $pagados += $debe;
                $interes += $cobro;
            }
            $c = $estado();
            $comprobar('Conserva número, fecha y sigue vigente', $pasos, [$c['compra_compra'], $c['compra_fechaco'], $c['fk_estado_compra']], [9910000 + $h, $fecha, 1]);
            $comprobar('Capital = inicial menos abonos', $pasos, [(float) $c['compra_valactual'], (float) $c['compra_valorico']], [(float) $capital, (float) $capital]);
            $comprobar('Los artículos suman el capital', $pasos, (float) $uno("SELECT sum(deco_valor) FROM dipei.deco WHERE fk_compra = $id"), (float) $capital);
            $comprobar('Ningún artículo queda negativo', $pasos, (int) $uno("SELECT count(*) FROM dipei.deco WHERE fk_compra = $id AND deco_valor < 0"), 0);
            $comprobar('Vencimiento según los meses pagados', $pasos, $c['compra_fecvenci'], $uno("SELECT dipei.fn_vencimiento('$fecha', ".(4 + $pagados).')'));
            $comprobar('La caja tiene el interés y los abonos', $pasos, $caja(), $interes + $abonado);
            if ($tipo === 1) {
                $comprobar('La factura lleva solo el interés', $pasos, (float) $uno("SELECT COALESCE(sum(factura_total), 0) FROM dipei.factura WHERE factura_estado AND factura_id IN (SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = $id AND prorroga_activa)"), (float) $interes);
            }
            $diario[$dia] = [$capital, $decos()];
        }

        // ---------------------------------------------------------------- mirar hacia atrás
        ksort($diario);
        foreach ($diario as $cuando => [$capitalDia, $decosDia]) {
            $comprobar('El pasado no cambia: capital y artículos de cada fecha', "$pasos | a $cuando", array_values($fila("SELECT
                COALESCE((SELECT capital_antes FROM dipei.abono_capital WHERE fk_compra = $id AND abono_activo AND abono_fecha > '$cuando' ORDER BY abono_capital_id LIMIT 1), (SELECT compra_valactual FROM dipei.compra WHERE compra_id = $id))::float AS capital,
                COALESCE((SELECT (SELECT string_agg((v ->> 'deco_valor')::numeric(16,2)::text, ',' ORDER BY d.deco_conse) FROM jsonb_array_elements(articulos_antes) v JOIN dipei.deco d ON d.deco_id = (v ->> 'deco_id')::integer)
                    FROM dipei.abono_capital WHERE fk_compra = $id AND abono_activo AND abono_fecha > '$cuando' ORDER BY abono_capital_id LIMIT 1), (SELECT string_agg(deco_valor::text, ',' ORDER BY deco_conse) FROM dipei.deco WHERE fk_compra = $id)) AS articulos")), [(float) $capitalDia, $decosDia]);
        }
        $comprobar('Capital inicial = capital de hoy más abonos', $pasos, (float) $uno("SELECT compra_valorico + COALESCE((SELECT sum(abono_valor) FROM dipei.abono_capital WHERE fk_compra = $id AND abono_activo), 0) FROM dipei.compra WHERE compra_id = $id"), (float) $original);

        // ---------------------------------------------------------------- terminar retirando
        if ($h % 2 === 0) {
            $dia = (new DateTimeImmutable($dia))->modify('+'.mt_rand(1, 70).' day')->format('Y-m-d');
            for ($debidos = 1; $corte($fecha, $debidos) < $dia; $debidos++);
            $debe = max(0, $debidos - $pagados);
            $l = $fila("SELECT debe FROM dipei.fn_compra_liquidacion($id, '$dia')");
            $sobre = (int) round((float) $l['debe']);
            $comprobar('La retroventa cobra los meses pendientes del capital que queda', "$pasos | retira $dia", $sobre, $debe * $capital * $porcentaje / 100, max(1, $pagados) * 0.5 + 1);
            $antes = $caja();
            $uno("SELECT dipei.fn_retiro_nuevo($id, ".NEGOCIO.', '.USUARIO.", '$dia', $capital, ".max(1, $debe).", $sobre, NULL, 0)");
            $comprobar('Retirar: a caja el capital que queda y el sobrecosto', "$pasos | retira $dia", $caja() - $antes, $capital + $sobre);
            $comprobar('Todo el capital prestado volvió', "$pasos | retira $dia", (float) $uno("SELECT sum(caja_vinicial) FROM dipei.caja WHERE caja_activa AND fk_compra = $id AND caja_ingreso > 0"), (float) $original);
        }
    }
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->prepare('SELECT setval(?::regclass, ?, ?::integer = 1)')->execute([$s['s'], $s['valor'], $s['usada']]);
    }
}
foreach ($fallas as $regla => $casos) {
    printf("FALLA  %s (%d)\n", $regla, count($casos));
    foreach (array_slice($casos, 0, 3) as $caso) {
        echo "         $caso\n";
    }
}
printf("\n%s: %d historias (semilla %d), %d operaciones, %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $historias, $semilla, $operaciones, $comprobadas, array_sum(array_map('count', $fallas)));
exit($fallas ? 1 : 0);
