<?php

namespace App\Support\Avisos;

/**
 * Operaciones del registro de eventos (dipei.evento) que se avisan a administradores y gerencia (WCD-NOT-001).
 * Se reconocen por la tabla y el comienzo de la descripción que escriben CodeIgniter y Laravel; cualquier otro
 * evento no genera aviso.
 */
enum TipoAviso: string
{
    case AnulaRetiro = 'anula_retiro';
    case AnulaAbono = 'anula_abono';
    case AnulaSeparado = 'anula_separado';
    case AnulaMovimiento = 'anula_movimiento';
    case BajaCompra = 'baja_compra';
    case ModificaCompra = 'modifica_compra';
    case CorrigeCompra = 'corrige_compra';
    case ModificaMovimiento = 'modifica_movimiento';
    case ValorMinimo = 'valor_minimo';
    case ModificaCliente = 'modifica_cliente';

    /** [tabla, texto con el que empieza la descripción] de cada tipo */
    private const PATRONES = [
        'anula_retiro' => ['retiro', '{"desactiva retiro'],
        'anula_abono' => ['abono', '{"desactiva abono'],
        'anula_separado' => ['separado', '{"desactiva separado'],
        'anula_movimiento' => ['movimiento', '{"desactiva movimiento'],
        'baja_compra' => ['compra', '{"baja compra'],
        'modifica_compra' => ['compra', '{"MODIFICA COMPRA'],
        'corrige_compra' => ['compra', 'CORRIGE DATOS COMPRA'],
        'modifica_movimiento' => ['movimiento', 'MODIFICA MOVIMIENTO'],
        'valor_minimo' => ['deco', '{"Actualiza deco_valor_min_admin'],
        'modifica_cliente' => ['persona', '{"Modificacion de Cliente'],
    ];

    public static function de(string $tabla, ?string $descripcion): ?self
    {
        $descripcion = ltrim((string) $descripcion);
        foreach (self::PATRONES as $tipo => [$t, $inicio]) {
            if ($tabla === $t && str_starts_with($descripcion, $inicio)) {
                return self::from($tipo);
            }
        }

        return null;
    }

    public function titulo(): string
    {
        return match ($this) {
            self::AnulaRetiro => 'Anulación de retroventa o venta',
            self::AnulaAbono => 'Anulación de abono',
            self::AnulaSeparado => 'Anulación de separado',
            self::AnulaMovimiento => 'Anulación de movimiento de caja',
            self::BajaCompra => 'Baja de compra',
            self::ModificaCompra => 'Modificación de compra',
            self::CorrigeCompra => 'Corrección de datos de compra',
            self::ModificaMovimiento => 'Modificación de movimiento de caja',
            self::ValorMinimo => 'Cambio del valor mínimo de venta',
            self::ModificaCliente => 'Actualización de cliente',
        };
    }

    /** Las anulaciones y bajas se marcan como urgentes. */
    public function urgente(): bool
    {
        return in_array($this, [self::AnulaRetiro, self::AnulaAbono, self::AnulaSeparado, self::AnulaMovimiento, self::BajaCompra], true);
    }
}
