<?php

/**
 * WCD-FIX-053 · Un abono a capital no cambia lo que los informes decían de fechas anteriores.
 *
 *   php tests/Financiero/abono_historial.php
 *
 * Toma un contrato vigente de un mes anterior, guarda lo que dicen los informes, hace el abono y vuelve a leerlos. Lo anterior al abono
 * debe quedar igual y lo de hoy debe moverse solo por el abono. Todo pasa en una transacción que se deshace.
 * Solo contra una base _prueba. Sale con código 1 si algo falla.
 */

use App\Services\Clientes\ClientesService;
use App\Services\Clientes\FichaClienteService;
use App\Services\Dashboard\PanelService;
use App\Services\Gerencia\GerenciaService;
use App\Services\Gerencia\IndicadoresService;
use App\Services\Imprimibles\DocumentosService;
use App\Services\Informes\AcumuladoUsuarioService;
use App\Services\Informes\CajaDiarioService;
use App\Services\Informes\InventarioService;
use App\Services\Sistema\NotificacionesService;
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

const NEGOCIO = 13;
const USUARIO = 101;
const ABONO = 200000;
$fallas = 0;
$verificar = function (string $nombre, mixed $obtenido, mixed $esperado) use (&$fallas): void {
    $bien = $obtenido == $esperado;
    $fallas += $bien ? 0 : 1;
    printf("%s %s%s\n", $bien ? 'OK    ' : 'FALLA ', $nombre, $bien ? '' : '  obtenido '.json_encode($obtenido, JSON_UNESCAPED_UNICODE).' esperado '.json_encode($esperado, JSON_UNESCAPED_UNICODE));
};
/** Deja un informe en una lista plana «ruta => valor» para comparar celda por celda. */
$plano = function (mixed $datos): array {
    $salida = [];
    $recorrer = function (mixed $v, string $ruta) use (&$recorrer, &$salida): void {
        if (is_array($v)) {
            foreach ($v as $k => $x) {
                $recorrer($x, $ruta === '' ? (string) $k : "$ruta.$k");
            }

            return;
        }
        $salida[$ruta] = is_numeric($v) ? round((float) $v, 2) : $v;
    };
    $recorrer(json_decode((string) json_encode($datos), true), '');

    return $salida;
};
$cambios = function (array $antes, array $despues): array {
    $lista = [];
    foreach (array_keys($antes + $despues) as $celda) {
        $a = $antes[$celda] ?? null;
        $d = $despues[$celda] ?? null;
        if ($a !== $d) {
            $lista[] = $celda.': '.json_encode($a).' => '.json_encode($d);
        }
    }

    return $lista;
};

