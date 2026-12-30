<?php

namespace App\Services\Dashboard;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Datos de la página del tablero que no son cifras: información del punto, resoluciones de facturación,
 * deudas entre negocios y avisos destacados. Traducción 1:1 de M_Negocio::getDatosNegocio,
 * ::getDatosResolucion, ::obtenerDeudasPorGrupo, M_Notificaciones::rematePendiente y
 * M_PendientesMekano::disponible/recordatorios (CodeIgniter). Solo lectura.
 */
class PanelService
{
    /**
     * Negocio con su información de facturación activa, ciudad y departamento.
     */
    public function datosNegocio(int $negocioId): ?stdClass
    {
        $sql = 'SELECT negocio_id AS id, negocio_globus AS codigo, negocio_nombre AS nombre, negocio_nit AS nit, negocio_direccion AS direccion,
				negocio_telefono AS telefono, negocio_email AS email, negocio_plazo AS plazo, negocio_sucursal AS sucursal,
				negocio_propietario AS propietario, negocio_sobre AS sobrecosto, negocio_manual AS consecutivo, negocio_regimen AS regimen,
				fk_persona AS persona, negocio_factura AS factura, estado_id AS estado, ciudad_id AS ciudad, pie_legal_gravados,
				pie_legal_no_gravados, pie_comercial, impresora_pos, info_id, estado_iva
			FROM dipei.negocio
			JOIN dipei.info_factura ON fk_negocio = negocio_id
			JOIN dipei.ciudad ON ciudad_id = fk_ciudad
			JOIN dipei.estado ON estado_id = fk_estado
			WHERE negocio_id = ? AND info_estado = true';

        return ConsultaCi::fila($sql, [$negocioId]);
    }

    /**
     * Resolución vigente del tipo (S sobrecosto, V venta) con la última factura emitida.
     */
    public function datosResolucion(int $negocioId, string $tipo): ?stdClass
    {
        $sql = 'SELECT resolucion_fecha AS fecha, resolucion_fecha_fin AS "fechaFin", resolucion_codigo AS codigo, resolucion_prefijo AS prefijo,
				resolucion_iniciofact AS "inicioFactura", resolucion_finfact AS "finFactura", resolucion_autoriza_habilita AS tipo,
				(SELECT MAX(factura_factura) FROM dipei.factura WHERE fk_resolucion = resolucion_id) AS factura_actual
			FROM dipei.resolucion
			WHERE (resolucion_fecha_fin >= (current_date)) AND fk_negocio = ? AND resolucion_tipo = ? AND resolucion_estado = true';

        return ConsultaCi::fila($sql, [$negocioId, $tipo]);
    }

    /**
     * Deudas entre negocios del grupo (movimientos con contraparte) que no están saldadas.
     *
     * @return list<stdClass> grupo_id, negocio_actual, contraparte, etapa_1..etapa_4
     */
    public function deudasPorGrupo(int $negocioId): array
    {
        $sql = "WITH movimientos_filtrados AS (
				SELECT movimiento_grupo_id AS grupo_id, fk_negocio, fk_negocio_contraparte, fk_movimiento_tipo, movimiento_valor
				FROM dipei.movimiento
				WHERE movimiento_grupo_id IS NOT NULL AND movimiento_activo = true AND (fk_negocio = ? OR fk_negocio_contraparte = ?)
			)
			SELECT mf.grupo_id,
				n1.negocio_id AS negocio_actual_id,
				n1.negocio_globus || '-' || n1.negocio_nombre_alias AS negocio_actual,
				n2.negocio_id AS contraparte_id,
				n2.negocio_globus || '-' || n2.negocio_nombre_alias AS contraparte,
				SUM(CASE WHEN mf.fk_movimiento_tipo = 128 THEN mf.movimiento_valor ELSE 0 END) AS etapa_1,
				SUM(CASE WHEN mf.fk_movimiento_tipo = 127 THEN mf.movimiento_valor ELSE 0 END) AS etapa_2,
				SUM(CASE WHEN mf.fk_movimiento_tipo = 130 THEN mf.movimiento_valor ELSE 0 END) AS etapa_3,
				SUM(CASE WHEN mf.fk_movimiento_tipo = 129 THEN mf.movimiento_valor ELSE 0 END) AS etapa_4
			FROM movimientos_filtrados mf
			LEFT JOIN dipei.negocio n1 ON (n1.negocio_id = mf.fk_negocio AND mf.fk_negocio = ?)
				OR (n1.negocio_id = mf.fk_negocio_contraparte AND mf.fk_negocio_contraparte = ?)
			LEFT JOIN dipei.negocio n2 ON (n2.negocio_id = mf.fk_negocio_contraparte AND mf.fk_negocio = ?)
				OR (n2.negocio_id = mf.fk_negocio AND mf.fk_negocio_contraparte = ?)
			GROUP BY mf.grupo_id, n1.negocio_id, n2.negocio_id, n1.negocio_globus, n1.negocio_nombre_alias, n2.negocio_globus, n2.negocio_nombre_alias
			HAVING NOT (SUM(CASE WHEN mf.fk_movimiento_tipo = 128 THEN mf.movimiento_valor ELSE 0 END) > 0
					AND SUM(CASE WHEN mf.fk_movimiento_tipo = 127 THEN mf.movimiento_valor ELSE 0 END) > 0
					AND SUM(CASE WHEN mf.fk_movimiento_tipo = 130 THEN mf.movimiento_valor ELSE 0 END) > 0
					AND SUM(CASE WHEN mf.fk_movimiento_tipo = 129 THEN mf.movimiento_valor ELSE 0 END) > 0)
				OR ABS((SUM(CASE WHEN mf.fk_movimiento_tipo IN (128, 129) THEN mf.movimiento_valor ELSE 0 END)
					- SUM(CASE WHEN mf.fk_movimiento_tipo IN (127, 130) THEN mf.movimiento_valor ELSE 0 END))) > 0.01";

