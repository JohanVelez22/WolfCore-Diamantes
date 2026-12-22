<?php

namespace App\Services\Parametrizacion;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * parametrizacion/M_Avaluadores de Proyectodiamantes 3.9.0 (dipei.avaluador), con el mismo SQL.
 * Las escrituras disparan dipei.tr_auditoria_* con el contexto de ContextoAuditoria.
 */
class AvaluadoresService
{
    /**
     * Avaluadores del negocio con el código del negocio, o null si no hay (como CodeIgniter).
     *
     * @return list<stdClass>|null
     */
    public function avaluadores(mixed $negocio): ?array
    {
        $filas = ConsultaCi::filas('SELECT avaluador_id, avaluador_fecha_creacion, avaluador_estado, avaluador_nombre, avaluador_direccion,
            avaluador_telefono, negocio_id, negocio_globus
            FROM dipei.avaluador A JOIN dipei.negocio N ON A.fk_negocio = N.negocio_id
            WHERE A.fk_negocio = ? ORDER BY avaluador_id ASC', [$negocio]);

        return $filas === [] ? null : $filas;
    }

    /** Datos del avaluador para el formulario de edición (id, nombre, direccion, telefono, negocio). */
    public function avaluador(mixed $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT avaluador_id AS id, avaluador_nombre AS nombre, avaluador_direccion AS direccion,
            avaluador_telefono AS telefono, fk_negocio AS negocio FROM dipei.avaluador WHERE avaluador_id = ?', [$id]);
    }

    /**
     * Crea el avaluador y devuelve su id.
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.avaluador
     */
    public function crear(array $datos): int
    {
        $columnas = implode(', ', array_keys($datos));
        $marcas = implode(', ', array_fill(0, count($datos), '?'));
        $fila = DB::selectOne("INSERT INTO dipei.avaluador ($columnas) VALUES ($marcas) RETURNING avaluador_id", array_values($datos));

        return (int) $fila->avaluador_id;
    }

    /**
     * Actualiza el avaluador $datos['avaluador_id'] con las columnas dadas (el id también va en el SET, como
     * en el Query Builder de CodeIgniter). Devuelve las filas afectadas.
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.avaluador, con avaluador_id
     */
    public function actualizar(array $datos): int
    {
        $asignaciones = implode(', ', array_map(fn (string $columna) => "$columna = ?", array_keys($datos)));

        return DB::update("UPDATE dipei.avaluador SET $asignaciones WHERE avaluador_id = ?", [...array_values($datos), $datos['avaluador_id']]);
    }
}
