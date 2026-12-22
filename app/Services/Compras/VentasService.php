<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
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

    /** Medio de pago de la venta (dipei.facturas_medios_pago). */
    public function relacionarMedioPago(int $compra, int $medio, int $valor): void
    {
        DB::insert('INSERT INTO dipei.facturas_medios_pago (fk_compra_id, fk_tipo_pago, valor) VALUES (?, ?, ?)', [$compra, $medio, $valor]);
    }
}
