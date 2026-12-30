<?php

namespace App\Services\Sistema;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas livianas de la campana de notificaciones (misc/M_Notificaciones y los recordatorios de
 * facte/M_PendientesMekano de Proyectodiamantes 3.9.0). Solo lectura, siempre del negocio de la sesión.
 * Cada método devuelve ['cantidad' => total real, 'items' => hasta $limite filas].
 */
class NotificacionesService
{
    /**
     * Contratos vigentes (estado 1) de los tipos indicados que vencen entre $desde y $hasta.
     *
     * @param  list<int>  $tipos
     * @return array{cantidad: int, items: list<stdClass>}
     */
    public function contratosPorVencer(int $negocio, array $tipos, string $desde, string $hasta, int $limite): array
    {
        if (! $tipos) {
            return ['cantidad' => 0, 'items' => []];
        }

        return $this->resultado(ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.compra_fecvenci, c.compra_valactual,
				(SELECT d.deco_descrip FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado ORDER BY d.deco_conse, d.deco_id LIMIT 1) AS descripcion,
				count(*) OVER () AS total
			FROM dipei.compra c
			WHERE c.fk_negocio = ? AND c.fk_estado_compra = 1 AND c.compra_estado
			  AND c.fk_tipo_compra IN ('.self::enteros($tipos).')
			  AND c.compra_fecvenci BETWEEN ? AND ?
			ORDER BY c.compra_fecvenci, c.compra_compra
			LIMIT ?', [$negocio, $desde, $hasta, $limite]));
    }

    /**
     * Contratos en remate (estado 8, tipo 1) sin decisión en el lote abierto.
     *
     * @return array{cantidad: int, items: list<stdClass>}
     */
    public function rematePendiente(int $negocio, int $limite): array
    {
        return $this->resultado(ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.compra_fecvenci, c.compra_valactual,
				(SELECT d.deco_descrip FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado ORDER BY d.deco_conse, d.deco_id LIMIT 1) AS descripcion,
				count(*) OVER () AS total
			FROM dipei.compra c
			WHERE c.fk_negocio = ? AND c.fk_estado_compra = 8 AND c.fk_tipo_compra = 1 AND c.compra_estado
			  AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision rd
			                    JOIN dipei.remate_lote l ON l.lote_id = rd.fk_lote AND l.lote_estado = 'A' AND l.fk_negocio = c.fk_negocio
			                   WHERE rd.fk_compra = c.compra_id AND rd.activo)
			ORDER BY c.compra_fecvenci, c.compra_compra
			LIMIT ?", [$negocio, $limite]));
    }

    /**
     * Decisiones APLAZAR del lote abierto cuya fecha de aplazamiento ya se cumplió.
     *
     * @return array{cantidad: int, items: list<stdClass>}
     */
    public function aplazadosVencidos(int $negocio, string $fecha, int $limite): array
    {
        return $this->resultado(ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, rd.decision_fecha_aplazamiento, rd.decision_motivo,
				(SELECT d.deco_descrip FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado ORDER BY d.deco_conse, d.deco_id LIMIT 1) AS descripcion,
				count(*) OVER () AS total
			FROM dipei.remate_decision rd
			JOIN dipei.remate_lote l ON l.lote_id = rd.fk_lote AND l.lote_estado = 'A'
			JOIN dipei.compra c ON c.compra_id = rd.fk_compra AND c.fk_estado_compra = 8 AND c.compra_estado
			WHERE l.fk_negocio = ? AND rd.activo AND rd.decision = 'APLAZAR'
			  AND rd.decision_fecha_aplazamiento <= ?
			ORDER BY rd.decision_fecha_aplazamiento, c.compra_compra
			LIMIT ?", [$negocio, $fecha, $limite]));
    }

    /**
     * Separados activos de compras directas vencidos o que vencen hasta $hasta.
     *
     * @param  list<int>  $tipos
     * @return array{cantidad: int, items: list<stdClass>}
     */
    public function separadosPorVencer(int $negocio, array $tipos, string $hasta, int $limite): array
    {
        if (! $tipos) {
            return ['cantidad' => 0, 'items' => []];
        }

        return $this->resultado(ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, s.separado_fecha_max, s.separado_saldo,
				(SELECT d.deco_descrip FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado ORDER BY d.deco_conse, d.deco_id LIMIT 1) AS descripcion,
				count(*) OVER () AS total
			FROM dipei.compra c
			JOIN LATERAL (SELECT s.separado_fecha_max, s.separado_saldo FROM dipei.separado s
			               WHERE s.fk_compra = c.compra_id AND s.fk_negocio = c.fk_negocio AND s.separado_estado AND s.separado_cancelado IS NULL
			               ORDER BY s.separado_id DESC LIMIT 1) s ON TRUE
			WHERE c.fk_negocio = ? AND c.fk_estado_compra = 5 AND c.compra_estado
			  AND c.fk_tipo_compra IN ('.self::enteros($tipos).')
			  AND s.separado_fecha_max <= ?
			ORDER BY s.separado_fecha_max, c.compra_compra
			LIMIT ?', [$negocio, $hasta, $limite]));
    }

    /** ¿Existen las tablas de pendientes de Mekano? (M_PendientesMekano::disponible) */
    public function mekanoDisponible(): bool
    {
        return ConsultaCi::fila("SELECT to_regclass('dipei.mekano_soporte_mes') IS NOT NULL AND to_regclass('dipei.factura_nota_credito') IS NOT NULL AS hay")?->hay === 't';
    }

    /**
     * Recordatorios de Mekano (M_PendientesMekano::recordatorios): documentos soporte del mes sin marcar (desde el
     * día $dia del mes, o del mes anterior) y notas crédito por hacer. Solo lectura; nada se envía.
     *
     * @return list<array{clave: string, texto: string, detalle: string, urgente: bool}>
     */
    public function recordatoriosMekano(int $negocio, string $fecha, int $dia): array
    {
        $avisos = [];
        $diaMes = (int) date('j', (int) strtotime($fecha));
        $meses = ConsultaCi::filas("SELECT to_char(m, 'YYYY-MM') AS periodo, coalesce(c.compras, 0) AS compras, coalesce(c.total, 0) AS total,
				to_char(s.hecho_fecha, 'YYYY-MM-DD HH24:MI') AS hecho_fecha, u.usuario_nombre AS usuario
			FROM generate_series(date_trunc('month', ?::date) - make_interval(months => ?::integer), date_trunc('month', ?::date), interval '1 month') m
			LEFT JOIN (SELECT date_trunc('month', compra_fechaco) AS mes, count(*) AS compras, sum(".CapitalContrato::original('compra').") AS total
			             FROM dipei.compra WHERE fk_negocio = ? AND compra_estado AND fk_compra_origen IS NULL
			              AND NOT coalesce(compra_importado, false) AND compra_fechaco >= date_trunc('month', ?::date) - make_interval(months => ?::integer)
			              AND compra_fechaco < date_trunc('month', ?::date) + interval '1 month'
			             GROUP BY 1) c ON c.mes = m
			LEFT JOIN dipei.mekano_soporte_mes s ON s.fk_negocio = ? AND s.periodo = to_char(m, 'YYYY-MM')
			LEFT JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario
			ORDER BY m DESC", [$fecha, 1, $fecha, $negocio, $fecha, 1, $fecha, $negocio]);
        foreach ($meses as $m) {
            if ($m->hecho_fecha || (int) $m->compras < 1) {
                continue;
            }
            $actual = $m->periodo === substr($fecha, 0, 7);
            if ($actual && $diaMes < $dia) {
                continue;
            }
            $avisos[] = ['clave' => 'soporte_'.$m->periodo,
                'texto' => 'Documentos soporte de '.$m->periodo.' sin marcar',
                'detalle' => (int) $m->compras.' compra(s) por $'.number_format((float) $m->total, 0, ',', '.').($actual ? ' · el mes está por terminar' : ' · mes anterior'),
                'urgente' => true];
        }
        $notas = (int) ConsultaCi::fila("SELECT count(*) AS n FROM dipei.factura_nota_credito WHERE fk_negocio = ? AND nota_estado IN ('PENDIENTE', 'ERROR')", [$negocio])?->n;
        if ($notas > 0) {
            $avisos[] = ['clave' => 'notas_credito', 'texto' => $notas.' nota(s) crédito por hacer en Mekano',
                'detalle' => 'Facturas enviadas y anuladas después: siguen vigentes en la DIAN', 'urgente' => $diaMes >= $dia];
        }

        return $avisos;
    }

    /**
     * @param  list<stdClass>  $filas
     * @return array{cantidad: int, items: list<stdClass>}
     */
    private function resultado(array $filas): array
    {
        return ['cantidad' => $filas ? (int) $filas[0]->total : 0, 'items' => $filas];
    }

    /** @param list<int> $valores */
    private static function enteros(array $valores): string
    {
        return implode(',', array_map('intval', $valores));
    }
}
