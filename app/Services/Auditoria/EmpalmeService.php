<?php

namespace App\Services\Auditoria;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Compara el programa actual con el nuevo sobre dos copias de la base, sin escribir en ninguna (WCD-FIN-009).
 *
 * Por qué existe: la paridad compara Laravel con Proyectodiamantes 3.9.0, pero lo que hoy usan las sedes es el programa
 * original, con otras funciones en la base. Antes de reemplazarlo hay que saber si el nuevo cobra lo mismo.
 *
 * Qué compara:
 *  - totales(): las mismas sumas por sede en las dos bases (contratos, renovaciones, retiros, caja...).
 *  - cobros(): cada retroventa y renovación que cobró el programa actual, recalculada con fn_compra_liquidacion, la
 *    función con la que cobra el nuevo.
 *  - renovacionesRechazadas(): renovaciones que hoy se aceptan y que fn_prorroga_nueva no dejaría hacer.
 *  - vencimientos(): días que cambia el vencimiento con la regla nueva (día hábil y corte de fin de mes).
 *
 * Todo corre en transacciones READ ONLY y solo contra copias desechables (nombre terminado en _prueba, _test o
 * _sintetica). Los resultados llevan ids técnicos, sedes, fechas y valores; nunca datos de clientes.
 */
class EmpalmeService
{
    private const PATRON_COPIA = '/_(prueba|test|sintetica)$/';

    /** Concepto => [tabla y condición, columna de sede, columna de fecha, suma]. Solo tablas y columnas de los dos esquemas. */
    private const TOTALES = [
        'Contratos y compras' => ['dipei.compra WHERE compra_estado', 'fk_negocio', 'compra_fechaco', 'compra_valorico'],
        'Renovaciones' => ['dipei.prorroga WHERE prorroga_activa', 'fk_nego', 'prorroga_fecha', 'prorroga_valor'],
        'Retroventas' => ["dipei.retiro WHERE retiro_estado AND retiro_tipo = 'C'", 'fk_negocio', 'retiro_fecha', 'retiro_valor_total'],
        'Ventas' => ["dipei.retiro WHERE retiro_estado AND retiro_tipo = 'V'", 'fk_negocio', 'retiro_fecha', 'retiro_valor_total'],
        'Otros retiros' => ["dipei.retiro WHERE retiro_estado AND retiro_tipo NOT IN ('C', 'V')", 'fk_negocio', 'retiro_fecha', 'retiro_valor_total'],
        'Separados' => ['dipei.separado WHERE separado_estado', 'fk_negocio', 'separado_fecha', 'separado_valor'],
        'Abonos de separados' => ['dipei.abono WHERE abono_estado', 'fk_negocio', 'abono_fecha', 'abono_valor'],
        'Movimientos' => ['dipei.movimiento WHERE movimiento_activo', 'fk_negocio', 'movimiento_fecha', 'movimiento_valor'],
        'Facturas' => ['dipei.factura WHERE factura_estado', 'fk_negocio', 'factura_fecha', 'factura_total'],
        'Caja, ingresos' => ['dipei.caja WHERE caja_activa', 'fk_negocio', 'caja_fecha', 'caja_ingreso'],
        'Caja, egresos' => ['dipei.caja WHERE caja_activa', 'fk_negocio', 'caja_fecha', 'caja_egreso'],
    ];

