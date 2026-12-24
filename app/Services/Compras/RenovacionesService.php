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
