<?php

namespace App\Services\Informes;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use InvalidArgumentException;
use stdClass;

/**
 * Informes › Inventario: traducción 1:1 de informes/M_Inventario (Proyectodiamantes 3.9.0) y de
 * M_GlobalMisc::getGrupos. Solo lectura.
 *
 * Arma el mismo SQL que el constructor de consultas de CodeIgniter, en el mismo orden. Como en el original,
 * las fechas (validadas con fechaSql) y los enteros (convertidos con (int)) van escritos en el SQL; los
 * valores que escribe el usuario (precios, gramos, subgrupo) van como parámetros.
 *
 * Parámetros ($p, ver InventarioController::parametrosConsulta): negocioID, tipoCompras, estadoArticulos,
 * fechaDesde, fechaHasta, fechaLimite, opcionDescripcion (1 por artículo, 2 por contrato, 3 acumulado),
 * subgrupoCompras, valorPlazo, sobrecosto, informeGlobal, prMayor, prMenor, prMayor1, prMenor1, grMayor, grMenor.
 */
class InventarioService
{
    /**
     * Grupos de artículos para el desplegable: '' => "Seleccione el Grupo" y grupo_id => grupo_nombre.
     *
     * @return array<int|string, string>
     */
    public function grupos(): array
    {
        $grupos = ['' => 'Seleccione el Grupo'];
        foreach (ConsultaCi::filas('SELECT "grupo_id", "grupo_nombre" FROM "dipei"."grupo"') as $fila) {
            $grupos[$fila->grupo_id] = $fila->grupo_nombre;
        }

        return $grupos;
    }

    /**
     * Negocios que suma el informe global (encabezado).
     *
     * @return list<stdClass> negocio_globus, nombre
     */
    public function negociosInformeGlobal(): array
    {
        return ConsultaCi::filas("SELECT negocio_globus, COALESCE(NULLIF(TRIM(negocio_nombre_alias), ''), negocio_globus) AS nombre
			FROM \"dipei\".\"negocio\" WHERE \"negocio_estado\" = ? AND \"estado_informe_global\" = ? ORDER BY \"negocio_globus\" ASC", ['t', 't']);
    }

    /**
     * Inventario a una fecha (o rango) del tipo de compra. $tipoInventario: 1 contratos, 2 compra directa.
     *
     * @param  array<string, mixed>  $p
     * @return list<stdClass>
     */
    public function detallado(array $p, int|string|null $tipoInventario): array
    {
        $p = $this->sanear($p);
        if ($p['fechaLimite'] == '') {
            $p['fechaLimite'] = $p['fechaHasta'];
        }
        $where = [];
        $valores = [];
        if (! empty($p['subgrupoCompras'])) {
            $where[] = '"subgrupo_id" IN ('.implode(',', array_fill(0, count($p['subgrupoCompras']), '?')).')';
            array_push($valores, ...array_values($p['subgrupoCompras']));
        }
        if ($p['valorPlazo'] > 0) {
            $where[] = '"compra_plazo" = '.(int) $p['valorPlazo'];
        }
        [$fechaCompra, $fechaRetiro] = $this->fechas($p);
        $condicionEstados = $this->condicionEstados($p, $tipoInventario);
        $this->filtrosPrecioGramo($p, $tipoInventario, $where, $valores);
        $this->filtrosSeparados($p, $tipoInventario, $where);
        $subconsulta = $this->subconsulta($p, $fechaCompra, $fechaRetiro, $condicionEstados, false);
        $where[] = '"n"."negocio_estado" = \'true\'';
        if (! empty($p['informeGlobal'])) {
            $where[] = '"n"."estado_informe_global" = \'true\'';
        }
        $where[] = '"deco_estado" = \'true\'';
        $where[] = "compra_id in ($subconsulta)";
        if ($p['sobrecosto']) {
            $where[] = "compra_sobre < '0.10'";
        }
        if ($p['opcionDescripcion'] == 3) {
            $orden = '"s"."subgrupo_nombre" ASC';
        } elseif (! empty($p['informeGlobal'])) {
            $orden = '"n"."negocio_globus" ASC';
        } else {
            $orden = '"c"."compra_compra" ASC';
        }
        $sql = 'SELECT '.$this->columnas($p, $tipoInventario).'
FROM "dipei"."compra" "c"
JOIN "dipei"."deco" "d" ON "c"."compra_id"= "d"."fk_compra"
JOIN "dipei"."subgrupo" "s" ON "d"."fk_subgrupo"= "s"."subgrupo_id"
JOIN "dipei"."negocio" "n" ON "n"."negocio_id" = "c"."fk_negocio"
WHERE '.implode("\nAND ", $where)."\nORDER BY ".$orden;

        return ConsultaCi::filas($sql, $valores);
    }

