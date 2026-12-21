<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Oro en desuso (Gerencia › Oro en Desuso, permiso 119): artículos de oro del almacén (compras directas 2 y 5 PARA
 * VENTA cuya pureza es de clase ORO) y el historial de lotes retirados para fundición. Solo lee: mismo SQL que
 * gerencia/M_OroDesuso::candidatos y ::lotes (Proyectodiamantes 3.9.0). Retirar (dipei.fn_compra_baja) sigue en CodeIgniter.
 */
class OroDesusoService
{
    /**
     * Candidatos: oro PARA VENTA del negocio con pureza, peso, costo, precio y días en vitrina. $q: código o descripción.
     *
     * @return array<int, stdClass>
     */
    public function candidatos(int $negocio, string $fecha, string $q): array
    {
        $p = [$fecha, $negocio];
        $where = '';
        if (mb_strlen($q) >= 2) {
            $where = " AND (c.compra_compra::text = ? OR a.descripcion ILIKE ? ESCAPE '!')";
            $p[] = $q;
            $p[] = '%'.VitrinaService::escaparLike($q).'%';
        }

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra AS codigo, c.fk_tipo_compra AS tipo, a.descripcion, a.pureza, a.peso,
                c.compra_valorico AS costo, c.compra_valsal AS precio, c.compra_fechaco AS ingreso, (?::date - c.compra_fechaco) AS dias,
                c.fk_compra_origen IS NOT NULL AS rematado
            FROM dipei.compra c
            JOIN LATERAL (SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) AS descripcion,
                    (array_agg(op.pureza_nombre ORDER BY d.deco_valor DESC))[1] AS pureza,
                    (array_agg(op.pureza_clase ORDER BY d.deco_valor DESC))[1] AS clase,
                    sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) AS peso
                FROM dipei.deco d
                LEFT JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza op ON op.pureza_id = ps.fk_pureza
                WHERE d.fk_compra = c.compra_id) a ON a.clase = 'ORO'
            WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)".$where.'
            ORDER BY dias DESC, c.compra_compra LIMIT 2000', $p);
    }

    /**
     * Lotes retirados (historial) con sus totales.
     *
     * @return array<int, stdClass>
     */
    public function lotes(int $negocio): array
    {
        return ConsultaCi::filas("SELECT l.lote_id, to_char(l.lote_fecha, 'YYYY-MM-DD HH24:MI') AS fecha, COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario,
                l.observacion, l.articulos, l.peso, l.costo, l.valor_venta,
                (SELECT string_agg(co.compra_compra::text, ', ' ORDER BY co.compra_compra) FROM dipei.oro_desuso_detalle d JOIN dipei.compra co ON co.compra_id = d.fk_compra WHERE d.fk_lote = l.lote_id) AS codigos
            FROM dipei.oro_desuso_lote l LEFT JOIN dipei.usuario u ON u.usuario_id = l.fk_usuario
            WHERE l.fk_negocio = ? ORDER BY l.lote_id DESC LIMIT 200", [$negocio]);
    }

    /**
     * Artículos de los lotes retirados (hoja Detalle del Excel).
     *
     * @return array<int, stdClass>
     */
    public function detalle(int $negocio): array
    {
        return ConsultaCi::filas("SELECT l.lote_id, to_char(l.lote_fecha, 'YYYY-MM-DD HH24:MI') AS fecha, co.compra_compra AS codigo, d.pureza, d.peso, d.costo, d.valor_venta,
                (SELECT string_agg(btrim(x.deco_descrip), ' + ' ORDER BY x.deco_conse) FROM dipei.deco x WHERE x.fk_compra = co.compra_id) AS descripcion
            FROM dipei.oro_desuso_detalle d JOIN dipei.oro_desuso_lote l ON l.lote_id = d.fk_lote JOIN dipei.compra co ON co.compra_id = d.fk_compra
            WHERE l.fk_negocio = ? ORDER BY l.lote_id DESC, co.compra_compra", [$negocio]);
    }
}
