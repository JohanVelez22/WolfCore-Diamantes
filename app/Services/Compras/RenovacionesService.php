<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;

/**
 * compras/M_Renovaciones y M_Facturas::consultaNumeroFactura de Proyectodiamantes 3.9.0. La renovación la hace
 * dipei.fn_prorroga_nueva (ADR-002): valida meses y valor contra la liquidación, escribe prórroga, factura, caja e
 * histórico y mueve el vencimiento.
 */
class RenovacionesService
{
    /** Siguiente número de renovación del negocio y tipo (informativo en la pantalla). */
    public function numeroRenovacion(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(prorroga_numero) AS prorroga_numero FROM dipei.prorroga WHERE fk_nego='.(int) $negocio.' AND fk_tipo_compra='.$tipoCompra)?->prorroga_numero + 1;
    }

    /** M_Facturas::consultaNumeroFactura(): siguiente número de factura del negocio y tipo. */
    public function numeroFactura(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(factura_factura) AS factura_factura FROM dipei.factura WHERE fk_negocio='.(int) $negocio.' AND fk_tipo_compra='.$tipoCompra)?->factura_factura + 1;
    }

    /** Si el negocio factura, debe tener una resolución de sobrecostos ('S') activa. */
    public function puedeFacturar(mixed $negocio): bool
    {
        $fila = ConsultaCi::fila("SELECT COALESCE(n.negocio_factura, FALSE) AS factura,
                EXISTS (SELECT 1 FROM dipei.resolucion r WHERE r.fk_negocio = n.negocio_id AND r.resolucion_estado = TRUE AND r.resolucion_tipo = 'S') AS resolucion
            FROM dipei.negocio n WHERE n.negocio_id = ?", [(int) $negocio]);

        return ! $fila || $fila->factura !== 't' || $fila->resolucion === 't';
    }

    /**
     * Mensaje si los contratos que llegaron, o su suma, no son los que se veían en la lista (WCD-FIX-016). La base revisa
     * además el valor de cada contrato (dipei.fn_prorroga_nueva).
     *
     * @param  array<string, mixed>  $post
     */
    public static function listaDistinta(array $post, int $tope): string
    {
        $contratos = [];
        $suma = 0;
        foreach ($post as $campo => $valor) {
            if (preg_match('/^numContrato_([1-9][0-9]*)$/D', (string) $campo, $partes)) {
                $contratos[] = $valor;
                $suma += (int) ($post['valor_'.$partes[1]] ?? 0);
            }
        }
        $total = (string) ($post['Total_Renovaciones'] ?? '');
        $visto = (int) preg_replace('/[^0-9]/', '', $total);
        if (count($contratos) === $tope && count(array_unique($contratos)) === $tope && ($total === '' || abs($visto - $suma) <= $tope)) {
            return '';
        }

        return 'Encontramos una diferencia en la renovación: llegaron '.count($contratos).' contratos por $ '.pesos($suma).' y en la pantalla había '.$tope
            .($total === '' ? '' : ' por $ '.pesos($visto)).'. No se guardó nada. Revise la lista antes de continuar.';
    }

    /**
     * WCD-FIX-017: el diseño nuevo envía en vencia_N el vencimiento que tenía cada contrato al agregarlo. Si ya no es ese
     * (se renovó en otra pestaña o en otro equipo) no se cobra otro mes sin que lo sepan: devuelve el aviso. Bloquea las
     * filas hasta terminar la operación; las de otro negocio las rechaza la base. Sin vencia_N ni
     * verificar_vencimientos (CodeIgniter y diseño de siempre) no revisa nada.
     *
     * @param  array<string, mixed>  $post
     */
    public function contratoCambiado(array $post, int $tope, int $negocio): string
    {
        $vistos = [];
        for ($i = 1; $i <= $tope; $i++) {
            $vencia = $post['vencia_'.$i] ?? null;
            if (is_string($vencia) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $vencia)) {
                $vistos[(int) ($post['numContrato_'.$i] ?? 0)] = $vencia;
            }
        }
        // El diseño nuevo avisa que los comprueba todos: uno sin vencimiento visto también se revisa (WCD-FIX-029)
        $contratos = [];
        for ($i = 1; $i <= $tope; $i++) {
            $contratos[] = (int) ($post['numContrato_'.$i] ?? 0);
        }
        $contratos = array_values(array_unique(array_filter($contratos)));
        if ($contratos === [] || ($vistos === [] && empty($post['verificar_vencimientos']))) {
            return '';
        }
        // Primero el turno del negocio y después las filas, en el mismo orden que dipei.fn_prorroga_nueva: así no se traban dos operaciones
        DB::select('SELECT dipei.fn_consecutivo_esperar(?::integer)', [$negocio]);
        $filas = DB::select('SELECT compra_id, compra_compra, compra_fecvenci::date AS vence FROM dipei.compra WHERE compra_id IN ('
            .implode(',', array_fill(0, count($contratos), '?')).') AND fk_negocio = ? ORDER BY compra_id FOR UPDATE', [...$contratos, $negocio]);
        foreach ($filas as $fila) {
            if (! isset($vistos[$fila->compra_id])) {
                if ($fila->vence === null) {
                    continue; // Tampoco tiene vencimiento en la base: no hay nada que comparar
                }

                return "No se pudo comprobar el vencimiento del contrato {$fila->compra_compra}. No se guardó nada. Quítelo de la lista y búsquelo de nuevo.";
            }
            if ($fila->vence !== $vistos[$fila->compra_id]) {
                $dia = fn (?string $f): string => $f === null ? 'sin fecha' : date('d/m/Y', (int) strtotime($f));

                return "El contrato {$fila->compra_compra} cambió después de que lo buscó: vencía el ".$dia($vistos[$fila->compra_id]).' y ahora vence el '.$dia($fila->vence)
                    .'. Puede que ya lo hayan renovado en otra pestaña o en otro equipo. No se guardó nada. Quítelo de la lista y búsquelo de nuevo.';
            }
        }

        return '';
    }

    /**
     * dipei.fn_prorroga_nueva: devuelve el arreglo como texto ("[0:1]={llave,factura}"). Los errores de la base suben
     * como QueryException.
     */
    public function nueva(mixed $negocio, mixed $usuario, mixed $compra, string $fecha, mixed $valor, mixed $meses, ?string $factura, ?string $prorroga): ?string
    {
        return DB::selectOne('SELECT dipei.fn_prorroga_nueva(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer, ?::numeric, ?::numeric, ?::integer, ?::integer) AS prorroga', [
            ComprasService::numero($compra), ComprasService::numero($negocio), ComprasService::numero($usuario), ComprasService::fecha($fecha),
            ComprasService::numero($valor, false), ComprasService::numero($meses), '0', '0', ComprasService::numero($factura), ComprasService::numero($prorroga),
        ])?->prorroga;
    }
}