    /**
     * Inventario de vehículos (contratos en estado 1 o 2) con los mismos filtros de fecha y plazo.
     *
     * @param  array<string, mixed>  $p
     * @return list<stdClass>
     */
    public function vehiculos(array $p): array
    {
        $p = $this->sanear($p);
        if ($p['fechaLimite'] == '') {
            $p['fechaLimite'] = $p['fechaHasta'];
        }
        $f = $p['fechaLimite'];
        $comunes = "n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_valactual, ((SELECT COALESCE(SUM(prorroga_valor),0) FROM dipei.prorroga WHERE fk_compra=c.compra_id AND prorroga_activa=TRUE AND prorroga_fecha<='$f'))AS compra_valpro, (CASE WHEN ('$f'::date = compra_fechaco::date) THEN 1 ELSE (extract(YEAR FROM age('$f' ,compra_fechaco))*12 + date_part('month', age('$f', compra_fechaco)) + CASE WHEN date_part('days', age('$f', compra_fechaco)) > 0 THEN 1 ELSE 0 END ) END) as compra_tiempo";
        $columnas = match ((int) $p['opcionDescripcion']) {
            1 => $comunes.', vehiculo_placa, vehiculo_modelo, vehiculo_clase, vehiculo_marca, vehiculo_cilindraje, vehiculo_observacion',
            2 => $comunes,
            default => '*',
        };
        $where = [];
        if ($p['valorPlazo'] > 0) {
            $where[] = '"compra_plazo" = '.(int) $p['valorPlazo'];
        }
        [$fechaCompra, $fechaRetiro] = $this->fechas($p);
        $subconsulta = $this->subconsulta($p, $fechaCompra, $fechaRetiro, 'c1.fk_estado_compra IN (1, 2)', true);
        $where[] = '"n"."negocio_estado" = \'true\'';
        $where[] = "compra_id in ($subconsulta)";
        $where[] = '"v"."vehiculo_estado" = true';
        $orden = ! empty($p['informeGlobal']) ? '"n"."negocio_globus" ASC' : '"c"."compra_id" ASC';
        $sql = 'SELECT '.$columnas.'
FROM "dipei"."compra" "c"
JOIN "dipei"."vehiculo" "v" ON "c"."compra_id"= "v"."fk_compra"
JOIN "dipei"."negocio" "n" ON "n"."negocio_id" = "c"."fk_negocio"
WHERE '.implode("\nAND ", $where)."\nORDER BY ".$orden;

        return ConsultaCi::filas($sql);
    }

