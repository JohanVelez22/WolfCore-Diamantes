<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Oro en desuso (Gerencia › Oro en Desuso, permiso 119): artículos de oro del almacén (compras directas 2 y 5 PARA
 * VENTA cuya pureza es de clase ORO) y el historial de lotes retirados para fundición. Mismo SQL que gerencia/M_OroDesuso
 * (Proyectodiamantes 3.9.0); retirar da de baja cada artículo con dipei.fn_compra_baja en una transacción.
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
            WHERE c.fk_negocio = ? AND ".UbicacionArticulo::enCasa('c').' AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)'.$where.'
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

    /**
     * Retira un lote de oro para fundición: revalida con bloqueo que cada artículo siga PARA VENTA, sea de oro y de un
     * tipo que el usuario puede dar de baja; guarda el lote y su detalle y da de baja cada compra con
     * dipei.fn_compra_baja. Todo o nada (M_OroDesuso::retirar).
     *
     * @param  array<int|string, mixed>  $ids
     * @param  list<int>  $tiposPermitidos
     * @return array<string, mixed>
     */
    public function retirar(int $negocio, int $usuario, array $ids, string $observacion, array $tiposPermitidos): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return ['ok' => false, 'mensaje' => 'Elija al menos un artículo.'];
        }
        $enLista = implode(',', array_fill(0, count($ids), '?'));
        DB::beginTransaction();
        try {
            // Bloquea y revalida dentro de la transacción (otra cajera pudo venderlo o separarlo)
            $filas = ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.fk_estado_compra, c.compra_valorico, c.compra_valsal
                FROM dipei.compra c WHERE c.fk_negocio = ? AND c.compra_id IN ({$enLista}) AND c.compra_estado AND c.fk_tipo_compra IN (2, 5) FOR UPDATE",
                [$negocio, ...$ids]);
            $info = [];
            foreach ($this->candidatosPorId($negocio, $ids) as $c) {
                $info[(int) $c->compra_id] = $c;
            }
            $problema = null;
            if (count($filas) !== count($ids)) {
                $problema = 'Algunos artículos ya no existen o no son compras directas del negocio.';
            }
            foreach ($filas as $f) {
                if ((int) $f->fk_estado_compra !== 3) {
                    $problema = 'El artículo '.$f->compra_compra.' ya no está PARA VENTA (pudo venderse o separarse).';
                } elseif (! isset($info[(int) $f->compra_id])) {
                    $problema = 'El artículo '.$f->compra_compra.' no es de oro (revise la pureza del subgrupo en Avalúo de Joyas).';
                } elseif (! in_array((int) $f->fk_tipo_compra, $tiposPermitidos, true)) {
                    $problema = 'No tiene permiso de Dar de Baja para el tipo del artículo '.$f->compra_compra.'.';
                }
            }
            if ($problema) {
                DB::rollBack();

                return ['ok' => false, 'mensaje' => $problema.' No se retiró ningún artículo.'];
            }
            $peso = $costo = $venta = 0;
            foreach ($filas as $f) {
                $peso += (float) $info[(int) $f->compra_id]->peso;
                $costo += (float) $f->compra_valorico;
                $venta += (float) $f->compra_valsal;
            }
            DB::insert('INSERT INTO dipei.oro_desuso_lote (fk_negocio, fk_usuario, observacion, articulos, peso, costo, valor_venta) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$negocio, $usuario, $observacion, count($filas), round($peso, 2), $costo, $venta]);
            $lote = (int) ConsultaCi::fila("SELECT currval(pg_get_serial_sequence('dipei.oro_desuso_lote', 'lote_id')) AS id")?->id;
            $motivo = mb_strtoupper('ORO EN DESUSO PARA FUNDICIÓN, LOTE '.$lote.': '.$observacion, 'UTF-8');
            foreach ($filas as $f) {
                $i = $info[(int) $f->compra_id];
                DB::insert('INSERT INTO dipei.oro_desuso_detalle (fk_lote, fk_compra, pureza, peso, costo, valor_venta) VALUES (?, ?, ?, ?, ?, ?)',
                    [$lote, (int) $f->compra_id, $i->pureza, (float) $i->peso, (float) $f->compra_valorico, (float) $f->compra_valsal]);
                $r = (int) ConsultaCi::fila('SELECT dipei.fn_compra_baja(?, ?, ?, ?) AS r', [(int) $f->compra_id, $negocio, $usuario, mb_substr($motivo, 0, 250)])?->r;
                if ($r < 0) {
                    DB::rollBack();

                    return ['ok' => false, 'mensaje' => 'No se pudo dar de baja el artículo '.$f->compra_compra.' (código '.$r.'). No se retiró ningún artículo.'];
                }
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo retirar el oro. No se cambió nada.'];
        }

        return ['ok' => true, 'lote' => $lote, 'articulos' => count($filas), 'peso' => round($peso, 2),
            'mensaje' => 'Lote '.$lote.': '.count($filas).' artículo(s), '.number_format($peso, 2, ',', '.').' g retirados para fundición.'];
    }

    /**
     * Pureza y peso de oro de las compras pedidas (solo las de clase ORO).
     *
     * @param  list<int>  $ids
     * @return array<int, stdClass>
     */
    private function candidatosPorId(int $negocio, array $ids): array
    {
        $enLista = implode(',', array_fill(0, count($ids), '?'));

        return ConsultaCi::filas("SELECT c.compra_id, a.pureza, a.peso FROM dipei.compra c
            JOIN LATERAL (SELECT (array_agg(op.pureza_nombre ORDER BY d.deco_valor DESC))[1] AS pureza,
                    (array_agg(op.pureza_clase ORDER BY d.deco_valor DESC))[1] AS clase,
                    sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) AS peso
                FROM dipei.deco d
                LEFT JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
                LEFT JOIN dipei.oro_pureza op ON op.pureza_id = ps.fk_pureza
                WHERE d.fk_compra = c.compra_id) a ON a.clase = 'ORO'
            WHERE c.fk_negocio = ? AND c.compra_id IN ({$enLista})", [$negocio, ...$ids]);
    }
}
