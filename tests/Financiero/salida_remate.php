<?php

/**
 * WCD-REQ-012 y WCD-QA-014 · Regla definitiva de dirección (28-dic-2026): renovar al menos un mes saca el contrato de remate en la misma
 * operación, queda debiendo lo que falta y con ese mismo número de meses hábiles. Los once casos de la matriz y los demás de la orden, sobre
 * las funciones reales de la base. El doble clic, el pago por banco y el mixto se prueban en el navegador.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba, con el usuario del programa; lee .env.paridad):
 *   php tests/Financiero/salida_remate.php
 */
const SEDE = 13;
const OTRA = 16;
const HOY = '2026-12-28';
const CAJERA = 102;
const DIRECCION = 101;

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

        return preg_match('/(?:DL|REMATE): ([^\r\n]+)/', $e->getMessage(), $m) ? $m[1] : $e->getMessage();
    }
};

$existe = $uno("SELECT to_regprocedure('dipei.fn_remate_confirmar(integer, integer, integer, date, integer[], character varying, character varying)') IS NOT NULL");
if (! $existe || (int) $uno("SELECT count(*) FROM dipei.remate_lote WHERE fk_negocio IN (?, ?) AND lote_estado = 'A'", [SEDE, OTRA]) > 0) {
    fwrite(STDERR, "Falta database/sql/2026-12_centro_remates.sql, o la copia tiene un remate abierto en las sedes de prueba.\n");
    exit(2);
}

if ((int) $uno('SELECT count(*) FROM dipei.remate_acta WHERE fk_negocio IN (?, ?) AND fecha > ?', [SEDE, OTRA, HOY]) > 0) {
    // Un acta posterior cambia qué pagos son «de este periodo» y daría fallas falsas; el usuario del programa no puede tocar las actas
    fwrite(STDERR, 'Hay actas posteriores a '.HOY.", dejadas por las pruebas de navegador. En la copia, como administrador de la base: UPDATE dipei.remate_acta SET fecha = '".HOY."' WHERE fecha > '".HOY."'\n");
    exit(2);
}

