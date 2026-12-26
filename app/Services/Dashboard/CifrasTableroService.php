<?php

namespace App\Services\Dashboard;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use InvalidArgumentException;
use stdClass;

/**
 * Cifras del tablero (GET dashboard/estadisticas). Traducción 1:1 de M_Dashboard (CodeIgniter): mismas
 * condiciones y mismos índices, solo lectura y siempre filtrado por negocio.
 *
 * Estados de compra: 1 vigente, 3 para venta, 5 separado, 8 en proceso de remate.
 * Operaciones de caja (dipei.caja_tipo.caja_operacion): 0 retroventa, 1 retroventa de vencidos,
 * 3 renovación, 4 y 33 venta, 6 abono a separado, 20 compra directa, 21 recibido (contrato nuevo).
 */
class CifrasTableroService
{
    /** Tipos de compra de menores (helpers/caja_helper.php: CAJA_TIPOS_COMPRA_MENOR) */
    public const TIPOS_COMPRA_MENOR = [1, 2];

    /**
     * Contratos con restricción por tipo: vigentes, capital, por vencer en [$fecha, $hasta], vencidos sin
     * procesar y en proceso de remate. Una fila por tipo.
     *
     * @param  list<int>  $tipos  tipos de compra con restricción permitidos (1, 3, 4)
     * @return list<stdClass>
     */
    public function cartera(int $negocio, array $tipos, string $fecha, string $hasta): array
    {
        if (! $tipos) {
            return [];
        }
        $sql = 'SELECT c.fk_tipo_compra AS tipo,
				       count(*) FILTER (WHERE c.fk_estado_compra = 1) AS vigentes,
				       coalesce(sum(c.compra_valactual) FILTER (WHERE c.fk_estado_compra = 1), 0) AS capital,
				       count(*) FILTER (WHERE c.fk_estado_compra = 1 AND c.compra_fecvenci BETWEEN ? AND ?) AS por_vencer,
				       coalesce(sum(c.compra_valactual) FILTER (WHERE c.fk_estado_compra = 1 AND c.compra_fecvenci BETWEEN ? AND ?), 0) AS por_vencer_valor,
				       count(*) FILTER (WHERE c.fk_estado_compra = 1 AND c.compra_fecvenci < ?) AS vencidos,
				       coalesce(sum(c.compra_valactual) FILTER (WHERE c.fk_estado_compra = 1 AND c.compra_fecvenci < ?), 0) AS vencidos_valor,
				       count(*) FILTER (WHERE c.fk_estado_compra = 8) AS en_remate
				  FROM dipei.compra c
				 WHERE c.compra_estado AND c.fk_negocio = ?
				   AND c.fk_estado_compra IN (1, 8)
				   AND c.fk_tipo_compra IN ('.self::listaEnteros($tipos).')
				 GROUP BY c.fk_tipo_compra
				 ORDER BY c.fk_tipo_compra';
        $f = self::fechaSql($fecha);
        $h = self::fechaSql($hasta);

        return ConsultaCi::filas($sql, [$f, $h, $f, $h, $f, $f, $negocio]);
    }

    /**
     * Vencimientos de contratos vigentes en las próximas $semanas semanas desde $fecha, agrupados por
     * semana (0 = esta semana).
     *
     * @param  list<int>  $tipos
     * @return list<stdClass>
     */
    public function vencimientosPorSemana(int $negocio, array $tipos, string $fecha, int $semanas): array
    {
        if (! $tipos) {
            return [];
        }
        $sql = 'SELECT ((c.compra_fecvenci - ?::date) / 7) AS semana, count(*) AS cantidad, coalesce(sum(c.compra_valactual), 0) AS valor
				  FROM dipei.compra c
				 WHERE c.compra_estado AND c.fk_negocio = ? AND c.fk_estado_compra = 1
				   AND c.fk_tipo_compra IN ('.self::listaEnteros($tipos).')
				   AND c.compra_fecvenci BETWEEN ?::date AND ?::date + ?::integer
				 GROUP BY 1
				 ORDER BY 1';
        $f = self::fechaSql($fecha);

        return ConsultaCi::filas($sql, [$f, $negocio, $f, $f, $semanas * 7 - 1]);
    }

