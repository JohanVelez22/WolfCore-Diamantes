<?php

namespace App\Services\Movimientos;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Modificar > Movimientos (permiso 105; WCD-FEAT-039): movimientos/M_ModificarMovimientos con el mismo SQL. La
 * escritura es una sola llamada a dipei.fn_movimiento_modificar (valida las reglas, cambia el movimiento y su caja y
 * deja el evento con el motivo; toma la cola de caja del negocio).
 */
class ModificarMovimientosService
{
    /** Conceptos que crean otras operaciones (descuento en retiro, cancelación de separado): no se editan aquí. */
    public const CONCEPTOS_AUTOMATICOS = [68, 126];

    /** Movimientos entre negocios: solo observación y tercero. */
    public const CONCEPTOS_ENTRE_NEGOCIOS = [127, 128, 129, 130];

    public const MAX_RESULTADOS = 200;

    /**
     * Movimientos del negocio con los filtros de la pantalla, los más recientes primero (hasta MAX_RESULTADOS).
     *
     * @param  array<string, string>  $f  numero, clase, tipoCompra, desde, hasta, concepto, tercero, texto, estado
     * @return list<stdClass>
     */
    public function buscar(int $negocio, array $f): array
    {
        $sql = "SELECT m.movimiento_id, m.movimiento_numero, m.movimiento_tipo, m.fk_tipo_compra, m.movimiento_fecha,
				m.movimiento_valor, m.movimiento_descripcion, m.movimiento_activo, m.fk_movimiento_tipo,
				trim(mt.movimiento_tipo_nombre) AS concepto, p.persona_cedula, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS tercero,
				u.usuario_usuario AS usuario, m.fk_caja, c.caja_activa, c.fk_compra AS caja_compra, m.fk_factura,
				EXISTS (SELECT 1 FROM dipei.retiro r WHERE r.fk_movimiento = m.movimiento_id) AS de_retiro,
				(SELECT count(*) FROM dipei.evento e WHERE e.evento_tabla = 'movimiento' AND e.evento_key = m.movimiento_id
				   AND e.evento_descripcion = 'MODIFICA MOVIMIENTO') AS modificaciones
			FROM dipei.movimiento m
			JOIN dipei.movimiento_tipo mt ON mt.movimiento_tipo_id = m.fk_movimiento_tipo
			LEFT JOIN dipei.persona p ON p.persona_id = m.fk_persona
			LEFT JOIN dipei.usuario u ON u.usuario_id = m.fk_usuario
			LEFT JOIN dipei.caja c ON c.caja_id = m.fk_caja
			WHERE m.fk_negocio = ?";
        $p = [$negocio];
        if (ctype_digit($f['numero'])) {
            $sql .= ' AND m.movimiento_numero = ?';
            $p[] = (int) $f['numero'];
        }
        if (in_array($f['clase'], ['I', 'E'], true)) {
            $sql .= ' AND m.movimiento_tipo = ?';
            $p[] = $f['clase'] === 'I' ? 1 : -1;
        }
        if (in_array($f['tipoCompra'], ['1', '3'], true)) {
            $sql .= ' AND m.fk_tipo_compra = ?';
            $p[] = (int) $f['tipoCompra'];
        }
        if (! empty($f['desde']) && self::esFecha($f['desde'])) {
            $sql .= ' AND m.movimiento_fecha >= ?::date';
            $p[] = $f['desde'];
        }
        if (! empty($f['hasta']) && self::esFecha($f['hasta'])) {
            $sql .= ' AND m.movimiento_fecha <= ?::date';
            $p[] = $f['hasta'];
        }
        if (ctype_digit($f['concepto'])) {
            $sql .= ' AND m.fk_movimiento_tipo = ?';
            $p[] = (int) $f['concepto'];
        }
        if (trim($f['tercero']) !== '') {
            $t = trim($f['tercero']);
            if (ctype_digit($t)) {
                $sql .= ' AND p.persona_cedula LIKE ?';
                $p[] = self::escaparLike($t).'%';
            } else {
                // Cada palabra debe estar en el nombre o el apellido
                foreach (array_slice(preg_split('/\s+/u', $t) ?: [], 0, 4) as $palabra) {
                    $sql .= " AND concat_ws(' ', p.persona_nombre, p.persona_apellido) ILIKE ?";
                    $p[] = '%'.self::escaparLike($palabra).'%';
                }
            }
        }
        if (trim($f['texto']) !== '') {
            $sql .= ' AND m.movimiento_descripcion ILIKE ?';
            $p[] = '%'.self::escaparLike(trim($f['texto'])).'%';
        }
        if ($f['estado'] === 'activos') {
            $sql .= ' AND m.movimiento_activo';
        } elseif ($f['estado'] === 'anulados') {
            $sql .= ' AND NOT m.movimiento_activo';
        }

        return ConsultaCi::filas($sql.' ORDER BY m.movimiento_fecha DESC, m.movimiento_id DESC LIMIT '.self::MAX_RESULTADOS, $p);
    }

