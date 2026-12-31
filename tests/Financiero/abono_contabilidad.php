<?php

/**
 * WCD-QA-033 · Un abono a capital en cada sede: las cuentas contables son las de siempre y nada del pasado se mueve.
 *
 *   php tests/Financiero/abono_contabilidad.php [sedes=todas] [contratos=1] [saltar=0]      (por ejemplo: 13,16,22 20)
 *
 * Por cada sede toma contratos vigentes normales y de mayores, y con cada uno, una vez al día y otra cobrando el interés pendiente con el abono:
 *   1. Hace el abono y compara el movimiento de cada cuenta de los tres planos (Menores, Mayores y NIIF) con el del
 *      proceso anterior: renovar lo pendiente, retirar el contrato y recibirlo otra vez por el saldo.
 *   2. Comprueba que caja, cierre, informes y tablero de hoy suben justo lo recibido, en efectivo, banco o mixto.
 *   3. Compara todo lo de antes de hoy (planos de los últimos meses, caja, saldos, contratos del mes, inventario): debe quedar idéntico.
 *   4. Anula el abono y comprueba que todo vuelve a como estaba.
 *
 * Todo pasa en transacciones que se deshacen. Solo contra una base _prueba. Sale con código 1 si algo falla.
 */

use App\Services\Dashboard\CifrasTableroService;
use App\Services\Gerencia\GerenciaService;
use App\Services\Informes\AcumuladoUsuarioService;
use App\Services\Informes\CajaDiarioService;
use App\Services\Informes\InventarioService;
use App\Services\Movimientos\CierreCajaService;
use App\Services\Planos\PlanosService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

putenv('WOLFCORE_INSTANCIA='.(getenv('WOLFCORE_INSTANCIA') ?: 'diamantes'));
$_ENV['WOLFCORE_INSTANCIA'] = getenv('WOLFCORE_INSTANCIA');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_ends_with(DB::connection()->getDatabaseName(), '_prueba')) {
    fwrite(STDERR, "Solo se corre en una base _prueba.\n");
    exit(2);
}

$fallas = $hechas = 0;
$verificar = function (string $nombre, mixed $obtenido, mixed $esperado) use (&$fallas, &$hechas): void {
    $hechas++;
    if ($obtenido != $esperado) {
        $fallas++;
        printf("FALLA  %s\n         obtenido %s\n         esperado %s\n", $nombre, substr((string) json_encode($obtenido, JSON_UNESCAPED_UNICODE), 0, 600), substr((string) json_encode($esperado, JSON_UNESCAPED_UNICODE), 0, 600));
    }
};
$planos = app(PlanosService::class);
$archivo = tempnam(sys_get_temp_dir(), 'plano');
/** Débito menos crédito de cada cuenta en los tres planos. */
$saldos = function (int $negocio, string $desde, string $hasta) use ($planos, $archivo): array {
    $saldos = [];
    foreach ([1 => 'Menores', 2 => 'Mayores', 3 => 'NIIF'] as $tipo => $nombre) {
        file_put_contents($archivo, '');
        $planos->generar($tipo, $desde, $hasta, $negocio, 'PRB', '1', $archivo);
        foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $linea) {
            $c = str_getcsv($linea);
            $saldos["$nombre $c[4]"] = round(($saldos["$nombre $c[4]"] ?? 0) + (float) $c[8] - (float) $c[9], 2);
        }
    }

    return $saldos;
};
$cambio = function (array $antes, array $despues): array {
    $cambio = [];
    foreach (array_keys($antes + $despues) as $cuenta) {
        $cambio[$cuenta] = round(($despues[$cuenta] ?? 0) - ($antes[$cuenta] ?? 0), 2);
    }
    $cambio = array_filter($cambio);
    ksort($cambio);

    return $cambio;
};
$hoy = (string) DB::scalar("SELECT (now() AT TIME ZONE 'America/Bogota')::date");
$ayer = date('Y-m-d', (int) strtotime("$hoy -1 day"));
$desde = date('Y-m-01', (int) strtotime("$hoy -70 day"));

