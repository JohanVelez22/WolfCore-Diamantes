<?php

namespace App\Services\Movimientos;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;

/**
 * Movimientos de caja (ola 4, WCD-FEAT-038): consultas y escritura de movimientos/M_Movimientos y los clientes de
 * misc/M_GlobalMisc (consultarCliente, guardarCliente, actualizarCliente) con el mismo SQL. El dinero lo escribe
 * dipei.fn_movimiento_nuevo (ADR-002), que toma el turno del negocio para el consecutivo.
 */
class MovimientosService
{
    /**
     * M_Movimientos::getTiposMovimientos(): conceptos del signo con la opción vacía primero, escapados como en
     * CodeIgniter; null si no hay ninguno.
     *
     * @return array<string, string>|null
     */
    public function tiposMovimiento(int $signo): ?array
    {
        $filas = ConsultaCi::filas('SELECT * FROM dipei.movimiento_tipo WHERE movimiento_tipo_signo = ?', [$signo]);
        if ($filas === []) {
            return null;
        }
        $datos = ['' => htmlspecialchars(' Seleccione un tipo de movimiento', ENT_QUOTES)];
        foreach ($filas as $fila) {
            $datos[htmlspecialchars((string) $fila->movimiento_tipo_id, ENT_QUOTES)] = htmlspecialchars((string) $fila->movimiento_tipo_nombre, ENT_QUOTES);
        }

        return $datos;
    }

