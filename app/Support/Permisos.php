<?php

namespace App\Support;

use App\Support\CodeIgniter\SesionCi;

/**
 * Verificar::tienePermiso(): el permiso N es la posición N (desde 1) de la cadena de control de la
 * sesión ('1' = permitido). Acepta el número o el nombre de config/funciones.php ('permisos').
 */
class Permisos
{
    /** Permisos de operación de la ronda 7 (Verificar::PERMISOS_OPERATIVOS) */
    public const OPERATIVOS = [80, 82, 83, 85, 86, 87, 89, 105, 106, 107, 110, 111, 112, 113, 114, 115, 116, 117, 118, 119, 130, 131];

    public function __construct(private SesionCi $sesion) {}

    public function posicion(int|string $permiso): ?int
    {
        if (is_int($permiso) || ctype_digit($permiso)) {
            return (int) $permiso;
        }
        $n = config('funciones.permisos.'.$permiso);

        return is_int($n) ? $n : null;
    }

    public function tiene(int|string $permiso): bool
    {
        $indice = $this->posicion($permiso);
        $control = (string) $this->sesion->get('control', '');

        return $indice !== null && $indice > 0 && isset($control[$indice - 1]) && $control[$indice - 1] === '1';
    }

    /**
     * verificarPermisoOperativo(): cualquiera de los permisos 1..70 o de OPERATIVOS.
     */
    public function operativo(): bool
    {
        foreach ([...range(1, 70), ...self::OPERATIVOS] as $i) {
            if ($this->tiene($i)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verificar::negocioPermitido(): el negocio de la sesión o uno de su lista 'negocios'.
     */
    public function negocioPermitido(mixed $negocio): bool
    {
        if (! is_numeric($negocio) || (int) $negocio <= 0) {
            return false;
        }

        return (int) $this->sesion->get('negocioId') === (int) $negocio
            || array_key_exists((int) $negocio, (array) $this->sesion->get('negocios', []));
    }
}