    /**
     * Almacén (compra directa): artículos para venta y separados con su valor y saldo. Una sola fila.
     *
     * @param  list<int>  $tipos  tipos de compra directa permitidos (2, 5)
     */
    public function almacen(int $negocio, array $tipos): stdClass
    {
        $vacio = (object) ['para_venta' => 0, 'para_venta_valor' => 0, 'separados' => 0, 'separados_saldo' => 0];
        if (! $tipos) {
            return $vacio;
        }
        $sql = 'SELECT count(*) FILTER (WHERE c.fk_estado_compra = 3) AS para_venta,
				       coalesce(sum(c.compra_valactual) FILTER (WHERE c.fk_estado_compra = 3), 0) AS para_venta_valor,
				       count(*) FILTER (WHERE c.fk_estado_compra = 5) AS separados,
				       coalesce(sum(s.separado_saldo) FILTER (WHERE c.fk_estado_compra = 5), 0) AS separados_saldo
				  FROM dipei.compra c
				  LEFT JOIN LATERAL (SELECT s.separado_saldo FROM dipei.separado s
				                      WHERE s.fk_compra = c.compra_id AND s.fk_negocio = '.$negocio.' AND s.separado_estado AND s.separado_cancelado IS NULL
				                      ORDER BY s.separado_id DESC LIMIT 1) s ON c.fk_estado_compra = 5
				 WHERE c.compra_estado AND '.UbicacionArticulo::enSede('c', $negocio).'
				   AND c.fk_estado_compra IN (3, 5)
				   AND c.fk_tipo_compra IN ('.self::listaEnteros($tipos).')';

        return ConsultaCi::fila($sql) ?? $vacio;
    }

    /**
     * Caja del mes hasta $fecha agrupada por operación, separando el día $fecha del resto.
     * $soloNormales limita a los tipos de compra de menores, igual que el Informe de Caja.
     *
     * @return list<stdClass> operacion, hoy ('t'/'f'), cantidad, ingresos, egresos
     */
    public function cajaMes(int $negocio, string $desde, string $fecha, bool $soloNormales): array
    {
        $sql = 'SELECT ct.caja_operacion AS operacion, (c.caja_fecha = ?::date) AS hoy, count(*) AS cantidad,
				       coalesce(sum(c.caja_ingreso), 0) AS ingresos, coalesce(sum(c.caja_egreso), 0) AS egresos
				  FROM dipei.caja c
				  JOIN dipei.caja_tipo ct ON ct.caja_tipo_id = c.fk_caja_tipo
				 WHERE c.caja_activa AND c.fk_negocio = ? AND c.caja_fecha BETWEEN ? AND ?
				   AND (?::boolean OR c.fk_tipo_compra IN ('.self::listaEnteros(self::TIPOS_COMPRA_MENOR).'))
				 GROUP BY 1, 2';
        $f = self::fechaSql($fecha);

        return ConsultaCi::filas($sql, [$f, $negocio, self::fechaSql($desde), $f, $soloNormales ? 'f' : 't']);
    }

    /**
     * Ingresos y egresos por día entre $desde y $fecha (gráfico de caja del mes).
     *
     * @return list<stdClass> fecha, ingresos, egresos
     */
    public function cajaPorDia(int $negocio, string $desde, string $fecha, bool $soloNormales): array
    {
        $sql = 'SELECT c.caja_fecha AS fecha, coalesce(sum(c.caja_ingreso), 0) AS ingresos, coalesce(sum(c.caja_egreso), 0) AS egresos
				  FROM dipei.caja c
				 WHERE c.caja_activa AND c.fk_negocio = ? AND c.caja_fecha BETWEEN ? AND ?
				   AND (?::boolean OR c.fk_tipo_compra IN ('.self::listaEnteros(self::TIPOS_COMPRA_MENOR).'))
				 GROUP BY 1
				 ORDER BY 1';

        return ConsultaCi::filas($sql, [$negocio, self::fechaSql($desde), self::fechaSql($fecha), $soloNormales ? 'f' : 't']);
    }