    /** Columnas según tipo de inventario y descripción (M_Inventario::seleccionInventario). */
    private function columnas(array $p, int|string|null $tipoInventario): string
    {
        $f = $p['fechaLimite'];
        $descripcion = (int) $p['opcionDescripcion'];
        if ($tipoInventario == 1) {
            // WCD-FIX-053: con abonos a capital, cada fecha se lee con el capital de ese día y lo pagado son los pesos de las renovaciones
            ['capital' => $capital, 'articulo' => $valor, 'valpro' => $valpro, 'abonado' => $abonado] = CapitalContrato::enFecha('c', 'd', $f);
            $renovado = "(SELECT COALESCE(SUM(prorroga_valor),0) FROM dipei.prorroga WHERE fk_compra=c.compra_id AND prorroga_activa=TRUE AND prorroga_fecha<='$f')";
            $mesesPagos = "(SELECT COALESCE(SUM(prorroga_meses),0) FROM dipei.prorroga WHERE fk_compra=c.compra_id AND prorroga_activa=TRUE AND prorroga_fecha<='$f')";
            $parte = "round($renovado * $valor / NULLIF($capital, 0))";

            return match ($descripcion) {
                1 => "n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, $valor as compra_valactual, (CASE WHEN $abonado THEN $parte ELSE $mesesPagos * (compra_sobre * $valor) END) AS compra_valpro, $mesesPagos AS compra_pagado, (CASE WHEN ('$f'::date = compra_fechaco::date) THEN 1 ELSE (extract(YEAR FROM age('$f' ,compra_fechaco))*12 + date_part('month', age('$f', compra_fechaco))) - (CASE WHEN $abonado THEN $mesesPagos ELSE $renovado/(CASE WHEN($capital * compra_sobre)=0 THEN 1 ELSE ($capital * compra_sobre)END) END) + (CASE WHEN (date_part('days', age('$f', compra_fechaco))) >= 1 THEN 1 ELSE 0 END) END) AS compra_valcobrar, subgrupo_nombre, deco_descrip, deco_peso, $valor AS deco_valor, deco_valminven, deco_valsal",
                2 => "n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, $capital AS compra_valactual, (CASE WHEN $abonado THEN $renovado ELSE $valpro END) AS compra_valpro, $capital * compra_sobre * (extract(YEAR FROM age('$f', compra_fechaco))*12 + date_part('month', age('$f', compra_fechaco)) + (CASE WHEN ('$f'::date = compra_fechaco::date) THEN 1 ELSE (CASE WHEN (date_part('days', age('$f', compra_fechaco))) > 0 THEN 1 ELSE 0 END)END)) - $valpro AS compra_valcobrar, $valpro/(CASE WHEN($capital * compra_sobre)=0 THEN 1 ELSE ($capital * compra_sobre)END)-  ((SELECT COALESCE(SUM(prorroga_meses), 0) FROM dipei.prorroga WHERE fk_compra=c.compra_id AND prorroga_fecha > '$f' AND prorroga_activa = TRUE)) AS compra_pagado, subgrupo_nombre, deco_peso, $valor AS deco_valor, deco_valminven, deco_valsal",
                3 => "n.negocio_globus,compra_compra,subgrupo_id, subgrupo_nombre, (SELECT COUNT(*) FROM dipei.deco dc WHERE dc.fk_compra=c.compra_id AND deco_estado=TRUE) AS articulos, $valor as valor, ($valor * compra_sobre * CASE WHEN ('$f'::date = compra_fechaco::date) THEN 1 ELSE (extract(YEAR FROM age('$f', compra_fechaco))*12 + date_part('month', age('$f', compra_fechaco)) + CASE WHEN date_part('day', age('$f', compra_fechaco))>0 THEN 1 ELSE 0 END)END) - $mesesPagos * (compra_sobre * $valor) AS tcobrar, (CASE WHEN $abonado THEN $parte ELSE $mesesPagos * (compra_sobre * $valor) END) AS pagado",
                default => '*',
            };
        }
        if ($tipoInventario == 2) {
            return match ($descripcion) {
                1 => 'n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, compra_valactual, compra_valpro, subgrupo_nombre, deco_descrip, deco_peso, deco_valor, deco_valminven, deco_valsal',
                2 => 'n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, compra_valactual, subgrupo_nombre, deco_peso, deco_valor, deco_valminven, deco_valsal',
                3 => 'n.negocio_globus,compra_compra, compra_sobre, compra_fechaco, compra_valactual as valor, subgrupo_id, subgrupo_nombre, 0 AS tcobrar, 0 AS pagado, (SELECT COUNT(*) FROM dipei.deco WHERE deco_estado=TRUE AND fk_compra=c.compra_id) AS articulos',
                default => '*',
            };
        }

        return '*';
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{0: string, 1: string} condiciones de fecha de compra y de retiro (terminadas en AND)
     */
    private function fechas(array $p): array
    {
        if (! empty($p['fechaDesde']) && ! empty($p['fechaHasta'])) {
            return ["COALESCE(c1.compra_fecha_inventario, c1.compra_fechaco) BETWEEN '{$p['fechaDesde']}' AND '{$p['fechaHasta']}' AND",
                "r.retiro_fecha BETWEEN '{$p['fechaDesde']}' AND '{$p['fechaHasta']}' AND"];
        }
        if (! empty($p['fechaLimite'])) {
            $limiteRetiros = date('Y-m-d', (int) strtotime('+1 day', (int) strtotime($p['fechaLimite'])));

            return ["COALESCE(c1.compra_fecha_inventario, c1.compra_fechaorig)<='{$p['fechaLimite']}' AND", "r.retiro_fecha<'$limiteRetiros' AND"];
        }

        return ['', ''];
    }

    /** Estados del inventario: contratos 1, 2, 8; compra directa 3, 4, 5 (4, 5 con estadoArticulos 5) y bajas posteriores. */
    private function condicionEstados(array $p, int|string|null $tipoInventario): string
    {
        $estados = '';
        if ($tipoInventario == 1) {
            $estados = '1, 2, 8';
        } elseif ($tipoInventario == 2) {
            $estados = isset($p['estadoArticulos']) && $p['estadoArticulos'] == 5 ? '4, 5' : '3, 4, 5';
        }
        if ($tipoInventario == 2 && $estados === '3, 4, 5' && $p['fechaLimite'] != '') {
            $siguiente = date('Y-m-d', (int) strtotime('+1 day', (int) strtotime(self::fechaSql($p['fechaLimite']))));

            return "(c1.fk_estado_compra IN ($estados) OR (c1.fk_estado_compra = 6 AND (SELECT max(h.fecha_hora_modificacion) FROM dipei.historial_estado_compra h WHERE h.compra_id = c1.compra_id AND h.estado_nuevo = '6') >= '$siguiente'))";
        }

        return "c1.fk_estado_compra IN ($estados)";
    }

    /**
     * Rangos de precio de compra, de venta y de gramos (solo por artículo), como where('campo >=', valor).
     *
     * @param  list<string>  $where
     * @param  list<mixed>  $valores
     */
    private function filtrosPrecioGramo(array $p, int|string|null $tipoInventario, array &$where, array &$valores): void
    {
        if (! (($tipoInventario == 1 || $tipoInventario == 2) && $p['opcionDescripcion'] == 1)) {
            return;
        }
        foreach ([['prMenor', 'prMayor', 'deco_valor'], ['prMenor1', 'prMayor1', 'deco_valminven'], ['grMenor', 'grMayor', 'deco_peso']] as [$menor, $mayor, $campo]) {
            $desde = $p[$menor] ?? null;
            $hasta = $p[$mayor] ?? null;
            if (! empty($desde)) {
                $where[] = "\"$campo\" >= ?";
                $valores[] = $desde;
            }
            if (! empty($hasta)) {
                $where[] = "\"$campo\" <= ?";
                $valores[] = $hasta;
            }
        }
    }

    /**
     * Separados a la fecha: se excluyen en el acumulado de compra directa y con un estado distinto de 5;
     * con estadoArticulos 5 se muestran solo los separados.
     *
     * @param  list<string>  $where
     */
    private function filtrosSeparados(array $p, int|string|null $tipoInventario, array &$where): void
    {
        $estado = $p['estadoArticulos'] ?? null;
        $directa = in_array($tipoInventario, [2, 5]);
        if (($p['opcionDescripcion'] == 3 && in_array($p['tipoCompras'], [2, 5])) || (isset($estado) && $estado != 5 && $directa)) {
            $mas = '';
            if ($p['fechaLimite'] != '') {
                $mas = " AND s.separado_fecha <'{$p['fechaLimite']}' AND (s.separado_cancelado IS NULL OR s.separado_cancelado > '{$p['fechaLimite']}')";
            }
            if ($p['opcionDescripcion'] != 3 && $p['fechaDesde'] != '') {
                $mas = " AND s.separado_fecha BETWEEN '{$p['fechaDesde']}' AND '{$p['fechaHasta']}' AND (s.separado_cancelado IS NULL OR s.separado_cancelado > '{$p['fechaHasta']}')";
            }
            $where[] = "c.compra_id NOT IN (SELECT fk_compra FROM dipei.separado s WHERE s.fk_compra=c.compra_id AND s.separado_estado=TRUE $mas)";
        }
        if (isset($estado) && $estado == 5 && $directa) {
            $mas = '';
            if ($p['fechaLimite'] != '') {
                $mas = " AND s.separado_fecha <'{$p['fechaLimite']}' AND (s.separado_cancelado IS NULL OR s.separado_cancelado > '{$p['fechaLimite']}')";
            }
            if ($p['fechaDesde'] != '') {
                $mas = " AND s.separado_fecha BETWEEN '{$p['fechaDesde']}' AND '{$p['fechaHasta']}' AND (s.separado_cancelado IS NULL OR s.separado_cancelado > '{$p['fechaHasta']}')";
            }
            $where[] = "c.compra_id IN (SELECT fk_compra FROM dipei.separado s WHERE s.fk_compra=c.compra_id AND s.separado_estado=TRUE $mas)";
        }
    }

    /** Compras que estaban en el inventario a la fecha (del negocio, o de todos si es global). */
    private function subconsulta(array $p, string $fechaCompra, string $fechaRetiro, string $condicionEstados, bool $vehiculos): string
    {
        $tipo = $p['tipoCompras'];
        if (! empty($p['informeGlobal'])) {
            return "SELECT compra_id FROM dipei.compra c1 WHERE $fechaCompra c1.compra_estado=true AND $condicionEstados AND c1.fk_tipo_compra=$tipo EXCEPT ((SELECT fk_compra FROM dipei.retiro r WHERE $fechaRetiro r.retiro_estado=true AND r.fk_tipo_compra=$tipo) UNION (SELECT rd.fk_compra FROM dipei.retiro r JOIN dipei.retiro_detalle rd ON rd.fk_retiro=r.retiro_id WHERE $fechaRetiro r.retiro_estado=true AND r.fk_tipo_compra=$tipo))";
        }
        $negocio = $p['negocioID'];

        return "SELECT compra_id FROM dipei.compra c1 WHERE $fechaCompra c1.compra_estado=true AND $condicionEstados AND c1.fk_negocio= $negocio AND c1.fk_tipo_compra=$tipo EXCEPT ((SELECT fk_compra FROM dipei.retiro r WHERE $fechaRetiro r.retiro_estado=true AND r.fk_negocio=$negocio AND r.fk_tipo_compra=$tipo) UNION (SELECT rd.fk_compra FROM dipei.retiro r JOIN dipei.retiro_detalle rd ON rd.fk_retiro=r.retiro_id WHERE $fechaRetiro r.retiro_estado=true AND r.fk_negocio=$negocio AND r.fk_tipo_compra=$tipo))";
    }

    /**
     * sanearParametros(): fechas válidas y enteros en los valores que se escriben en el SQL.
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function sanear(array $p): array
    {
        foreach (['fechaLimite', 'fechaDesde', 'fechaHasta'] as $campo) {
            if (isset($p[$campo]) && $p[$campo] !== '') {
                $p[$campo] = self::fechaSql($p[$campo]);
            }
        }
        foreach (['tipoCompras', 'negocioID', 'valorPlazo', 'opcionDescripcion', 'estadoArticulos'] as $campo) {
            if (isset($p[$campo]) && $p[$campo] !== '') {
                $p[$campo] = (int) $p[$campo];
            }
        }
        foreach (['fechaLimite', 'fechaDesde', 'fechaHasta', 'negocioID', 'tipoCompras'] as $campo) {
            $p[$campo] ??= null;
        }

        return $p;
    }

    /** fecha_sql() de CodeIgniter: AAAA-MM-DD (o con /) que exista; si no, excepción. */
    public static function fechaSql(mixed $valor): string
    {
        $texto = trim((string) $valor);
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $partes) || ! checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }

