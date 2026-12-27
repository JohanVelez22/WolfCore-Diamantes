<?php

namespace App\Support\Peticiones;

/**
 * Cambios que un usuario sin rol de administrador puede pedir en la bandeja de peticiones (WCD-REQ-001). Cada uno se
 * aplica, al aprobarlo, con la misma función que usa la pantalla de origen. El porcentaje del contrato es
 * compra_sobre (10 %, 5 %, 4 %, 7 %...), confirmado por el dueño el 22-dic.
 */
enum TipoPeticion: string
{
    case ValorMinimo = 'valor_minimo';
    case PorcentajeContrato = 'porcentaje_contrato';
    case AnularMovimiento = 'anular_movimiento';
    case AnularOperacion = 'anular_operacion';
    case ActualizarCliente = 'actualizar_cliente';
    case DescuentoRetiro = 'descuento_retiro';
    case DescuentoGracia = 'descuento_gracia';
    case DiferenciaCaja = 'diferencia_caja';
    case BajaArticulo = 'baja_articulo';
    case ContratoAlto = 'contrato_alto';

    public function titulo(): string
    {
        return match ($this) {
            self::ValorMinimo => 'Cambiar el valor mínimo de venta',
            self::PorcentajeContrato => 'Cambiar el porcentaje de un contrato',
            self::AnularMovimiento => 'Anular un ingreso o egreso de caja',
            self::AnularOperacion => 'Anular una operación',
            self::ActualizarCliente => 'Actualizar los datos de un cliente',
            self::DescuentoRetiro => 'Descuento en un retiro',
            self::DescuentoGracia => 'Descuento por días de gracia en una renovación',
            self::DiferenciaCaja => 'Diferencia en el cierre de caja',
            self::BajaArticulo => 'Dar de baja un artículo',
            self::ContratoAlto => 'Hacer un contrato que necesita aprobación',
        };
    }

    /** Tipos que se piden desde el formulario de la bandeja (los demás nacen en su pantalla, en modo revisión). */
    public static function delFormulario(): array
    {
        return [self::ValorMinimo, self::PorcentajeContrato, self::AnularMovimiento, self::ActualizarCliente];
    }

    /**
     * El administrador que la hizo puede aprobarla con motivo (WCD-REQ-009). Las demás las hace él mismo en su pantalla.
     */
    public function admitePropia(): bool
    {
        return $this === self::DiferenciaCaja || $this === self::BajaArticulo;
    }

    public function icono(): string
    {
        return match ($this) {
            self::ValorMinimo => 'fa fa-tag',
            self::PorcentajeContrato => 'fa fa-percent',
            self::AnularMovimiento => 'fa fa-ban',
            self::AnularOperacion => 'fa fa-ban',
            self::ActualizarCliente => 'fa fa-user-pen',
            self::DescuentoRetiro => 'fa fa-tags',
            self::DescuentoGracia => 'fa fa-calendar-day',
            self::DiferenciaCaja => 'fa fa-scale-unbalanced',
            self::BajaArticulo => 'fa fa-thumbs-down',
            self::ContratoAlto => 'fa fa-file-signature',
        };
    }
}
