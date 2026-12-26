<?php

namespace App\Services\Informes;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Informe de bajas para el contador (R-009, WCD-REQ-005): cada artículo propio dado de baja en el rango, con su costo, su
 * valor de venta, el motivo, quién la solicitó y quién la aprobó. Solo lee. El asiento contable espera a Mekano.
 */
class BajasService
{
    /**
     * @param  list<int>  $sedes
     * @return list<stdClass>
     */
    public function lista(array $sedes, string $desde, string $hasta): array
    {
        if ($sedes === []) {
            return [];
        }

        return ConsultaCi::filas("SELECT x.* FROM (
                SELECT c.compra_id, c.compra_compra, dipei.fn_sede_nombre(c.fk_negocio) AS sede, btrim(tc.descripcion_compra) AS tipo,
                    c.compra_valorico AS costo, c.compra_valsal AS venta,
                    COALESCE(e.evento_fecha, h.fecha_hora_modificacion) AS cuando,
                    to_char(COALESCE(e.evento_fecha, h.fecha_hora_modificacion), 'YYYY-MM-DD HH24:MI') AS fecha,
                    COALESCE(p.peticion_motivo, e.evento_observacion) AS motivo, u.usuario_usuario AS aprobo, s.usuario_usuario AS solicito, p.peticion_id,
                    (SELECT string_agg(btrim(d.deco_descrip), '; ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS articulos
                FROM dipei.compra c
                JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
                LEFT JOIN LATERAL (SELECT ev.evento_observacion, ev.evento_fecha, ev.fk_usuario FROM dipei.evento ev
                    WHERE ev.evento_tabla = 'compra' AND ev.evento_key = c.compra_id AND ev.evento_descripcion LIKE '{\"baja compra\"%'
                    ORDER BY ev.evento_id DESC LIMIT 1) e ON true
                LEFT JOIN LATERAL (SELECT hc.fecha_hora_modificacion FROM dipei.historial_estado_compra hc
                    WHERE hc.compra_id = c.compra_id AND hc.estado_nuevo = '6' ORDER BY hc.id DESC LIMIT 1) h ON true
                LEFT JOIN LATERAL (SELECT q.peticion_id, q.peticion_motivo, q.fk_usuario_solicita FROM dipei.peticion q
                    WHERE q.peticion_tipo = 'baja_articulo' AND q.peticion_estado = 'aprobada' AND q.peticion_datos::jsonb ->> 'compra_id' = c.compra_id::text
                    ORDER BY q.peticion_id DESC LIMIT 1) p ON true
                LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
                LEFT JOIN dipei.usuario s ON s.usuario_id = p.fk_usuario_solicita
                WHERE c.fk_tipo_compra IN (2, 5) AND c.fk_estado_compra = 6 AND c.compra_estado
                  AND c.fk_negocio IN (".implode(', ', array_fill(0, count($sedes), '?')).')
            ) x WHERE x.cuando >= ?::date AND x.cuando < ?::date + 1 ORDER BY x.cuando, x.compra_id', [...$sedes, $desde, $hasta]);
    }

    /**
     * Nombre de las sedes, por id.
     *
     * @param  list<int>  $sedes
     * @return array<int, string>
     */
    public function nombres(array $sedes): array
    {
        if ($sedes === []) {
            return [];
        }
        $filas = ConsultaCi::filas('SELECT n.negocio_id, dipei.fn_sede_nombre(n.negocio_id) AS nombre FROM dipei.negocio n
            WHERE n.negocio_id IN ('.implode(', ', array_fill(0, count($sedes), '?')).') ORDER BY 2', $sedes);

        return array_column($filas, 'nombre', 'negocio_id');
    }
}
