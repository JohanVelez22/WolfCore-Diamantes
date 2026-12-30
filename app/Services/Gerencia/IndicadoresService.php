<?php

namespace App\Services\Gerencia;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Indicadores del mes y metas (Gerencia › Indicadores y Metas, permiso 114). Solo lee: mismo SQL que
 * gerencia/M_Indicadores (Proyectodiamantes 3.9.0). Guardar metas (metas_guardar) sigue en CodeIgniter. Fórmulas:
 *   ventas          valor de las ventas del almacén del mes (retiro V activo, retiro_valor_total).
 *   contratos       contratos nuevos del mes (tipos 1, 3, 4 activos, por compra_fechaco).
 *   capitalizacion  capital prestado en esos contratos (suma de compra_valorico).
 *   cartera_vencida % del capital vigente vencido a la fecha de corte (solo se mide hoy: no hay foto histórica).
 *   rotacion        (capital recuperado por retiros y abonos a capital + valor de ventas) / capital prestado del mes x 100.
 * Cumplimiento = valor / meta x 100; en cartera vencida (menos es mejor) = meta / valor x 100.
 * Un mes sin meta propia usa la última meta anterior de esa clave.
 */
class IndicadoresService
{
    /**
     * Claves de indicador: nombre, unidad (pesos | cantidad | pct) y si es mejor un valor mayor.
     *
     * @var array<string, array{0: string, 1: string, 2: bool}>
     */
    public const INDICADORES = [
        'ventas' => ['Ventas', 'pesos', true],
        'contratos' => ['Contratos nuevos', 'cantidad', true],
        'capitalizacion' => ['Capitalización', 'pesos', true],
        'cartera_vencida' => ['Cartera vencida', 'pct', false],
        'rotacion' => ['Rotación de capital', 'pct', true],
    ];

