<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * compras/M_SeparadoCompras de Proyectodiamantes 3.9.0. La plata la calcula y valida la base (ADR-002):
 * dipei.fn_separado_nuevo, fn_abono_nuevo (si salda el valor genera la venta con su factura) y fn_separado_cancelar.
 */
class SeparadosService
{
    /** Siguiente número de separado (informativo: el definitivo lo asigna la base). */
    public function numeroSeparado(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(separado_consecutivo) AS separado_consecutivo FROM dipei.separado WHERE fk_negocio='.(int) $negocio
            .' AND fk_tipo_compra='.$tipoCompra)?->separado_consecutivo + 1;
    }

    /** Siguiente número de abono (informativo). */
    public function numeroAbono(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(abono_numero) AS abono_numero FROM dipei.abono WHERE fk_negocio='.(int) $negocio
            .' AND fk_tipo_compra='.$tipoCompra)?->abono_numero + 1;
    }

    /** Solo una compra directa (tipo 2 o 5) que esté en el negocio, activa y PARA VENTA (estado 3). */
    public function separable(mixed $compra, mixed $negocio): bool
    {
        return DB::selectOne('SELECT 1 AS si FROM dipei.compra c WHERE c.compra_id = ? AND '.UbicacionArticulo::enSede('c', $negocio).' AND c.fk_tipo_compra IN (2, 5) AND c.fk_estado_compra = 3 AND c.compra_estado',
            [(int) $compra]) !== null;
    }

    /** dipei.fn_separado_nuevo: devuelve el arreglo como texto ("{abono,retiro,factura}"). */
    public function nuevo(mixed $persona, mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $limite, mixed $valor, mixed $abono, mixed $numero, mixed $observacion): ?string
    {
        return DB::selectOne('SELECT dipei.fn_separado_nuevo(?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::date, ?::numeric, ?::numeric, ?::integer, ?::varchar) AS abono', [
            ComprasService::numero($persona), ComprasService::numero($compra), ComprasService::numero($negocio), ComprasService::numero($usuario),
            ComprasService::fecha($fecha), ComprasService::fecha($limite), ComprasService::numero($valor), ComprasService::numero($abono, false),
            ComprasService::numero($numero, false), $observacion === null ? null : (string) $observacion,
        ])?->abono;
    }

    /** dipei.fn_abono_nuevo: devuelve el arreglo como texto ("{abono,retiro,factura}"). */
    public function abono(mixed $separado, mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $abono, mixed $saldo): ?string
    {
        return DB::selectOne('SELECT dipei.fn_abono_nuevo(?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::numeric) AS abono', [
            ComprasService::numero($separado), ComprasService::numero($compra), ComprasService::numero($negocio), ComprasService::numero($usuario),
            ComprasService::fecha($fecha), ComprasService::numero($abono), ComprasService::numero($saldo),
        ])?->abono;
    }

    /** Último separado activo y sin cancelar de la compra en el negocio. */
    public function ultimoSeparado(mixed $compra, mixed $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT * FROM dipei.separado WHERE fk_compra = ? AND fk_negocio = ? AND separado_estado = true AND separado_cancelado IS NULL
            ORDER BY separado_id DESC LIMIT 1', [$compra, $negocio]);
    }

    /** dipei.fn_separado_cancelar: compra a PARA VENTA y egreso por lo abonado. */
    public function cancelar(mixed $separado, mixed $tipo, mixed $usuario, mixed $persona): mixed
    {
        // Como en CodeIgniter, el egreso llega como texto ("271310" en el JSON de respuesta)
        return ConsultaCi::fila('SELECT dipei.fn_separado_cancelar(?::integer, ?::integer, ?::integer, ?::integer) AS fn_separado_cancelar', [
            ComprasService::numero($separado), ComprasService::numero($usuario), ComprasService::numero($persona), ComprasService::numero($tipo),
        ])?->fn_separado_cancelar;
    }
}