    /** Un movimiento del negocio con su caja, concepto y tercero (null si no existe). */
    public function obtener(int $negocio, int $movimiento): ?stdClass
    {
        return ConsultaCi::fila("SELECT m.movimiento_id, m.movimiento_numero, m.movimiento_tipo, m.fk_tipo_compra, m.movimiento_fecha,
				m.movimiento_valor, m.movimiento_descripcion, m.movimiento_activo, m.fk_movimiento_tipo, m.fk_persona,
				m.fk_factura, m.fk_caja, m.fk_negocio_contraparte, trim(mt.movimiento_tipo_nombre) AS concepto,
				p.persona_cedula, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS tercero,
				u.usuario_usuario AS usuario, c.caja_id, c.caja_activa, c.caja_ingreso, c.caja_egreso, c.caja_fecha,
				c.caja_descripcion, c.fk_compra AS caja_compra,
				EXISTS (SELECT 1 FROM dipei.retiro r WHERE r.fk_movimiento = m.movimiento_id) AS de_retiro
			FROM dipei.movimiento m
			JOIN dipei.movimiento_tipo mt ON mt.movimiento_tipo_id = m.fk_movimiento_tipo
			LEFT JOIN dipei.persona p ON p.persona_id = m.fk_persona
			LEFT JOIN dipei.usuario u ON u.usuario_id = m.fk_usuario
			LEFT JOIN dipei.caja c ON c.caja_id = m.fk_caja
			WHERE m.movimiento_id = ? AND m.fk_negocio = ?", [$movimiento, $negocio]);
    }

    /** Por qué no se puede modificar (null si se puede), con las reglas de fn_movimiento_modificar. */
    public function bloqueo(stdClass $m, string $fechaMin, string $fechaMax, ?string $cierre): ?string
    {
        if (! self::verdadero($m->movimiento_activo)) {
            return 'Anulado';
        }
        if (empty($m->fk_caja) || ! self::verdadero($m->caja_activa)) {
            return 'Sin registro de caja activo';
        }
        if (in_array((int) $m->fk_movimiento_tipo, self::CONCEPTOS_AUTOMATICOS, true) || ! empty($m->caja_compra) || ! empty($m->fk_factura)
            || self::verdadero($m->de_retiro)) {
            return 'Lo generó otra operación';
        }
        if ($m->movimiento_fecha < $fechaMin || $m->movimiento_fecha > $fechaMax) {
            return 'Fuera de su rango de fechas';
        }
        if ($cierre) {
            return 'Caja cerrada ('.$cierre.')';
        }

        return null;
    }

    /** Fecha del primer cierre de caja activo del negocio en $fecha o después. */
    public function cierreDesde(int $negocio, mixed $fecha): ?string
    {
        return ConsultaCi::fila('SELECT dipei.fn_caja_cerrada(?, ?) AS cierre', [$negocio, $fecha])?->cierre;
    }

    /** @return list<stdClass> conceptos del signo que se pueden elegir al corregir */
    public function conceptos(int $signo): array
    {
        $excluir = implode(', ', array_merge(self::CONCEPTOS_AUTOMATICOS, self::CONCEPTOS_ENTRE_NEGOCIOS));

        return ConsultaCi::filas("SELECT movimiento_tipo_id AS id, trim(movimiento_tipo_nombre) AS nombre FROM dipei.movimiento_tipo
            WHERE movimiento_tipo_signo = ? AND movimiento_tipo_id NOT IN ($excluir) ORDER BY movimiento_tipo_nombre", [$signo]);
    }

    /** @return list<stdClass> todos los conceptos (filtro de la búsqueda) */
    public function todosConceptos(): array
    {
        return ConsultaCi::filas('SELECT movimiento_tipo_id AS id, trim(movimiento_tipo_nombre) AS nombre, movimiento_tipo_signo AS signo
            FROM dipei.movimiento_tipo ORDER BY movimiento_tipo_signo DESC, movimiento_tipo_nombre');
    }

    public function terceroPorCedula(string $cedula): ?stdClass
    {
        return ConsultaCi::fila("SELECT persona_id, persona_cedula, trim(concat_ws(' ', persona_nombre, persona_apellido)) AS nombre
            FROM dipei.persona WHERE persona_cedula = ?", [$cedula]);
    }

    /** @return list<stdClass> historial de modificaciones (eventos 'MODIFICA MOVIMIENTO'), el más reciente primero */
    public function historial(int $movimiento): array
    {
        $filas = ConsultaCi::filas("SELECT e.evento_fecha, u.usuario_usuario AS usuario, e.evento_observacion AS motivo, e.evento_cambios
				FROM dipei.evento e LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
				WHERE e.evento_tabla = 'movimiento' AND e.evento_key = ? AND e.evento_descripcion = 'MODIFICA MOVIMIENTO'
				ORDER BY e.evento_fecha DESC, e.evento_id DESC", [$movimiento]);
        foreach ($filas as $f) {
            $f->evento_cambios = json_decode((string) $f->evento_cambios, true);
        }

        return $filas;
    }

    /**
     * dipei.fn_movimiento_modificar en una transacción; su respuesta ({ok, codigo, mensaje, avisos...}).
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>|null
     */
    public function modificar(array $d): mixed
    {
        try {
            $fila = DB::transaction(fn () => ConsultaCi::fila('SELECT dipei.fn_movimiento_modificar(?::integer, ?::integer, ?::integer, ?::integer,
                ?::integer, ?::numeric, ?::date, ?::varchar, ?::varchar, ?::date, ?::date, ?::date, ?::boolean) AS r', [
                $d['movimiento'], $d['negocio'], $d['usuario'], $d['concepto'], $d['persona'], $d['valor'], $d['fecha'],
                $d['descripcion'], $d['motivo'], $d['fechaMin'], $d['fechaMax'], $d['hoy'], $d['autorizar'] ? 't' : 'f',
            ]));
        } catch (QueryException $e) {
            report($e);
            $fila = null;
        }
        if (! $fila) {
            return ['ok' => false, 'codigo' => 'error', 'mensaje' => 'No se pudo guardar la modificación.'];
        }

        return json_decode((string) $fila->r, true);
    }

    /** Booleano de PostgreSQL tal como llega ('t'/'f') o de PHP. */
    public static function verdadero(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1';
    }

    private static function esFecha(mixed $v): bool
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
    }

    /**
     * escape_like_str() de CodeIgniter tal cual se usa en M_ModificarMovimientos: duplica las comillas
     * (pg_escape_string) y antepone "!" a !, % y _, pero la consulta no lleva ESCAPE '!' (PostgreSQL usa "\\"),
     * así que esos caracteres quedan como "!" literal seguido del comodín. Se conserva para dar los mismos resultados.
     */
    private static function escaparLike(string $texto): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], str_replace("'", "''", $texto));
    }
}
