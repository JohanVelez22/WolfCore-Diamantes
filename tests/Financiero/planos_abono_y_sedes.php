<?php

/**
 * WCD-FIX-045 · Lo que llega al archivo plano de contabilidad con un abono a capital y con una prórroga pagada en otra sede.
 *
 *   php tests/Financiero/planos_abono_y_sedes.php
 *
 * Genera los tres planos (Menores, Mayores y NIIF) antes y después de cada operación y compara el saldo de cada cuenta. Usa un contrato
 * vigente con causaciones de la copia y lo deshace todo. Solo contra una base _prueba. Sale con código 1 si algo falla.
 */

use App\Services\Planos\PlanosService;
use Illuminate\Contracts\Console\Kernel;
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

const DUENO = 13;
const RECIBE = 22;
const USUARIO = 101;
$fallas = 0;
$verificar = function (string $nombre, mixed $obtenido, mixed $esperado) use (&$fallas): void {
    $bien = $obtenido == $esperado;
    $fallas += $bien ? 0 : 1;
    printf("%s %s%s\n", $bien ? 'OK    ' : 'FALLA ', $nombre, $bien ? '' : '  obtenido '.json_encode($obtenido).' esperado '.json_encode($esperado));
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
            $saldos["$nombre $c[4]"] = ($saldos["$nombre $c[4]"] ?? 0) + (float) $c[8] - (float) $c[9];
        }
    }

    return $saldos;
};
$cambio = function (array $antes, array $despues): array {
    $cambio = [];
    foreach (array_keys($antes + $despues) as $cuenta) {
        $cambio[$cuenta] = round(($despues[$cuenta] ?? 0) - ($antes[$cuenta] ?? 0));
    }
    $cambio = array_filter($cambio);
    ksort($cambio);

    return $cambio;
};

$hoy = (string) DB::selectOne("SELECT (now() AT TIME ZONE 'America/Bogota')::date AS hoy")->hoy;
$contrato = DB::selectOne('SELECT c.compra_id, l.valor_mes, l.debe, (SELECT min(fecha_ca) FROM dipei.causaciones WHERE fk_compra = c.compra_id) AS desde,
        (SELECT max(fecha_ca) FROM dipei.causaciones WHERE fk_compra = c.compra_id) AS hasta
    FROM dipei.compra c, LATERAL dipei.fn_compra_liquidacion(c.compra_id, ?) l
    WHERE c.fk_negocio = ? AND c.fk_tipo_compra = 1 AND c.fk_estado_compra = 1 AND c.compra_estado AND l.debe > 0 AND c.compra_valactual >= 500000
      AND EXISTS (SELECT 1 FROM dipei.causaciones WHERE fk_compra = c.compra_id AND estado_ca)
      AND NOT EXISTS (SELECT 1 FROM dipei.abono_capital WHERE fk_compra = c.compra_id)
    ORDER BY l.meses, c.compra_id DESC LIMIT 1', [$hoy, DUENO]);
if ($contrato === null) {
    fwrite(STDERR, 'La copia no tiene un contrato vigente con causaciones en la sede '.DUENO.".\n");
    exit(2);
}
$id = (int) $contrato->compra_id;
$mes = (float) $contrato->valor_mes;

DB::beginTransaction();
try {
    // ------------------------------------------------------------ prórroga pagada en otra sede
    $dueno = $saldos(DUENO, $hoy, $hoy);
    $recibe = $saldos(RECIBE, $hoy, $hoy);
    DB::select('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?, ?, 1)', [$id, DUENO, USUARIO, $hoy, $mes]);
    $conProrroga = $saldos(DUENO, $hoy, $hoy);
    $esperado = ['Mayores 11050501' => $mes, 'Mayores 41509501' => -$mes];
    $verificar('prórroga: caja contra ingreso por renovaciones, en la sede del contrato', $cambio($dueno, $conProrroga), $esperado);
    $prorroga = (int) DB::selectOne('SELECT max(prorroga_id) AS id FROM dipei.prorroga WHERE fk_compra = ?', [$id])->id;
    $sede = (int) DB::selectOne('SELECT dipei.fn_prorroga_sede_nueva(?, ?, ?) AS id', [$prorroga, RECIBE, USUARIO])->id;
    $verificar('cobrada en otra sede: el plano de la sede del contrato no cambia', $cambio($conProrroga, $saldos(DUENO, $hoy, $hoy)), []);
    $verificar('cobrada en otra sede: el plano de la sede que cobró no cambia', $cambio($recibe, $saldos(RECIBE, $hoy, $hoy)), []);
    $traslado = (int) DB::selectOne("SELECT dipei.fn_traslado_sede_entregar(ARRAY[$sede], ?, ?, ?, 'MENSAJERO', '') AS id", [RECIBE, USUARIO, $hoy])->id;
    DB::select("SELECT dipei.fn_traslado_sede_recibir(?, ?, ?, ?, ?, '')", [$traslado, DUENO, USUARIO, $hoy, $mes]);
    $verificar('entregada y recibida: ninguno de los dos planos cambia',
        [$cambio($conProrroga, $saldos(DUENO, $hoy, $hoy)), $cambio($recibe, $saldos(RECIBE, $hoy, $hoy))], [[], []]);
    DB::rollBack();

    // ------------------------------------------------------------ abono a capital en el mismo contrato
    DB::beginTransaction();
    $pasado = $saldos(DUENO, $contrato->desde, $contrato->hasta);
    $abono = (int) DB::selectOne('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, 200000) AS id', [$id, DUENO, USUARIO, $hoy])->id;
    $interes = (float) DB::selectOne('SELECT interes_cobrado AS v FROM dipei.abono_capital WHERE abono_capital_id = ?', [$abono])->v;
    $verificar('abono: las mismas cuentas que retirar el contrato y recibirlo por el saldo', $cambio($dueno, $saldos(DUENO, $hoy, $hoy)), [
        'Mayores 11050501' => 200000 + $interes, 'Mayores 14659501' => -200000.0, 'Mayores 41509501' => -$interes,
        'NIIF 11050505' => 200000.0, 'NIIF 13050501' => -200000.0, 'NIIF 91101001' => 200000.0, 'NIIF 94101001' => -200000.0]);
    $verificar('abono: los meses ya exportados no cambian', $cambio($pasado, $saldos(DUENO, $contrato->desde, $contrato->hasta)), []);
    DB::select("SELECT dipei.fn_abono_capital_anular(?, ?, ?, 'PRUEBA')", [$abono, USUARIO, DUENO]);
    $verificar('abono anulado: hoy solo queda el interés cobrado', $cambio($dueno, $saldos(DUENO, $hoy, $hoy)),
        ['Mayores 11050501' => $interes, 'Mayores 41509501' => -$interes]);
    $verificar('abono anulado: los meses ya exportados no cambian', $cambio($pasado, $saldos(DUENO, $contrato->desde, $contrato->hasta)), []);
} finally {
    DB::rollBack();
    @unlink($archivo);
}
echo $fallas === 0 ? "\nTodo cuadra.\n" : "\nFallas: $fallas\n";
exit($fallas === 0 ? 0 : 1);