$huella = fn (mixed $datos): string => md5((string) json_encode($datos));
/** Lo que dice el programa de los días anteriores a hoy. */
$pasado = function (int $n, string $firmado) use ($saldos, $huella, $desde, $ayer): array {
    $mes = [substr($firmado, 0, 8).'01', date('Y-m-t', (int) strtotime($firmado))];
    $mes[1] = min($mes[1], $ayer);
    $caja = app(CajaDiarioService::class);
    $inventario = app(InventarioService::class)->detallado(['fechaLimite' => $ayer, 'fechaDesde' => '', 'fechaHasta' => '', 'tipoCompras' => 1, 'negocioID' => $n, 'valorPlazo' => 0,
        'opcionDescripcion' => 1, 'sobrecosto' => false, 'subgrupoCompras' => []], 2);
    $filas = array_map(fn (stdClass $f): string => (string) json_encode($f), $inventario);
    sort($filas);

    return ['planos de los meses anteriores' => $huella($saldos($n, $desde, $ayer)), 'caja por fechas' => $huella($caja->cajaAcumuladoFechas($n, '5', $desde, $ayer)),
        'saldo hasta ayer' => $caja->saldoFinal($n, $ayer), 'contratos recibidos' => $huella($caja->recibidos($n, '5', ...$mes)), 'renovaciones' => $huella($caja->renovaciones($n, '5', $desde, $ayer)),
        'retroventas' => $huella($caja->retroventas($n, '5', $desde, $ayer)), 'cierre de ayer' => $huella(app(CierreCajaService::class)->resumen($n, $ayer)),
        'gerencia del mes del contrato' => $huella(app(GerenciaService::class)->resumenPeriodo($n, ...$mes)), 'inventario a ayer' => $huella($filas)];
};
/** Lo que dice de hoy: [ingresos, egresos, saldo, banco]. */
$actual = function (int $n) use ($hoy): array {
    $caja = app(CajaDiarioService::class);
    $cierre = app(CierreCajaService::class)->resumen($n, $hoy);
    $tablero = app(CifrasTableroService::class);

    return [
        'cierre: ingresos' => $cierre['ingresos'], 'cierre: egresos' => $cierre['egresos'], 'cierre: saldo' => $cierre['saldo_sistema'], 'cierre: banco' => $cierre['banco'], 'cierre: efectivo que debe haber' => $cierre['efectivo_esperado'],
        'cierre: detalle' => array_sum(array_map(fn (stdClass $f): float => (float) $f->ingresos, $cierre['detalle'])),
        'informe de caja: acumulado' => array_sum(array_map(fn (stdClass $f): float => (float) $f->ingresos, $caja->cajaAcumulado($n, '5', $hoy, $hoy))),
        'informe de caja: detallado' => array_sum(array_map(fn (stdClass $f): float => $f->caja_activa === 't' ? (float) $f->caja_ingreso : 0.0, $caja->cajaDetallado($n, '5', $hoy))),
        'informe de caja: saldo final' => (float) $caja->saldoFinal($n, $hoy), 'tablero: saldo' => $tablero->saldoCaja($n, $hoy),
        'tablero: ingresos del día' => array_sum(array_map(fn (stdClass $f): float => $f->hoy === 't' ? (float) $f->ingresos : 0.0, $tablero->cajaMes($n, $hoy, $hoy, false))),
        'acumulado por usuario' => array_sum(array_map(fn (stdClass $f): float => (float) $f->total, app(AcumuladoUsuarioService::class)->getAcumuladoPropio($n, '5', $hoy, $hoy))),
    ];
};

