<?php

/**
 * WCD-QA-001 · Integridad financiera con concurrencia real (auditoría 2026-12-22, prioridad 3).
 *
 * Lanza varios procesos PHP a la vez contra las funciones de dinero de la base (dipei.fn_*, ADR-002), cada uno con
 * su propia conexión, y revisa que no queden contratos repetidos, consecutivos repetidos o con saltos, facturas sin
 * prórroga ni valores que no cuadren. Solo usa datos sintéticos (cliente 990301, contratos 990500 a 990504) y borra todo lo
 * que escribe al terminar, igual que la paridad de Renovaciones.
 *
 * Uso (solo contra una copia cuyo nombre termine en _prueba; lee .env.paridad):
 *   php tests/Financiero/integridad_concurrencia.php
 * Sale con código 1 si alguna comprobación falla.
 */
const NEGOCIO = 13;
const USUARIO = 101;
const PERSONA = 990301;
const AVALUADOR = 990001;
const HIJOS = 4;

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

function conectar(string $dsn, array $env): PDO
{
    $pdo = new PDO($dsn, (string) ($env['PARIDAD_PG_USUARIO'] ?? ''), (string) ($env['PARIDAD_PG_CLAVE'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("SET TIME ZONE 'America/Bogota'");

    return $pdo;
}

// Proceso hijo: avisa que está listo, espera la salida, abre su transacción, llama la función, retiene un momento y confirma.
if (($argv[1] ?? '') === '--hijo') {
    [, , $sql] = $argv;
    $pdo = conectar($dsn, $env);
    echo "listo\n";
    fgets(STDIN);
    try {
        $pdo->beginTransaction();
        $r = $pdo->query($sql)->fetchColumn();
        $pdo->query('SELECT pg_sleep(0.3)');
        $pdo->commit();
        echo json_encode(['ok' => true, 'r' => $r]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['ok' => false, 'estado' => $e->getCode(), 'error' => mb_substr($e->getMessage(), 0, 160)]);
    }
    exit(0);
}

/** @return list<array{ok: bool, r?: mixed, estado?: string, error?: string}> */
function enParalelo(string $sql, int $n): array
{
    $procesos = [];
    for ($i = 0; $i < $n; $i++) {
        $p = proc_open([PHP_BINARY, __FILE__, '--hijo', $sql], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubos);
        $procesos[] = [$p, $tubos];
    }
    // Se espera a que todos estén conectados, tarden lo que tarden, y se les da la salida juntos.
    foreach ($procesos as [, $tubos]) {
        if (fgets($tubos[1]) !== "listo\n") {
            fwrite(STDERR, "Un proceso no alcanzó a conectarse; sin todos no hay simultaneidad que probar.\n");
            exit(2);
        }
    }
    foreach ($procesos as [, $tubos]) {
        fwrite($tubos[0], "ya\n");
    }
    $resultados = [];
    foreach ($procesos as [$p, $tubos]) {
        $salidaHijo = stream_get_contents($tubos[1]);
        $error = stream_get_contents($tubos[2]);
        proc_close($p);
        $resultados[] = json_decode((string) $salidaHijo, true) ?? ['ok' => false, 'estado' => 'proceso', 'error' => trim($error)];
    }

    return $resultados;
}

$fallas = 0;
function verificar(string $nombre, bool $cumple, string $detalle = ''): void
{
    global $fallas;
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $detalle !== '' ? "  ($detalle)" : '');
}

$pdo = conectar($dsn, $env);
$hoy = (string) $pdo->query('SELECT current_date')->fetchColumn(); // fecha de Colombia, la misma con que escriben las funciones
$limpiar = function () use ($pdo, $hoy): void {
    $pdo->beginTransaction(); // todo o nada: una limpieza que falla no deja nada a medias
    foreach ([
        'DELETE FROM dipei.factura_detalle WHERE fk_compra BETWEEN 990500 AND 990504',
        'UPDATE dipei.prorroga SET fk_caja = NULL, fk_factura = NULL WHERE fk_compra BETWEEN 990500 AND 990504',
        'DELETE FROM dipei.factura WHERE fk_persona = '.PERSONA." AND factura_fecha = '$hoy' AND NOT EXISTS (SELECT 1 FROM dipei.factura_detalle d WHERE d.fk_factura = factura_id)",
        'DELETE FROM dipei.prorroga WHERE fk_compra BETWEEN 990500 AND 990504',
        'DELETE FROM dipei.historico WHERE compra_id BETWEEN 990500 AND 990504',
        'DELETE FROM dipei.deco WHERE fk_compra BETWEEN 990500 AND 990504',
        'UPDATE dipei.compra SET fk_caja = NULL WHERE compra_id BETWEEN 990500 AND 990504',
        'DELETE FROM dipei.caja WHERE fk_compra BETWEEN 990500 AND 990504',
        'DELETE FROM dipei.compra WHERE compra_id BETWEEN 990500 AND 990504',
        "SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))",
        "SELECT setval('dipei.caja_caja_id_seq', (SELECT max(caja_id) FROM dipei.caja))",
        "SELECT setval('dipei.deco_deco_id_seq', (SELECT max(deco_id) FROM dipei.deco))",
        "SELECT setval('dipei.prorrogas_prorroga_id_seq', (SELECT max(prorroga_id) FROM dipei.prorroga))",
        "SELECT setval('dipei.factura_factura_id_seq', (SELECT max(factura_id) FROM dipei.factura))",
        "SELECT setval('dipei.detalle_factura_detalle_factura_id_seq', (SELECT max(factura_detalle_id) FROM dipei.factura_detalle))",
        "SELECT setval('dipei.historico_historico_id_seq', (SELECT max(historico_id) FROM dipei.historico))",
    ] as $sql) {
        $pdo->exec($sql);
    }
    $pdo->commit();
};
$contrato = fn (int $numero, string $valor = '1000000') => 'SELECT dipei.fn_compra_nueva('.PERSONA.', '.NEGOCIO.', '.USUARIO.', '.AVALUADOR
    .", $numero, 1, '2026-09-01', 4, $valor, 10, 'PARIDAD INTEGRIDAD', '47', 1, NULL, false, 0)";
$uno = fn (string $sql) => $pdo->query($sql)->fetchColumn();

// WCD-QA-025: no toca datos que no creó. Antes borraba desde el 990500 en adelante, también lo de otros recorridos.
$previos = (int) $uno('SELECT (SELECT count(*) FROM dipei.compra WHERE compra_id BETWEEN 990500 AND 990504)
    + (SELECT count(*) FROM dipei.factura WHERE fk_persona = '.PERSONA." AND factura_fecha = '$hoy')");
if ($previos > 0) {
    fwrite(STDERR, "Hay $previos registro(s) anteriores en el rango reservado (contratos 990500 a 990504 o facturas de hoy del cliente ".PERSONA."). No se tocó nada: use una copia limpia.\n");
    exit(2);
}
// El cliente y el avaluador ficticios quedan en la copia: antes solo existían si otra prueba los había creado
$pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
    VALUES ('.PERSONA.", 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
$pdo->exec('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
    VALUES ('.AVALUADOR.", '2026-01-01', ".NEGOCIO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
$pdo->exec("SELECT setval('dipei.compra_compra_id_seq', 990500, false)");
try {
    // 1. Mismo número de contrato desde 4 cajas a la vez. La base da turno (fn_consecutivo_esperar) y, si el número
    // ya se usó, toma el siguiente libre: no debe haber repetidos ni saltos, y cada contrato saca su préstamo una vez.
    $r = enParalelo($contrato(9907771), HIJOS);
    $ok = count(array_filter($r, fn ($x) => $x['ok']));
    verificar('contratos en paralelo con el mismo número: todos se registran', $ok === HIJOS, "registrados $ok; ".json_encode(array_column($r, 'error')));
    $filas = $pdo->query('SELECT k.compra_id, k.compra_compra, count(c.caja_id) AS cajas, sum(c.caja_egreso) AS egreso
        FROM dipei.compra k LEFT JOIN dipei.caja c ON c.fk_compra = k.compra_id
        WHERE k.compra_id BETWEEN 990500 AND 990504 GROUP BY k.compra_id, k.compra_compra ORDER BY k.compra_compra')->fetchAll(PDO::FETCH_ASSOC);
    $numeros = array_map('intval', array_column($filas, 'compra_compra'));
    verificar('contratos en paralelo: números únicos y seguidos (sin repetir ni saltar)', $numeros === range(9907771, 9907770 + $ok), json_encode($numeros));
    $malos = array_filter($filas, fn ($f) => (int) $f['cajas'] !== 1 || $f['egreso'] !== '1000000.00');
    verificar('contratos en paralelo: cada préstamo sale de caja una sola vez y por el valor exacto', $malos === [], json_encode(array_values($malos)));
    $idCompra = (int) $filas[0]['compra_id'];

    // 3. Atomicidad: si la operación de la aplicación falla después de renovar, no queda nada.
    $antes = (int) $uno("SELECT count(*) FROM dipei.prorroga WHERE fk_compra = $idCompra");
    $pdo->beginTransaction();
    $pdo->query("SELECT dipei.fn_prorroga_nueva($idCompra, ".NEGOCIO.', '.USUARIO.', current_date, 100000, 1, 0, 0, NULL, NULL)');
    $pdo->rollBack();
    verificar('reverso de la transacción: la renovación no queda', (int) $uno("SELECT count(*) FROM dipei.prorroga WHERE fk_compra = $idCompra") === $antes);

    // 4. Valor que no corresponde a la liquidación: la función lo rechaza y no escribe nada.
    $antesCaja = (int) $uno("SELECT count(*) FROM dipei.caja WHERE fk_compra = $idCompra");
    try {
        $pdo->query("SELECT dipei.fn_prorroga_nueva($idCompra, ".NEGOCIO.', '.USUARIO.', current_date, 1, 1, 0, 0, NULL, NULL)');
        verificar('renovación con valor que no cuadra: se rechaza', false, 'la función la aceptó');
    } catch (PDOException $e) {
        verificar('renovación con valor que no cuadra: se rechaza', true, mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 120));
    }
    verificar('renovación rechazada: no deja caja', (int) $uno("SELECT count(*) FROM dipei.caja WHERE fk_compra = $idCompra") === $antesCaja);

    // 2. Cuatro renovaciones de un mes del mismo contrato a la vez: consecutivos únicos y seguidos, factura por cada una.
    $antesRenovacion = (int) $uno('SELECT COALESCE(max(prorroga_numero), 0) FROM dipei.prorroga WHERE fk_nego = '.NEGOCIO.' AND fk_tipo_compra = 1');
    $r = enParalelo("SELECT dipei.fn_prorroga_nueva($idCompra, ".NEGOCIO.', '.USUARIO.', current_date, 100000, 1, 0, 0, NULL, NULL)', HIJOS);
    $ok = count(array_filter($r, fn ($x) => $x['ok']));
    verificar('renovaciones en paralelo: todas se registran', $ok === HIJOS, "registradas $ok; ".json_encode(array_column($r, 'error')));
    $p = $pdo->query("SELECT p.prorroga_numero, f.factura_factura, f.fk_resolucion, p.prorroga_valor, c.caja_ingreso
        FROM dipei.prorroga p LEFT JOIN dipei.factura f ON f.factura_id = p.fk_factura LEFT JOIN dipei.caja c ON c.caja_id = p.fk_caja
        WHERE p.fk_compra = $idCompra ORDER BY p.prorroga_numero")->fetchAll(PDO::FETCH_ASSOC);
    $numeros = array_map('intval', array_column($p, 'prorroga_numero'));
    $facturas = array_map('intval', array_column($p, 'factura_factura'));
    verificar('renovaciones en paralelo: números de renovación únicos y sin saltos', $numeros === range($antesRenovacion + 1, $antesRenovacion + $ok), json_encode($numeros));
    sort($facturas);
    verificar('renovaciones en paralelo: una factura por renovación, sin repetir ni saltar',
        count($facturas) === $ok && ($ok === 0 || $facturas === range($facturas[0], $facturas[0] + $ok - 1)), json_encode($facturas));
    $suma = array_sum(array_map('floatval', array_column($p, 'prorroga_valor')));
    $ingresos = array_sum(array_map('floatval', array_column($p, 'caja_ingreso')));
    verificar('renovaciones en paralelo: lo cobrado = lo que entra a caja', abs($suma - 100000 * $ok) < 0.001 && abs($ingresos - $suma) < 0.001, "prórrogas $suma, caja $ingresos");

    // 5. Centavos: el préstamo con fracción se guarda con 2 decimales (se informa el redondeo de la base, no se inventa regla).
    $idFraccion = (int) $uno($contrato(9907791, '1000000.555'));
    $guardado = (string) $uno("SELECT compra_valorico FROM dipei.compra WHERE compra_id = $idFraccion");
    $cajaFraccion = (string) $uno("SELECT caja_egreso FROM dipei.caja WHERE fk_compra = $idFraccion");
    verificar('centavos: contrato y caja guardan el mismo valor', $guardado === $cajaFraccion, "contrato $guardado, caja $cajaFraccion");
    echo "INFO   centavos: \$1.000.000,555 queda como $guardado (redondeo de la columna numeric de la base)\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $limpiar();
    $restos = (int) $uno('SELECT (SELECT count(*) FROM dipei.compra WHERE compra_id BETWEEN 990500 AND 990504) + (SELECT count(*) FROM dipei.caja WHERE fk_compra BETWEEN 990500 AND 990504)
        + (SELECT count(*) FROM dipei.prorroga WHERE fk_compra BETWEEN 990500 AND 990504)
        + (SELECT count(*) FROM dipei.factura WHERE fk_persona = '.PERSONA." AND factura_fecha = '$hoy')");
    verificar('limpieza: no quedan datos sintéticos', $restos === 0, "restos $restos");
}

echo $fallas === 0 ? "\nTODO CUADRA\n" : "\n$fallas FALLA(S)\n";
exit($fallas === 0 ? 0 : 1);
