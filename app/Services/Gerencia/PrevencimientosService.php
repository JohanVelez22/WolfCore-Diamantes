<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Gerencia\Gerencia;
use stdClass;

/**
 * Pre-vencimientos (Gerencia › Pre-vencimientos, permiso 116): contratos vigentes (estado 1, tipos 1, 3, 4) que
 * vencen en los próximos 30 días o que ya vencieron, con datos del cliente para avisarle. Solo lee.
 * Mismo SQL que gerencia/M_Prevencimientos::lista (Proyectodiamantes 3.9.0). El texto del aviso está en Laravel; el envío (SMS o WhatsApp) sigue en CodeIgniter.
 */
class PrevencimientosService
{
    /** Plantilla del aviso cuando el Centro de Configuración no tiene una (M_Prevencimientos::PLANTILLA_AVISO). */
    public const PLANTILLA_AVISO = 'Hola {cliente}, le recordamos que su contrato No. {contrato} en {negocio} {cuando}. Puede renovarlo pagando {valor} por mes o retirarlo. {remate}{informes}';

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

    /** M_Prevencimientos::contrato: un contrato vigente (tipos 1, 3, 4) del negocio para el aviso, o null. */
    public function contrato(int $negocio, int $compraId, string $fecha): ?stdClass
    {
        return ConsultaCi::fila("SELECT c.compra_id, c.compra_compra AS numero, c.fk_tipo_compra AS tipo, c.compra_fecvenci AS vence,
                (c.compra_fecvenci - ?::date) AS dias, round(c.compra_valorico * c.compra_sobre) AS valor_prorroga, c.compra_valorico AS capital,
                btrim(pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente, pe.persona_telefono AS telefono
            FROM dipei.compra c JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            WHERE c.compra_id = ? AND c.fk_negocio = ? AND c.compra_estado AND c.fk_estado_compra = 1 AND c.fk_tipo_compra IN (1, 3, 4)",
            [$fecha, $compraId, $negocio]);
    }

    /**
     * M_Prevencimientos::textoAviso: texto del aviso al cliente con la plantilla dada (vacía = la de siempre).
     * Variables: {cliente} {contrato} {negocio} {vence} {dias} {cuando} {valor} {telefono} {remate} {informes}.
     */
    public static function textoAviso(object $c, mixed $negocio, mixed $telefono, ?string $plantilla = null): string
    {
        $nombre = mb_convert_case(mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $c->cliente))), MB_CASE_TITLE, 'UTF-8');
        $vence = date('d/m/Y', (int) strtotime($c->vence));
        $dias = (int) $c->dias;
        $cuando = $dias < 0 ? 'venció el '.$vence.' (hace '.abs($dias).' día'.(abs($dias) == 1 ? '' : 's').')'
            : ($dias === 0 ? 'vence hoy '.$vence : 'vence el '.$vence.' (en '.$dias.' día'.($dias == 1 ? '' : 's').')');
        $telefono = trim((string) $telefono);
        $plantilla = trim((string) $plantilla) === '' ? self::PLANTILLA_AVISO : (string) $plantilla;

        return strtr($plantilla, [
            '{cliente}' => $nombre,
            '{contrato}' => (string) $c->numero,
            '{negocio}' => trim((string) $negocio),
            '{vence}' => $vence,
            '{dias}' => (string) abs($dias),
            '{cuando}' => $cuando,
            '{valor}' => '$ '.number_format((float) $c->valor_prorroga, 0, ',', '.'),
            '{telefono}' => $telefono,
            '{remate}' => $dias < 0 ? 'Acérquese pronto para evitar el remate. ' : '',
            '{informes}' => $telefono !== '' ? 'Informes: '.$telefono.'.' : '',
        ]);
    }
}
