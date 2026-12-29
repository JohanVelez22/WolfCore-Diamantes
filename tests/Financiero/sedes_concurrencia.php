<?php

/**
 * WCD-QA-021 · Dinero entre sucursales con varias personas a la vez.
 *
 * Varios procesos, cada uno con su conexión, pagan prórrogas en otras sucursales, entregan, reciben y anulan al mismo tiempo. Cada pago
 * debe quedar una vez, cada entrega y cada recepción debe aceptarse una sola vez, dos sucursales que se cruzan no se bloquean y el dinero
 * de todas las cajas, más lo que va en camino, debe ser igual a lo que pagaron los clientes.
 *
 * Guarda de verdad (sin eso no hay simultaneidad) y NO borra lo que crea: usar una copia desechable terminada en _prueba.
 *   PARIDAD_PG_DSN='pgsql:host=127.0.0.1;port=5432;dbname=e2e_prueba' php tests/Financiero/sedes_concurrencia.php
 */
const USUARIO = 101;
const PERSONA = 990304;
const SEDES = [13, 16, 22];

$env = [];
foreach (file(dirname(__DIR__, 2).'/.env.paridad', FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $linea, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$dsn = getenv('PARIDAD_PG_DSN') ?: '';
if (! preg_match('/dbname=[A-Za-z0-9_]+_prueba(;|$)/', $dsn)) {
    fwrite(STDERR, "Diga en PARIDAD_PG_DSN una copia desechable terminada en _prueba.\n");
    exit(2);
}
$pdo = new PDO($dsn, $env['PARIDAD_PG_USUARIO'] ?? '', $env['PARIDAD_PG_CLAVE'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET TIME ZONE 'America/Bogota'");

if (($argv[1] ?? '') === '--hijo') {
    echo "listo\n";
    fgets(STDIN); // la salida la da el proceso principal cuando todos están listos
    try {
        $pdo->beginTransaction();
        $r = null;
        foreach (json_decode($argv[2], true) as $sql) {
            $r = $pdo->query($sql)->fetchColumn();
        }
        $pdo->query('SELECT pg_sleep(0.2)');
        $pdo->commit();
        echo json_encode(['ok' => true, 'r' => $r]);
    } catch (PDOException $e) {
        echo json_encode(['ok' => false, 'r' => preg_match('/DL: ([^\r\n]+)/', $e->getMessage(), $m) ? $m[1] : 'ERROR '.$e->getMessage()]);
    }
    exit(0);
}

/**
 * @param  list<list<string>>  $tareas  sentencias de cada proceso
 * @return list<array{ok: bool, r: mixed}>
 */
function aLaVez(array $tareas): array
{
    $procesos = array_map(function (array $t): array {
        $p = proc_open([PHP_BINARY, __FILE__, '--hijo', json_encode($t)], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $tubos);

        return [$p, $tubos[1], $tubos[0]];
    }, $tareas);
    // Se espera a que todos estén conectados, tarden lo que tarden, y se les da la salida juntos.
    $listos = array_map(fn (array $x): bool => fgets($x[1]) === "listo\n", $procesos);
    if (in_array(false, $listos, true)) {
        fwrite(STDERR, "Un proceso no alcanzó a conectarse; sin todos no hay simultaneidad que probar.\n");
        exit(2);
    }
    foreach ($procesos as $x) {
        fwrite($x[2], "ya\n");
    }

    return array_map(function (array $x): array {
        $dice = (string) stream_get_contents($x[1]);
        proc_close($x[0]);

        return json_decode($dice, true) ?? ['ok' => false, 'r' => 'ERROR proceso '.$dice];
    }, $procesos);
}

$fallas = 0;
$verificar = function (string $nombre, mixed $obtenido, mixed $esperado) use (&$fallas): void {
    $cumple = $obtenido === $esperado;
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $cumple ? '' : '  (esperado '.json_encode($esperado).', obtenido '.json_encode($obtenido, JSON_UNESCAPED_UNICODE).')');
};
$uno = fn (string $sql): mixed => $pdo->query($sql)->fetchColumn();
$bien = fn (array $r): int => count(array_filter($r, fn ($x) => $x['ok']));
$sinErrores = fn (array $r): array => array_values(array_filter(array_column($r, 'r'), fn ($x) => str_starts_with((string) $x, 'ERROR')));
$caja = fn (): array => array_map(fn ($s) => (int) $uno("SELECT coalesce(sum(caja_ingreso - caja_egreso), 0) FROM dipei.caja WHERE caja_activa AND fk_negocio = $s"), SEDES);
$camino = fn (): int => (int) $uno("SELECT coalesce(sum(valor), 0) FROM dipei.traslado_sede WHERE estado = 'TRANSITO'");

$hoy = (string) $uno('SELECT current_date');
$pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES ('.PERSONA.", 66001, 'PARIDAD304', 'CLIENTE', 'DE PARIDAD', 'CALLE 304', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
/** Contrato de $1.000.000 al 10 % que debe un mes. */
$contrato = function (int $sede) use ($uno, $pdo): int {
    $avaluador = $uno("SELECT min(avaluador_id) FROM dipei.avaluador WHERE fk_negocio = $sede");
    if (! $avaluador) {
        $avaluador = $uno("INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
            VALUES ((SELECT max(avaluador_id) + 1 FROM dipei.avaluador), current_date, $sede, 'AVALUADOR PARIDAD', 'CALLE 1', '3000000000', true) RETURNING avaluador_id");
    }
    $numero = 1 + (int) $uno("SELECT greatest(10500000, max(compra_compra)) FROM dipei.compra WHERE fk_negocio = $sede AND compra_compra BETWEEN 10500000 AND 10599999");
    $id = (int) $uno('SELECT dipei.fn_compra_nueva('.PERSONA.", $sede, ".USUARIO.", $avaluador, $numero, 1, current_date - 20, 4, 1000000, 10, 'PRUEBA QA-021', '47', 1, NULL, false, 0)");
    $pdo->exec("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado) VALUES (1, $id, 47, 'ANILLO', 3, 1000000, 1000000, true)");

    return $id;
};
/** Lo que hace el programa al cobrar en otra sucursal. */
$pagar = fn (int $id, int $sede, int $cobra): array => [
    "SELECT dipei.fn_sedes_esperar($sede, $cobra)",
    "SELECT set_config('dipei.medio_pago', 'EFECTIVO', true)",
    "SELECT dipei.fn_prorroga_nueva($id, $sede, ".USUARIO.", '$hoy', 100000, 1)",
    "SELECT dipei.fn_prorroga_sede_nueva((SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = $id), $cobra, ".USUARIO.')',
];
$entregar = fn (array $ids, int $cobra): array => ['SELECT dipei.fn_traslado_sede_entregar(ARRAY['.implode(',', $ids)."], $cobra, ".USUARIO.", '$hoy', 'MENSAJERO PRUEBA', '')"];
$recibir = fn (int $t, int $sede): array => ["SELECT dipei.fn_traslado_sede_recibir($t, $sede, ".USUARIO.", '$hoy', (SELECT valor FROM dipei.traslado_sede WHERE traslado_sede_id = $t), '')"];

[$a, $b, $c] = SEDES;
$cruces = [[$a, $b], [$b, $a], [$a, $c], [$c, $a], [$b, $c], [$c, $b], [$a, $b], [$a, $b]];
$contratos = array_map(fn ($x) => $contrato($x[0]), $cruces);
$inicio = [$caja(), $camino()];

$r = aLaVez(array_map(fn ($x, $id) => $pagar($id, $x[0], $x[1]), $cruces, $contratos));
$cuentas = array_map(fn ($x) => (int) $x['r'], $r);
$verificar('ocho pagos a la vez, entre tres sucursales y en los dos sentidos: todos quedan', [$bien($r), $sinErrores($r)], [8, []]);
$verificar('  una renovación y una cuenta por contrato', $uno('SELECT count(*) || \'|\' || count(DISTINCT s.fk_compra) FROM dipei.prorroga_sede s JOIN dipei.prorroga p ON p.prorroga_id = s.fk_prorroga AND p.prorroga_activa WHERE s.fk_compra IN ('.implode(',', $contratos).')'), '8|8');
$verificar('  cada caja tiene lo que cobró', array_map(fn ($x, $y) => $x - $y, $caja(), $inicio[0]), [200000, 400000, 200000]);

$deAB = [$cuentas[0], $cuentas[6], $cuentas[7]];
$r = aLaVez(array_fill(0, 4, $entregar($deAB, $b)));
$traslado = (int) (array_values(array_filter($r, fn ($x) => $x['ok']))[0]['r'] ?? 0);
$verificar('cuatro personas entregan las mismas tres prórrogas: solo una entrega', [$bien($r), $sinErrores($r), $camino() - $inicio[1]], [1, [], 300000]);
$r = aLaVez(array_fill(0, 4, $recibir($traslado, $a)));
$verificar('cuatro personas confirman la recepción: solo una', [$bien($r), $sinErrores($r), $camino() - $inicio[1]], [1, [], 0]);
$verificar('  los $300.000 pasaron una vez a la sucursal del contrato', array_map(fn ($x, $y) => $x - $y, $caja(), $inicio[0]), [500000, 100000, 200000]);

$r = aLaVez([$entregar([$cuentas[1]], $a), $entregar([$cuentas[2]], $c), $entregar([$cuentas[3]], $a), $entregar([$cuentas[4]], $c)]);
$verificar('cuatro entregas cruzadas entre sucursales: ninguna bloquea a otra', [$bien($r), $sinErrores($r)], [4, []]);
$r = aLaVez([$recibir((int) $r[0]['r'], $b), $recibir((int) $r[1]['r'], $a), $recibir((int) $r[2]['r'], $c), $recibir((int) $r[3]['r'], $b)]);
$verificar('  y las cuatro recepciones cruzadas', [$bien($r), $sinErrores($r)], [4, []]);

$anular = ["SELECT dipei.fn_prorroga_factura_inactivar((SELECT p.fk_factura FROM dipei.prorroga p JOIN dipei.prorroga_sede s ON s.fk_prorroga = p.prorroga_id WHERE prorroga_sede_id = {$cuentas[5]}), ".USUARIO.", $c, 'PRUEBA QA-021')"];
$r = aLaVez([$anular, $entregar([$cuentas[5]], $b), $anular, $entregar([$cuentas[5]], $b)]);
$estado = $uno("SELECT estado FROM dipei.prorroga_sede WHERE prorroga_sede_id = {$cuentas[5]}");
$activa = (int) $uno("SELECT count(*) FROM dipei.prorroga p JOIN dipei.prorroga_sede s ON s.fk_prorroga = p.prorroga_id WHERE prorroga_sede_id = {$cuentas[5]} AND p.prorroga_activa");
$verificar("anular y entregar la misma prórroga a la vez: gana una sola ($estado)", [$bien($r), $sinErrores($r), [$estado, $activa] === ['ANULADA', 0] || [$estado, $activa] === ['TRANSITO', 1]], [1, [], true]);

// Anular a la vez pagos cruzados de las tres sucursales
$cruces = [[$a, $b], [$b, $a], [$b, $c], [$c, $b], [$a, $c], [$c, $a]];
$otros = array_map(fn ($x) => $contrato($x[0]), $cruces);
$prestado = array_sum($caja());
$r = aLaVez(array_map(fn ($x, $id) => $pagar($id, $x[0], $x[1]), $cruces, $otros));
$verificar('seis pagos cruzados más', [$bien($r), $sinErrores($r)], [6, []]);
$r = aLaVez(array_map(fn ($x, $id) => ["SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE fk_compra = $id AND prorroga_activa), ".USUARIO.", {$x[0]}, 'PRUEBA QA-021')"], $cruces, $otros));
$verificar('  anulados todos a la vez: ninguno se bloquea y el dinero sale una sola vez', [$bien($r), $sinErrores($r), array_sum($caja()) - $prestado], [6, [], 0]);
$inicio[0][0] -= 1000000 * count($otros);

$mueve = array_sum($caja()) - array_sum($inicio[0]) + $camino() - $inicio[1];
$verificar('todas las cajas más lo que va en camino: lo que pagaron los clientes', $mueve, 700000 + 100000 * $activa);
$verificar('ningún movimiento entre sucursales sin su pareja', (int) $uno('SELECT count(*) FROM (SELECT s.prorroga_sede_id FROM dipei.prorroga_sede s JOIN dipei.movimiento m ON m.movimiento_grupo_id = s.grupo AND m.movimiento_activo
    WHERE s.fk_compra IN ('.implode(',', $contratos).") AND s.estado IN ('ENTREGADA', 'ANULADA') GROUP BY 1 HAVING sum(m.movimiento_valor * m.movimiento_tipo) <> 0) x"), 0);

echo $fallas === 0 ? "\nTODO CUADRA\n" : "\n$fallas FALLA(S)\n";
exit($fallas === 0 ? 0 : 1);
