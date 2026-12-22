<?php

namespace App\Services\Sistema;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Consultas de solo lectura de sistema/M_Respaldos (Proyectodiamantes 3.9.0) sobre dipei.respaldo. Las escrituras
 * (crear, actualizar, cerrar interrumpidos) siguen en CodeIgniter.
 */
class RespaldosService
{
    private const COLUMNAS = 'r.*, u.usuario_nombre, u.usuario_usuario, d.usuario_usuario AS descargado_usuario,
		e.usuario_usuario AS eliminado_usuario';

    /**
     * Lista de respaldos, del más reciente al más antiguo; $limite = 0 sin límite.
     *
     * @return list<stdClass>
     */
    public function listar(int $limite = 200): array
    {
        $sql = 'SELECT '.self::COLUMNAS.'
		          FROM dipei.respaldo r
		          LEFT JOIN dipei.usuario u ON u.usuario_id = r.fk_usuario
		          LEFT JOIN dipei.usuario d ON d.usuario_id = r.descargado_por
		          LEFT JOIN dipei.usuario e ON e.usuario_id = r.eliminado_por
		         ORDER BY r.respaldo_fecha DESC, r.respaldo_id DESC';
        if ($limite > 0) {
            $sql .= ' LIMIT '.$limite;
        }

        return ConsultaCi::filas($sql);
    }

    /** Un respaldo por id (solo dígitos), o null. */
    public function obtener(mixed $id): ?stdClass
    {
        if (! ctype_digit((string) $id)) {
            return null;
        }

        return ConsultaCi::fila('SELECT '.self::COLUMNAS.'
		          FROM dipei.respaldo r
		          LEFT JOIN dipei.usuario u ON u.usuario_id = r.fk_usuario
		          LEFT JOIN dipei.usuario d ON d.usuario_id = r.descargado_por
		          LEFT JOIN dipei.usuario e ON e.usuario_id = r.eliminado_por
		         WHERE r.respaldo_id = ?', [(int) $id]);
    }

    /**
     * M_Respaldos::crear(): registra un respaldo y devuelve su id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): int
    {
        return (int) DB::table('dipei.respaldo')->insertGetId($datos, 'respaldo_id');
    }

    /** M_Respaldos::cerrarInterrumpidos(): los que quedaron EN_CURSO pasan a ERROR (se llama con el bloqueo tomado). */
    public function cerrarInterrumpidos(): int
    {
        return DB::update("UPDATE dipei.respaldo SET respaldo_estado = 'ERROR',
		         respaldo_mensaje = 'Interrumpido: el proceso terminó antes de finalizar el respaldo.'
		         WHERE respaldo_estado = 'EN_CURSO'");
    }

    /**
     * M_Respaldos::actualizar(): cambia columnas de un respaldo (conservar, descargas).
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(int $id, array $datos): void
    {
        DB::table('dipei.respaldo')->where('respaldo_id', $id)->update($datos);
    }

    /** ¿Hay un respaldo correcto con fotos y planos desde hace $dias días? */
    public function hayArchivosDesde(int $dias): bool
    {
        return ConsultaCi::fila("SELECT 1 AS hay FROM dipei.respaldo WHERE respaldo_estado = 'OK'
		         AND respaldo_archivos IS NOT NULL AND respaldo_fecha >= now() - (? || ' days')::interval LIMIT 1", [$dias]) !== null;
    }

    /**
     * Respaldos con archivos en disco (estado OK), del más reciente al más antiguo.
     *
     * @return list<stdClass>
     */
    public function vigentes(): array
    {
        return ConsultaCi::filas("SELECT * FROM dipei.respaldo WHERE respaldo_estado = 'OK'
		         ORDER BY respaldo_fecha DESC, respaldo_id DESC");
    }

    /** Último respaldo de un tipo (MANUAL/AUTOMATICO) y, si se pide, de un estado. */
    public function ultimo(?string $tipo = null, ?string $estado = null): ?stdClass
    {
        $condiciones = ['1 = 1'];
        $valores = [];
        if ($tipo !== null) {
            $condiciones[] = 'respaldo_tipo = ?';
            $valores[] = $tipo;
        }
        if ($estado !== null) {
            $condiciones[] = 'respaldo_estado = ?';
            $valores[] = $estado;
        }

        return ConsultaCi::fila('SELECT * FROM dipei.respaldo WHERE '.implode(' AND ', $condiciones)
            .' ORDER BY respaldo_fecha DESC, respaldo_id DESC LIMIT 1', $valores);
    }

    /**
     * Suma del tamaño de los respaldos en disco y cuántos son.
     *
     * @return array{bytes: float, cantidad: int}
     */
    public function espacioUsado(): array
    {
        $r = ConsultaCi::fila("SELECT COALESCE(sum(COALESCE(respaldo_tamano, 0) + COALESCE(respaldo_archivos_tamano, 0)), 0) AS total,
		         count(*) AS cantidad FROM dipei.respaldo WHERE respaldo_estado = 'OK'");

        return ['bytes' => (float) $r?->total, 'cantidad' => (int) $r?->cantidad];
    }

    /**
     * Bases de verificación creadas y no borradas que todavía existen.
     *
     * @return list<stdClass>
     */
    public function basesVerificacionPendientes(): array
    {
        return ConsultaCi::filas('SELECT respaldo_id, restaurado_base, restaurado_fecha FROM dipei.respaldo r
		         WHERE restaurado_base IS NOT NULL AND restaurado_base_borrada IS NULL
		           AND EXISTS (SELECT 1 FROM pg_database d WHERE d.datname = r.restaurado_base)
		         ORDER BY restaurado_fecha DESC');
    }
}
