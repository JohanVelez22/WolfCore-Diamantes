<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;

/**
 * compras/M_VentaCompras de Proyectodiamantes 3.9.0. La venta la registra la base (ADR-002): dipei.fn_venta_nueva
 * (retiro V, detalle, caja y, en almacén con facturación, la factura y su detalle).
 */
class VentasService
{
    /** Siguiente número de venta (retiro V) del negocio y tipo (informativo). */
    public function numeroVenta(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(retiro_retiro) AS retiro_retiro FROM dipei.retiro WHERE fk_negocio='.(int) $negocio
            .' AND fk_tipo_compra='.$tipoCompra." AND retiro_tipo='V'")?->retiro_retiro + 1;
    }

    /** M_Facturas::consultaNumeroFactura(): siguiente número de factura del negocio y tipo (informativo). */
    public function numeroFactura(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(factura_factura) AS factura_factura FROM dipei.factura WHERE fk_negocio='.(int) $negocio
            .' AND fk_tipo_compra='.$tipoCompra)?->factura_factura + 1;
    }

    /**
     * M_GlobalMisc::getTiposPago(): id => nombre.
     *
     * @return array<int|string, string>
     */
    public function tiposPago(): array
    {
        $tipos = [];
        foreach (ConsultaCi::filas('SELECT tipo_pago_id, tipo_pago, tipo_pago_afecta_caja FROM dipei.tipo_pago ORDER BY tipo_pago_id ASC') as $tipo) {
            $tipos[$tipo->tipo_pago_id] = $tipo->tipo_pago;
        }

        return $tipos;
    }

    /**
     * dipei.fn_venta_nueva: devuelve el arreglo como texto ("{venta,factura}"). La factura y la venta de la primera compra
     * las usan las siguientes; el IVA vacío llega nulo, como en CodeIgniter.
     */
    public function nueva(mixed $persona, mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $valor, mixed $sobrecosto,
        mixed $factura, mixed $venta, mixed $iva, mixed $tipoPago): ?string
    {
        return DB::selectOne('SELECT dipei.fn_venta_nueva(?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::numeric, ?::integer, ?::integer, ?::numeric, ?::numeric) AS retiro', [
            ComprasService::numero($persona, false), ComprasService::numero($compra, false), ComprasService::numero($negocio, false),
            ComprasService::numero($usuario, false), ComprasService::fecha($fecha), ComprasService::numero($valor, false), ComprasService::numero($sobrecosto, false),
            ComprasService::numero($factura), ComprasService::numero($venta), ComprasService::numero($iva), ComprasService::numero($tipoPago),
        ])?->retiro;
    }

    /**
     * Revisión de la venta con lo que dice la base, no con lo que manda el navegador (WCD-SEC-013). Los artículos quedan
     * bloqueados hasta el final de la transacción: dos cajas no pueden vender el mismo a la vez.
     *
     * Mínimo de cada artículo: deco_valor_min_admin (el que cambia un administrador) y, si no tiene, su precio de venta.
     * El total de la venta no puede ser menor que la suma de los mínimos.
     *
     * @param  array<int, int>  $valores  compra_id => valor de venta
     * @return string|null null si se puede vender, 'minimo' si el total no alcanza, o el aviso para el usuario
     */
    public function revisar(array $valores, int $cantidad, int $total, mixed $negocio): ?string
    {
        if ($valores === [] || count($valores) !== $cantidad) {
            return 'La lista de artículos de la venta no es válida o tiene un artículo repetido. No se registró ningún cambio.';
        }
        if (array_sum($valores) !== $total || min($valores) < 0) {
            return 'El total no es igual a la suma de los artículos. No se registró ningún cambio; revise la venta.';
        }
        $minimos = [];
        foreach ($this->articulosParaVender(array_keys($valores), (int) $negocio) as $articulo) {
            $minimos[(int) $articulo->compra_id] = (int) round((float) $articulo->minimo);
        }
        if (count($minimos) !== $cantidad) {
            return 'Uno de los artículos ya no está para la venta en esta sucursal. No se registró ningún cambio; consúltelo de nuevo.';
        }

        return $total < array_sum($minimos) ? 'minimo' : null;
    }

    /**
     * Artículos en estado PARA VENTA (3) de la sucursal, bloqueados, con su mínimo.
     *
     * @param  list<int>  $compras
     * @return list<object>
     */
    protected function articulosParaVender(array $compras, int $negocio): array
    {
        return DB::select('SELECT c.compra_id, COALESCE((SELECT NULLIF(max(d.deco_valor_min_admin), 0) FROM dipei.deco d
                WHERE d.fk_compra = c.compra_id AND d.deco_estado), c.compra_valsal, 0) AS minimo
            FROM dipei.compra c
            WHERE c.compra_id IN ('.implode(', ', array_fill(0, count($compras), '?')).') AND '.UbicacionArticulo::enSede('c', $negocio).' AND c.fk_tipo_compra IN (2, 5)
                AND c.fk_estado_compra = 3 AND c.compra_estado
            ORDER BY c.compra_id FOR UPDATE OF c', $compras);
    }

    /** IVA del grupo del artículo (subgrupo_iva); null si no tiene artículos. No se toma del formulario (WCD-SEC-013). */
    public function iva(int $compra): ?string
    {
        return DB::selectOne('SELECT s.subgrupo_iva AS iva FROM dipei.deco d JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo
            WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_id DESC LIMIT 1', [$compra])?->iva;
    }

    /** Medio de pago de la venta (dipei.facturas_medios_pago). */
    public function relacionarMedioPago(int $compra, int $medio, int $valor): void
    {
        DB::insert('INSERT INTO dipei.facturas_medios_pago (fk_compra_id, fk_tipo_pago, valor) VALUES (?, ?, ?)', [$compra, $medio, $valor]);
    }
}