    /**
     * Saldo acumulado de caja hasta $fecha: efectivo total del negocio (mismo cálculo que
     * M_CajaDiario::getCajaSaldoFinal). Como en el original, el saldo no se divide por tipo de compra:
     * el filtro de tipos queda desactivado a propósito (CodeIgniter enlaza siempre 't').
     */
    public function saldoCaja(int $negocio, string $fecha): float
    {
        $sql = 'SELECT coalesce(sum(c.caja_ingreso - c.caja_egreso), 0) AS saldo
				  FROM dipei.caja c
				 WHERE c.caja_activa AND c.fk_negocio = ? AND c.caja_fecha <= ?
				   AND (?::boolean OR c.fk_tipo_compra IN ('.self::listaEnteros(self::TIPOS_COMPRA_MENOR).'))';

        return (float) (ConsultaCi::fila($sql, [$negocio, self::fechaSql($fecha), 't'])->saldo ?? 0);
    }

    /**
     * WCD-AI-004: sedes de la lista con movimientos de caja en los 60 días anteriores a $hasta o en el periodo. Las cerradas
     * hace años no ensucian una respuesta de "todas las sucursales".
     *
     * @param  list<int>  $negocios
     * @return list<int>
     */
    public function conMovimientoReciente(array $negocios, string $desde, string $hasta): array
    {
        $sql = 'SELECT n.negocio_id FROM dipei.negocio n WHERE n.negocio_id IN ('.self::listaEnteros($negocios).')
				   AND EXISTS (SELECT 1 FROM dipei.caja c WHERE c.fk_negocio = n.negocio_id AND c.caja_activa
				                  AND c.caja_fecha BETWEEN LEAST(?::date, ?::date - 60) AND ?::date)';
        $h = self::fechaSql($hasta);

        return array_map(fn (stdClass $f): int => (int) $f->negocio_id, ConsultaCi::filas($sql, [self::fechaSql($desde), $h, $h]));
    }

    /**
     * WCD-AI-004: los registros que suman las cifras de cajaMes(), uno por uno y con las mismas condiciones, sin datos del cliente.
     *
     * @param  list<int>  $operaciones  dipei.caja_tipo.caja_operacion
     * @return list<stdClass> fecha, tipo, operacion, contrato, numero, ingreso, egreso, usuario
     */
    public function detalleCaja(int $negocio, string $desde, string $hasta, bool $soloNormales, array $operaciones, int $limite): array
    {
        $sql = 'SELECT c.caja_fecha AS fecha, ct.caja_tipo AS tipo, ct.caja_operacion AS operacion, c.cod_compra AS contrato, c.cod_numero AS numero,
				       coalesce(c.caja_ingreso, 0) AS ingreso, coalesce(c.caja_egreso, 0) AS egreso, u.usuario_usuario AS usuario
				  FROM dipei.caja c
				  JOIN dipei.caja_tipo ct ON ct.caja_tipo_id = c.fk_caja_tipo
				  LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
				 WHERE c.caja_activa AND c.fk_negocio = ? AND c.caja_fecha BETWEEN ? AND ?
				   AND ct.caja_operacion IN ('.self::listaEnteros($operaciones).')
				   AND (?::boolean OR c.fk_tipo_compra IN ('.self::listaEnteros(self::TIPOS_COMPRA_MENOR).'))
				 ORDER BY c.caja_fecha, ct.caja_operacion, c.caja_id LIMIT ?';

        return ConsultaCi::filas($sql, [$negocio, self::fechaSql($desde), self::fechaSql($hasta), $soloNormales ? 'f' : 't', $limite]);
    }

    /**
     * fecha_sql() de CodeIgniter: AAAA-MM-DD (o con /) válida o excepción.
     */
    public static function fechaSql(string $valor): string
    {
        $texto = trim($valor);
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }

    /**
     * lista_enteros() de CodeIgniter: enteros separados por coma para un IN (...) armado en el SQL.
     *
     * @param  list<int>  $valores
     */
    private static function listaEnteros(array $valores): string
    {
        $enteros = array_map('intval', $valores);

        return $enteros ? implode(',', $enteros) : 'NULL';
    }
}