    /** fechas_validas(): cada fecha vacía o aceptada por fechaSql. */
    public static function fechasValidas(mixed ...$fechas): bool
    {
        foreach ($fechas as $fecha) {
            if ($fecha === null || trim((string) $fecha) === '') {
                continue;
            }
            try {
                self::fechaSql($fecha);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return true;
    }

    /**
     * M_GlobalMisc::getInventariosCerrados: los 24 inventarios cerrados más recientes del negocio (app móvil).
     *
     * @return list<stdClass>
     */
    public function inventariosCerrados(int|string $negocioId): array
    {
        return ConsultaCi::filas('SELECT "inventario_id" AS "idInventario", "inv_fecha" AS "fechaIncio", "inv_fecha_cierre" AS "fechaCierre"
FROM "dipei"."inventario"
WHERE "fk_negocio" = ?
AND "inv_estado" = \'true\'
ORDER BY "inventario_id" DESC
 LIMIT 24', [(string) $negocioId]);
    }

    /**
     * M_Inventario::getContratosInventario: contratos de un inventario de la app móvil del negocio, con su
     * fecha y estado de conteo ('t' inventariado, otro faltante).
     *
     * @return list<stdClass>
     */
    public function contratosInventario(string $inventarioId, int|string $negocioId): array
    {
        return ConsultaCi::filas('SELECT "C"."compra_compra", "TC"."descripcion_compra" AS "tipoCompra", "ID"."invdetalle_fecha" AS "fecha", "ID"."invdetalle_estado" AS "estado"
FROM "dipei"."compra" "C"
JOIN "dipei"."tipo_compra" "TC" ON "TC"."tipo_compra_id" = "C"."fk_tipo_compra"
JOIN "dipei"."inventario_detalle" "ID" ON "ID"."fk_compra" = "C"."compra_id"
JOIN "dipei"."inventario" "I" ON "I"."inventario_id" = "ID"."fk_inventario"
WHERE "I"."inventario_id" = ?
AND "I"."fk_negocio" = ?
ORDER BY "fecha" ASC', [$inventarioId, (string) $negocioId]);
    }
}