$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'")->fetchAll(PDO::FETCH_ASSOC);
$pdo->beginTransaction();
$pdo->exec("SET LOCAL diamond.usuario_id = '".DIRECCION."'"); // el programa lo pone en cada petición
try {
    $gerente = (int) $uno('SELECT min(usuario_id) FROM dipei.usuario WHERE NOT usuario_admin AND usuario_estado AND usuario_id NOT IN (?, ?)', [CAJERA, DIRECCION]);
    $pdo->exec("UPDATE dipei.usuario SET fk_perfil = (SELECT perfil_id FROM dipei.perfil WHERE perfil_nombre = 'CAJERO') WHERE usuario_id = ".CAJERA);
    $pdo->exec("UPDATE dipei.usuario SET fk_perfil = (SELECT perfil_id FROM dipei.perfil WHERE perfil_nombre = 'ADMINISTRADOR') WHERE usuario_id = $gerente");
    $persona = (int) $uno('SELECT max(persona_id) FROM dipei.persona');
    $avaluador = (int) $uno('SELECT max(fk_avaluador) FROM dipei.compra');
    $grupo = (int) $uno('SELECT min(subgrupo_id) FROM dipei.subgrupo WHERE fk_grupo IS NOT NULL');
    $siguiente = 99000000;

    /** Contrato sintético: fecha original, meses ya pagados y artículos de $100.000 cada uno. */
    $contrato = function (string $fecha, int $pagados = 0, int $articulos = 1, float $tasa = 0.05, int $sede = SEDE) use ($uno, $persona, $avaluador, $grupo, &$siguiente): int {
        $capital = 100000 * max($articulos, 1);
        $id = (int) $uno("INSERT INTO dipei.compra (fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_feculpago, compra_valorico, compra_valactual,
                compra_valpro, compra_valabon, compra_valsal, compra_obser, compra_fechaorig, compra_tipo, fk_tipo_compra, fk_estado_compra)
            VALUES (?, ?, ?, ?, ?, ?, ?, 4, dipei.fn_vencimiento(?::date, 4), ?, ?, ?, 0, 0, 0, 'PRUEBA REMATES', ?, 'C', 1, 1) RETURNING compra_id",
            [$sede, DIRECCION, $avaluador, $persona, ++$siguiente, $tasa, $fecha, $fecha, $fecha, $capital, $capital, $fecha]);
        for ($n = 1; $n <= $articulos; $n++) {
            $uno('INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_valsal, deco_valor_min_admin) VALUES (?, ?, ?, ?, 2, 100000, 100000, 100000, 100000) RETURNING deco_id', [$n, $id, $grupo, "ARTICULO DE PRUEBA $n"]);
        }
        if ($pagados > 0) {
            $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, ?, ?)', [$id, $sede, DIRECCION, HOY, $capital * $tasa * $pagados, $pagados]);
        }

        return $id;
    };
    $evaluar = fn (int $id, string $hoy = HOY, int $sede = SEDE): array => $fila('SELECT codigo, grupo, meses_sin_pagar AS meses, dias_sueltos AS dias, explicacion, siguiente_mes FROM dipei.fn_remate_evaluar(?, ?) WHERE compra_id = ?', [$sede, $hoy, $id]);
    $caso = fn (int $id, string $hoy = HOY, int $sede = SEDE): ?string => $evaluar($id, $hoy, $sede)['codigo'] ?? null;
    $lista = fn (array $ids): string => '{'.implode(',', $ids).'}';
    $aplazar = fn (array $ids, string $motivo, ?string $fecha, int $quien, string $nota = '', ?int $sucursal = null, string $hoy = HOY): array => $fila('SELECT count(*) FILTER (WHERE guardado) AS guardados, string_agg(mensaje, $$ | $$) AS mensaje
        FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?, ?, ?, ?, ?)', [$lista($ids), SEDE, $quien, $hoy, $motivo, $fecha, $nota, $sucursal]);
    $vigente = fn (int $id): array => $fila('SELECT aplazamiento_id AS id, estado, fecha_compromiso AS hasta, fk_usuario AS registro, fk_usuario_autoriza AS autorizo, texto, motivo FROM dipei.remate_aplazamiento WHERE fk_compra = ? ORDER BY aplazamiento_id DESC LIMIT 1', [$id]);
    $dinero = fn (int $id): array => $fila('SELECT c.compra_valorico, c.compra_valactual, c.compra_sobre, c.compra_valpro, c.compra_fecvenci, c.fk_estado_compra, (SELECT count(*) FROM dipei.caja) AS caja, (SELECT count(*) FROM dipei.retiro) AS retiros,
        (SELECT sum(deco_valor) FROM dipei.deco WHERE fk_compra = c.compra_id AND deco_estado) AS articulos FROM dipei.compra c WHERE c.compra_id = ?', [$id]);
    $huella = fn (): string => (string) $uno('SELECT dipei.fn_remate_huella(?, ?)', [SEDE, HOY]);
    $confirmar = 'SELECT dipei.fn_remate_confirmar(?, ?, ?, ?::date, ?::integer[], ?, ?)';

    $meses = fn (int $id, string $hoy = HOY, int $paga = 0): array => $fila('SELECT * FROM dipei.fn_contrato_meses(?, ?, ?)', [$id, $hoy, $paga]);
    $estado = fn (int $id): int => (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$id]);
    /** Paga con la función de siempre y devuelve el número de la renovación. */
    $pagar = function (int $id, int $cuantos, string $hoy = HOY, int $sede = SEDE) use ($uno): int {
        $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, (SELECT compra_valactual * compra_sobre * ? FROM dipei.compra WHERE compra_id = ?), ?)', [$id, $sede, DIRECCION, $hoy, $cuantos, $id, $cuantos]);

        return (int) $uno('SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = ?', [$id]);
    };
    $anular = 'SELECT dipei.fn_prorroga_factura_inactivar((SELECT fk_factura FROM dipei.prorroga WHERE prorroga_id = ?), ?, ?, ?)';
    $preparar = fn (): mixed => $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $historia = fn (int $id): array => array_column($pdo->query("SELECT movimiento FROM dipei.fn_contrato_remates($id)")->fetchAll(PDO::FETCH_ASSOC), 'movimiento');
    $capital = fn (int $id): array => $fila('SELECT compra_valorico, compra_valactual, compra_sobre, compra_fechaco, (SELECT sum(deco_valor) FROM dipei.deco WHERE fk_compra = compra_id AND deco_estado) AS articulos FROM dipei.compra WHERE compra_id = ?', [$id]);

    // ---------------------------------------------------------------- 1. los once casos de la matriz
    $matriz = [[4, 0, 4, null, 'REMATE'], [4, 1, 3, 3, 'DESBLOQUEADO'], [4, 2, 2, 2, 'DESBLOQUEADO'], [4, 3, 1, 1, 'DESBLOQUEADO'], [4, 4, 0, 0, 'AL_DIA'],
        [5, 0, 5, null, 'REMATE'], [5, 1, 4, 4, 'DESBLOQUEADO'], [5, 2, 3, 3, 'DESBLOQUEADO'], [5, 3, 2, 2, 'DESBLOQUEADO'], [5, 4, 1, 1, 'DESBLOQUEADO'], [5, 5, 0, 0, 'AL_DIA']];
    foreach ($matriz as $n => $m) {
        $matriz[$n][] = $contrato($m[0] === 4 ? '2026-08-28' : '2026-07-28', 0, 2);
    }
    $lote = (int) $preparar();
    foreach ($matriz as [$debia, $paga, $debe, $habiles, $queda, $id]) {
        $antes = $capital($id);
        $entro = $estado($id);
        $simula = $meses($id, HOY, $paga);
        if ($paga > 0) {
            $pagar($id, $paga);
        }
        $ahora = $meses($id);
        verificar("debía $debia, pagó $paga: debe $debe, hábiles ".($habiles ?? 'no aplica').", $queda",
            [$entro, $simula['debidos'], $ahora['pendientes'], $paga ? $simula['habiles'] : $ahora['habiles'], $paga ? $simula['estado_despues'] : $ahora['estado_antes'], $ahora['estado_antes'], $estado($id), $capital($id) === $antes],
            [8, $debia, $debe, $habiles, $queda, $queda, $paga ? 1 : 8, true]);
    }
    $id41 = $matriz[1][5];
    $id51 = $matriz[6][5];
    verificar('lo guardado es lo mismo que mostró la simulación', $fila('SELECT debidos, pagados, pendientes, habiles, habiles_hasta, sale, estado_antes, fk_lote FROM dipei.remate_renovacion WHERE fk_compra = ?', [$id51]),
        ['debidos' => 5, 'pagados' => 1, 'pendientes' => 4, 'habiles' => 4, 'habiles_hasta' => '2027-04-28', 'sale' => true, 'estado_antes' => 'REMATE', 'fk_lote' => $lote]);

    // ---------------------------------------------------------------- 2. ninguna lista lo vuelve a incluir
    verificar('el Centro lo muestra como renovado, con lo que queda debiendo', [$evaluar($id51)['grupo'], str_contains($evaluar($id51)['explicacion'], 'Queda debiendo 4 meses, con plazo hasta el 28/04/2027')], ['RENOVADO', true]);
    $preparar();
    verificar('al actualizar la lista de remates no vuelve a entrar ninguno de los que pagaron', array_unique(array_map(fn (array $m): int => $estado($m[5]), array_filter($matriz, fn (array $m): bool => $m[1] > 0))), [1 => 1]);
    $hoyReal = (string) $uno('SELECT current_date');
    $real = $contrato((string) $uno("SELECT (current_date - interval '4 months 5 days')::date"));
    $enVencidos = fn (int $id): int => (int) $uno('SELECT count(*) FROM dipei.compra WHERE compra_id = ? AND compra_id IN (SELECT v.compra FROM dipei.fn_compras_vencidas(?::date, ?, 1, 4, 0, 100, 4, ?::date, false) v)', [$id, $hoyReal, SEDE, $hoyReal]);
    $antes = $enVencidos($real);
    $pagar($real, 1, $hoyReal);
    $pdo->exec("UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id = $real");
    verificar('una pantalla vieja que intente ponerlo en remate no lo logra', $estado($real), 1);
    verificar('ni se puede retirar como vencido', str_contains($rechazo('SELECT dipei.fn_compra_vencida_retiro_manual(?, ?, ?, ?::date, 100000, 4, 20000)', [$real, SEDE, DIRECCION, $hoyReal]), 'renovó y salió de remate'));
    verificar('la lista vieja de vencidos dejó de mostrarlo', [$antes, $enVencidos($real)], [1, 0]);

    // ---------------------------------------------------------------- 3. cómo bajan los meses hábiles (WCD-REQ-014, pregunta 073 opción B)
    verificar('los hábiles bajan uno por mes: 4, 3, 2, 1 y 0', array_map(fn (string $f): int => (int) $meses($id51, $f)['habiles'], ['2026-12-28', '2027-01-28', '2027-02-28', '2027-03-28', '2027-04-28']), [4, 3, 2, 1, 0]);
    verificar('quien quedó debiendo uno no vuelve al mes siguiente: aún no debe cuatro', $evaluar($matriz[9][5], '2027-01-28')['grupo'] !== 'CANDIDATO');
    // [contrato, día en que paga un mes, último día por fuera, día en que vuelve a ser candidato]. Todos deben cinco meses y quedan con cuatro
    $fechas = ['el ejemplo de dirección: paga el 10 de junio y vuelve el 10 de octubre' => ['2026-01-10', '2026-06-10', '2026-10-09', '2026-10-10'],
        'el contrato es del 25 y paga el 10: el plazo termina el 25 (WCD-REQ-016)' => ['2026-01-25', '2026-06-10', '2026-10-24', '2026-10-25'],
        'el contrato es del 10 y paga el 25: no pierde días, termina el 10 siguiente' => ['2026-01-10', '2026-05-25', '2026-10-09', '2026-10-10'],
        'el contrato es del 31 y paga el 30 de junio: termina el 31 de octubre' => ['2026-01-31', '2026-06-30', '2026-10-30', '2026-10-31'],
        'paga un 31 y octubre no manda: vuelve el 30 de septiembre' => ['2025-12-31', '2026-05-31', '2026-09-29', '2026-09-30'],
        'paga el 29 de octubre: vuelve el 28 de febrero' => ['2026-05-29', '2026-10-29', '2027-02-27', '2027-02-28'],
        'paga el 30 de octubre: vuelve el 28 de febrero' => ['2026-05-30', '2026-10-30', '2027-02-27', '2027-02-28'],
        'paga el 31 de octubre en año bisiesto: vuelve el 29 de febrero' => ['2023-05-31', '2023-10-31', '2024-02-28', '2024-02-29'],
        'cruza el fin de año' => ['2026-06-10', '2026-11-10', '2027-03-09', '2027-03-10']];
    foreach ($fechas as $nombre => [$original, $dia, $vispera, $vuelve]) {
        $id = $contrato($original);
        $antes = $capital($id);
        $debia = $meses($id, $dia)['debidos'];
        $pago = $pagar($id, 1, $dia);
        $queda = $meses($id, $dia);
        verificar($nombre, [$debia, $queda['pendientes'], $queda['habiles'], $queda['habiles_hasta'], $meses($id, $vispera)['estado_antes'], $meses($id, $vispera)['habiles'], $meses($id, $vuelve)['estado_antes'], $meses($id, $vuelve)['habiles']],
            [5, 4, 4, $vuelve, 'DESBLOQUEADO', 1, 'CANDIDATO', 0]);
        $conserva = [$capital($id) === $antes, $uno('SELECT compra_fechaorig FROM dipei.compra WHERE compra_id = ?', [$id])];
        $uno($anular, [$pago, DIRECCION, SEDE, 'PRUEBA']);
        verificar('   conserva capital, tasa, artículos y día de referencia; si el pago se anula, vuelve a deber cinco', [...$conserva, $meses($id, $dia)['debidos'], $meses($id, $dia)['habiles'], $meses($id, $dia)['estado_antes']], [true, $original, 5, null, 'CANDIDATO']);
    }

    // ---------------------------------------------------------------- 4. varias renovaciones y otra sucursal
    $pagar($id51, 1);
    verificar('paga otro mes: tres pendientes y tres hábiles', array_slice($meses($id51), 2, 3), ['pendientes' => 3, 'habiles' => 3, 'habiles_hasta' => '2027-03-28']);
    $pagar($id51, 3);
    verificar('y paga los tres: al día', [$meses($id51)['pendientes'], $meses($id51)['estado_antes']], [0, 'AL_DIA']);
    $viaja = $contrato('2026-07-28');
    $preparar();
    $enRemate = $estado($viaja);
    $cobro = $pagar($viaja, 1);
    $uno('SELECT dipei.fn_prorroga_sede_nueva(?, ?, ?)', [$cobro, OTRA, DIRECCION]);
    $sede = fn (int $id): ?string => $uno('SELECT dipei.fn_sede_nombre(?)', [$id]);
    verificar('paga en otra sucursal: sale en su sede con 4 y 4, y el dinero queda por conciliar', [$enRemate, $estado($viaja), $meses($viaja)['pendientes'], $meses($viaja)['habiles'], $caso($viaja), $uno('SELECT estado FROM dipei.prorroga_sede WHERE fk_prorroga = ?', [$cobro])], [8, 1, 4, 4, 'PAGO_OTRA_SEDE', 'PENDIENTE']);
    verificar('la historia dice en qué sucursal se pagó', $uno("SELECT sede FROM dipei.fn_contrato_remates(?) WHERE movimiento = 'SALIDA'", [$viaja]), $sede(OTRA));

    // ---------------------------------------------------------------- 5. la gerente está preparando el remate
    $paga = $contrato('2026-08-10');
    $no = $contrato('2026-08-11');
    $preparar();
    $huellaVieja = $huella();
    $pagar($paga, 1);
    verificar('si alguien paga mientras se prepara, la confirmación se detiene', $rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista([$paga, $no]), $huellaVieja, 'Autorizado por dirección']) !== '');
    verificar('y no se remata aunque se insista', [$rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista([$paga, $no]), $huella(), 'Autorizado por dirección']) !== '', $estado($paga), $estado($no)], [true, 1, 8]);

    // ---------------------------------------------------------------- 6. pagos que no pasan
    $falla = $contrato('2026-07-28');
    $preparar();
    $antes = $dinero($falla);
    $renovar = 'SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, ?, ?)';
    verificar('un pago incompleto se rechaza y sigue en remate, sin rastro', [$rechazo($renovar, [$falla, SEDE, DIRECCION, HOY, 3000, 1]) !== '', $dinero($falla), $meses($falla)['habiles']], [true, $antes, null]);
    $pdo->exec('SAVEPOINT corte');
    $pagar($falla, 1);
    $pdo->exec('ROLLBACK TO SAVEPOINT corte');
    verificar('si se cae la conexión antes de guardar, tampoco queda nada', [$dinero($falla), $historia($falla)], [$antes, ['ENTRADA']]);
    $pagar($falla, 5);
    verificar('pagado todo, repetir el pago se rechaza: no se cobra dos veces', [$rechazo($renovar, [$falla, SEDE, DIRECCION, HOY, 25000, 5]) !== '', (int) $uno('SELECT count(*) FROM dipei.prorroga WHERE fk_compra = ? AND prorroga_activa', [$falla])], [true, 1]);

    // ---------------------------------------------------------------- 7. anular la renovación
    $arrepiente = $contrato('2026-07-28');
    $preparar();
    $antes = array_diff_key($dinero($arrepiente), ['caja' => 1]);
    $primera = $pagar($arrepiente, 1);
    $caja = (int) $uno('SELECT fk_caja FROM dipei.prorroga WHERE prorroga_id = ?', [$primera]);
    $segunda = $pagar($arrepiente, 2);
    verificar('no se anula la primera mientras exista la segunda', str_contains($rechazo($anular, [$primera, DIRECCION, SEDE, 'PRUEBA']), 'Anule primero la más nueva'));
    $uno($anular, [$segunda, DIRECCION, SEDE, 'PRUEBA']);
    verificar('se anula la segunda: vuelve a 4 pendientes y 4 hábiles, y sigue por fuera', [$meses($arrepiente)['pendientes'], $meses($arrepiente)['habiles'], $estado($arrepiente)], [4, 4, 1]);
    $uno($anular, [$primera, DIRECCION, SEDE, 'PRUEBA']);
    verificar('se anula la primera con el remate abierto: vuelve a remate con sus 5 meses, su vencimiento y su caja en cero', [array_diff_key($dinero($arrepiente), ['caja' => 1]), $meses($arrepiente)['pendientes'], $evaluar($arrepiente)['grupo'], $uno('SELECT caja_activa FROM dipei.caja WHERE caja_id = ?', [$caja])], [$antes, 5, 'CANDIDATO', false]);
    verificar('la historia conserva todo, también lo anulado', array_count_values($historia($arrepiente)), ['RENOVACION' => 1, 'SALIDA' => 1, 'ENTRADA' => 2]);
    verificar('anular dos veces no hace nada', (int) $uno($anular, [$primera, DIRECCION, SEDE, 'PRUEBA']), -998);
    $tarde = $contrato('2026-07-28');
    $preparar();
    $pago = $pagar($tarde, 1);
    $uno('SELECT dipei.fn_remate_cancelar(?, ?, ?)', [$lote, SEDE, $gerente]);
    $uno($anular, [$pago, DIRECCION, SEDE, 'PRUEBA']);
    verificar('si ese remate ya se cerró, no vuelve solo: queda como candidato', [$estado($tarde), $evaluar($tarde)['grupo'], $meses($tarde)['habiles']], [1, 'CANDIDATO', null]);
    $pagar($tarde, 1);
    verificar('un día antes de acabarse los hábiles sigue por fuera; ese día vuelve a consideración', [$caso($tarde, '2027-04-27'), $evaluar($tarde, '2027-04-28')['grupo'], $meses($tarde, '2027-04-28')['estado_antes']], ['RENOVADO', 'CANDIDATO', 'CANDIDATO']);
    $retirado = $contrato('2026-08-28');
    $pago = $pagar($retirado, 4);
    $pdo->exec("UPDATE dipei.retiro SET fk_compra = $retirado WHERE retiro_id = (SELECT max(retiro_id) FROM dipei.retiro WHERE retiro_estado)");
    verificar('con el contrato ya retirado, no se anula la renovación', str_contains($rechazo($anular, [$pago, DIRECCION, SEDE, 'PRUEBA']), 'Anule primero ese retiro'));

    // ---------------------------------------------------------------- 8. fechas difíciles y otros
    $fin = $contrato('2026-08-31');
    verificar('día 31: el 28 de febrero debe seis; paga dos y queda con cuatro hasta el 30 de junio, su corte de ese mes', [$meses($fin, '2027-02-28')['debidos'], $meses($fin, '2027-02-28', 2)['habiles'], $meses($fin, '2027-02-28', 2)['habiles_hasta']], [6, 4, '2027-06-30']);
    $bisiesto = $contrato('2027-10-31');
    verificar('bisiesto: del 31 de octubre, el 29 de febrero debe cuatro', [$meses($bisiesto, '2028-02-28')['estado_antes'], $meses($bisiesto, '2028-02-29')['debidos'], $meses($bisiesto, '2028-02-29', 1)['sale_remate']], ['VIGENTE', 4, true]);
    $corriente = $contrato('2026-10-28');
    $pagar($corriente, 1);
    verificar('una renovación corriente no crea meses hábiles', [$meses($corriente)['habiles'], $meses($corriente)['estado_antes'], $historia($corriente)], [null, 'VIGENTE', ['RENOVACION']]);
    $aplazado = $contrato('2026-08-15');
    $aplazar([$aplazado], 'AP13', '2027-01-15', $gerente);
    $era = $meses($aplazado)['estado_antes'];
    $pagar($aplazado, 1);
    verificar('un contrato aplazado que paga queda desbloqueado y su aplazamiento se cierra', [$era, $meses($aplazado)['estado_antes'], $vigente($aplazado)['estado'] !== 'VIGENTE'], ['APLAZADO', 'DESBLOQUEADO', true]);
    verificar('nunca hay meses negativos', (int) $uno('SELECT count(*) FROM dipei.remate_renovacion WHERE pendientes < 0 OR habiles < 0 OR (habiles IS NOT NULL AND habiles <> pendientes)'), 0);
    verificar('el programa puede leer la foto pero no cambiarla', str_contains($rechazo('UPDATE dipei.remate_renovacion SET habiles = 9'), 'permission denied'));
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->prepare('SELECT setval(?::regclass, ?, ?::integer = 1)')->execute([$s['s'], $s['valor'], $s['usada']]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