    /**
     * Valores de un mes ($mes = 'AAAA-MM-01') medidos hasta $corte; $cartera: true para medir la cartera vencida (solo hoy).
     *
     * @return array<string, int|float|null>
     */
    public function valores(int $negocio, string $mes, string $corte, bool $cartera): array
    {
        $fin = min(date('Y-m-t', (int) strtotime($mes)), $corte);
        $p = [$negocio, $mes, $fin];
        $c = ConsultaCi::fila('SELECT count(*) AS n, COALESCE(sum('.CapitalContrato::original('compra').'), 0) AS v FROM dipei.compra
			WHERE fk_negocio = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND compra_fechaco BETWEEN ? AND ?', $p);
        $r = ConsultaCi::fila("SELECT COALESCE(sum(retiro_valor_total) FILTER (WHERE retiro_tipo = 'V'), 0) AS ventas,
				COALESCE(sum(retiro_valor_total - retiro_valor_sobre) FILTER (WHERE retiro_tipo = 'C'), 0) AS recuperado
			FROM dipei.retiro WHERE fk_negocio = ? AND retiro_estado AND retiro_fecha BETWEEN ? AND ? AND retiro_tipo IN ('C', 'V')", $p);
        $v = [
            'ventas' => (float) $r->ventas,
            'contratos' => (int) $c->n,
            'capitalizacion' => (float) $c->v,
            'rotacion' => (float) $c->v > 0 ? round(100 * ((float) $r->recuperado + CapitalContrato::abonado($negocio, $mes, $fin) + (float) $r->ventas) / (float) $c->v, 1) : null,
            'cartera_vencida' => null,
        ];
        if ($cartera) {
            $k = ConsultaCi::fila('SELECT COALESCE(sum(compra_valorico), 0) AS capital,
					COALESCE(sum(compra_valorico) FILTER (WHERE compra_fecvenci < ?::date), 0) AS vencido
				FROM dipei.compra WHERE fk_negocio = ? AND compra_estado AND fk_estado_compra = 1 AND fk_tipo_compra IN (1, 3, 4)',
                [$corte, $negocio]);
            $v['cartera_vencida'] = (float) $k->capital > 0 ? round(100 * (float) $k->vencido / (float) $k->capital, 1) : 0.0;
        }

        return $v;
    }

    /** Vencimientos del mes: contratos vigentes que vencen entre $desde y fin de mes (cantidad y capital). */
    public function vencimientosMes(int $negocio, string $mes, string $desde): stdClass
    {
        return ConsultaCi::fila('SELECT count(*) AS n, COALESCE(sum(compra_valorico), 0) AS capital FROM dipei.compra
			WHERE fk_negocio = ? AND compra_estado AND fk_estado_compra = 1 AND fk_tipo_compra IN (1, 3, 4)
			  AND compra_fecvenci BETWEEN ?::date AND ?::date', [$negocio, max($mes, $desde), date('Y-m-t', (int) strtotime($mes))]);
    }

    /**
     * Metas vigentes de un mes: clave => valor (la del mes o la última anterior), o null si nunca se fijó.
     *
     * @return array<string, ?float>
     */
    public function metas(int $negocio, string $mes): array
    {
        $r = array_fill_keys(array_keys(self::INDICADORES), null);
        foreach (ConsultaCi::filas('SELECT DISTINCT ON (meta_clave) meta_clave, meta_valor, meta_mes FROM dipei.gerencia_meta
				WHERE fk_negocio = ? AND meta_mes <= ?::date ORDER BY meta_clave, meta_mes DESC', [$negocio, $mes]) as $f) {
            $r[$f->meta_clave] = (float) $f->meta_valor;
        }

        return $r;
    }

    /**
     * Metas propias de los últimos meses (historial): mes, clave, valor, usuario y fecha de actualización.
     *
     * @return array<int, stdClass>
     */
    public function historialMetas(int $negocio): array
    {
        return ConsultaCi::filas("SELECT to_char(m.meta_mes, 'YYYY-MM') AS mes, m.meta_clave, m.meta_valor, COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario,
				to_char(m.actualizado, 'YYYY-MM-DD HH24:MI') AS actualizado
			FROM dipei.gerencia_meta m LEFT JOIN dipei.usuario u ON u.usuario_id = m.fk_usuario
			WHERE m.fk_negocio = ? ORDER BY m.meta_mes DESC, m.meta_clave LIMIT 120", [$negocio]);
    }

    /**
     * Indicadores completos de un mes contra su meta y el mes anterior.
     *
     * @return array<string, mixed>
     */
    public function indicadores(int $negocio, string $mes, string $fechaTrabajo): array
    {
        $enCurso = substr($fechaTrabajo, 0, 7) === substr($mes, 0, 7);
        $corte = $enCurso ? $fechaTrabajo : date('Y-m-t', (int) strtotime($mes));
        $ant = date('Y-m-01', (int) strtotime($mes.' -1 month'));
        $a = $this->valores($negocio, $mes, $corte, $enCurso);
        // Mes anterior hasta el mismo día si el mes está en curso (comparación justa); si no, completo
        $corteAnt = $enCurso ? min(date('Y-m-t', (int) strtotime($ant)), date('Y-m-', (int) strtotime($ant)).substr($fechaTrabajo, 8, 2)) : date('Y-m-t', (int) strtotime($ant));
        $b = $this->valores($negocio, $ant, $corteAnt, false);
        $metas = $this->metas($negocio, $mes);
        $lista = [];
        foreach (self::INDICADORES as $clave => $d) {
            $v = $a[$clave];
            $m = $metas[$clave];
            $cumpl = null;
            if ($m !== null && $v !== null) {
                $cumpl = $d[2] ? ($m > 0 ? round(100 * $v / $m, 1) : null) : ($v > 0 ? round(100 * $m / $v, 1) : 100.0);
            }
            $lista[] = ['clave' => $clave, 'nombre' => $d[0], 'unidad' => $d[1], 'mejor_mayor' => $d[2],
                'valor' => $v, 'anterior' => $b[$clave], 'meta' => $m, 'cumplimiento' => $cumpl,
                'variacion' => ($v !== null && $b[$clave] !== null && $b[$clave] != 0) ? round(100 * ($v - $b[$clave]) / abs($b[$clave]), 1) : null,
                'cumple' => $cumpl === null ? null : $cumpl >= 100];
        }
        $ven = $this->vencimientosMes($negocio, $mes, $enCurso ? $fechaTrabajo : $mes);

        return ['mes' => substr($mes, 0, 7), 'corte' => $corte, 'corte_anterior' => $corteAnt, 'en_curso' => $enCurso,
            'indicadores' => $lista, 'vencimientos' => ['pendientes' => (int) $ven->n, 'capital' => (float) $ven->capital]];
    }

    /**
     * Guarda las metas del mes en una transacción: null borra la meta; si no, la crea o la actualiza.
     *
     * @param  array<string, float|null>  $metas
     */
    public function guardarMetas(int $negocio, int $usuario, string $mes, array $metas): bool
    {
        DB::transaction(function () use ($negocio, $usuario, $mes, $metas): void {
            foreach ($metas as $clave => $valor) {
                if ($valor === null) {
                    DB::delete('DELETE FROM dipei.gerencia_meta WHERE fk_negocio = ? AND meta_mes = ? AND meta_clave = ?', [$negocio, $mes, $clave]);

                    continue;
                }
                DB::insert('INSERT INTO dipei.gerencia_meta (fk_negocio, meta_mes, meta_clave, meta_valor, fk_usuario) VALUES (?, ?, ?, ?, ?)
				ON CONFLICT (fk_negocio, meta_mes, meta_clave) DO UPDATE SET meta_valor = EXCLUDED.meta_valor, fk_usuario = EXCLUDED.fk_usuario, actualizado = now()',
                    [$negocio, $mes, $clave, $valor, $usuario]);
            }
        });

        return true;
    }
}
