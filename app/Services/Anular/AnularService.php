<?php

namespace App\Services\Anular;

use App\Support\CodeIgniter\ConsultaCi;

/**
 * anular/M_Anular de Proyectodiamantes 3.9.0. Cada anulación la hace la base (ADR-002) con una función
 * dipei.fn_*_inactivar(id, usuario, negocio, observación): marca inactivos la operación, su caja y su factura,
 * devuelve la compra al estado anterior y responde -998 si ya estaba anulada (doble envío). El retiro de vehículo lo
 * cubre fn_retiro_inactivar con sql/2026-12_anular_retiro_vehiculo.sql de Proyectodiamantes (aún sin publicar).
 */
class AnularService
{
    /**
     * Función de la base por anulación y tipo del id.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const FUNCIONES = [
        'compra' => ['fn_compra_inactivar', 'numeric'],
        'movimiento' => ['fn_movimiento_inactivar', 'integer'],
        'prorroga_factura' => ['fn_prorroga_factura_inactivar', 'integer'],
        'prorroga' => ['fn_prorroga_inactivar', 'integer'],
        'retiro_factura' => ['fn_retiro_factura_inactivar', 'integer'],
        'retiro' => ['fn_retiro_inactivar', 'integer'],
        'venta' => ['fn_venta_inactivar', 'integer'],
        'venta_factura' => ['fn_venta_factura_inactivar', 'integer'],
        'separado' => ['fn_separado_inactivar', 'integer'],
        'abono' => ['fn_abono_inactivar', 'integer'],
    ];

    /** Llama la función de anulación; devuelve su resultado como texto (o null). */
    public function inactivar(string $anulacion, mixed $id, mixed $usuario, mixed $negocio, string $observacion): ?string
    {
        [$funcion, $tipoId] = self::FUNCIONES[$anulacion];

        return ConsultaCi::fila("SELECT dipei.{$funcion}(?::{$tipoId}, ?::integer, ?::integer, ?::varchar) AS anular",
            [$id, (int) $usuario, (int) $negocio, $observacion])?->anular;
    }
}