    /** M_Movimientos::getNumeroMovimiento(): el último número del negocio, signo y tipo de compra + 1 (solo se muestra). */
    public function siguienteNumero(int $signo, int $negocio, int $tipoCompra): int
    {
        $fila = ConsultaCi::fila('SELECT * FROM dipei.movimiento WHERE fk_negocio = ? AND movimiento_tipo = ? AND fk_tipo_compra = ?
            ORDER BY movimiento_numero DESC LIMIT 1', [$negocio, $signo, $tipoCompra]);

        return $fila ? (int) $fila->movimiento_numero + 1 : 1;
    }

    /**
     * M_Movimientos::getMovimientos(): conceptos del signo (id => nombre), o null si no hay.
     *
     * @return array<string, string>|null
     */
    public function conceptos(int $signo): ?array
    {
        $datos = null;
        foreach (ConsultaCi::filas('SELECT movimiento_tipo_id, movimiento_tipo_nombre FROM dipei.movimiento_tipo WHERE movimiento_tipo_signo = '.$signo) as $fila) {
            $datos[$fila->movimiento_tipo_id] = $fila->movimiento_tipo_nombre;
        }

        return $datos;
    }

    /**
     * M_Movimientos::getMiNegocio() / getNegociosEgreso() (iguales): negocios activos "globus - alias".
     *
     * @return array<string, string>
     */
    public function negociosActivos(): array
    {
        $datos = [];
        foreach (ConsultaCi::filas('SELECT n.negocio_id, n.negocio_globus, n.negocio_nombre_alias FROM dipei.negocio n WHERE negocio_estado = ?', [true]) as $fila) {
            $datos[$fila->negocio_id] = $fila->negocio_globus.' - '.$fila->negocio_nombre_alias;
        }

        return $datos;
    }

    /** M_ModificarMovimientos::cierreDesde(): fecha del cierre de caja que cubre ese día, o null. */
    public function cierreDesde(int $negocio, string $fecha): ?string
    {
        return ConsultaCi::fila('SELECT dipei.fn_caja_cerrada(?, ?) AS cierre', [$negocio, $fecha])?->cierre;
    }

    /**
     * M_Movimientos::obtenerGrupoIdExistente(): grupo abierto de una deuda entre los dos negocios (conceptos 127 a 130).
     * Las prórrogas de Dinero entre sucursales (WCD-FIN-009) tienen su propio grupo y no se completan a mano.
     */
    public function grupoAbierto(mixed $negocio, mixed $contraparte): ?string
    {
        $propias = ConsultaCi::fila("SELECT to_regclass('dipei.prorroga_sede') IS NOT NULL AS hay")->hay === 't'
            ? 'AND NOT EXISTS (SELECT 1 FROM dipei.prorroga_sede s WHERE s.grupo = movimiento_grupo_id)' : '';
        $fila = ConsultaCi::fila("SELECT movimiento_grupo_id
            FROM dipei.movimiento
            WHERE fk_movimiento_tipo IN (127, 128, 129, 130)
              AND ((fk_negocio = ? AND fk_negocio_contraparte = ?) OR (fk_negocio = ? AND fk_negocio_contraparte = ?))
              AND movimiento_grupo_id IS NOT NULL
              AND movimiento_activo = true $propias
            GROUP BY movimiento_grupo_id
            HAVING NOT (bool_or(fk_movimiento_tipo = 128) AND bool_or(fk_movimiento_tipo = 127)
                    AND bool_or(fk_movimiento_tipo = 129) AND bool_or(fk_movimiento_tipo = 130)
                    AND abs(sum(CASE WHEN fk_movimiento_tipo IN (128, 129) THEN movimiento_valor ELSE -movimiento_valor END)) <= 0.01)
            ORDER BY max(movimiento_id) DESC
            LIMIT 1", [$negocio, $contraparte, $contraparte, $negocio]);

        return $fila?->movimiento_grupo_id;
    }

    /** gen_random_uuid() de la base (grupo nuevo del concepto 128). */
    public function grupoNuevo(): string
    {
        return (string) ConsultaCi::fila('SELECT gen_random_uuid() as uuid')->uuid;
    }

    /**
     * M_GlobalMisc::consultarCliente(): ids de las personas con ese documento (con ciudad y departamento).
     *
     * @return list<string>
     */
    public function personasPorDocumento(mixed $cedula): array
    {
        $filas = ConsultaCi::filas('SELECT persona_id FROM dipei.persona JOIN dipei.ciudad ON ciudad_id = fk_ciudad
            JOIN dipei.estado ON estado_id = fk_estado WHERE persona_cedula '.($cedula === null ? 'IS NULL' : '= ?'), $cedula === null ? [] : [$cedula]);

        return array_map(fn ($fila) => (string) $fila->persona_id, $filas);
    }

    /**
     * M_GlobalMisc::guardarCliente(): crea la persona y devuelve su id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crearPersona(array $datos): int
    {
        return (int) DB::table('dipei.persona')->insertGetId($datos, 'persona_id');
    }

    /**
     * M_GlobalMisc::actualizarCliente().
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizarPersona(mixed $persona, array $datos): void
    {
        DB::table('dipei.persona')->where('persona_id', $persona)->update($datos);
    }

    /**
     * M_Movimientos::guardarNuevoMovimiento(): dipei.fn_movimiento_nuevo; devuelve el id del movimiento (o null).
     */
    public function crearMovimiento(int $negocio, mixed $tipoCompra, int $usuario, mixed $persona, mixed $concepto, string $valor,
        string $observacion, string $fecha, mixed $numero, mixed $contraparte, ?string $grupo): ?string
    {
        $grupo = $grupo !== null && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $grupo) ? $grupo : null;

        return ConsultaCi::fila('SELECT dipei.fn_movimiento_nuevo(?::integer, ?::integer, ?::integer, ?::integer, ?::integer, ?::numeric,
            ?::varchar, ?::date, ?::integer, NULL, NULL, ?::integer, ?::uuid) AS retiro', [
            $negocio, self::numero($tipoCompra), $usuario, self::numero($persona), self::numero($concepto), self::numero($valor, false),
            $observacion, $fecha, self::numero($numero), $contraparte === null ? null : self::numero($contraparte, false), $grupo,
        ])?->retiro;
    }

    /**
     * sql_numero() de CodeIgniter: vacío o "null" es NULL; un valor que no es número corta la operación.
     */
    private static function numero(mixed $valor, bool $permiteNulo = true): ?string
    {
        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }
        $texto = trim((string) $valor);
        if ($permiteNulo && ($valor === null || $texto === '' || strtolower($texto) === 'null')) {
            return null;
        }
        if (! is_numeric($texto) || preg_match('/[^0-9eE.+\-]/', $texto)) {
            throw new \InvalidArgumentException('Valor numérico no válido para la consulta.');
        }

        return $texto;
    }
}
