<?php

namespace App\Services\Parametrizacion;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Sedes de solo consulta (R-004, WCD-NEG-001): cuáles son, si están habilitadas para operar y quién lo cambió. El cambio
 * lo hace dipei.fn_negocio_cambiar_consulta (database/sql/2026-12_reglas_caja_bajas_permisos.sql).
 */
class SedesConsultaService
{
    /** @return list<stdClass> sedes en solo consulta o que ya lo estuvieron, con su último cambio */
    public function sedes(): array
    {
        return ConsultaCi::filas("SELECT n.negocio_id, dipei.fn_sede_nombre(n.negocio_id) AS nombre, n.negocio_solo_consulta AS solo_consulta,
                c.cambio_motivo, u.usuario_usuario AS usuario, to_char(c.cambio_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS fecha
            FROM dipei.negocio n
            LEFT JOIN LATERAL (SELECT * FROM dipei.negocio_consulta_cambio x WHERE x.fk_negocio = n.negocio_id ORDER BY x.cambio_id DESC LIMIT 1) c ON true
            LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
            WHERE n.negocio_solo_consulta OR c.cambio_id IS NOT NULL ORDER BY nombre");
    }

    /** @return list<stdClass> cambios, el más reciente primero */
    public function historial(int $limite = 50): array
    {
        return ConsultaCi::filas("SELECT dipei.fn_sede_nombre(c.fk_negocio) AS nombre, c.solo_consulta, c.cambio_motivo, u.usuario_usuario AS usuario,
                to_char(c.cambio_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS fecha
            FROM dipei.negocio_consulta_cambio c JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario ORDER BY c.cambio_id DESC LIMIT ".$limite);
    }

    public function cambiar(int $negocio, int $usuario, bool $soloConsulta, string $motivo): void
    {
        DB::select('SELECT dipei.fn_negocio_cambiar_consulta(?, ?, ?::boolean, ?)', [$negocio, $usuario, $soloConsulta ? 't' : 'f', $motivo]);
    }
}
