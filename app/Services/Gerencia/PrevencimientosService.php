<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Gerencia\Gerencia;
use stdClass;

/**
 * Pre-vencimientos (Gerencia › Pre-vencimientos, permiso 116): contratos vigentes (estado 1, tipos 1, 3, 4) que
 * vencen en los próximos 30 días o que ya vencieron, con datos del cliente para avisarle. Solo lee.
 * Mismo SQL que gerencia/M_Prevencimientos::lista (Proyectodiamantes 3.9.0). El aviso y su envío siguen en CodeIgniter.
 */
class PrevencimientosService
{
    /**
     * Contratos a $fecha. $vencidosDesde: días hacia atrás de vencidos (máximo 3650). $tipos: tipos permitidos.
     * Grupo: vencido, urgente (0-7 días), alerta (8-15) o preventivo (16-30).
     *
     * @param  list<int>  $tipos
     * @return array<int, stdClass>
     */
    public function lista(int $negocio, string $fecha, int $vencidosDesde, array $tipos): array
    {
        $tipos = array_values(array_intersect([1, 3, 4], array_map('intval', $tipos)));
        if (! $tipos) {
            return [];
        }

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra AS numero, c.fk_tipo_compra AS tipo,
                btrim(pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente, pe.persona_cedula AS cedula,
                pe.persona_telefono AS telefono, c.compra_fechaco AS fecha, c.compra_fecvenci AS vence,
                (c.compra_fecvenci - ?::date) AS dias, c.compra_plazo AS plazo, cl.clase, cl.peso,
                (SELECT btrim(d.deco_descrip) FROM dipei.deco d WHERE d.fk_compra = c.compra_id ORDER BY d.deco_conse LIMIT 1) AS articulo,
                (SELECT count(*) FROM dipei.prorroga p WHERE p.fk_compra = c.compra_id AND p.prorroga_activa) AS prorrogas,
                round(c.compra_valorico * c.compra_sobre) AS valor_prorroga, c.compra_valorico AS capital, c.compra_feculpago AS ultimo_pago,
                CASE WHEN c.compra_fecvenci < ?::date THEN 'vencido' WHEN c.compra_fecvenci <= ?::date + 7 THEN 'urgente'
                     WHEN c.compra_fecvenci <= ?::date + 15 THEN 'alerta' ELSE 'preventivo' END AS grupo
            FROM dipei.compra c
            JOIN dipei.persona pe ON pe.persona_id = c.fk_persona ".Gerencia::sqlClase('c').'
            WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_estado_compra = 1 AND c.fk_tipo_compra IN ('.implode(', ', $tipos).')
              AND c.compra_fecvenci BETWEEN ?::date - ?::integer AND ?::date + 30
            ORDER BY c.compra_fecvenci, c.compra_compra',
            [$fecha, $fecha, $fecha, $fecha, $negocio, $fecha, max(0, min(3650, $vencidosDesde)), $fecha]);
    }
}