        return ConsultaCi::filas($sql, array_fill(0, 6, $negocioId));
    }

    /**
     * Contratos normales en proceso de remate sin decisión activa en el lote abierto.
     */
    public function rematesSinDecision(int $negocioId): int
    {
        $sql = "SELECT count(*) AS total
			FROM dipei.compra c
			WHERE c.fk_negocio = ? AND c.fk_estado_compra = 8 AND c.fk_tipo_compra = 1 AND c.compra_estado
			  AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision rd
			                    JOIN dipei.remate_lote l ON l.lote_id = rd.fk_lote AND l.lote_estado = 'A' AND l.fk_negocio = c.fk_negocio
			                   WHERE rd.fk_compra = c.compra_id AND rd.activo)";

        return (int) (ConsultaCi::fila($sql, [$negocioId])->total ?? 0);
    }

    /**
     * Las tablas de pendientes de Mekano existen en esta base (migración de facturación electrónica).
     */
    public function mekanoDisponible(): bool
    {
        $fila = ConsultaCi::fila("SELECT to_regclass('dipei.mekano_soporte_mes') IS NOT NULL AND to_regclass('dipei.factura_nota_credito') IS NOT NULL AS hay");

        return $fila !== null && $fila->hay === 't';
    }

    /**
     * Recordatorios de Mekano: documentos soporte del mes (o del anterior) sin marcar a partir del día $dia,
     * y notas crédito por hacer. Solo lee: no llama a Mekano.
     *
     * @return list<array{clave: string, texto: string, detalle: string, urgente: bool}>
     */
    public function recordatoriosMekano(int $negocioId, string $fecha, int $dia): array
    {
        $avisos = [];
        $diaMes = (int) date('j', (int) strtotime($fecha));
        foreach ($this->soportePorMes($negocioId, $fecha, 1) as $m) {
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
        $notas = (int) (ConsultaCi::fila("SELECT count(*) AS n FROM dipei.factura_nota_credito WHERE fk_negocio = ? AND nota_estado IN ('PENDIENTE', 'ERROR')", [$negocioId])->n ?? 0);
        if ($notas > 0) {
            $avisos[] = ['clave' => 'notas_credito', 'texto' => $notas.' nota(s) crédito por hacer en Mekano',
                'detalle' => 'Facturas enviadas y anuladas después: siguen vigentes en la DIAN', 'urgente' => $diaMes >= $dia];
        }

        return $avisos;
    }

    /**
     * Meses (del más reciente al más antiguo) con sus compras, el total y si los documentos soporte ya se
     * marcaron como hechos.
     *
     * @return list<stdClass> periodo, compras, total, hecho_fecha, usuario
     */
    private function soportePorMes(int $negocioId, string $fecha, int $meses): array
    {
        return ConsultaCi::filas("SELECT to_char(m, 'YYYY-MM') AS periodo, coalesce(c.compras, 0) AS compras, coalesce(c.total, 0) AS total,
				to_char(s.hecho_fecha, 'YYYY-MM-DD HH24:MI') AS hecho_fecha, u.usuario_nombre AS usuario
			FROM generate_series(date_trunc('month', ?::date) - make_interval(months => ?), date_trunc('month', ?::date), interval '1 month') m
			LEFT JOIN (SELECT date_trunc('month', compra_fechaco) AS mes, count(*) AS compras, sum(".CapitalContrato::original('compra').") AS total
			             FROM dipei.compra WHERE fk_negocio = ? AND compra_estado AND fk_compra_origen IS NULL
			              AND NOT coalesce(compra_importado, false) AND compra_fechaco >= date_trunc('month', ?::date) - make_interval(months => ?)
			              AND compra_fechaco < date_trunc('month', ?::date) + interval '1 month'
			             GROUP BY 1) c ON c.mes = m
			LEFT JOIN dipei.mekano_soporte_mes s ON s.fk_negocio = ? AND s.periodo = to_char(m, 'YYYY-MM')
			LEFT JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario
			ORDER BY m DESC", [$fecha, $meses, $fecha, $negocioId, $fecha, $meses, $fecha, $negocioId]);
    }
}