$sedes = isset($argv[1]) ? array_map('intval', explode(',', $argv[1])) : array_map(fn (stdClass $f): int => (int) $f->n, DB::select('SELECT fk_negocio AS n FROM dipei.compra WHERE compra_estado AND fk_estado_compra = 1 AND fk_tipo_compra IN (1, 3) GROUP BY 1 HAVING count(*) > 5 ORDER BY 1'));
$cuantos = (int) ($argv[2] ?? 1);
$saltar = (int) ($argv[3] ?? 0);
$medios = ['EFECTIVO', 'BANCO', 'MIXTO'];
$caso = 0;
foreach ($sedes as $n) {
    $propio = DB::scalar('SELECT max(usuario_id) FROM dipei.usuario WHERE fk_negocio_id = ? AND usuario_estado', [$n]);
    $usuario = (int) ($propio ?? 101);
    foreach ([1 => 'normal', 3 => 'mayores'] as $tipo => $nombre) {
        $contratos = DB::select('SELECT c.compra_id, c.compra_compra, c.compra_fechaco AS fecha, c.compra_valactual::bigint AS capital, c.fk_persona, c.fk_avaluador, round(c.compra_sobre * 100) AS porcentaje
            FROM dipei.compra c WHERE c.fk_negocio = ? AND c.fk_tipo_compra = ? AND c.fk_estado_compra = 1 AND c.compra_estado AND c.compra_valactual >= 100000 AND c.compra_fechaco < ?
              AND NOT EXISTS (SELECT 1 FROM dipei.abono_capital WHERE fk_compra = c.compra_id)
            ORDER BY EXISTS (SELECT 1 FROM dipei.causaciones k WHERE k.fk_compra = c.compra_id AND k.estado_ca) DESC, md5(c.compra_id::text) LIMIT ? OFFSET ?', [$n, $tipo, $hoy, $cuantos, $saltar]);
        if ($contratos === []) {
            printf("--     sede %d %s: no hay contrato vigente\n", $n, $nombre);

            continue;
        }
        foreach ($contratos as $c) {
            foreach ([false, true] as $junto) {
                $medio = $medios[$caso++ % 3];
                $id = (int) $c->compra_id;
                $abono = (int) (round($c->capital * 0.37 / 1000) * 1000);
                $queda = $c->capital - $abono;
                $titulo = "sede $n $nombre, contrato $c->compra_compra".($junto ? ' con interés' : '');
                $antesFallas = $fallas;
                DB::beginTransaction();
                try {
                    // Aparte: primero se pone al día, para medir solo el abono. Junto: el abono cobra también lo pendiente
                    $i = DB::selectOne('SELECT meses_cobrar AS m, interes AS v FROM dipei.fn_abono_capital_interes(?, ?)', [$id, $hoy]);
                    $renovar = fn (): array => $i->m > 0 ? DB::select('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?, ?, ?)', [$id, $n, $usuario, $hoy, $i->v, $i->m]) : [];
                    if ($junto && $i->m == 0) {
                        continue;
                    }
                    if (! $junto) {
                        $renovar();
                    }
                    $plano = $saldos($n, $hoy, $hoy);
                    $dia = $actual($n);
                    // Lo que deja una renovación normal: anular el abono no anula el interés cobrado, que queda como renovación
                    DB::beginTransaction();
                    if ($junto) {
                        $renovar();
                    }
                    [$planoSinAbono, $diaSinAbono, $atras] = [$saldos($n, $hoy, $hoy), $actual($n), $pasado($n, $c->fecha)];
                    unset($diaSinAbono['cierre: banco'], $diaSinAbono['cierre: efectivo que debe haber']);
                    DB::rollBack();

                    // El proceso anterior: retirar y volver a recibir por el saldo
                    DB::beginTransaction();
                    if ($junto) {
                        $renovar();
                    }
                    DB::select('SELECT dipei.fn_retiro_nuevo(?, ?, ?, ?, ?, 0, 0, NULL, 0)', [$id, $n, $usuario, $hoy, $c->capital]);
                    DB::select("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, (SELECT max(compra_compra) + 1 FROM dipei.compra WHERE fk_negocio = ? AND fk_tipo_compra = ?)::integer, ?, ?, 4, ?, ?, 'PRUEBA', '47', 1, NULL, false, 0, 2)",
                        [$c->fk_persona, $n, $usuario, $c->fk_avaluador, $n, $tipo, $tipo, $hoy, $queda, $c->porcentaje]);
                    $anterior = $cambio($plano, $saldos($n, $hoy, $hoy));
                    DB::rollBack();

                    // El abono
                    $total = $abono + ($junto ? (int) $i->v : 0);
                    $banco = ['EFECTIVO' => 0, 'BANCO' => $total, 'MIXTO' => 20000][$medio];
                    DB::select("SELECT set_config('dipei.medio_pago', ?, true), set_config('dipei.pago_banco_restante', ?, true)", [$medio, $medio === 'MIXTO' ? '20000' : '']);
                    $a = (int) DB::scalar('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, ?)', [$id, $n, $usuario, $hoy, $abono]);
                    DB::select("SELECT set_config('dipei.medio_pago', '', true), set_config('dipei.pago_banco_restante', '', true)");
                    $nuevo = $cambio($plano, $saldos($n, $hoy, $hoy));
                    $verificar("$titulo: las mismas cuentas y valores que retirar y volver a recibir", $nuevo, $anterior);
                    $verificar("$titulo: el movimiento contable cuadra (débitos = créditos)", array_map(fn (string $p): float => round(array_sum(array_filter($nuevo, fn (string $k): bool => str_starts_with($k, $p), ARRAY_FILTER_USE_KEY)), 2), ['Menores', 'Mayores', 'NIIF']), [0.0, 0.0, 0.0]);
                    $esperado = array_fill_keys(array_keys($dia), $total);
                    if ($propio === null) {
                        $esperado['acumulado por usuario'] = 0; // sede sin usuarios: el informe solo suma los usuarios de la sede
                    }
                    $esperado['cierre: egresos'] = 0;
                    $esperado['cierre: banco'] = $banco;
                    $esperado['cierre: efectivo que debe haber'] = $total - $banco;
                    $verificar("$titulo: lo de hoy sube justo lo recibido ($medio)", $cambio($dia, $actual($n)), array_filter($esperado));
                    $verificar("$titulo: lo de antes de hoy no cambia", array_keys(array_diff_assoc($atras, $pasado($n, $c->fecha))), []);

                    DB::select("SELECT dipei.fn_abono_capital_anular(?, ?, ?, 'PRUEBA')", [$a, $usuario, $n]);
                    $verificar("$titulo: al anular, el plano de hoy queda como si no se hubiera abonado", $cambio($planoSinAbono, $saldos($n, $hoy, $hoy)), []);
                    // «Acumulado por usuario» suma también lo anulado, de cualquier operación: es así en el programa original
                    $verificar("$titulo: al anular, la caja de hoy queda como si no se hubiera abonado", array_diff_key($cambio($diaSinAbono, array_intersect_key($actual($n), $diaSinAbono)), ['acumulado por usuario' => 0]), []);
                    $verificar("$titulo: al anular, lo de antes de hoy sigue igual", array_keys(array_diff_assoc($atras, $pasado($n, $c->fecha))), []);
                    printf("%s %s, %s: abono de %s a %s. %s\n", $fallas === $antesFallas ? 'OK    ' : 'FALLA ', $titulo, strtolower($medio), number_format($abono, 0, ',', '.'), number_format($c->capital, 0, ',', '.'),
                        implode('; ', array_map(fn (string $k, float $v): string => $k.' '.number_format($v, 0, ',', '.'), array_keys($nuevo), $nuevo)));
                } catch (QueryException $e) {
                    // Sedes que hoy tampoco pueden renovar: cerradas (solo consulta) o sin resolución de facturación
                    if (! preg_match('/solo de consulta|"factura_factura"/', $e->getMessage())) {
                        throw $e;
                    }
                    printf("--     sede %d %s: no admite operaciones en esta copia (%s)\n", $n, $nombre, str_contains($e->getMessage(), 'consulta') ? 'cerrada, solo consulta' : 'sin resolución de facturación');
                } finally {
                    while (DB::transactionLevel() > 0) {
                        DB::rollBack();
                    }
                }
            }
        }
    }
}
unlink($archivo);
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