    /** Renovaciones activas con lo que el contrato tenía pagado antes de cada una y los meses que debía ese día. */
    private const RENOVACIONES = 'WITH todas AS (
            SELECT p.*, COALESCE(SUM(p.prorroga_valor) FILTER (WHERE p.prorroga_activa) OVER (
                       PARTITION BY p.fk_compra ORDER BY p.prorroga_fecha, p.prorroga_id
                       ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING), 0) AS antes
              FROM dipei.prorroga p
             WHERE p.fk_compra IN (SELECT fk_compra FROM dipei.prorroga WHERE prorroga_fecha BETWEEN :desde AND :hasta)
        ), renovaciones AS (
            SELECT t.prorroga_id, t.fk_compra, t.fk_nego, t.fk_tipo_compra, t.prorroga_fecha, t.prorroga_valor,
                   t.prorroga_meses, t.prorroga_fecha_vence, l.valor_mes, l.meses - t.antes / NULLIF(l.valor_mes, 0) AS debia
              FROM todas t, LATERAL dipei.fn_compra_liquidacion(t.fk_compra, t.prorroga_fecha) l
             WHERE t.prorroga_activa AND t.fk_tipo_compra IN (1, 3, 4) AND t.prorroga_fecha BETWEEN :desde2 AND :hasta2
        ) ';

    /** Nombre de la conexión a una copia, con el servidor y el usuario de la conexión por defecto. */
    public function conectar(string $base): string
    {
        if (! preg_match(self::PATRON_COPIA, $base)) {
            throw new RuntimeException("La base {$base} no es una copia: el nombre debe terminar en _prueba.");
        }
        $conexion = 'empalme_'.$base;
        config(["database.connections.{$conexion}" => array_merge(
            config('database.connections.'.config('database.default')),
            ['url' => null, 'database' => $base],
        )]);

        return $conexion;
    }

    /**
     * Filas en las que las dos bases no coinciden, y cuántas se compararon.
     *
     * @return array{comparadas: int, diferencias: list<array<string, mixed>>}
     */
    public function totales(string $actual, string $nuevo, ?string $desde = null, ?string $hasta = null): array
    {
        $a = $this->sumas($actual, $desde, $hasta);
        $b = $this->sumas($nuevo, $desde, $hasta);
        $cero = ['cantidad' => 0, 'valor' => '0.00'];
        $diferencias = [];
        $claves = array_keys($a + $b);
        foreach ($claves as $clave) {
            $x = $a[$clave] ?? $cero;
            $y = $b[$clave] ?? $cero;
            if ($x !== $y) {
                [$concepto, $sede] = explode('|', $clave);
                $diferencias[] = ['concepto' => $concepto, 'sede' => $sede, 'cantidad_actual' => $x['cantidad'],
                    'cantidad_nuevo' => $y['cantidad'], 'valor_actual' => $x['valor'], 'valor_nuevo' => $y['valor']];
            }
        }

        return ['comparadas' => count($claves), 'diferencias' => $diferencias];
    }

    /**
     * Cobros del programa actual recalculados con la función del nuevo. Se tolera $ 1 de redondeo, como en la base.
     *
     * @return list<array<string, mixed>>
     */
    public function cobros(string $nuevo, string $desde, string $hasta): array
    {
        return [
            ...$this->leer($nuevo, "SELECT 'Retroventas' AS operacion, COUNT(*) AS cobros, SUM(x.cobrado) AS cobrado,
                    COUNT(*) FILTER (WHERE ABS(x.cobrado - x.calculado) > 1) AS distintos,
                    COALESCE(SUM(x.calculado - x.cobrado) FILTER (WHERE ABS(x.cobrado - x.calculado) > 1), 0) AS diferencia
               FROM (SELECT COALESCE(r.retiro_valor_sobre, 0) AS cobrado, ROUND(l.debe) AS calculado
                       FROM dipei.retiro r, LATERAL dipei.fn_compra_liquidacion(r.fk_compra, r.retiro_fecha) l
                      WHERE r.retiro_estado AND r.retiro_tipo = 'C' AND r.fk_tipo_compra IN (1, 3, 4)
                        AND r.retiro_fecha BETWEEN :desde AND :hasta) x", ['desde' => $desde, 'hasta' => $hasta]),
            ...$this->leer($nuevo, self::RENOVACIONES."SELECT 'Renovaciones' AS operacion, COUNT(*) AS cobros,
                    SUM(prorroga_valor) AS cobrado,
                    COUNT(*) FILTER (WHERE ABS(prorroga_valor - ROUND(valor_mes * prorroga_meses)) > 1) AS distintos,
                    COALESCE(SUM(ROUND(valor_mes * prorroga_meses) - prorroga_valor)
                        FILTER (WHERE ABS(prorroga_valor - ROUND(valor_mes * prorroga_meses)) > 1), 0) AS diferencia
               FROM renovaciones", $this->rangoDoble($desde, $hasta)),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function renovacionesRechazadas(string $nuevo, string $desde, string $hasta): array
    {
        return $this->leer($nuevo, self::RENOVACIONES.'SELECT prorroga_id, fk_nego AS sede, prorroga_fecha::text AS fecha,
                   prorroga_meses AS meses_pagados, GREATEST(0, CEIL(debia - 0.0001))::integer AS meses_que_debia, prorroga_valor AS valor
              FROM renovaciones
             WHERE valor_mes > 0 AND prorroga_meses > CEIL(debia - 0.0001)
             ORDER BY prorroga_fecha, prorroga_id', $this->rangoDoble($desde, $hasta));
    }

    /** @return list<array<string, mixed>> */
    public function vencimientos(string $nuevo, string $desde, string $hasta): array
    {
        return $this->leer($nuevo, 'SELECT dipei.fn_vencimiento_mover(c.compra_fechaco, p.prorroga_fecha_vence, 0) - p.prorroga_fecha_vence AS dias,
                   COUNT(*) AS renovaciones
              FROM dipei.prorroga p JOIN dipei.compra c ON c.compra_id = p.fk_compra
             WHERE p.prorroga_activa AND p.fk_tipo_compra IN (1, 3, 4) AND p.prorroga_fecha_vence IS NOT NULL
               AND p.prorroga_fecha BETWEEN :desde AND :hasta
             GROUP BY 1 ORDER BY 1', ['desde' => $desde, 'hasta' => $hasta]);
    }

    /** @return array<string, array{cantidad: int, valor: string}> clave «concepto|sede» */
    private function sumas(string $conexion, ?string $desde, ?string $hasta): array
    {
        $sumas = [];
        foreach (self::TOTALES as $concepto => [$origen, $sede, $fecha, $valor]) {
            $filtro = '';
            $parametros = [];
            foreach (['desde' => ['>=', $desde], 'hasta' => ['<=', $hasta]] as $nombre => [$operador, $dia]) {
                if ($dia !== null) {
                    $filtro .= " AND {$fecha} {$operador} :{$nombre}";
                    $parametros[$nombre] = $dia;
                }
            }
            foreach ($this->leer($conexion, "SELECT {$sede} AS sede, COUNT(*) AS cantidad, COALESCE(SUM({$valor}), 0)::numeric(20,2)::text AS valor
                    FROM {$origen}{$filtro} GROUP BY {$sede}", $parametros) as $fila) {
                $sumas[$concepto.'|'.($fila['sede'] ?? 'sin sede')] = ['cantidad' => (int) $fila['cantidad'], 'valor' => $fila['valor']];
            }
        }

        return $sumas;
    }

    /** @return array<string, string> */
    private function rangoDoble(string $desde, string $hasta): array
    {
        return ['desde' => $desde, 'hasta' => $hasta, 'desde2' => $desde, 'hasta2' => $hasta];
    }

    /**
     * @param  array<string, mixed>  $parametros
     * @return list<array<string, mixed>>
     */
    private function leer(string $conexion, string $sql, array $parametros): array
    {
        $db = DB::connection($conexion);

        return $db->transaction(function () use ($db, $sql, $parametros): array {
            $db->statement('SET TRANSACTION READ ONLY');

            return array_map(fn (object $fila): array => (array) $fila, $db->select($sql, $parametros));
        });
    }
}
