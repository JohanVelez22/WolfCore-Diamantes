<?php

namespace App\Services\Gerencia;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Gerencia\Gerencia;
use stdClass;

/**
 * Cifras de Gerencia › Herramientas Gerenciales (permiso 113) y de Indicadores (114). Solo lee: mismo SQL que
 * gerencia/M_Gerencia (Proyectodiamantes 3.9.0). Definiciones (iguales en pantalla, Excel, PDF y documentación):
 *   Contratos nuevos  compras con pacto de retroventa (tipos 1, 3, 4) activas, por compra_fechaco; valor = compra_valorico.
 *   Retiros           retiro tipo C activo por retiro_fecha: capital = total - sobrecosto, utilidad = sobrecosto.
 *   Perdidos          retiro tipo R (remate al almacén) y D/M (vencidos retirados).
 *   Ventas            retiro tipo V activo: valor = total, utilidad = sobrecosto.
 *   Prórrogas         prorroga activa por prorroga_fecha: valor, meses, cantidad.
 *   Tasa de retiro    retiros / (retiros + perdidos); tasa de pérdida = perdidos / (retiros + perdidos).
 *   Clase             Gerencia::sqlClase() (ORO / PLATA por la pureza del subgrupo, VEHICULOS, VARIOS).
 */
class GerenciaService
{
    /**
     * Tiempos de cada consulta (ms), para reportar el costo en la pantalla y en las pruebas.
     *
     * @var array<string, float>
     */
    public array $tiempos = [];

    /**
     * Ejecuta una consulta con parámetros y anota su tiempo bajo $nombre.
     *
     * @param  array<int, mixed>  $params
     * @return array<int, stdClass>
     */
    private function q(string $nombre, string $sql, array $params): array
    {
        $t = microtime(true);
        $r = ConsultaCi::filas($sql, $params);
        $this->tiempos[$nombre] = ($this->tiempos[$nombre] ?? 0) + round((microtime(true) - $t) * 1000, 1);

        return $r;
    }

