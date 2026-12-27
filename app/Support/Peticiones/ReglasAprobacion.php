<?php

namespace App\Support\Peticiones;

use App\Support\Configuracion;

/**
 * Reglas del dueño que exigen la aprobación de un administrador (R-006, R-007, R-009, R-013, R-015 y R-019, docs/enterprise/BUSINESS-RULES.md).
 * Los ajustes los crean database/sql/2026-12_reglas_caja_bajas_permisos.sql, 2026-12_descuento_retiro.sql,
 * 2026-12_contrato_alto_y_precontratos.sql , 2026-12_contrato_valor_sugerido.sql y
 * 2026-12_descuento_dias_gracia.sql: sin ellas todo sigue como en CodeIgniter.
 */
class ReglasAprobacion
{
    public const DIFERENCIA_CAJA = 'cierre_diferencia_aprueba';

    public const BAJAS = 'baja_con_aprobacion';

    public const DESCUENTO_RETIRO = 'descuento_retiro_aprobado';

    public const CONTRATO_DESDE = 'contrato_valor_aprueba';

    public const CONTRATO_SUGERIDO = 'contrato_sugerido_aprueba';

    public const DIAS_GRACIA = 'descuento_dias_gracia';

    public function __construct(private Configuracion $configuracion) {}

    /** El cierre de caja con diferencia espera la aprobación de un administrador. */
    public function diferenciaCaja(): bool
    {
        return $this->configuracion->booleano(self::DIFERENCIA_CAJA, false);
    }

    /** Dar de baja un artículo es una solicitud. */
    public function bajas(): bool
    {
        return $this->configuracion->booleano(self::BAJAS, false);
    }

    /** El descuento de un retiro lo aprueba un administrador (WCD-FIN-014). */
    public function descuentoRetiro(): bool
    {
        return $this->configuracion->booleano(self::DESCUENTO_RETIRO, false);
    }

    /** Valor desde el que un contrato lo aprueba un administrador (WCD-FIN-015); 0 si no se pide. */
    public function contratoDesde(): int
    {
        return max(0, $this->configuracion->entero(self::CONTRATO_DESDE, 0));
    }

    /** Un artículo recibido por su valor sugerido o por menos lo aprueba un administrador (WCD-FIN-018). */
    public function contratoSugerido(): bool
    {
        return $this->configuracion->booleano(self::CONTRATO_SUGERIDO, false);
    }

    /** El descuento por días de gracia de una renovación lo aprueba un administrador (WCD-FIN-019). */
    public function diasDeGracia(): bool
    {
        return $this->configuracion->booleano(self::DIAS_GRACIA, false);
    }

    /** La bandeja de peticiones hace falta con cualquiera de las reglas o, si $conAjuste, con WOLFCORE_PETICIONES. */
    public function bandeja(bool $conAjuste = true): bool
    {
        return ($conAjuste && config('wolfcore.peticiones.activo')) || $this->diferenciaCaja() || $this->bajas() || $this->descuentoRetiro() || $this->contratoDesde() > 0 || $this->contratoSugerido() || $this->diasDeGracia();
    }
}
