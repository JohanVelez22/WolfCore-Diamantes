<?php

/**
 * WCD-REQ-011 y WCD-QA-012 · Centro de Remates: las reglas definitivas de dirección (28-dic-2026) sobre las funciones reales de la base.
 *
 * El número entre corchetes es el caso de la lista de 65 de la orden. Los que dependen del navegador, de dos conexiones a la vez o de un
 * archivo (18, 19, 20, 26, 27, 38 y 39) están en tests/Interfaz/centro_remates.cjs.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con todas las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/remates.php
 * Se corre con el usuario del programa (el de rol_aplicacion.sql), no con el administrador: así también comprueba sus permisos.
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

    // ---------------------------------------------------------------- 1. meses de calendario
    verificar('[41] tres meses: todavía no', $evaluar($contrato('2026-09-28'))['grupo'], 'VIGENTE');
    verificar('[42] tres meses y 29 días: todavía no', $evaluar($contrato('2026-08-29'))['grupo'], 'VIGENTE');
    verificar('[43] cumple cuatro meses ese día: disponible', array_slice($evaluar($cuatro = $contrato('2026-08-28')), 0, 4), ['codigo' => 'DISPONIBLE', 'grupo' => 'CANDIDATO', 'meses' => 4, 'dias' => 0]);
    verificar('[4] entre cuatro y cinco: en consideración', $caso($entre = $contrato('2026-08-10')), 'EN_CONSIDERACION');
    verificar('[45] cinco meses: atención prioritaria', $caso($cinco = $contrato('2026-07-28')), 'PRIORITARIO');
    verificar('[47] más de cinco sin autorización: caso especial', $caso($siete = $contrato('2026-05-10')), 'ESPECIAL');
    $delTreintaYUno = $contrato('2026-10-31');
    verificar('[16] del 31 de octubre, los cuatro meses se cumplen el 28 de febrero', [$evaluar($delTreintaYUno, '2027-02-27')['meses'], $evaluar($delTreintaYUno, '2027-02-28')['meses'], $evaluar($delTreintaYUno, '2027-02-28')['siguiente_mes']], [3, 4, '2027-03-31']);
    $bisiesto = $contrato('2027-10-31');
    verificar('[17] y en año bisiesto, el 29', [$evaluar($bisiesto, '2028-02-28')['meses'], $evaluar($bisiesto, '2028-02-29')['meses']], [3, 4]);
    $malos = 0;
    foreach ($pdo->query("SELECT f::date AS f, (f + interval '4 months')::date AS cumple FROM generate_series(date '2026-01-01', date '2028-12-31', '1 day') f") as $r) {
        $d = new DateTimeImmutable($r['f']);
        $mes = $d->modify('first day of this month')->modify('+4 month');
        $malos += $r['cumple'] !== $mes->format('Y-m-').sprintf('%02d', min((int) $d->format('d'), (int) $mes->format('t')));
    }
    verificar('cuatro meses de calendario, no 120 días, en 1.096 fechas', $malos, 0);

    // ---------------------------------------------------------------- 2. lo que no se remata
    verificar('[1] vigente', $caso($contrato('2026-12-01')), 'VIGENTE');
    verificar('[2] [3] renovó tres meses: el plazo corre tres meses', [$caso($renovado = $contrato('2026-06-28', 3)), $evaluar($renovado)['meses']], ['RENOVADO', 3]);
    verificar('una renovación no reinicia los cuatro meses (respuesta 072)', $evaluar($contrato('2026-06-28', 1))['meses'], 5);
    $otraSede = $contrato('2026-07-10');
    $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, 15000, 3)', [$otraSede, SEDE, DIRECCION, HOY]);
    $prorroga = (int) $uno('SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = ?', [$otraSede]);
    $uno('SELECT dipei.fn_prorroga_sede_nueva(?, ?, ?)', [$prorroga, OTRA, DIRECCION]);
    verificar('[8] [33] pagó en otra sucursal y el dinero no ha llegado: protegido', [$caso($otraSede), $uno('SELECT estado FROM dipei.prorroga_sede WHERE fk_prorroga = ?', [$prorroga])], ['PAGO_OTRA_SEDE', 'PENDIENTE']);
    $traslado = (int) $uno("SELECT dipei.fn_traslado_sede_entregar(ARRAY[(SELECT prorroga_sede_id FROM dipei.prorroga_sede WHERE fk_prorroga = $prorroga)], ?, ?, ?::date, 'MENSAJERO PRUEBA', '')", [OTRA, DIRECCION, HOY]);
    $uno("SELECT dipei.fn_traslado_sede_recibir($traslado, ?, ?, ?::date, 15000, '')", [SEDE, DIRECCION, HOY]);
    verificar('[7] y cuando llega, también', $caso($otraSede), 'PAGO_OTRA_SEDE');
    $cancelado = $contrato('2026-05-28');
    $pdo->exec("UPDATE dipei.compra SET fk_estado_compra = 2 WHERE compra_id = $cancelado");
    verificar('[9] cancelado: no aparece', $caso($cancelado), null);
    $malo = $contrato('2026-07-28', 0, 0);
    verificar('[34] sin artículos: por revisar, no se remata', $evaluar($malo)['grupo'], 'REVISAR');
    $abonado = $contrato('2026-08-10');
    $pdo->exec("UPDATE dipei.compra SET compra_valactual = 90000 WHERE compra_id = $abonado");
    verificar('[15] capital distinto sin abono registrado: por revisar', $caso($abonado), 'INCONSISTENTE');
    $pdo->exec("UPDATE dipei.compra SET compra_valactual = 100000 WHERE compra_id = $abonado");

    // Abono con meses pagados por adelantado: lo pagado de más se conserva en pesos y puede cubrir parte de un mes (WCD-FIX-061)
    $adelantado = $contrato('2026-07-10', 8);
    $uno('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?::date, 30000)', [$adelantado, SEDE, DIRECCION, HOY]);
    $r = $evaluar($adelantado);
    verificar('abono con meses adelantados: cuenta como renovado, no «por revisar»', [$r['codigo'], $r['meses'] <= 0], ['RENOVADO', true]);

    // ---------------------------------------------------------------- 3. aplazar
    $lote = (int) $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    verificar('la cajera prepara el listado y los candidatos entran', [$lote > 0, (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$cuatro])], [true, 8]);
    verificar('no se prepara con una fecha futura', str_contains($rechazo('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [OTRA, CAJERA, HOY, '2026-12-29']), 'solo se puede consultar'));
    $antes = $dinero($entre);
    verificar('[49] la cajera registra: queda por autorizar', [(int) $aplazar([$entre], 'AP06', '2026-12-30', CAJERA)['guardados'], $caso($entre), $vigente($entre)['estado'], $vigente($entre)['autorizo']], [1, 'POR_AUTORIZAR', 'PROPUESTO', null]);
    verificar('[23] la cajera no se autoriza a sí misma', str_contains($rechazo('SELECT dipei.fn_remate_autorizar(?::integer[], ?, ?, true, NULL)', [$lista([$vigente($entre)['id']]), SEDE, CAJERA]), 'solo la gerencia'));
    $uno('SELECT dipei.fn_remate_autorizar(?::integer[], ?, ?, true, NULL)', [$lista([$vigente($entre)['id']]), SEDE, $gerente]);
    verificar('[48] [5] la gerencia lo aprueba y queda quién registró y quién autorizó', [$caso($entre), $vigente($entre)['registro'], $vigente($entre)['autorizo']], ['APLAZADO', CAJERA, $gerente]);
    verificar('[31] [58] aplazar no cambia capital, tasa, pagos, vencimiento, caja, retiros ni artículos', $dinero($entre), $antes);
    verificar('la cajera no cambia lo que la gerencia ya autorizó', (int) $aplazar([$entre], 'AP11', '2026-12-31', CAJERA)['guardados'], 0);
    verificar('[6] pasa la fecha sin pagar: promesa vencida', $caso($entre, '2026-12-31'), 'PROMESA_VENCIDA');
    verificar('[50] el gerente aplaza directo, sin otra aprobación', [(int) $aplazar([$cinco], 'AP02', '2027-01-15', $gerente)['guardados'], $caso($cinco), $vigente($cinco)['autorizo']], [1, 'APLAZADO', $gerente]);
    verificar('[13] [36] se cambia el motivo y el anterior queda en la historia', [(int) $aplazar([$cinco], 'AP13', '2027-01-20', $gerente)['guardados'], (int) $uno("SELECT count(*) FROM dipei.remate_aplazamiento WHERE fk_compra = $cinco AND estado = 'REEMPLAZADO'")], [1, 1]);
    verificar('[44] «Dar un mes adicional» propone el día en que cumple cinco meses', [(int) $aplazar([$cuatro], 'AP01', null, $gerente)['guardados'], $vigente($cuatro)['hasta']], [1, '2027-01-28']);
    verificar('[46] con más de cinco meses y autorización: aplazado', [(int) $aplazar([$siete], 'AP12', '2027-02-10', $gerente)['guardados'], $caso($siete), str_contains($vigente($siete)['texto'], '{responsable}')], [1, 'APLAZADO', false]);
    $varios = [$contrato('2026-08-20'), $contrato('2026-08-21'), $contrato('2026-12-20')];
    verificar('[11] [12] aplazar varios: guarda los que se puede y explica el resto', [(int) ($m = $aplazar($varios, 'AP09', '2027-01-15', $gerente))['guardados'], str_contains($m['mensaje'], 'No necesita aplazamiento')], [2, true]);
    foreach (['[59] mitad de mes' => '2027-01-15', '[60] fin de mes' => '2027-01-31', '[61] otra fecha' => '2027-03-09'] as $nombre => $fecha) {
        verificar("$nombre: se permite", (int) $aplazar([$varios[0]], 'AP13', $fecha, $gerente)['guardados'], 1);
    }
    verificar('una fecha pasada no se acepta', str_contains($rechazo('SELECT * FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?, ?, ?, ?, ?)', [$lista([$varios[0]]), SEDE, $gerente, HOY, 'AP13', '2026-12-27', '', null]), 'no puede ser anterior'));
    // Como lo hace la pantalla de configuración: el usuario del programa no escribe directo en las tablas de remates
    $uno("SELECT dipei.fn_remate_plantilla_guardar(codigo, ?, nombre, texto, false, bloquea, pide_fecha) FROM dipei.remate_plantilla WHERE codigo = 'AP11'", [DIRECCION]);
    verificar('[35] un motivo desactivado no se puede usar', str_contains($rechazo('SELECT * FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?, ?, ?, ?, ?)', [$lista([$varios[0]]), SEDE, $gerente, HOY, 'AP11', '2027-01-10', '', null]), 'ya no está disponible'));
    verificar('«Otro motivo» exige la explicación', str_contains($rechazo('SELECT * FROM dipei.fn_remate_aplazar(?::integer[], ?, ?, ?, ?, ?, ?, ?)', [$lista([$varios[0]]), SEDE, $gerente, HOY, 'AP16', '2027-01-10', '', null]), 'debe escribir la observación'));
    $verificando = $contrato('2026-08-15');
    $aplazar([$verificando], 'AP14', '2026-12-29', $gerente, '', OTRA);
    verificar('queda escrito con la sucursal y la fecha en que se revisa', (bool) preg_match('/^Existe un pago pendiente de conciliación en .+\. Se revisa el 29\/12\/2026\.$/', (string) $uno("SELECT texto FROM dipei.remate_aplazamiento WHERE fk_compra = ? AND estado = 'VIGENTE'", [$verificando])), true);
    verificar('el pago por verificar en otra sucursal bloquea el remate', $caso($verificando), 'POR_VERIFICAR');
    $prometio = $contrato('2026-08-05');
    $aplazar([$prometio], 'AP06', '2026-12-30', $gerente);
    $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, 10000, 2)', [$prometio, SEDE, DIRECCION, HOY]);
    verificar('[32] paga: la promesa queda cumplida y el contrato protegido', [$vigente($prometio)['estado'], $caso($prometio)], ['CUMPLIDO', 'RENOVADO']);

    // ---------------------------------------------------------------- 4. confirmar
    $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $cincoArticulos = $contrato('2026-08-25', 0, 5);
    $paga = $contrato('2026-08-24');
    $especial = $contrato('2026-04-10');
    $olvidado = $contrato('2026-08-23');
    $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $elegidos = [$cincoArticulos, $especial];
    $h = $huella();
    verificar('[23] la cajera no confirma', str_contains($rechazo($confirmar, [$lote, SEDE, CAJERA, HOY, $lista($elegidos), $h, '']), 'solo la gerencia'));
    verificar('sin contratos seleccionados no se remata', str_contains($rechazo($confirmar, [$lote, SEDE, $gerente, HOY, '{}', $h, '']), 'marque los contratos'));
    verificar('[47] más de cinco meses sin justificación: rechazado', str_contains($rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista($elegidos), $h, '']), 'Escriba la justificación'));
    verificar('un aplazado no se remata aunque se marque', str_contains($rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista([...$elegidos, $siete]), $h, 'Autorizado por dirección']), 'ya no se puede rematar'));
    verificar('[28] desde otra sucursal: rechazado', str_contains($rechazo($confirmar, [$lote, OTRA, $gerente, HOY, $lista($elegidos), $h, 'Autorizado por dirección']), 'no se encontró'));
    $uno('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?::date, 5000, 1)', [$paga, SEDE, DIRECCION, HOY]);
    verificar('[21] [22] [37] pagan mientras se prepara: hay que revisar el resumen nuevo', str_contains($rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista($elegidos), $h, 'Autorizado por dirección']), 'algo cambió'));
    $h = $huella();
    $foto = fn (): array => $fila('SELECT (SELECT count(*) FROM dipei.retiro) AS retiros, (SELECT count(*) FROM dipei.caja) AS caja, (SELECT count(*) FROM dipei.remate_acta) AS actas, (SELECT count(*) FROM dipei.remate_articulo) AS articulos, (SELECT count(*) FROM dipei.compra WHERE fk_estado_compra = 8) AS en_remate');
    // Un número de caja ya ocupado: el primer contrato se retira y el segundo falla
    $pdo->exec('SAVEPOINT falla');
    $pdo->exec('INSERT INTO dipei.caja (caja_id, fk_negocio, caja_ingreso, caja_egreso, caja_fecha, caja_activa) SELECT last_value + 2, '.OTRA.", 0, 0, '".HOY."', false FROM dipei.caja_caja_id_seq");
    $antes = $foto();
    verificar('[25] falla la caja a mitad del remate: no queda nada a medias [57]', [str_contains($rechazo($confirmar, [$lote, SEDE, $gerente, HOY, $lista($elegidos), $h, 'Autorizado por dirección']), 'caja_pkey'), $foto()], [true, $antes]);
    $pdo->exec('ROLLBACK TO SAVEPOINT falla');
    $antes = $foto();
    $acta = (int) $uno($confirmar, [$lote, SEDE, $gerente, HOY, $lista($elegidos), $h, 'Autorizado por dirección']);
    $r = $fila('SELECT contratos, articulos, capital, sobrecosto FROM dipei.remate_acta WHERE acta_id = ?', [$acta]);
    // Cinco artículos: 4 meses y 3 días cuentan 5 meses al 5 %. Especial: 8 meses y 18 días cuentan 9.
    verificar('[51] [14] remata los contratos completos, con sus cinco artículos y el valor de siempre', $r, ['contratos' => 2, 'articulos' => 6, 'capital' => 600000.0, 'sobrecosto' => 500000 * 0.05 * 5 + 100000 * 0.05 * 9]);
    verificar('la caja recibe capital más sobrecosto', (float) $uno('SELECT sum(x.caja_ingreso) FROM dipei.caja x JOIN dipei.remate_acta_detalle d ON d.fk_retiro = x.fk_numero WHERE x.fk_caja_tipo = 22 AND x.fk_negocio = ? AND d.fk_acta = ?', [SEDE, $acta]), 770000.0);
    $final = $foto();
    verificar('[40] repetir la confirmación devuelve la misma acta y no escribe nada', [(int) $uno($confirmar, [$lote, SEDE, $gerente, HOY, $lista($elegidos), $h, 'Autorizado por dirección']), $foto()], [$acta, $final]);
    verificar('[10] ya rematado: no vuelve a salir', $caso($cincoArticulos), null);
    verificar('lo que no se seleccionó vuelve a estar vigente y sigue siendo candidato', [(int) $uno("SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = $olvidado"), $caso($olvidado)], [1, 'EN_CONSIDERACION']);
    verificar('un aplazado sale del remate y conserva su plazo', [(int) $uno("SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = $siete"), $caso($siete)], [1, 'APLAZADO']);
    verificar('[52] no hay forma de rematar solo una parte: la base recibe contratos, no artículos', (int) $uno("SELECT count(*) FROM dipei.deco d LEFT JOIN dipei.remate_articulo q ON q.fk_deco = d.deco_id WHERE d.fk_compra = $cincoArticulos AND d.deco_estado AND q.fk_deco IS NULL"), 0);
    verificar('rematar no compra nada', (int) $uno('SELECT count(*) FROM dipei.remate_articulo WHERE fk_acta = ? AND fk_compra_nueva IS NOT NULL', [$acta]), 0);

    // ---------------------------------------------------------------- 5. compra posterior
    $decos = array_map(intval(...), $pdo->query("SELECT deco_id FROM dipei.deco WHERE fk_compra = $cincoArticulos ORDER BY deco_conse")->fetchAll(PDO::FETCH_COLUMN));
    $pendientes = fn (): int => (int) $uno("SELECT count(*) FROM dipei.fn_remate_articulos(?) WHERE compra = ? AND estado = 'EN_REMATE'", [SEDE, $cincoArticulos]);
    $comprar = 'SELECT dipei.fn_remate_comprar(?, ?, ?::date, ?::integer[], ?::numeric[], ?::boolean)';
    $comprados = fn (array $cuales, bool $juntos): array => array_map(intval(...), explode(',', trim((string) $uno($comprar, [SEDE, DIRECCION, HOY, $lista($cuales), $lista(array_fill(0, count($cuales), 180000)), $juntos ? 'true' : 'false']), '{}')));
    $quedan = [$pendientes()];
    $primera = $comprados([$decos[0], $decos[1]], true);
    $quedan[] = $pendientes();
    $comprados([$decos[2]], false);
    $quedan[] = $pendientes();
    verificar('[56] un artículo ya comprado no se compra otra vez', str_contains($rechazo($comprar, [SEDE, DIRECCION, HOY, $lista([$decos[0]]), '{180000}', 'false']), 'ya se compró'));
    verificar('[56] ni repetido en la misma compra', str_contains($rechazo($comprar, [SEDE, DIRECCION, HOY, $lista([$decos[3], $decos[3]]), '{180000,180000}', 'false']), 'repetido'));
    $separadas = $comprados([$decos[3], $decos[4]], false);
    $quedan[] = $pendientes();
    verificar('[53] [54] [55] compra 2, 1 y 2: quedan 5, 3, 2 y 0', $quedan, [5, 3, 2, 0]);
    verificar('juntos hacen una compra; separados, una por artículo', [count($primera), count($separadas)], [1, 2]);
    verificar('[63] la compra sale de la caja por el costo y entra al almacén', $fila('SELECT c.fk_tipo_compra AS tipo, c.fk_estado_compra AS estado, c.compra_valorico AS costo,
        (SELECT sum(x.caja_egreso) FROM dipei.caja x WHERE x.caja_id = c.fk_caja) AS caja FROM dipei.compra c WHERE c.compra_id = ?', [$primera[0]]),
        ['tipo' => 2, 'estado' => 3, 'costo' => 200000.0, 'caja' => 200000.0]);

    // ---------------------------------------------------------------- 6. lo de siempre sigue igual
    $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $gemelos = [$contrato('2026-07-15'), $contrato('2026-07-15')];
    // 5 meses y 13 días cuentan 6, como lo calcula la pantalla Retroventas Vencidas
    $uno('SELECT dipei.fn_compra_vencida_retiro_manual(?, ?, ?, ?::date, 100000, 6, 30000)', [$gemelos[0], SEDE, DIRECCION, HOY]);
    $lote2 = (int) $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $uno($confirmar, [$lote2, SEDE, $gerente, HOY, $lista([$gemelos[1]]), $huella(), 'Autorizado por dirección']);
    $retiro = fn (int $id): array => $fila('SELECT r.retiro_tipo, r.retiro_valor_sobre, r.retiro_valor_total, r.retiro_meses_vencido, c.fk_estado_compra, (SELECT sum(x.caja_ingreso) FROM dipei.caja x WHERE x.fk_numero = r.retiro_id AND x.fk_caja_tipo = 22) AS caja
        FROM dipei.retiro r JOIN dipei.compra c ON c.compra_id = r.fk_compra WHERE r.fk_compra = ? AND r.retiro_estado', [$id]);
    verificar('[62] [65] [30] retroventa vencida, una por una, y remate dejan el mismo retiro y la misma caja', $retiro($gemelos[1]), $retiro($gemelos[0]));

    // Se anula el retiro de un contrato rematado y después se vuelve a rematar
    $anular = fn () => $uno("SELECT dipei.fn_retiro_inactivar(retiro_id, ?, ?, 'PRUEBA') FROM dipei.retiro WHERE fk_compra = ? AND retiro_estado", [DIRECCION, SEDE, $gemelos[1]]);
    $articulo = fn (): array => $fila('SELECT deco, estado, acta FROM dipei.fn_remate_articulos(?) WHERE compra = ?', [SEDE, $gemelos[1]]);
    $anular();
    verificar('se anula el retiro: su artículo deja de estar en remate', $articulo()['estado'], 'ANULADO');
    $lote3 = (int) $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $acta3 = (int) $uno($confirmar, [$lote3, SEDE, $gerente, HOY, $lista([$gemelos[1]]), $huella(), 'Autorizado por dirección']);
    verificar('el contrato se puede rematar otra vez y su artículo queda en el acta nueva', [$articulo()['estado'], (int) $articulo()['acta']], ['EN_REMATE', $acta3]);
    [$ingreso] = $comprados([(int) $articulo()['deco']], false);
    $antes = $foto();
    $motivo = $rechazo("SELECT dipei.fn_retiro_inactivar(retiro_id, ?, ?, 'PRUEBA') FROM dipei.retiro WHERE fk_compra = ? AND retiro_estado", [DIRECCION, SEDE, $gemelos[1]]);
    verificar('con el artículo ya comprado, el remate no se anula: el contrato no puede volver a estar vigente sin su prenda', [str_contains($motivo, 'ya se compró'), $foto(), $articulo()['estado']], [true, $antes, 'COMPRADO']);
    // La misma compra hecha por «Compras Vencidas Almacén»: solo queda el número del contrato, sin decir qué artículo entró
    $pdo->exec('SAVEPOINT otra_pantalla');
    $pdo->exec("SELECT setval('dipei.compra_compra_id_seq', (SELECT max(compra_id) FROM dipei.compra))");
    // El origen guarda el número del contrato y la base exige que exista como id: aquí se usa el mismo valor para los dos
    $uno('UPDATE dipei.compra SET compra_compra = compra_id WHERE compra_id = ? RETURNING compra_id', [$gemelos[1]]);
    $columnas = 'fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_sobre, compra_fechaco, compra_plazo, compra_valorico, compra_valactual, compra_valpro, compra_valabon, compra_valsal, compra_fechaorig, compra_tipo, fk_tipo_compra, fk_estado_compra';
    $uno("SELECT dipei.fn_compra_inactivar(?, ?, ?, 'PRUEBA')", [$ingreso, DIRECCION, SEDE]);
    $uno("INSERT INTO dipei.compra ($columnas, compra_fecvenci, compra_feculpago, compra_compra) SELECT $columnas, compra_fechaco, compra_fechaco, (SELECT max(x.compra_compra) + 1 FROM dipei.compra x WHERE x.fk_negocio = c.fk_negocio AND x.fk_tipo_compra = 2) FROM dipei.compra c WHERE compra_id = ? RETURNING compra_id", [$ingreso]);
    $uno("UPDATE dipei.compra SET compra_tipo = 'R', fk_estado_compra = 3, fk_compra_origen = (SELECT compra_compra FROM dipei.compra WHERE compra_id = ?) WHERE compra_id = currval('dipei.compra_compra_id_seq') RETURNING compra_id", [$gemelos[1]]);
    $motivo = $rechazo("SELECT dipei.fn_retiro_inactivar(retiro_id, ?, ?, 'PRUEBA') FROM dipei.retiro WHERE fk_compra = ? AND retiro_estado", [DIRECCION, SEDE, $gemelos[1]]);
    verificar('igual si se compró por la pantalla de siempre', str_contains($motivo, 'ya se compró para el almacén: el contrato'), true);
    $pdo->exec('ROLLBACK TO SAVEPOINT otra_pantalla');
    $uno("SELECT dipei.fn_compra_inactivar(?, ?, ?, 'PRUEBA')", [$ingreso, DIRECCION, SEDE]);
    verificar('se anula la compra: el artículo vuelve a estar por comprar', $articulo()['estado'], 'EN_REMATE');
    verificar('su salida de caja y su artículo de almacén quedan inactivos, y queda quién la anuló', $fila("SELECT x.caja_activa AS caja, c.compra_estado AS compra, (SELECT count(*) FROM dipei.evento e WHERE e.evento_tabla = 'compra' AND e.evento_key = c.compra_id AND e.fk_usuario = ?) > 0 AS rastro
        FROM dipei.compra c JOIN dipei.caja x ON x.caja_id = c.fk_caja WHERE c.compra_id = ?", [DIRECCION, $ingreso]), ['caja' => false, 'compra' => false, 'rastro' => true]);
    $anular();
    verificar('y ahora sí se anula el remate', $articulo()['estado'], 'ANULADO');
    // Copias donde se anuló en el otro orden, antes de WCD-FIX-040: la compra sigue viva
    $uno('UPDATE dipei.compra SET compra_estado = true, fk_estado_compra = 3 WHERE compra_id = ? RETURNING 1', [$ingreso]);
    $lote4 = (int) $uno('SELECT dipei.fn_remate_preparar(?, ?, ?, ?)', [SEDE, CAJERA, HOY, HOY]);
    $antes = $foto();
    verificar('[24] falla el inventario a mitad del remate, porque el artículo ya se compró: no queda nada a medias [57]', [str_contains($rechazo($confirmar, [$lote4, SEDE, $gerente, HOY, $lista([$gemelos[1], $olvidado]), $huella(), 'Autorizado por dirección']), 'ya se compraron en un remate anterior'), $foto()], [true, $antes]);
    $mayor = $contrato('2026-07-10');
    $pdo->exec("UPDATE dipei.compra SET fk_tipo_compra = 3 WHERE compra_id = $mayor");
    verificar('[64] un contrato de mayores no entra a este remate', $caso($mayor), null);
    $t = microtime(true);
    $total = (int) $uno('SELECT count(*) FROM dipei.fn_remate_evaluar(?, ?)', [SEDE, HOY]);
    $ms = (int) round(1000 * (microtime(true) - $t));
    verificar("[29] clasifica los $total contratos de la sede en menos de 2 segundos ($ms ms)", $ms < 2000);
} finally {
    $pdo->rollBack();
    foreach ($secuencias as $s) {
        $pdo->prepare('SELECT setval(?::regclass, ?, ?::integer = 1)')->execute([$s['s'], $s['valor'], $s['usada']]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
