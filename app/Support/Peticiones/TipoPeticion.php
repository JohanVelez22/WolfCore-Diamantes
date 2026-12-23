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
    case ActualizarCliente = 'actualizar_cliente';

    public function titulo(): string
    {
        return match ($this) {
            self::ValorMinimo => 'Cambiar el valor mínimo de venta',
            self::PorcentajeContrato => 'Cambiar el porcentaje de un contrato',
            self::AnularMovimiento => 'Anular un ingreso o egreso de caja',
            self::ActualizarCliente => 'Actualizar los datos de un cliente',
        };
    }

    public function icono(): string
    {
        return match ($this) {
            self::ValorMinimo => 'fa fa-tag',
            self::PorcentajeContrato => 'fa fa-percent',
            self::AnularMovimiento => 'fa fa-ban',
            self::ActualizarCliente => 'fa fa-user-pen',
        };
    }
}
