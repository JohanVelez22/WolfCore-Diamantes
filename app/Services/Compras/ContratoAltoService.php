<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Peticiones\ReglasAprobacion;
use Illuminate\Support\Facades\DB;

/**
 * WCD-FIN-015 · Contrato desde cierto valor aprobado por un administrador (R-013). El cajero lo pide por Peticiones; al
 * aprobarlo queda una fila en dipei.contrato_alto que dipei.fn_compra_nueva comprueba y gasta en la misma transacción. La
 * regla la aplica la base; aquí se consulta y se registra la aprobación. Ficha: docs/modulos/4-contratos.md.
 */
class ContratoAltoService
{
    /** Tipos de contrato a los que aplica (los mismos de dipei.fn_contrato_alto_usar): no las compras directas. */
    public const TIPOS = [1 => 'Contrato', 3 => 'Contrato mayor', 4 => 'Contrato de vehículo'];

    public function __construct(private ReglasAprobacion $reglas) {}

    /** Valor desde el que un contrato necesita aprobación; 0 si la regla está apagada. */
    public function desde(): int
    {
        return $this->reglas->contratoDesde();
    }

    public function exigeAprobacion(mixed $tipoCompra, int $valor): bool
    {
        return $this->desde() > 0 && isset(self::TIPOS[(int) $tipoCompra]) && $valor >= $this->desde();
    }

    /** Valor aprobado y sin usar para el cliente en esa sede y ese tipo de contrato; 0 si no hay. */
    public function aprobado(int $persona, int $negocio, int $tipoCompra): float
    {
        return (float) (ConsultaCi::fila('SELECT valor FROM dipei.contrato_alto WHERE fk_negocio = ? AND fk_persona = ? AND fk_tipo_compra = ?
            AND fk_compra IS NULL AND NOT reemplazado', [$negocio, $persona, $tipoCompra])?->valor ?? 0);
    }

    /** Guarda la aprobación. Reemplaza la que ese cliente tuviera sin usar: nunca quedan dos vigentes. */
    public function autorizar(int $persona, int $negocio, int $tipoCompra, int $valor, int $administrador, int $peticion): void
    {
        DB::update('UPDATE dipei.contrato_alto SET reemplazado = true WHERE fk_negocio = ? AND fk_persona = ? AND fk_tipo_compra = ? AND fk_compra IS NULL AND NOT reemplazado',
            [$negocio, $persona, $tipoCompra]);
        DB::insert('INSERT INTO dipei.contrato_alto (fk_negocio, fk_persona, fk_tipo_compra, valor, fk_usuario_aprueba, fk_peticion) VALUES (?, ?, ?, ?, ?, ?)',
            [$negocio, $persona, $tipoCompra, $valor, $administrador, $peticion]);
    }
}
