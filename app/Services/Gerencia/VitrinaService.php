<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use stdClass;

/**
 * Vitrina del almacén (Gerencia › Vitrina y Etiquetas, permiso 117): compras directas (tipos 2 y 5, incluye lo
 * rematado) del negocio disponibles (estado 3 PARA VENTA), separadas (5) o vendidas (4). Solo lee.
 * Precio = compra_valsal; mínimo = deco_valor_min_admin. Mismo SQL que gerencia/M_Vitrina (Proyectodiamantes 3.9.0).
 */
class VitrinaService
{
    /** Estados por vista */
    public const VISTAS = ['disponible' => 3, 'separado' => 5, 'vendido' => 4];

    /**
     * Lista de la vista. $f: q (código o descripción), tipo (2|5|0), desde/hasta (fecha de venta, solo vendidos).
     * Máximo 2.000 filas.
     *
     * @param  array{q: string, tipo: int, desde: string, hasta: string}  $f
     * @return array<int, stdClass>
     */
    public function lista(int $negocio, string $vista, array $f, string $fechaTrabajo): array
    {
        $estado = self::VISTAS[$vista] ?? 3;
        $p = [$fechaTrabajo, $estado];
        $where = '';
        if (in_array($f['tipo'], [2, 5], true)) {
            $where .= ' AND c.fk_tipo_compra = ?';
            $p[] = $f['tipo'];
        }
        if (mb_strlen($f['q']) >= 2) {
            $where .= " AND (c.compra_compra::text = ? OR EXISTS (SELECT 1 FROM dipei.deco d2 WHERE d2.fk_compra = c.compra_id AND d2.deco_descrip ILIKE ? ESCAPE '!'))";
            $p[] = $f['q'];
            $p[] = '%'.self::escaparLike($f['q']).'%';
        }
        $venta = '';
        if ($estado === 4) {
            $venta = " JOIN LATERAL (SELECT r.retiro_fecha, r.retiro_valor_total FROM dipei.retiro r WHERE r.fk_compra = c.compra_id AND r.retiro_estado AND r.retiro_tipo = 'V'
                ORDER BY r.retiro_id DESC LIMIT 1) v ON v.retiro_fecha BETWEEN ? AND ? ";
            array_splice($p, 1, 0, [$f['desde'], $f['hasta']]);
        }
        $sql = 'SELECT c.compra_id, c.compra_compra AS codigo, c.fk_tipo_compra AS tipo, a.descripcion, a.articulos, a.subgrupo,
                COALESCE(a.pureza, a.subgrupo) AS kilataje, a.peso, c.compra_valsal AS precio, a.minimo, c.compra_valorico AS costo,
                c.compra_fechaco AS ingreso, (?::date - c.compra_fechaco) AS dias, c.fk_compra_origen IS NOT NULL AS rematado'
            .($estado === 5 ? ', s.cliente, s.saldo, s.fecha_max' : '')
            .($estado === 4 ? ', v.retiro_fecha AS fecha_venta, v.retiro_valor_total AS valor_venta' : '').'
            FROM dipei.compra c '.$venta."
            JOIN LATERAL (SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) AS descripcion, count(*) AS articulos,
                	(array_agg(btrim(sg.subgrupo_nombre) ORDER BY d.deco_valor DESC))[1] AS subgrupo,
                	(array_agg(op.pureza_nombre ORDER BY d.deco_valor DESC))[1] AS pureza,
                	sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) AS peso, sum(COALESCE(d.deco_valor_min_admin, 0)) AS minimo
                FROM dipei.deco d
                LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza op ON op.pureza_id = ps.fk_pureza
                WHERE d.fk_compra = c.compra_id) a ON true"
            .($estado === 5 ? " LEFT JOIN LATERAL (SELECT btrim(pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente, se.separado_saldo AS saldo,
                	se.separado_fecha_max AS fecha_max FROM dipei.separado se JOIN dipei.persona pe ON pe.persona_id = se.fk_persona
                	WHERE se.fk_compra = c.compra_id AND se.separado_estado AND se.separado_cancelado IS NULL ORDER BY se.separado_id DESC LIMIT 1) s ON true" : '').'
            WHERE '.UbicacionArticulo::enSede('c', $negocio).' AND c.compra_estado AND c.fk_estado_compra = ? AND c.fk_tipo_compra IN (2, 5)'.$where.'
            ORDER BY '.($estado === 4 ? 'v.retiro_fecha DESC, ' : '').'c.compra_compra DESC LIMIT 2000';

        return ConsultaCi::filas($sql, $p);
    }

    /**
     * Totales de la vitrina por estado: cantidad, valor de venta y peso.
     *
     * @return array<int, stdClass>
     */
    public function totales(int $negocio): array
    {
        return ConsultaCi::filas('SELECT c.fk_estado_compra AS estado, count(*) AS n, COALESCE(sum(c.compra_valsal), 0) AS valor,
                COALESCE(sum((SELECT sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) FROM dipei.deco d WHERE d.fk_compra = c.compra_id)), 0) AS peso
            FROM dipei.compra c WHERE '.UbicacionArticulo::enSede('c', $negocio).' AND c.compra_estado AND c.fk_tipo_compra IN (2, 5) AND c.fk_estado_compra IN (3, 5)
            GROUP BY 1');
    }

    /**
     * escape_like_str() del driver postgre de CodeIgniter: pg_escape_string (duplica la comilla simple) y luego
     * !, % y _ con el escape '!'. Se conserva la comilla duplicada para que la búsqueda dé lo mismo (H-08).
     */
    public static function escaparLike(string $texto): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], str_replace("'", "''", $texto));
    }

    /**
     * Artículos de compra directa del negocio para imprimir etiquetas (M_Vitrina::paraEtiquetas).
     *
     * @param  array<int|string, mixed>  $ids
     * @return array<int, stdClass>
     */
    public function paraEtiquetas(int $negocio, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $enLista = implode(',', array_fill(0, count($ids), '?'));

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra AS codigo, c.compra_valsal AS precio, a.descripcion, a.peso, a.kilataje
            FROM dipei.compra c
            JOIN LATERAL (SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) AS descripcion,
                    sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) AS peso,
                    (array_agg(COALESCE(op.pureza_nombre, btrim(sg.subgrupo_nombre)) ORDER BY d.deco_valor DESC))[1] AS kilataje
                FROM dipei.deco d
                LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza op ON op.pureza_id = ps.fk_pureza
                WHERE d.fk_compra = c.compra_id) a ON true
            WHERE ".UbicacionArticulo::enSede('c', $negocio)." AND c.compra_estado AND c.fk_tipo_compra IN (2, 5) AND c.compra_id IN ({$enLista})
            ORDER BY c.compra_compra", $ids);
    }
}
