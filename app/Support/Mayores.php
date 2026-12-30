<?php

namespace App\Support;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use Illuminate\Database\QueryException;

/**
 * WCD-UX-040 · Interruptor «M» de la barra superior: apagado se ve solo lo menor y encendido también lo mayor (mayores y vehículos).
 * Es lo mismo que hoy se logra saliendo y escribiendo el usuario en MAYÚSCULAS (IngresoController::cargarSesion): encendido da los permisos
 * del perfil del usuario más los de su perfil de mayores (el anterior en la lista), y apagado quita los de mayores y vehículos. No da nada
 * que el usuario no tuviera ya con esa entrada.
 */
class Mayores
{
    /** Opciones de mayores (tipo 3 y 5) y de vehículos (tipo 4) del menú. */
    public const PERMISOS = [4, 7, 10, 14, 18, 21, 24, 28, 32, 36, 41, 44, 47, 53, 56, 61, 64, 67, 5, 11, 15, 33, 45, 54, 62, 68];

    private const CLAVE = 'mayoresPermisos';

    public function __construct(private SesionCi $sesion) {}

    /**
     * Al ingresar con el diseño nuevo: en MAYÚSCULAS empieza encendido y en minúsculas apagado, salvo que su perfil ya sea de mayores. Si en
     * mayúsculas el programa le da un perfil que no es el de mayores del suyo, se deja como siempre (heredado de CodeIgniter, sin decidir).
     */
    public function iniciar(bool $mayusculas): void
    {
        $permisos = $this->permisos();
        if ($permisos === null || ($mayusculas && $permisos['otro'])) {
            return;
        }
        $encendido = $mayusculas || $permisos['propio'];
        $this->sesion->put(['control' => $permisos[$encendido ? 'si' : 'no'], 'controlOri' => $permisos[$encendido ? 'si' : 'no']]);
    }

    /** ¿El usuario puede ver lo mayor? Si no, el interruptor no se muestra. */
    public function disponible(): bool
    {
        $permisos = $this->permisos();

        return $permisos !== null && $permisos['si'] !== $permisos['no'];
    }

    public function encendido(): bool
    {
        return self::tieneMayores((string) $this->sesion->get('control'));
    }

    /** Permisos del usuario en su sede con el interruptor encendido o apagado. */
    public function control(bool $encendido): ?string
    {
        return $this->permisos()[$encendido ? 'si' : 'no'] ?? null;
    }

    /**
     * Los dos juegos de permisos. Se calculan una vez por ingreso: un cambio del perfil vale desde el siguiente, como todo permiso.
     *
     * @return array{usuario: string, si: string, no: string, propio: bool, otro: bool}|null
     */
    private function permisos(): ?array
    {
        $usuario = (string) $this->sesion->get('usuarioId');
        $guardados = $this->sesion->get(self::CLAVE);
        if (is_array($guardados) && ($guardados['usuario'] ?? '') === $usuario) {
            return $guardados;
        }
        try {
            $perfil = $this->perfil($usuario);
        } catch (QueryException $e) {
            report($e); // la barra de arriba no puede tumbar la pantalla: sin esa consulta no se ofrece el interruptor
            $perfil = null;
        }
        if ($perfil === null) {
            return null;
        }
        $permisos = ['usuario' => $usuario] + self::juegos($perfil['nombre'], $perfil['control'], $perfil['nombre_anterior'], $perfil['control_anterior']);
        $this->sesion->put(self::CLAVE, $permisos);

        return $permisos;
    }

    /**
     * El perfil anterior solo cuenta si es el de mayores del propio («CAJERO» y «CAJERO MAYORES»). propio: el perfil del usuario ya es de
     * mayores; otro: el anterior es un perfil distinto.
     *
     * @return array{si: string, no: string, propio: bool, otro: bool}
     */
    public static function juegos(string $nombre, string $control, ?string $anterior, ?string $controlAnterior): array
    {
        $si = $control;
        $esPareja = in_array(trim((string) $anterior), [trim($nombre).' MAYORES', trim($nombre).' MAYOR'], true);
        if ($esPareja) {
            $largo = max(strlen($control), strlen((string) $controlAnterior));
            $si = str_pad($control, $largo, '0') | str_pad((string) $controlAnterior, $largo, '0');
        }
        $no = $control;
        foreach (self::PERMISOS as $permiso) {
            if (isset($no[$permiso - 1])) {
                $no[$permiso - 1] = '0';
            }
        }

        return ['si' => $si, 'no' => $no, 'propio' => preg_match('/ MAYOR(ES)?$/', trim($nombre)) === 1, 'otro' => $anterior !== null && ! $esPareja];
    }

    private static function tieneMayores(string $control): bool
    {
        foreach (self::PERMISOS as $permiso) {
            if (($control[$permiso - 1] ?? '0') === '1') {
                return true;
            }
        }

        return false;
    }

    /** @return array{nombre: string, control: string, nombre_anterior: ?string, control_anterior: ?string}|null */
    protected function perfil(string $usuario): ?array
    {
        $fila = ConsultaCi::fila('SELECT p.perfil_nombre AS nombre, p.perfil_control AS control, a.perfil_nombre AS nombre_anterior, a.perfil_control AS control_anterior
            FROM dipei.usuario u JOIN dipei.perfil p ON p.perfil_id = u.fk_perfil LEFT JOIN dipei.perfil a ON a.perfil_id = p.perfil_id - 1
            WHERE u.usuario_id = ? AND u.usuario_estado', [(int) $usuario]);

        return $fila === null ? null : (array) $fila;
    }
}