    /**
     * Tablas por clase del período: contratos, retiros, perdidos, ventas y prórrogas.
     *
     * @return array<string, array<string, array<string, int|float>>>
     */
    public function porClase(int $negocio, string $desde, string $hasta): array
    {
        $p = [$negocio, $desde, $hasta];
        $res = ['contratos' => [], 'retiros' => [], 'perdidos' => [], 'ventas' => [], 'prorrogas' => []];
        $filas = $this->q('por_clase_contratos', 'SELECT cl.clase, count(*) AS n, sum('.CapitalContrato::original('c').') AS valor, sum(cl.peso) AS peso
			FROM dipei.compra c '.Gerencia::sqlClase('c').'
			WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_fechaco BETWEEN ? AND ?
			GROUP BY 1', $p);
        foreach ($filas as $f) {
            $res['contratos'][$f->clase] = ['n' => (int) $f->n, 'valor' => (float) $f->valor, 'peso' => (float) $f->peso];
        }
        $filas = $this->q('por_clase_retiros', "SELECT CASE WHEN r.retiro_tipo = 'C' THEN 'retiros' WHEN r.retiro_tipo = 'V' THEN 'ventas' ELSE 'perdidos' END AS tabla,
				cl.clase, count(*) AS n, sum(r.retiro_valor_total) AS valor, sum(r.retiro_valor_total - r.retiro_valor_sobre) AS capital,
				sum(r.retiro_valor_sobre) AS utilidad, sum(cl.peso) AS peso
			FROM dipei.retiro r
			JOIN dipei.compra c ON c.compra_id = r.fk_compra ".Gerencia::sqlClase('c')."
			WHERE r.fk_negocio = ? AND r.retiro_estado AND r.retiro_fecha BETWEEN ? AND ?
			  AND r.retiro_tipo IN ('C', 'V', 'R', 'D', 'M')
			GROUP BY 1, 2", $p);
        foreach ($filas as $f) {
            $res[$f->tabla][$f->clase] = ['n' => (int) $f->n, 'valor' => (float) $f->valor, 'capital' => (float) $f->capital,
                'utilidad' => (float) $f->utilidad, 'peso' => (float) $f->peso];
        }
        $filas = $this->q('por_clase_prorrogas', 'SELECT cl.clase, count(*) AS n, sum(p.prorroga_valor) AS valor, sum(p.prorroga_meses) AS meses, sum(cl.peso) AS peso
			FROM dipei.prorroga p
			JOIN dipei.compra c ON c.compra_id = p.fk_compra '.Gerencia::sqlClase('c').'
			WHERE p.fk_nego = ? AND p.prorroga_activa AND p.prorroga_fecha BETWEEN ? AND ?
			GROUP BY 1', $p);
        foreach ($filas as $f) {
            $res['prorrogas'][$f->clase] = ['n' => (int) $f->n, 'valor' => (float) $f->valor, 'meses' => (int) $f->meses, 'peso' => (float) $f->peso];
        }

        return $res;
    }

    /**
     * Suma las filas de una tabla por clase (fila TOTAL).
     *
     * @param  array<string, array<string, int|float>>  $tabla
     * @return array<string, int|float>
     */
    public static function total(array $tabla): array
    {
        $t = [];
        foreach ($tabla as $fila) {
            foreach ($fila as $k => $v) {
                $t[$k] = ($t[$k] ?? 0) + $v;
            }
        }

        return $t;
    }

    /**
     * Cartera a la fecha de trabajo: vigentes (estado 1, tipos 1, 3, 4) con su capital, vencidos sin resolver
     * y próximos a vencer en 0-7, 8-15 y 16-30 días (cantidad y capital).
     *
     * @return array<string, float>
     */
    public function cartera(int $negocio, string $fecha): array
    {
        $f = $this->q('cartera', 'SELECT count(*) AS vigentes, COALESCE(sum(compra_valorico), 0) AS capital,
				count(*) FILTER (WHERE compra_fecvenci < ?::date) AS vencidos,
				COALESCE(sum(compra_valorico) FILTER (WHERE compra_fecvenci < ?::date), 0) AS vencidos_valor,
				count(*) FILTER (WHERE compra_fecvenci BETWEEN ?::date AND ?::date + 7) AS d7,
				COALESCE(sum(compra_valorico) FILTER (WHERE compra_fecvenci BETWEEN ?::date AND ?::date + 7), 0) AS d7_valor,
				count(*) FILTER (WHERE compra_fecvenci BETWEEN ?::date + 8 AND ?::date + 15) AS d15,
				COALESCE(sum(compra_valorico) FILTER (WHERE compra_fecvenci BETWEEN ?::date + 8 AND ?::date + 15), 0) AS d15_valor,
				count(*) FILTER (WHERE compra_fecvenci BETWEEN ?::date + 16 AND ?::date + 30) AS d30,
				COALESCE(sum(compra_valorico) FILTER (WHERE compra_fecvenci BETWEEN ?::date + 16 AND ?::date + 30), 0) AS d30_valor
			FROM dipei.compra
			WHERE fk_negocio = ? AND compra_estado AND fk_estado_compra = 1 AND fk_tipo_compra IN (1, 3, 4)',
            array_merge(array_fill(0, 14, $fecha), [$negocio]));
        $r = [];
        foreach ((array) $f[0] as $k => $v) {
            $r[$k] = (float) $v;
        }

        return $r;
    }

    /**
     * Resumen de un período: tablas por clase con total, balance de capital y tasas.
     *
     * @return array{clases: array<string, mixed>, totales: array<string, array<string, int|float>>, balance: array<string, int|float>, tasa_retiro: ?float, tasa_perdida: ?float}
     */
    public function resumenPeriodo(int $negocio, string $desde, string $hasta): array
    {
        $clases = $this->porClase($negocio, $desde, $hasta);
        $tot = [];
        foreach ($clases as $tabla => $filas) {
            $tot[$tabla] = self::total($filas);
        }
        $g = fn (string $t, string $k): int|float => $tot[$t][$k] ?? 0;
        $retirados = $g('retiros', 'n');
        $perdidos = $g('perdidos', 'n');
        $recuperado = $g('retiros', 'capital') + CapitalContrato::abonado($negocio, $desde, $hasta);
        $cerrados = $retirados + $perdidos;

        return [
            'clases' => $clases,
            'totales' => $tot,
            'balance' => [
                'prestado' => $g('contratos', 'valor'),
                'recuperado' => $recuperado,
                'a_almacen' => $g('perdidos', 'capital'),
                'neto' => $g('contratos', 'valor') - $recuperado - $g('perdidos', 'capital'),
                'ingresos' => $g('retiros', 'utilidad') + $g('prorrogas', 'valor') + $g('ventas', 'utilidad'),
            ],
            'tasa_retiro' => $cerrados ? round(100 * $retirados / $cerrados, 1) : null,
            'tasa_perdida' => $cerrados ? round(100 * $perdidos / $cerrados, 1) : null,
        ];
    }

    /**
     * Series mensuales de los 12 meses que terminan en el mes de $hasta.
     *
     * @return array<int, array<string, mixed>>
     */
    public function serieMensual(int $negocio, string $hasta): array
    {
        $fin = date('Y-m-t', (int) strtotime($hasta));
        $ini = date('Y-m-01', (int) strtotime(date('Y-m-01', (int) strtotime($hasta)).' -11 month'));
        $meses = [];
        for ($m = $ini; $m <= $fin; $m = date('Y-m-01', (int) strtotime($m.' +1 month'))) {
            $meses[substr($m, 0, 7)] = ['mes' => substr($m, 0, 7), 'contratos' => 0, 'capital' => 0, 'retiros' => 0, 'retiros_capital' => 0,
                'utilidad' => 0, 'perdidos' => 0, 'ventas' => 0, 'ventas_valor' => 0, 'prorrogas' => 0, 'prorrogas_valor' => 0, 'tasa_retiro' => null];
        }
        $p = [$negocio, $ini, $fin];
        foreach ($this->q('serie_contratos', "SELECT to_char(compra_fechaco, 'YYYY-MM') AS mes, count(*) AS n, sum(".CapitalContrato::original('compra').') AS v
				FROM dipei.compra WHERE fk_negocio = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND compra_fechaco BETWEEN ? AND ?
				GROUP BY 1', $p) as $f) {
            $meses[$f->mes]['contratos'] = (int) $f->n;
            $meses[$f->mes]['capital'] = (float) $f->v;
        }
        foreach ($this->q('serie_retiros', "SELECT to_char(retiro_fecha, 'YYYY-MM') AS mes, retiro_tipo = 'C' AS cliente, retiro_tipo = 'V' AS venta,
					count(*) AS n, sum(retiro_valor_total) AS total, sum(retiro_valor_total - retiro_valor_sobre) AS capital, sum(retiro_valor_sobre) AS sobre
				FROM dipei.retiro WHERE fk_negocio = ? AND retiro_estado AND retiro_fecha BETWEEN ? AND ? AND retiro_tipo IN ('C', 'V', 'R', 'D', 'M')
				GROUP BY 1, 2, 3", $p) as $f) {
            if ($f->cliente === 't') {
                $meses[$f->mes]['retiros'] += (int) $f->n;
                $meses[$f->mes]['retiros_capital'] += (float) $f->capital;
                $meses[$f->mes]['utilidad'] += (float) $f->sobre;
            } elseif ($f->venta === 't') {
                $meses[$f->mes]['ventas'] += (int) $f->n;
                $meses[$f->mes]['ventas_valor'] += (float) $f->total;
            } else {
                $meses[$f->mes]['perdidos'] += (int) $f->n;
            }
        }
        foreach ($meses as $mes => $m) {
            $meses[$mes]['retiros_capital'] += CapitalContrato::abonado($negocio, $mes.'-01', date('Y-m-t', (int) strtotime($mes.'-01')));
        }
        foreach ($this->q('serie_prorrogas', "SELECT to_char(prorroga_fecha, 'YYYY-MM') AS mes, count(*) AS n, sum(prorroga_valor) AS v
				FROM dipei.prorroga WHERE fk_nego = ? AND prorroga_activa AND prorroga_fecha BETWEEN ? AND ?
				GROUP BY 1", $p) as $f) {
            $meses[$f->mes]['prorrogas'] = (int) $f->n;
            $meses[$f->mes]['prorrogas_valor'] = (float) $f->v;
        }
        foreach ($meses as &$m) {
            $c = $m['retiros'] + $m['perdidos'];
            $m['tasa_retiro'] = $c ? round(100 * $m['retiros'] / $c, 1) : null;
        }
        unset($m);

        return array_values($meses);
    }

    /**
     * Rankings del período: clientes por capital de contratos nuevos (con su score), avaluadores y subgrupos.
     *
     * @return array{clientes: array<int, stdClass>, avaluadores: array<int, stdClass>, subgrupos: array<int, stdClass>}
     */
    public function rankings(int $negocio, string $desde, string $hasta, int $limite = 20): array
    {
        $p = [$negocio, $desde, $hasta];
        $clientes = $this->q('ranking_clientes', "SELECT pe.persona_cedula AS cedula, btrim(pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente,
				count(*) AS contratos, sum(".CapitalContrato::original('c').') AS capital, s.score, s.segmento
			FROM dipei.compra c
			JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
			LEFT JOIN dipei.cliente_score s ON s.fk_persona = c.fk_persona AND s.fk_negocio = c.fk_negocio
			WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_fechaco BETWEEN ? AND ?
			GROUP BY 1, 2, 5, 6 ORDER BY capital DESC, contratos DESC LIMIT ?', array_merge($p, [$limite]));
        $avaluadores = $this->q('ranking_avaluadores', 'WITH nuevos AS (
				SELECT c.fk_avaluador, count(*) AS contratos, sum('.CapitalContrato::original('c').') AS capital, sum(cl.peso) AS peso
				FROM dipei.compra c '.Gerencia::sqlClase('c')."
				WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_fechaco BETWEEN ? AND ?
				GROUP BY 1
			), cierres AS (
				SELECT c.fk_avaluador, count(*) FILTER (WHERE r.retiro_tipo = 'C') AS retiros, count(*) FILTER (WHERE r.retiro_tipo IN ('R', 'D', 'M')) AS perdidos
				FROM dipei.retiro r JOIN dipei.compra c ON c.compra_id = r.fk_compra
				WHERE r.fk_negocio = ? AND r.retiro_estado AND r.retiro_fecha BETWEEN ? AND ? AND r.retiro_tipo IN ('C', 'R', 'D', 'M')
				GROUP BY 1
			)
			SELECT btrim(a.avaluador_nombre) AS avaluador, COALESCE(n.contratos, 0) AS contratos, COALESCE(n.capital, 0) AS capital,
				COALESCE(n.peso, 0) AS peso, COALESCE(x.retiros, 0) AS retiros, COALESCE(x.perdidos, 0) AS perdidos
			FROM dipei.avaluador a
			LEFT JOIN nuevos n ON n.fk_avaluador = a.avaluador_id
			LEFT JOIN cierres x ON x.fk_avaluador = a.avaluador_id
			WHERE n.fk_avaluador IS NOT NULL OR x.fk_avaluador IS NOT NULL
			ORDER BY capital DESC, contratos DESC LIMIT ?", array_merge($p, $p, [$limite]));
        $subgrupos = $this->q('ranking_subgrupos', "SELECT COALESCE(btrim(s.subgrupo_nombre), 'SIN SUBGRUPO') AS subgrupo, count(*) AS articulos,
				sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) AS peso, sum(".CapitalContrato::enFecha('c', 'd', '0001-01-01')['articulo'].') AS valor
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id
			LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo
			WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_fechaco BETWEEN ? AND ?
			GROUP BY 1 ORDER BY valor DESC LIMIT ?', array_merge($p, [$limite]));

        return ['clientes' => $clientes, 'avaluadores' => $avaluadores, 'subgrupos' => $subgrupos];
    }

    /**
     * Operacional por usuario (cajero) en el período: contratos, prórrogas, retiros y ventas que registró
     * (cantidad y valor) y sus movimientos de caja activos (ingresos y egresos).
     *
     * @return array<int, stdClass>
     */
    public function operacional(int $negocio, string $desde, string $hasta): array
    {
        $p = [$negocio, $desde, $hasta];

        return $this->q('operacional', "WITH ops AS (
				SELECT fk_usuario, 'contratos' AS op, count(*) AS n, sum(".CapitalContrato::original('compra').") AS v FROM dipei.compra
				 WHERE fk_negocio = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND compra_fechaco BETWEEN ? AND ? GROUP BY 1
				UNION ALL
				SELECT fk_usuario, 'prorrogas', count(*), sum(prorroga_valor) FROM dipei.prorroga
				 WHERE fk_nego = ? AND prorroga_activa AND prorroga_fecha BETWEEN ? AND ? GROUP BY 1
				UNION ALL
				SELECT fk_usuario, CASE WHEN retiro_tipo = 'V' THEN 'ventas' ELSE 'retiros' END, count(*), sum(retiro_valor_total) FROM dipei.retiro
				 WHERE fk_negocio = ? AND retiro_estado AND retiro_fecha BETWEEN ? AND ? AND retiro_tipo IN ('C', 'V') GROUP BY 1, 2
				UNION ALL
				SELECT fk_usuario, 'ingresos', count(*), sum(caja_ingreso) FROM dipei.caja
				 WHERE fk_negocio = ? AND caja_activa AND caja_fecha BETWEEN ? AND ? GROUP BY 1
				UNION ALL
				SELECT fk_usuario, 'egresos', count(*), sum(caja_egreso) FROM dipei.caja
				 WHERE fk_negocio = ? AND caja_activa AND caja_fecha BETWEEN ? AND ? GROUP BY 1
			)
			SELECT COALESCE(u.usuario_usuario, 'SIN USUARIO') AS usuario,
				COALESCE(sum(n) FILTER (WHERE op = 'contratos'), 0) AS contratos, COALESCE(sum(v) FILTER (WHERE op = 'contratos'), 0) AS contratos_valor,
				COALESCE(sum(n) FILTER (WHERE op = 'prorrogas'), 0) AS prorrogas, COALESCE(sum(v) FILTER (WHERE op = 'prorrogas'), 0) AS prorrogas_valor,
				COALESCE(sum(n) FILTER (WHERE op = 'retiros'), 0) AS retiros, COALESCE(sum(v) FILTER (WHERE op = 'retiros'), 0) AS retiros_valor,
				COALESCE(sum(n) FILTER (WHERE op = 'ventas'), 0) AS ventas, COALESCE(sum(v) FILTER (WHERE op = 'ventas'), 0) AS ventas_valor,
				COALESCE(sum(v) FILTER (WHERE op = 'ingresos'), 0) AS caja_ingresos, COALESCE(sum(v) FILTER (WHERE op = 'egresos'), 0) AS caja_egresos,
				COALESCE(sum(n) FILTER (WHERE op = 'ingresos'), 0) AS caja_movimientos
			FROM ops LEFT JOIN dipei.usuario u ON u.usuario_id = ops.fk_usuario
			GROUP BY 1 ORDER BY caja_ingresos DESC, contratos DESC", array_merge($p, $p, $p, $p, $p));
    }

    /**
     * Resumen automático en texto: frases con reglas fijas a partir del período actual ($a), el anterior ($b)
     * y la cartera ($c). Umbrales: tasa de retiro 1 punto; contratos, ventas y prórrogas 5 %.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @param  array<string, float>  $c
     * @return array<int, array{tono: string, texto: string}>
     */
    public function insights(array $a, array $b, array $c): array
    {
        $frases = [];
        $pct = fn ($x, $y) => $y > 0 ? round(100 * ($x - $y) / $y, 1) : null;
        $num = fn ($v): string => number_format((float) $v, 0, ',', '.');
        $coma = fn ($v): string => str_replace('.', ',', (string) $v);
        if ($a['tasa_retiro'] !== null && $b['tasa_retiro'] !== null) {
            $d = round($a['tasa_retiro'] - $b['tasa_retiro'], 1);
            if (abs($d) >= 1) {
                $frases[] = ['tono' => $d > 0 ? 'success' : 'warning', 'texto' => 'La tasa de retiro '.($d > 0 ? 'subió ' : 'bajó ')
                    .$coma(abs($d)).' puntos frente al período anterior ('.$coma($b['tasa_retiro']).' % → '.$coma($a['tasa_retiro']).' %).'];
            } else {
                $frases[] = ['tono' => 'info', 'texto' => 'La tasa de retiro se mantuvo estable ('.$coma($a['tasa_retiro']).' %).'];
            }
        }
        foreach (['contratos' => ['contratos nuevos', 'n'], 'ventas' => ['ventas', 'valor'], 'prorrogas' => ['prórrogas', 'valor']] as $t => $d) {
            $x = $a['totales'][$t][$d[1]] ?? 0;
            $y = $b['totales'][$t][$d[1]] ?? 0;
            $v = $pct($x, $y);
            if ($v !== null && abs($v) >= 5) {
                $frases[] = ['tono' => $v > 0 ? 'success' : 'warning', 'texto' => 'Las '.$d[0].' '.($v > 0 ? 'crecieron ' : 'cayeron ')
                    .$coma(abs($v)).' % ('.($d[1] === 'n' ? $num($y).' → '.$num($x) : '$ '.$num($y).' → $ '.$num($x)).').'];
            } elseif ($y == 0 && $x > 0) {
                $frases[] = ['tono' => 'info', 'texto' => 'Hubo '.$d[0].' por '.($d[1] === 'n' ? $num($x) : '$ '.$num($x)).' (el período anterior no tuvo).'];
            }
        }
        $neto = $a['balance']['neto'];
        if ($neto != 0) {
            $frases[] = ['tono' => $neto > 0 ? 'success' : 'warning', 'texto' => 'El capital en contratos '.($neto > 0 ? 'creció' : 'disminuyó')
                .' $ '.$num(abs($neto)).' (prestado $ '.$num($a['balance']['prestado']).', recuperado $ '.$num($a['balance']['recuperado'])
                .', al almacén $ '.$num($a['balance']['a_almacen']).').'];
        }
        if ($c['d7'] > 0) {
            $frases[] = ['tono' => 'warning', 'texto' => $num($c['d7']).' contrato'.($c['d7'] > 1 ? 's' : '').' por $ '.$num($c['d7_valor'])
                .' vence'.($c['d7'] > 1 ? 'n' : '').' en los próximos 7 días: conviene avisar a los clientes (Pre-vencimientos).'];
        }
        if ($c['vencidos'] > 0) {
            $frases[] = ['tono' => 'danger', 'texto' => 'Hay '.$num($c['vencidos']).' contratos vencidos sin resolver por $ '.$num($c['vencidos_valor']).' ('
                .($c['capital'] > 0 ? $coma(round(100 * $c['vencidos_valor'] / $c['capital'], 1)) : '0').' % del capital vigente).'];
        }
        $mayor = null;
        foreach ($a['clases']['contratos'] as $clase => $f) {
            if (! $mayor || $f['valor'] > $a['clases']['contratos'][$mayor]['valor']) {
                $mayor = $clase;
            }
        }
        if ($mayor && ! empty($a['totales']['contratos']['valor'])) {
            $frases[] = ['tono' => 'info', 'texto' => (Gerencia::CLASES[$mayor] ?? $mayor).' representa el '
                .$coma(round(100 * $a['clases']['contratos'][$mayor]['valor'] / $a['totales']['contratos']['valor'], 1))
                .' % del capital de los contratos nuevos.'];
        }
        if (! $frases) {
            $frases[] = ['tono' => 'info', 'texto' => 'No hay movimientos en el período elegido.'];
        }

        return $frases;
    }

    /**
     * Calificación de la tasa de retiro: Excelente >= 85, Buena >= 70, Regular >= 55, Baja < 55.
     *
     * @return array{0: string, 1: string}
     */
    public static function calificacion(?float $tasa): array
    {
        if ($tasa === null) {
            return ['—', 'secondary'];
        }

        return $tasa >= 85 ? ['Excelente', 'success'] : ($tasa >= 70 ? ['Buena', 'green'] : ($tasa >= 55 ? ['Regular', 'warning'] : ['Baja', 'danger']));
    }
}
