<?php

namespace App\Services\Remates;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;

/**
 * Conceptos de remate (dipei.remate_concepto): guardarConcepto y activarConcepto de informes/M_Remates
 * (Proyectodiamantes 3.9.0), con el mismo SQL. Los usa el Centro de Configuración; el Proceso de Remate sigue
 * en CodeIgniter.
 */
class ConceptosRemateService
{
    /**
     * Conceptos de remate (todos o solo los activos) con cuántas decisiones los usan; vacío sin la migración.
     *
     * @return list<\stdClass>
     */
    public function conceptos(bool $todos = false): array
    {
        if (ConsultaCi::fila("SELECT to_regclass('dipei.remate_concepto') IS NOT NULL AS hay")->hay !== 't') {
            return [];
        }

        return ConsultaCi::filas('SELECT c.concepto_id, c.nombre, c.orden, c.activo, (SELECT count(*) FROM dipei.remate_decision d WHERE d.fk_concepto = c.concepto_id) AS usos
			FROM dipei.remate_concepto c'.($todos ? '' : ' WHERE c.activo = true').' ORDER BY c.orden, lower(c.nombre)');
    }

    /**
     * Crea ($id 0) o renombra un concepto: nombre de 3 a 80 caracteres sin repetir (sin distinguir mayúsculas),
     * orden de 0 a 999.
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function guardar(int $id, mixed $nombre, mixed $orden): array
    {
        $nombre = trim((string) preg_replace('/\s+/u', ' ', (string) $nombre));
        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 80) {
            return ['ok' => false, 'mensaje' => 'El nombre debe tener entre 3 y 80 caracteres.'];
        }
        $orden = max(0, min(999, (int) $orden));
        if (ConsultaCi::fila('SELECT 1 FROM dipei.remate_concepto WHERE lower(nombre) = lower(?) AND concepto_id <> ?', [$nombre, $id])) {
            return ['ok' => false, 'mensaje' => 'Ya existe un concepto con ese nombre.'];
        }
        if ($id > 0) {
            return DB::update('UPDATE dipei.remate_concepto SET nombre = ?, orden = ? WHERE concepto_id = ?', [$nombre, $orden, $id]) === 1
                ? ['ok' => true, 'mensaje' => 'Concepto actualizado.'] : ['ok' => false, 'mensaje' => 'El concepto no existe.'];
        }
        DB::insert('INSERT INTO dipei.remate_concepto (nombre, orden) VALUES (?, ?)', [$nombre, $orden]);

        return ['ok' => true, 'mensaje' => 'Concepto creado.'];
    }

    /**
     * Activa o desactiva un concepto (las decisiones que ya lo usan lo conservan).
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function activar(int $id, bool $activo): array
    {
        return DB::update('UPDATE dipei.remate_concepto SET activo = '.($activo ? 'TRUE' : 'FALSE').' WHERE concepto_id = ?', [$id]) === 1
            ? ['ok' => true, 'mensaje' => $activo ? 'Concepto activado.' : 'Concepto desactivado: ya no aparece en el Proceso de Remate.']
            : ['ok' => false, 'mensaje' => 'El concepto no existe.'];
    }
}
