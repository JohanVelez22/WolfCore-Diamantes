<?php

namespace App\Services\Sistema;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Quién puede descargar copias de la base (R-010, WCD-SEC-014): un permiso por persona, no por perfil. Lo da y lo quita
 * el dueño, y cada descarga queda anotada. Todo lo decide la base (database/sql/2026-12_reglas_caja_bajas_permisos.sql);
 * sin esa migración nadie descarga.
 */
class RespaldosPermisoService
{
    public function disponible(): bool
    {
        return $this->si("SELECT to_regclass('dipei.respaldo_autorizado') IS NOT NULL AS si");
    }

    public function autorizado(int $usuario): bool
    {
        return $this->disponible() && $this->si('SELECT dipei.fn_respaldo_autorizado(?) AS si', [$usuario]);
    }

    public function dueno(int $usuario): bool
    {
        return $this->disponible() && $this->si('SELECT dipei.fn_respaldo_dueno(?) AS si', [$usuario]);
    }

    /** ¿Ya se nombró al dueño? */
    public function hayDueno(): bool
    {
        return $this->disponible() && $this->si('SELECT EXISTS (SELECT 1 FROM dipei.respaldo_autorizado WHERE autorizado_activo AND es_dueno) AS si');
    }

    /** Anota la descarga (o el intento sin permiso) y responde si se puede hacer. */
    public function registrarDescarga(int $usuario, ?int $respaldo, string $parte, ?string $ip): bool
    {
        return $this->disponible() && $this->si('SELECT dipei.fn_respaldo_descarga(?, ?, ?, ?) AS si', [$usuario, $respaldo, $parte, $ip]);
    }

    public function autorizar(int $dueno, int $usuario, string $motivo): void
    {
        DB::select('SELECT dipei.fn_respaldo_autorizar(?, ?, ?)', [$dueno, $usuario, $motivo]);
    }

    public function retirar(int $dueno, int $usuario, string $motivo): void
    {
        DB::select('SELECT dipei.fn_respaldo_retirar(?, ?, ?)', [$dueno, $usuario, $motivo]);
    }

    /** @return list<stdClass> permisos activos primero y luego los retirados */
    public function historial(int $limite = 50): array
    {
        return ConsultaCi::filas("SELECT a.fk_usuario, u.usuario_usuario AS usuario, u.usuario_nombre AS nombre, a.es_dueno, a.autorizado_activo AS activo,
                a.otorga_motivo, to_char(a.otorga_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS otorga_fecha,
                a.retira_motivo, to_char(a.retira_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS retira_fecha
            FROM dipei.respaldo_autorizado a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
            ORDER BY a.autorizado_activo DESC, a.es_dueno DESC, a.autorizado_id DESC LIMIT ".$limite);
    }

    /** @return list<stdClass> personas activas que entran a Copias de Seguridad (permiso 100) y no tienen el permiso */
    public function candidatos(): array
    {
        return ConsultaCi::filas("SELECT u.usuario_id, u.usuario_usuario AS usuario, u.usuario_nombre AS nombre
            FROM dipei.usuario u JOIN dipei.perfil p ON p.perfil_id = u.fk_perfil
            WHERE u.usuario_estado AND substr(p.perfil_control, 100, 1) = '1'
              AND NOT EXISTS (SELECT 1 FROM dipei.respaldo_autorizado a WHERE a.fk_usuario = u.usuario_id AND a.autorizado_activo)
            ORDER BY u.usuario_usuario");
    }

    /** @return list<stdClass> últimas descargas e intentos */
    public function descargas(int $limite = 50): array
    {
        return ConsultaCi::filas("SELECT d.fk_respaldo, u.usuario_usuario AS usuario, d.descarga_parte AS parte, d.descarga_permitida AS permitida, d.descarga_ip AS ip,
                to_char(d.descarga_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS fecha
            FROM dipei.respaldo_descarga d JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario ORDER BY d.descarga_id DESC LIMIT ".$limite);
    }

    /** @param  list<mixed>  $valores */
    private function si(string $sql, array $valores = []): bool
    {
        return in_array(ConsultaCi::fila($sql, $valores)?->si, ['t', true], true);
    }
}
