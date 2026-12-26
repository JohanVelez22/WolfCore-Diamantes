<?php

namespace App\Services\Parametrizacion;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Días hacia atrás para registrar y anular (R-057, WCD-REQ-006): un máximo para todos y ampliaciones por un tiempo que da
 * un administrador. La fecha la calcula dipei.fn_fecha_minima (database/sql/2026-12_dias_atras.sql); sin esa migración
 * valen los días de cada usuario, como antes.
 */
class DiasAtrasService
{
    public const AJUSTE = 'dias_atras_maximo';

    public function __construct(private Configuracion $configuracion) {}

    /** Máximo de días para todos, o null sin la migración. */
    public function maximo(): ?int
    {
        return $this->configuracion->fila(self::AJUSTE) === null ? null : $this->configuracion->entero(self::AJUSTE, 3);
    }

    /**
     * Pone en la sesión la fecha más antigua permitida hoy: una ampliación sirve sin volver a iniciar sesión y se acaba el
     * día en que vence. Si la fecha de trabajo quedó por fuera, vuelve a hoy.
     */
    public function actualizarSesion(SesionCi $sesion): void
    {
        if ($this->maximo() === null) {
            return;
        }
        $minima = $this->fechaMinima((int) $sesion->get('usuarioId'), (int) $sesion->get('negocioId'));
        if ($minima === null) {
            return;
        }
        $sesion->put('fechaMin', $minima);
        if ($sesion->has('fechaUsuario') && (string) $sesion->get('fechaUsuario') < $minima) {
            $sesion->put('fechaUsuario', date('Y-m-d'));
        }
    }

    public function fechaMinima(int $usuario, int $negocio): ?string
    {
        return ConsultaCi::fila('SELECT dipei.fn_fecha_minima(?, ?) AS minima', [$usuario, $negocio])?->minima;
    }

    /**
     * Días de un usuario en la pantalla Usuarios: no pasan del máximo y, al modificar, solo los cambia un administrador.
     * Dejar el valor que ya tenía siempre se acepta. Devuelve el error o ''.
     */
    public static function errorDiasUsuario(mixed $valor, ?int $actual, bool $esAdmin, ?int $maximo): string
    {
        $dias = is_scalar($valor) ? (int) $valor : 0;
        if ($maximo === null || $dias === $actual) {
            return '';
        }
        if ($actual !== null && ! $esAdmin) {
            return 'Solo un administrador puede cambiar los días hacia atrás de un usuario.';
        }

        return $dias > $maximo ? 'El máximo es '.$maximo.' días hacia atrás. Para ampliarlos por unos días use Opciones › Días hacia Atrás.' : '';
    }

    /** @return list<stdClass> ampliaciones, primero las vigentes y luego las más recientes */
    public function ampliaciones(int $limite = 50): array
    {
        return ConsultaCi::filas("SELECT a.ampliacion_id, COALESCE(p.usuario_usuario, dipei.fn_sede_nombre(a.fk_negocio), 'Todas las sedes') AS para,
                CASE WHEN a.fk_usuario IS NOT NULL THEN 'persona' WHEN a.fk_negocio IS NOT NULL THEN 'sede' ELSE 'todas' END AS alcance,
                p.usuario_nombre AS nombre, to_char(a.ampliacion_desde, 'DD/MM/YYYY') AS desde, to_char(a.ampliacion_vence, 'DD/MM/YYYY') AS vence,
                a.ampliacion_motivo AS motivo, o.usuario_usuario AS otorgo, to_char(a.otorga_fecha AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS fecha,
                r.usuario_usuario AS retiro, to_char(a.retira_fecha AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS retirada,
                (a.retira_fecha IS NULL AND a.ampliacion_vence >= (now() AT TIME ZONE 'America/Bogota')::date) AS vigente
            FROM dipei.dias_atras_ampliacion a
            JOIN dipei.usuario o ON o.usuario_id = a.fk_usuario_otorga
            LEFT JOIN dipei.usuario p ON p.usuario_id = a.fk_usuario
            LEFT JOIN dipei.usuario r ON r.usuario_id = a.fk_usuario_retira
            ORDER BY vigente DESC, a.ampliacion_id DESC LIMIT ".$limite);
    }

    /** @return list<stdClass> personas activas: id, usuario, nombre y sede */
    public function personas(): array
    {
        return ConsultaCi::filas('SELECT u.usuario_id AS id, u.usuario_usuario AS usuario, u.usuario_nombre AS nombre, dipei.fn_sede_nombre(u.fk_negocio_id) AS sede
            FROM dipei.usuario u WHERE u.usuario_estado ORDER BY u.usuario_usuario');
    }

    /** @param  int|null  $usuario  una persona; si es null, la sede $negocio; los dos null, todas las sedes */
    public function ampliar(int $administrador, ?int $usuario, ?int $negocio, int $dias, string $vence, string $motivo): void
    {
        DB::select('SELECT dipei.fn_dias_atras_ampliar(?, ?::integer, ?::integer, ?, ?::date, ?)', [$administrador, $usuario, $negocio, $dias, $vence, $motivo]);
    }

    public function quitar(int $administrador, int $ampliacion): void
    {
        DB::select('SELECT dipei.fn_dias_atras_quitar(?, ?)', [$administrador, $ampliacion]);
    }
}