$hoy = (string) DB::selectOne("SELECT (now() AT TIME ZONE 'America/Bogota')::date AS hoy")->hoy;
$c = DB::selectOne("SELECT c.compra_id, c.compra_compra, c.compra_fechaco AS fecha, c.compra_valactual AS capital, c.fk_persona
    FROM dipei.compra c
    WHERE c.fk_negocio = ? AND c.fk_tipo_compra = 1 AND c.fk_estado_compra = 1 AND c.compra_estado AND c.compra_valactual >= 500000
      AND c.compra_fechaco < date_trunc('month', ?::date) AND c.compra_fechaco > ?::date - 300 AND EXISTS (SELECT 1 FROM dipei.prorroga p WHERE p.fk_compra = c.compra_id AND p.prorroga_activa)
      AND NOT EXISTS (SELECT 1 FROM dipei.abono_capital WHERE fk_compra = c.compra_id)
    ORDER BY c.compra_fechaco DESC, c.compra_id DESC LIMIT 1", [NEGOCIO, $hoy, $hoy]);
if ($c === null) {
    fwrite(STDERR, 'La copia no tiene un contrato vigente con renovaciones de un mes anterior en la sede '.NEGOCIO.".\n");
    exit(2);
}
$id = (int) $c->compra_id;
$desde = substr($c->fecha, 0, 8).'01';
$hasta = date('Y-m-t', (int) strtotime($c->fecha));
$ayer = date('Y-m-d', (int) strtotime($hoy.' -1 day'));
printf("Contrato de %s por %s; abono de %s hoy %s\n", $c->fecha, number_format((float) $c->capital), number_format(ABONO), $hoy);

$inventario = fn (string $fecha, int $descripcion): array => app(InventarioService::class)->detallado(['fechaLimite' => $fecha, 'fechaDesde' => '', 'fechaHasta' => '',
    'tipoCompras' => 1, 'negocioID' => NEGOCIO, 'valorPlazo' => 0, 'opcionDescripcion' => $descripcion, 'sobrecosto' => false, 'subgrupoCompras' => []], 1);
/** Ese informe ordena por categoría y deja libre el orden de los contratos: se comparan siempre en el mismo. */
$porContrato = function (array $filas): array {
    usort($filas, fn (stdClass $a, stdClass $b): int => [$a->compra_compra, $a->subgrupo_id, $a->valor] <=> [$b->compra_compra, $b->subgrupo_id, $b->valor]);

    return $filas;
};
/** Lo que dicen los informes de fechas anteriores al abono. */
$anteriores = fn (): array => array_map($plano, [
    'Gerencia: resumen del mes del contrato' => app(GerenciaService::class)->resumenPeriodo(NEGOCIO, $desde, $hasta),
    'Gerencia: clientes, avaluadores y categorías de ese mes' => app(GerenciaService::class)->rankings(NEGOCIO, $desde, $hasta, 500),
    'Gerencia: usuarios de ese mes' => app(GerenciaService::class)->operacional(NEGOCIO, $desde, $hasta),
    'Indicadores de ese mes' => app(IndicadoresService::class)->valores(NEGOCIO, $desde, $hasta, false),
    'Informe de caja: contratos recibidos ese día' => app(CajaDiarioService::class)->recibidos(NEGOCIO, '1', $c->fecha, $c->fecha),
    'Informe de caja: renovaciones hasta ayer' => app(CajaDiarioService::class)->renovaciones(NEGOCIO, '1', $desde, $ayer),
    'Informe de caja: detallado de ese día' => app(CajaDiarioService::class)->cajaDetallado(NEGOCIO, '1', $c->fecha),
    'Informe de caja: saldo hasta ayer' => app(CajaDiarioService::class)->saldoFinal(NEGOCIO, $ayer),
    'Acumulado por usuario de ese mes' => app(AcumuladoUsuarioService::class)->getAcumuladoPropio(NEGOCIO, '1', $desde, $hasta),
    'Inventario por artículo a ayer' => $inventario($ayer, 1),
    'Inventario sin descripción a ayer' => $inventario($ayer, 2),
    'Inventario por categoría a ayer' => $porContrato($inventario($ayer, 3)),
    'Tablero: documentos soporte por mes' => app(PanelService::class)->recordatoriosMekano(NEGOCIO, date('Y-m-t', (int) strtotime($c->fecha)), 1),
    'Avisos: documentos soporte por mes' => app(NotificacionesService::class)->recordatoriosMekano(NEGOCIO, date('Y-m-t', (int) strtotime($c->fecha)), 1),
    'Ficha del cliente: total prestado' => app(FichaClienteService::class)->totales(NEGOCIO, (int) $c->fk_persona)?->prestado,
    'Resumen del contrato: valor inicial' => app(ClientesService::class)->resumenContrato($id, NEGOCIO)['valor_inicial'],
    'Contrato impreso: valor por el que se firmó' => app(DocumentosService::class)->contrato($id, [NEGOCIO])?->valor,
]);

/** Huella de los movimientos que ya existían y de los demás contratos de la sede. */
$tope = DB::selectOne('SELECT (SELECT max(caja_id) FROM dipei.caja) AS caja, (SELECT max(prorroga_id) FROM dipei.prorroga) AS prorroga, (SELECT max(retiro_id) FROM dipei.retiro) AS retiro, (SELECT max(factura_id) FROM dipei.factura) AS factura');
$huella = fn (): array => array_map(fn (string $sql): string => (string) DB::scalar($sql), [
    'movimientos de caja' => "SELECT md5(string_agg(t::text, '|' ORDER BY caja_id)) FROM dipei.caja t WHERE fk_negocio = ".NEGOCIO." AND caja_id <= $tope->caja",
    'renovaciones' => "SELECT md5(string_agg(t::text, '|' ORDER BY prorroga_id)) FROM dipei.prorroga t WHERE fk_nego = ".NEGOCIO." AND prorroga_id <= $tope->prorroga",
    'retroventas y ventas' => "SELECT md5(string_agg(t::text, '|' ORDER BY retiro_id)) FROM dipei.retiro t WHERE fk_negocio = ".NEGOCIO." AND retiro_id <= $tope->retiro",
    'facturas' => "SELECT md5(string_agg(t::text, '|' ORDER BY factura_id)) FROM dipei.factura t WHERE fk_negocio = ".NEGOCIO." AND factura_id <= $tope->factura",
    'los demás contratos' => "SELECT md5(string_agg(t::text, '|' ORDER BY compra_id)) FROM dipei.compra t WHERE fk_negocio = ".NEGOCIO." AND compra_id <> $id",
]);

DB::beginTransaction();
try {
    // El interés pendiente se cobra igual que en cualquier renovación: se hace antes para medir solo el abono
    $debe = DB::selectOne('SELECT meses_cobrar, interes FROM dipei.fn_abono_capital_interes(?, ?)', [$id, $hoy]);
    if ($debe->meses_cobrar > 0) {
        DB::select('SELECT dipei.fn_prorroga_nueva(?, ?, ?, ?, ?, ?)', [$id, NEGOCIO, USUARIO, $hoy, $debe->interes, $debe->meses_cobrar]);
    }
    $antes = $anteriores();
    $huellas = $huella();
    $gerencia = app(GerenciaService::class)->resumenPeriodo(NEGOCIO, $hoy, $hoy)['balance'];
    $cartera = app(GerenciaService::class)->cartera(NEGOCIO, $hoy);
    $abono = (int) DB::selectOne('SELECT dipei.fn_abono_capital_nuevo(?, ?, ?, ?, ?) AS id', [$id, NEGOCIO, USUARIO, $hoy, ABONO])->id;
    $datos = DB::selectOne('SELECT interes_cobrado AS interes FROM dipei.abono_capital WHERE abono_capital_id = ?', [$abono]);
    $despues = $anteriores();
    foreach ($antes as $informe => $celdas) {
        $verificar($informe, array_slice($cambios($celdas, $despues[$informe]), 0, 6), []);
    }

    foreach ($huella() as $tabla => $valor) {
        $verificar("Registros que ya existían sin tocar: $tabla", $valor, $huellas[$tabla]);
    }

    // Lo de hoy: solo se mueve por el abono
    $nuevo = app(GerenciaService::class)->resumenPeriodo(NEGOCIO, $hoy, $hoy)['balance'];
    $verificar('Gerencia hoy: lo recuperado sube el abono y los ingresos solo el interés cobrado',
        [$nuevo['recuperado'] - $gerencia['recuperado'], $nuevo['prestado'] - $gerencia['prestado'], $nuevo['ingresos'] - $gerencia['ingresos']], [ABONO, 0, (float) $datos->interes]);
    $verificar('Cartera hoy: baja el abono y sigue siendo un solo contrato',
        [$cartera['capital'] - app(GerenciaService::class)->cartera(NEGOCIO, $hoy)['capital'], $cartera['vigentes']], [ABONO, app(GerenciaService::class)->cartera(NEGOCIO, $hoy)['vigentes']]);
    $fila = array_values(array_filter($inventario($hoy, 2), fn (stdClass $f): bool => $f->compra_compra == $c->compra_compra))[0];
    $pagado = (float) DB::scalar('SELECT sum(prorroga_valor) FROM dipei.prorroga WHERE fk_compra = ? AND prorroga_activa', [$id]);
    $verificar('Inventario de hoy: el capital que queda, lo pagado de verdad y sin deuda',
        [(float) $fila->compra_valactual, (float) $fila->compra_valpro, round((float) $fila->compra_valcobrar)], [(float) $c->capital - ABONO, $pagado, 0.0]);
    $queda = DB::selectOne('SELECT compra_compra, compra_fechaco FROM dipei.compra WHERE compra_id = ?', [$id]);
    $verificar('El contrato conserva número y fecha', [$queda->compra_compra, $queda->compra_fechaco], [$c->compra_compra, $c->fecha]);

    // Al anularlo todo vuelve a como estaba
    DB::select("SELECT dipei.fn_abono_capital_anular(?, ?, ?, 'PRUEBA')", [$abono, USUARIO, NEGOCIO]);
    $verificar('Abono anulado: los informes anteriores siguen iguales', $cambios($plano($antes), $plano($anteriores())), []);
    $verificar('Abono anulado: la cartera vuelve a su valor', app(GerenciaService::class)->cartera(NEGOCIO, $hoy), $cartera);
} finally {
    DB::rollBack();
}
echo $fallas === 0 ? "\nTodo cuadra.\n" : "\nFallas: $fallas\n";
exit($fallas === 0 ? 0 : 1);
