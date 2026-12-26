<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Peticiones\ReglasAprobacion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-FIN-014 · Descuento de un retiro aprobado por un administrador (R-007). El cajero lo pide por Peticiones; al aprobarlo
 * queda una fila en dipei.retiro_descuento que dipei.fn_retiro_nuevo comprueba y gasta en la misma transacción. La regla la
 * aplica la base; aquí se consulta y se registra la aprobación. Ficha: docs/modulos/4-retroventas.md.
 */
class DescuentoRetiroService
{
    public function __construct(private ReglasAprobacion $reglas) {}

    public function exigeAprobacion(): bool
    {
        return $this->reglas->descuentoRetiro();
    }

    /** Como en la base: un retiro con descuento de un administrador activo queda aprobado por él mismo. */
    public function esAdministrador(int $usuario): bool
    {
        return ConsultaCi::fila('SELECT 1 AS si FROM dipei.usuario WHERE usuario_id = ? AND usuario_admin AND usuario_estado', [$usuario]) !== null;
    }

    /** Contrato vigente o en remate de la sede con el sobrecosto que debe a la fecha; null si no se puede retirar. */
    public function contrato(int $compra, int $negocio, string $fecha): ?stdClass
    {
        return ConsultaCi::fila('SELECT c.compra_id AS id, c.compra_compra AS numero, round(l.debe) AS debe
            FROM dipei.compra c CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, ?::date) l
            WHERE c.compra_id = ? AND c.fk_negocio = ? AND c.fk_estado_compra IN (1, 8) AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_estado',
            [ComprasService::fecha($fecha), $compra, $negocio]);
    }

    /** Descuento aprobado y sin usar que sirve para el sobrecosto y la fecha del retiro; 0 si no hay. */
    public function aprobado(int $compra, float $sobrecosto, string $fecha): float
    {
        $fila = ConsultaCi::fila('SELECT valor, sobrecosto, vence IS NULL OR vence >= ?::date AS sirve FROM dipei.retiro_descuento WHERE fk_compra = ? AND fk_retiro IS NULL ORDER BY retiro_descuento_id DESC LIMIT 1', [ComprasService::fecha($fecha), $compra]);

        return $fila && $fila->sirve === 't' && abs((float) $fila->sobrecosto - $sobrecosto) <= 1 ? (float) $fila->valor : 0.0;
    }

    public function autorizar(int $compra, int $valor, float $sobrecosto, int $administrador, int $peticion, ?int $diasGracia = null, ?string $vence = null): void
    {
        DB::insert('INSERT INTO dipei.retiro_descuento (fk_compra, valor, sobrecosto, fk_usuario_aprueba, fk_peticion, dias_gracia, vence) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$compra, $valor, $sobrecosto, $administrador, $peticion, $diasGracia, $vence]);
    }
}
