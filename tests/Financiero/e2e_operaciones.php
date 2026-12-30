<?php

/**
 * WCD-FIN-003 · Validación financiera de principio a fin (auditoría 2026-12-22, prioridad 4).
 *
 * Recorre en la copia las operaciones de dinero con las funciones reales de la base (dipei.fn_*, ADR-002) y, en
 * cada una, compara el estado anterior y posterior: saldo de caja del día, filas de caja, estado del artículo
 * (inventario), comprobante (factura y su consecutivo) y auditoría (dipei.evento). Todo pasa dentro de UNA
 * transacción que se deshace al final; las secuencias vuelven al valor que tenían. No queda nada escrito.
 *
 * Operaciones: contrato, renovación, retroventa y su anulación (también de un vehículo), compra directa, venta y su anulación, separado,
 * abonos, anulación de abono, cancelación del separado, movimiento de caja y su anulación, día con cierre de caja
 * (no admite movimientos) y reapertura.
 *
 * Uso (solo contra una copia cuyo nombre termine en _prueba; lee .env.paridad; no correr junto con la paridad):
 *   php tests/Financiero/e2e_operaciones.php
 * Sale con código 1 si alguna comprobación falla.
 */
const NEGOCIO = 13;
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

$fallas = 0;
$hechas = 0;
function verificar(string $nombre, bool $cumple, string $detalle = ''): void
{
    global $fallas, $hechas;
    $hechas++;
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $detalle !== '' ? "  ($detalle)" : '');
}
/** Hallazgo ya conocido y pendiente de regla del dueño: OBSERV si se sigue reproduciendo, CAMBIO si ya no; no cuenta como falla. */
function observar(string $nombre, bool $cumple, string $detalle = ''): void
{
    printf("%s  %s%s\n", $cumple ? 'OBSERV' : 'CAMBIO', $nombre, $detalle !== '' ? "  ($detalle)" : '');
}
$uno = function (string $sql, array $p = []) use ($pdo): mixed {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetchColumn();
};
$fila = function (string $sql, array $p = []) use ($pdo): array {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetch(PDO::FETCH_ASSOC) ?: [];
};
/** Estado medible del negocio: saldo de caja activo del día, filas de caja, eventos de auditoría y facturas. */
$foto = fn (): array => $fila('SELECT coalesce(sum(caja_ingreso - caja_egreso) FILTER (WHERE caja_activa AND caja_fecha = current_date), 0)::numeric(14,2) AS saldo,
        count(*) FILTER (WHERE caja_fecha = current_date) AS cajas,
        (SELECT count(*) FROM dipei.evento) AS eventos,
        (SELECT count(*) FROM dipei.factura WHERE fk_negocio = ?) AS facturas
    FROM dipei.caja WHERE fk_negocio = ?', [NEGOCIO, NEGOCIO]);
$cambio = fn (array $a, array $b): array => ['saldo' => round((float) $b['saldo'] - (float) $a['saldo'], 2), 'cajas' => $b['cajas'] - $a['cajas'],
    'eventos' => $b['eventos'] - $a['eventos'], 'facturas' => $b['facturas'] - $a['facturas']];
$estado = fn (int $compra): int => (int) $uno('SELECT fk_estado_compra FROM dipei.compra WHERE compra_id = ?', [$compra]);

// Secuencias: se guardan para dejarlas como estaban (nextval no se deshace con ROLLBACK)
$secuencias = $pdo->query("SELECT format('%I.%I', schemaname, sequencename) AS s, last_value, (last_value IS NOT NULL) AS llamada
    FROM pg_sequences WHERE schemaname = 'dipei'")->fetchAll(PDO::FETCH_ASSOC);

$pdo->beginTransaction();
try {
    $hoy = (string) $uno('SELECT current_date');
    $pdo->exec('SELECT dipei.fn_consecutivo_esperar('.NEGOCIO.')');
    // Cliente y avaluador ficticios: la prueba no depende de que otra los haya creado (se deshacen al final)
    $pdo->exec('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD301', 'CLIENTE', 'DE PARIDAD', 'CALLE 301', '3010000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    $pdo->exec('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".NEGOCIO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");

    // 1. Contrato nuevo: el préstamo sale de caja, queda el artículo vigente y el evento de auditoría
    $a = $foto();
    $contrato = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, 9907801, 1, '2026-09-01', 4, 1000000, 10, 'E2E CONTRATO', '47', 1, NULL, false, 0)",
        [PERSONA, NEGOCIO, USUARIO, AVALUADOR]);
    $pdo->exec("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        VALUES (1, $contrato, 47, 'ANILLO E2E', 3, 1000000, 1000000, true, 1000000)");
    $d = $cambio($a, $foto());
    verificar('contrato: egreso de caja por el préstamo', (int) $uno("SELECT count(*) FROM dipei.caja WHERE fk_compra = $contrato AND caja_egreso = 1000000 AND caja_activa") === 1);
    verificar('contrato: artículo vigente (estado 1)', $estado($contrato) === 1);
    verificar('contrato: auditoría registrada', $d['eventos'] > 0, "eventos +{$d['eventos']}");

    // 2. Renovación de un mes: ingreso por el interés, factura con consecutivo, vencimiento corrido
    $antesVence = (string) $uno("SELECT compra_fecvenci FROM dipei.compra WHERE compra_id = $contrato");
    $a = $foto();
    $r = (string) $uno("SELECT dipei.fn_prorroga_nueva($contrato, ".NEGOCIO.', '.USUARIO.', current_date, 100000, 1, 0, 0, NULL, NULL)');
    $d = $cambio($a, $foto());
    verificar('renovación: entra a caja el interés del mes', $d['saldo'] === 100000.0, "saldo +{$d['saldo']}");
    verificar('renovación: genera su factura', $d['facturas'] === 1, $r);
    verificar('renovación: corre el vencimiento', (string) $uno("SELECT compra_fecvenci FROM dipei.compra WHERE compra_id = $contrato") > $antesVence);
    verificar('renovación: auditoría registrada', $d['eventos'] > 0);

    // 3. Retroventa con la liquidación de la base; luego su anulación devuelve todo
    $liq = $fila("SELECT meses, debe FROM dipei.fn_compra_liquidacion($contrato, current_date)");
    $capital = (string) $uno("SELECT compra_valactual FROM dipei.compra WHERE compra_id = $contrato");
    $a = $foto();
    $retiro = (string) $uno("SELECT dipei.fn_retiro_nuevo($contrato, ".NEGOCIO.', '.USUARIO.', current_date, ?, ?, ?, NULL, 0)', [$capital, (int) $liq['meses'], $liq['debe']]);
    $d = $cambio($a, $foto());
    $esperado = round((float) $capital + (float) $liq['debe'], 2);
    verificar('retroventa: entra a caja capital + intereses de la liquidación', $d['saldo'] === $esperado, "saldo +{$d['saldo']}, esperado $esperado");
    verificar('retroventa: el artículo sale del inventario (estado 2)', $estado($contrato) === 2);
    verificar('retroventa: comprobante y auditoría', $d['facturas'] >= 0 && $d['eventos'] > 0, "facturas +{$d['facturas']}, eventos +{$d['eventos']}");
    $idRetiro = (int) $uno("SELECT max(retiro_id) FROM dipei.retiro WHERE fk_compra = $contrato");
    $a = $foto();
    $uno('SELECT dipei.fn_retiro_inactivar(?, ?, ?, ?)', [$idRetiro, USUARIO, NEGOCIO, 'E2E ANULACION RETIRO']);
    $d = $cambio($a, $foto());
    verificar('anular retroventa: el dinero sale de caja (reverso exacto)', $d['saldo'] === -$esperado, "saldo {$d['saldo']}");
    verificar('anular retroventa: el contrato vuelve a estar vigente', $estado($contrato) === 1, 'estado '.$estado($contrato));
    $a = $foto();
    $doble = (int) $uno('SELECT dipei.fn_retiro_inactivar(?, ?, ?, ?)', [$idRetiro, USUARIO, NEGOCIO, 'E2E DOBLE ENVIO']);
    verificar('doble envío de la anulación de retroventa: no reversa dos veces', $doble < 0 && $cambio($a, $foto())['saldo'] === 0.0, "resultado $doble");

    // 4. Compra directa para la venta; venta con IVA y su anulación
    $directa = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, 9907802, 2, current_date, 0, 500000, 0, 'E2E DIRECTA', '47', 3, NULL, false, 800000)",
        [PERSONA, NEGOCIO, USUARIO, AVALUADOR]);
    $pdo->exec("INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
        VALUES (1, $directa, 47, 'CADENA E2E', 5, 500000, 800000, true, 800000)");
    verificar('compra directa: queda en almacén para la venta', in_array($estado($directa), [3], true), 'estado '.$estado($directa));
    $a = $foto();
    $venta = (string) $uno("SELECT dipei.fn_venta_nueva(?, $directa, ".NEGOCIO.', '.USUARIO.', current_date, 800000, 0, NULL, NULL, 0.19, 1)', [PERSONA]);
    $d = $cambio($a, $foto());
    verificar('venta: entra a caja el valor de la venta', $d['saldo'] === 800000.0, "saldo +{$d['saldo']} ($venta)");
    verificar('venta: el artículo sale del inventario (estado 4)', $estado($directa) === 4);
    verificar('venta: factura y auditoría', $d['facturas'] === 1 && $d['eventos'] > 0, "facturas +{$d['facturas']}");
    $idFacturaVenta = (int) (explode(',', trim(preg_replace('/^\[[^]]*\]=/', '', $venta), '{}'))[1] ?? 0);
    // WCD-FIX-057: el número de la venta lo comparten renovaciones viejas; esa caja no es de la venta
    $ajena = (int) $uno('INSERT INTO dipei.caja (fk_negocio, fk_tipo_compra, caja_descripcion, caja_vinicial, caja_vsobre, caja_ingreso, caja_egreso, caja_fecha, caja_activa,
        fk_caja_tipo, fk_numero) SELECT '.NEGOCIO.", 1, 'E2E RENOVACION AJENA', 0, 1000, 1000, 0, date '2019-11-26', true, 15, retiro_id FROM dipei.retiro WHERE fk_factura = ?
        RETURNING caja_id", [$idFacturaVenta]);
    $a = $foto();
    $anulada = (int) $uno('SELECT dipei.fn_venta_factura_inactivar(?, ?, ?, ?)', [$idFacturaVenta, USUARIO, NEGOCIO, 'E2E ANULACION VENTA']);
    $d = $cambio($a, $foto());
    verificar('anular venta: sale de caja lo cobrado y el artículo vuelve al almacén', $anulada > 0 && $d['saldo'] === -800000.0 && $estado($directa) === 3,
        "resultado $anulada, saldo {$d['saldo']}, estado ".$estado($directa));
    verificar('anular venta: no toca la caja de otra operación con el mismo número', (bool) $uno('SELECT caja_activa FROM dipei.caja WHERE caja_id = ?', [$ajena]));
    verificar('anular venta: la factura queda anulada', $uno('SELECT factura_estado FROM dipei.factura WHERE factura_id = ?', [$idFacturaVenta]) === false);
    $a = $foto();
    $doble = (int) $uno('SELECT dipei.fn_venta_factura_inactivar(?, ?, ?, ?)', [$idFacturaVenta, USUARIO, NEGOCIO, 'E2E DOBLE ENVIO']);
    verificar('doble envío de la anulación de venta: no reversa dos veces', $doble === -998 && $cambio($a, $foto())['saldo'] === 0.0, "resultado $doble");

    // 5. Separado con abono inicial, abonos, anulación de un abono y saldo = valor - abonos activos
    $a = $foto();
    $sep = (string) $uno("SELECT dipei.fn_separado_nuevo(?, $directa, ".NEGOCIO.', '.USUARIO.", current_date, current_date + 30, 800000, 200000, NULL, 'E2E SEPARADO')", [PERSONA]);
    $idSep = (int) $uno("SELECT max(separado_id) FROM dipei.separado WHERE fk_compra = $directa");
    $d = $cambio($a, $foto());
    verificar('separado: entra a caja el abono inicial y el artículo queda separado (estado 5)', $d['saldo'] === 200000.0 && $estado($directa) === 5, "saldo +{$d['saldo']}");
    $saldo = fn (): array => $fila("SELECT s.separado_valor, s.separado_abono, s.separado_saldo,
        (SELECT coalesce(sum(a.abono_valor), 0) FROM dipei.abono a WHERE a.fk_separado = s.separado_id AND a.abono_estado) AS abonos FROM dipei.separado s WHERE s.separado_id = $idSep");
    $a = $foto();
    $uno("SELECT dipei.fn_abono_nuevo($idSep, $directa, ".NEGOCIO.', '.USUARIO.', current_date, 300000, 600000)');
    $d = $cambio($a, $foto());
    $s = $saldo();
    verificar('abono: entra a caja y el acumulado del separado = suma de abonos activos', $d['saldo'] === 300000.0 && (float) $s['separado_abono'] === (float) $s['abonos'],
        "abono {$s['separado_abono']}, abonos {$s['abonos']}, saldo {$s['separado_saldo']}");
    try {
        $pdo->exec('SAVEPOINT sobreabono');
        $uno("SELECT dipei.fn_abono_nuevo($idSep, $directa, ".NEGOCIO.', '.USUARIO.', current_date, 999999, 300000)');
        verificar('abono mayor que el saldo: se rechaza', false, 'la base lo aceptó');
    } catch (PDOException $e) {
        $pdo->exec('ROLLBACK TO SAVEPOINT sobreabono');
        verificar('abono mayor que el saldo: se rechaza', str_contains($e->getMessage(), 'supera el saldo'), mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 90));
    }
    $idAbono = (int) $uno("SELECT max(abono_id) FROM dipei.abono WHERE fk_separado = $idSep");
    $a = $foto();
    $uno('SELECT dipei.fn_abono_inactivar(?, ?, ?, ?)', [$idAbono, USUARIO, NEGOCIO, 'E2E ANULACION ABONO']);
    $d = $cambio($a, $foto());
    $s = $saldo();
    verificar('anular abono: sale de caja y el acumulado vuelve a cuadrar', $d['saldo'] === -300000.0 && (float) $s['separado_abono'] === (float) $s['abonos'],
        "saldo {$d['saldo']}, abono {$s['separado_abono']}, abonos {$s['abonos']}");
    $a = $foto();
    $uno('SELECT dipei.fn_separado_cancelar(?, ?, ?, 1)', [$idSep, USUARIO, PERSONA]);
    $d = $cambio($a, $foto());
    verificar('cancelar separado: devuelve lo abonado y el artículo vuelve al almacén', $d['saldo'] === -200000.0 && $estado($directa) === 3, "saldo {$d['saldo']}, estado ".$estado($directa));

    // 6. Movimiento de caja (ingreso) y su anulación; día con cierre no admite movimientos; reapertura
    $tipoIngreso = (int) $uno('SELECT movimiento_tipo_id FROM dipei.movimiento_tipo WHERE movimiento_tipo_signo = 1 ORDER BY movimiento_tipo_id LIMIT 1');
    $a = $foto();
    $mov = (int) $uno('SELECT dipei.fn_movimiento_nuevo('.NEGOCIO.', 1, '.USUARIO.', ?, ?, 45000, ?, current_date)', [PERSONA, $tipoIngreso, 'E2E INGRESO']);
    $d = $cambio($a, $foto());
    verificar('movimiento de ingreso: entra a caja', $d['saldo'] === 45000.0, "saldo +{$d['saldo']}");
    $a = $foto();
    $uno('SELECT dipei.fn_movimiento_inactivar(?, ?, ?, ?)', [$mov, USUARIO, NEGOCIO, 'E2E ANULACION MOVIMIENTO']);
    verificar('anular movimiento: reverso exacto', $cambio($a, $foto())['saldo'] === -45000.0);
    $pdo->exec('INSERT INTO dipei.caja_cierre (fk_negocio, cierre_fecha, fk_usuario, cierre_saldo_inicial, cierre_ingresos, cierre_egresos, cierre_saldo_sistema,
        cierre_no_efectivo, cierre_efectivo_esperado, cierre_efectivo_contado, cierre_diferencia, cierre_denominaciones, cierre_operaciones, cierre_activo)
        VALUES ('.NEGOCIO.', current_date, '.USUARIO.", 0, 0, 0, 0, 0, 0, 0, 0, '{}', 0, true)");
    try {
        $pdo->exec('SAVEPOINT cerrado');
        $uno('SELECT dipei.fn_movimiento_nuevo('.NEGOCIO.', 1, '.USUARIO.', ?, ?, 45000, ?, current_date)', [PERSONA, $tipoIngreso, 'E2E DIA CERRADO']);
        verificar('día con cierre de caja: no admite movimientos nuevos', false, 'la base lo aceptó');
    } catch (PDOException $e) {
        $pdo->exec('ROLLBACK TO SAVEPOINT cerrado');
        verificar('día con cierre de caja: no admite movimientos nuevos', true, mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 90));
    }
    $pdo->exec('UPDATE dipei.caja_cierre SET cierre_activo = false, fk_usuario_reabre = '.USUARIO.", cierre_reabierto = now(), cierre_motivo_reabre = 'E2E REAPERTURA'
        WHERE fk_negocio = ".NEGOCIO.' AND cierre_fecha = current_date AND cierre_activo');
    $mov2 = (int) $uno('SELECT dipei.fn_movimiento_nuevo('.NEGOCIO.', 1, '.USUARIO.', ?, ?, 45000, ?, current_date)', [PERSONA, $tipoIngreso, 'E2E REABIERTO']);
    verificar('caja reabierta: vuelve a admitir movimientos', $mov2 > 0);

    // 7. Consistencia final: lo activo en caja de cada artículo es solo lo de las operaciones vivas
    $neto = fn (int $c): float => (float) $uno("SELECT coalesce(sum(caja_ingreso - caja_egreso), 0) FROM dipei.caja WHERE caja_activa AND fk_compra = $c");
    verificar('consistencia del contrato: préstamo + renovación (lo anulado no cuenta)', $neto($contrato) === -900000.0, 'neto '.$neto($contrato));
    $egresoDirecta = (float) $uno("SELECT coalesce(sum(caja_egreso), 0) FROM dipei.caja WHERE caja_activa AND fk_compra = $directa AND caja_egreso = 500000");
    verificar('consistencia de la compra directa: solo la compra (venta anulada y separado devuelto)', $neto($directa) === -$egresoDirecta, 'neto '.$neto($directa).", compra $egresoDirecta");

    // 7b. Retroventa de un vehículo (sin retiro_detalle) y su anulación: la caja también se reversa (corrección del hilo
    // de conciliación, sql/2026-12_anular_retiro_vehiculo.sql de Proyectodiamantes; sin ella esta comprobación falla)
    $conVehiculo = (bool) $uno("SELECT pg_get_functiondef('dipei.fn_retiro_inactivar(integer, integer, integer, varchar)'::regprocedure) LIKE '%fk_numero = retiroid%'");
    verificar('la base tiene la corrección para anular retiros de vehículo', $conVehiculo, $conVehiculo ? '' : 'falta aplicar sql/2026-12_anular_retiro_vehiculo.sql de Proyectodiamantes en esta base');
    $vehiculo = (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, 9907803, 4, '2026-09-01', 4, 5000000, 5, 'E2E VEHICULO', 'MOTO', 1, NULL, false, 0)",
        [PERSONA, NEGOCIO, USUARIO, AVALUADOR]);
    $pdo->exec("INSERT INTO dipei.vehiculo (fk_compra, fk_negocio, vehiculo_placa, vehiculo_clase, vehiculo_estado) VALUES ($vehiculo, ".NEGOCIO.", 'E2E001', 'MOTOCICLETA', true)");
    $liqV = $fila("SELECT meses, debe FROM dipei.fn_compra_liquidacion($vehiculo, current_date)");
    $a = $foto();
    $uno("SELECT dipei.fn_retiro_nuevo($vehiculo, ".NEGOCIO.', '.USUARIO.', current_date, 5000000, ?, ?, NULL, 0)', [(int) $liqV['meses'], $liqV['debe']]);
    $d = $cambio($a, $foto());
    $esperadoV = round(5000000 + (float) $liqV['debe'], 2);
    verificar('retroventa de vehículo: entra a caja capital + intereses y sale de vigentes', $d['saldo'] === $esperadoV && $estado($vehiculo) === 2, "saldo +{$d['saldo']}");
    $idRetiroV = (int) $uno("SELECT max(retiro_id) FROM dipei.retiro WHERE fk_compra = $vehiculo");
    $a = $foto();
    $uno('SELECT dipei.fn_retiro_inactivar(?, ?, ?, ?)', [$idRetiroV, USUARIO, NEGOCIO, 'E2E ANULACION VEHICULO']);
    $d = $cambio($a, $foto());
    verificar('anular retroventa de vehículo: el ingreso sale de caja y el contrato vuelve a vigente', $d['saldo'] === -$esperadoV && $estado($vehiculo) === 1,
        "saldo {$d['saldo']}, estado ".$estado($vehiculo));
    $a = $foto();
    $doble = (int) $uno('SELECT dipei.fn_retiro_inactivar(?, ?, ?, ?)', [$idRetiroV, USUARIO, NEGOCIO, 'E2E DOBLE ENVIO']);
    verificar('doble envío de la anulación del vehículo: no reversa dos veces', $doble < 0 && $cambio($a, $foto())['saldo'] === 0.0, "resultado $doble");

    // 8. Anular un separado con abonos (observación A-1 ya reportada al dueño: la base no reversa la caja de los abonos)
    $sep2 = $uno("SELECT dipei.fn_separado_nuevo(?, $directa, ".NEGOCIO.', '.USUARIO.", current_date, current_date + 30, 800000, 150000, NULL, 'E2E SEPARADO 2')", [PERSONA]);
    $idSep2 = (int) $uno("SELECT max(separado_id) FROM dipei.separado WHERE fk_compra = $directa");
    $a = $foto();
    $uno('SELECT dipei.fn_separado_inactivar(?, ?, ?, ?)', [$idSep2, USUARIO, NEGOCIO, 'E2E ANULACION SEPARADO']);
    $d = $cambio($a, $foto());
    verificar('anular separado: el artículo vuelve al almacén y los abonos quedan inactivos', $estado($directa) === 3
        && (int) $uno("SELECT count(*) FROM dipei.abono WHERE fk_separado = $idSep2 AND abono_estado") === 0);
    observar('anular separado: la caja del abono inicial sigue activa (observación A-1, regla pendiente del dueño)', $d['saldo'] === 0.0, "saldo {$d['saldo']}");
    verificar('doble envío de la anulación de separado: no reversa dos veces', (int) $uno('SELECT dipei.fn_separado_inactivar(?, ?, ?, ?)', [$idSep2, USUARIO, NEGOCIO, 'E2E DOBLE']) === -998);

    // 9. Inventario: la foto toma los artículos vigentes, en almacén, separados y en remate que están en la sede (dipei.articulo_fuera dice cuáles están en otra)
    $esperados = (int) $uno('SELECT count(*) FROM dipei.compra c LEFT JOIN dipei.articulo_fuera f ON f.fk_compra = c.compra_id
        WHERE c.fk_estado_compra IN (1, 3, 5, 8) AND coalesce(f.sede, c.fk_negocio) = ? AND c.compra_estado', [NEGOCIO]);
    $inv = (int) $uno('SELECT dipei.fn_nuevo_inventario(?, ?)', [USUARIO, NEGOCIO]);
    verificar('inventario: incluye todos los artículos en existencia', (int) $uno("SELECT count(*) FROM dipei.inventario_detalle WHERE fk_inventario = $inv") === $esperados, "$esperados artículos");
    verificar('inventario: el contrato y la compra directa aparecen con su estado', (int) $uno("SELECT count(*) FROM dipei.inventario_detalle WHERE fk_inventario = $inv
        AND ((fk_compra = $contrato AND fk_compra_estado = 1) OR (fk_compra = $directa AND fk_compra_estado = 3))") === 2);

    // 10. Remate: el contrato vencido pasa a remate (se simula el paso de Vencidos), se decide SI y se retira al almacén
    if ((int) $uno('SELECT count(*) FROM dipei.compra WHERE fk_negocio = ? AND fk_tipo_compra = 1 AND fk_estado_compra = 8', [NEGOCIO]) === 0) {
        $pdo->exec("UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id = $contrato");
        $lote = (int) $uno('SELECT dipei.fn_remate_lote_abrir(?, 1, current_date, ?)', [NEGOCIO, USUARIO]);
        $decididos = (int) $uno("SELECT dipei.fn_remate_decidir(?, ARRAY[$contrato], 'SI', 'E2E', NULL, ?, ?)", [$lote, USUARIO, NEGOCIO]);
        $a = $foto();
        $retirados = (int) $uno("SELECT dipei.fn_remate_retirar(?, ARRAY[$contrato], ?, ?, current_date)", [$lote, USUARIO, NEGOCIO]);
        $d = $cambio($a, $foto());
        $r = $fila("SELECT retiro_valor_total, retiro_tipo FROM dipei.retiro WHERE fk_compra = $contrato AND retiro_estado ORDER BY retiro_id DESC LIMIT 1");
        verificar('remate: decide y retira solo el contrato del lote', $decididos === 1 && $retirados === 1, "decididos $decididos, retirados $retirados");
        verificar('remate: el retiro (tipo R) entra a caja por su valor total y el contrato sale de vigentes (estado 2)',
            ($r['retiro_tipo'] ?? '') === 'R' && $d['saldo'] === round((float) $r['retiro_valor_total'], 2) && $estado($contrato) === 2, "saldo +{$d['saldo']}");
        verificar('remate: el lote queda retirado con su decisión', $uno('SELECT lote_estado FROM dipei.remate_lote WHERE lote_id = ?', [$lote]) === 'R'
            && (int) $uno("SELECT count(*) FROM dipei.remate_decision WHERE fk_lote = $lote AND fk_compra = $contrato AND activo AND decision = 'SI'") === 1);
    } else {
        echo "OMITIDO remate: la copia ya tiene contratos en remate en esta sede\n";
    }
} catch (Throwable $e) {
    verificar('recorrido completo sin errores', false, mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300));
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($secuencias as $q) {
        if ($q['last_value'] !== null) {
            $pdo->query("SELECT setval('{$q['s']}', {$q['last_value']})");
        }
    }
    $restos = (int) $uno("SELECT count(*) FROM dipei.compra WHERE compra_obser LIKE 'E2E %'");
    verificar('nada quedó escrito (transacción deshecha y secuencias restauradas)', $restos === 0, "restos $restos");
}

echo $fallas === 0 ? "\nTODO CUADRA ($hechas comprobaciones)\n" : "\n$fallas FALLA(S) de $hechas\n";
exit($fallas === 0 ? 0 : 1);
