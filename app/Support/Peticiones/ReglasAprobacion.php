<?php

namespace App\Support\Peticiones;

use App\Support\Configuracion;

/**
 * Reglas del dueño que exigen la aprobación de un administrador (R-006, R-007 y R-009, docs/enterprise/BUSINESS-RULES.md).
 * Los ajustes los crean database/sql/2026-12_reglas_caja_bajas_permisos.sql y 2026-12_descuento_retiro.sql: sin ellas todo sigue
 * como en CodeIgniter.
 */
class ReglasAprobacion
{
    public const DIFERENCIA_CAJA = 'cierre_diferencia_aprueba';

    public const BAJAS = 'baja_con_aprobacion';

    public const DESCUENTO_RETIRO = 'descuento_retiro_aprobado';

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

    /** La bandeja de peticiones hace falta con cualquiera de las reglas o con WOLFCORE_PETICIONES. */
    public function bandeja(): bool
    {
        return config('wolfcore.peticiones.activo') || $this->diferenciaCaja() || $this->bajas() || $this->descuentoRetiro();
    }
}
