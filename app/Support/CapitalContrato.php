<?php

namespace App\Support;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/**
 * WCD-FIX-053 · Capital de un contrato antes y después de sus abonos. El abono a capital conserva el contrato y baja compra_valorico,
 * compra_valactual y deco_valor (fn_abono_capital_nuevo): así la cartera, los vencidos y el remate leen lo que se debe hoy. Lo que habla
 * de una fecha anterior (contratos del mes, informe de caja, inventario a una fecha, valor por el que se firmó) debe sumar de nuevo los
 * abonos. Sin la migración 2026-12_abono_capital_mismo_contrato todo responde como antes. Ficha: docs/modulos/4-retroventas.md.
 */
#[Scoped]
class CapitalContrato
{
    private ?bool $hay = null;

    public function disponible(): bool
    {
        return $this->hay ??= DB::getDriverName() === 'pgsql' && ConsultaCi::fila("SELECT to_regclass('dipei.abono_capital') IS NOT NULL AS hay")?->hay === 't';
    }

    /**
     * SQL: valor por el que se hizo el contrato. $contrato es el alias (o nombre) de dipei.compra en la consulta.
     */
    public static function original(string $contrato, string $columna = 'compra_valorico'): string
    {
        return app(self::class)->disponible()
            ? "($contrato.$columna + COALESCE((SELECT sum(ac.abono_valor) FROM dipei.abono_capital ac WHERE ac.fk_compra = $contrato.compra_id AND ac.abono_activo), 0))"
            : "$contrato.$columna";
    }

    /**
     * SQL con lo que tenía el contrato al terminar el día $fecha (AAAA-MM-DD ya validada): capital, valor del artículo, lo pagado en la
     * escala de la liquidación (compra_valpro) y si para esa fecha ya tenía abonos.
     *
     * @return array{capital: string, articulo: string, valpro: string, abonado: string}
     */
    public static function enFecha(string $contrato, string $articulo, string $fecha): array
    {
        if (! app(self::class)->disponible()) {
            return ['capital' => "$contrato.compra_valactual", 'articulo' => "$articulo.deco_valor", 'valpro' => "$contrato.compra_valpro", 'abonado' => 'FALSE'];
        }
        $siguiente = "FROM dipei.abono_capital ac WHERE ac.fk_compra = $contrato.compra_id AND ac.abono_activo AND ac.abono_fecha > '$fecha' ORDER BY ac.abono_capital_id LIMIT 1";

        return [
            'capital' => "COALESCE((SELECT ac.capital_antes $siguiente), $contrato.compra_valactual)",
            'articulo' => "COALESCE((SELECT (SELECT (v ->> 'deco_valor')::numeric FROM jsonb_array_elements(ac.articulos_antes) v WHERE (v ->> 'deco_id')::integer = $articulo.deco_id) $siguiente), $articulo.deco_valor)",
            'valpro' => "COALESCE((SELECT ac.valpro_antes $siguiente), $contrato.compra_valpro)",
            'abonado' => "EXISTS (SELECT 1 FROM dipei.abono_capital ac WHERE ac.fk_compra = $contrato.compra_id AND ac.abono_activo AND ac.abono_fecha <= '$fecha')",
        ];
    }

    /**
     * SQL: pesos que el cliente ha pagado de meses. Tras un abono compra_valpro queda en la escala del capital nuevo y ya no son los pesos
     * recibidos: en esos contratos se suman las renovaciones.
     */
    public static function pagado(string $contrato): string
    {
        return app(self::class)->disponible()
            ? "(CASE WHEN EXISTS (SELECT 1 FROM dipei.abono_capital ac WHERE ac.fk_compra = $contrato.compra_id AND ac.abono_activo)
                THEN (SELECT COALESCE(sum(pr.prorroga_valor), 0) FROM dipei.prorroga pr WHERE pr.fk_compra = $contrato.compra_id AND pr.prorroga_activa) ELSE $contrato.compra_valpro END)"
            : "$contrato.compra_valpro";
    }

    /** Abonos a capital recibidos en la sede entre dos fechas: capital que volvió sin retirar el contrato. */
    public static function abonado(int $negocio, string $desde, string $hasta): float
    {
        return app(self::class)->disponible()
            ? (float) ConsultaCi::fila('SELECT COALESCE(sum(abono_valor), 0) AS v FROM dipei.abono_capital WHERE fk_negocio = ? AND abono_activo AND abono_fecha BETWEEN ? AND ?', [$negocio, $desde, $hasta])?->v
            : 0.0;
    }
}
