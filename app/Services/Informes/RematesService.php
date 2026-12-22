<?php

namespace App\Services\Informes;

use App\Services\Compras\ComprasService;
use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;

/**
 * informes/M_Remates y la parte de informes/M_Vencidos que usa Retirar Vencidos (Proyectodiamantes 3.9.0). Las decisiones
 * y el retiro final los hace la base (ADR-002): dipei.fn_remate_lote_actual, fn_remate_decidir y fn_remate_retirar; sus
 * RAISE "REMATE: ..." vuelven como texto para la pantalla.
 */
class RematesService
{
    /**
     * Contratos en estado 8 del tipo con lo que debe y lo pagado a la fecha (o a hoy con null).
     *
     * @return list<stdClass>
     */
    public function comprasVencidas(mixed $tipoCompra, mixed $negocio, ?string $fecha = null): array
    {
        $referencia = $fecha === null ? 'now()' : '?::timestamptz';
        $enFecha = $fecha === null ? [] : [$fecha, $fecha, $fecha];

        return ConsultaCi::filas("SELECT compra_id, compra_compra, deco_descrip, compra_valpro/(compra_valactual * compra_sobre) AS compra_pagado, ((SELECT date_part('year'::text, age($referencia, compra_fechaco::timestamp with time zone)) *
			12::double precision + date_part('month'::text, age($referencia, compra_fechaco::timestamp with time zone)))::integer)
			- ((compra_valpro / (CASE WHEN (compra_valorico * compra_sobre) = 0 THEN 1 ELSE (compra_valorico * compra_sobre) END))::integer) +
			(CASE WHEN (date_part('day'::text, age($referencia, compra_fechaco::timestamp with time zone))::integer) >= 1 THEN 1 ELSE 0 END) AS compra_valcobrar, (compra_sobre*compra_valactual) AS compra_valsobre, compra_fechaco, compra_plazo, compra_fecvenci, compra_valactual, compra_valpro, compra_ultprorroga
			FROM dipei.compra C JOIN dipei.deco D ON D.fk_compra = C.compra_id
			WHERE fk_negocio = ? AND fk_estado_compra = ? AND fk_tipo_compra = ? AND compra_estado = ? AND deco_estado = ?", [...$enFecha, $negocio, 8, $tipoCompra, 't', 't']);
    }

    /**
     * "Dar prórroga": contrato normal en remate del negocio vuelve a vigente, con la observación agregada en una línea nueva.
     */
    public function devolverAVigente(int $compra, mixed $negocio, mixed $observacion): bool
    {
        $filtro = 'compra_id = ? AND fk_negocio = ? AND fk_tipo_compra = 1 AND fk_estado_compra = 8';
        $fila = DB::selectOne("SELECT compra_obser FROM dipei.compra WHERE $filtro", [$compra, (int) $negocio]);
        if (! $fila) {
            return false;
        }
        $actualizada = $fila->compra_obser ? $fila->compra_obser."\n".$observacion : $observacion;

        return DB::update("UPDATE dipei.compra SET fk_estado_compra = 1, compra_obser = ? WHERE $filtro", [$actualizada, $compra, (int) $negocio]) > 0;
    }

    /** Lote abierto del negocio (se crea si hay contratos en remate sin lote). */
    public function loteActual(mixed $negocio, int $tipoCompra, mixed $usuario): ?int
    {
        $fila = DB::selectOne('SELECT dipei.fn_remate_lote_actual(?, ?, ?) AS lote', [(int) $negocio, $tipoCompra, (int) $usuario]);

        return $fila && $fila->lote !== null ? (int) $fila->lote : null;
    }

    /** Datos del lote del negocio con quién lo abrió y quién lo cerró. */
    public function lote(int $lote, mixed $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT lote_id, fk_tipo_compra, lote_fecha_vencidos, lote_estado, lote_contratos, lote_retirados, lote_devueltos, lote_creado, lote_cerrado, u.usuario_nombre, uc.usuario_nombre AS usuario_cierre
            FROM dipei.remate_lote l JOIN dipei.usuario u ON u.usuario_id = l.fk_usuario LEFT JOIN dipei.usuario uc ON uc.usuario_id = l.fk_usuario_cierre
            WHERE lote_id = ? AND l.fk_negocio = ?', [$lote, (int) $negocio]);
    }

    public function ultimoLote(mixed $negocio): ?int
    {
        $fila = DB::selectOne('SELECT lote_id FROM dipei.remate_lote WHERE fk_negocio = ? ORDER BY lote_id DESC LIMIT 1', [(int) $negocio]);

        return $fila ? (int) $fila->lote_id : null;
    }

    /**
     * Decisión vigente de cada contrato del lote.
     *
     * @return array<string, stdClass> por compra_id
     */
    public function decisionesLote(int $lote): array
    {
        $decisiones = [];
        foreach (ConsultaCi::filas("SELECT d.fk_compra, d.decision, d.decision_motivo, d.decision_fecha_aplazamiento, d.decision_origen, to_char(d.decision_fecha, 'YYYY-MM-DD HH24:MI') AS decision_fecha, u.usuario_nombre
            FROM dipei.remate_decision d JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario WHERE d.fk_lote = ? AND d.activo = ?", [$lote, 't']) as $fila) {
            $decisiones[$fila->fk_compra] = $fila;
        }

        return $decisiones;
    }

    /**
     * Último aplazamiento de cada contrato en remates anteriores.
     *
     * @param  list<mixed>  $compras
     * @return array<string, stdClass> por compra_id
     */
    public function aplazamientosPrevios(array $compras, ?int $lote): array
    {
        if (! $compras) {
            return [];
        }
        $ids = array_map('intval', array_values($compras));
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $previos = [];
        foreach (ConsultaCi::filas("SELECT DISTINCT ON (d.fk_compra) d.fk_compra, d.decision_motivo, d.decision_fecha_aplazamiento, d.decision_fecha::date AS decision_dia
            FROM dipei.remate_decision d WHERE d.fk_compra IN ($marcas) AND d.decision = ? AND d.fk_lote IS DISTINCT FROM ".(int) $lote.'
            ORDER BY d.fk_compra, d.decision_id DESC', [...$ids, 'APLAZAR']) as $fila) {
            $previos[$fila->fk_compra] = $fila;
        }

        return $previos;
    }

    /**
     * Registra la decisión de los contratos (dipei.fn_remate_decidir) y su concepto, todo o nada.
     *
     * @param  list<int>  $compras
     * @return int|string cantidad marcada o el texto del error
     */
    public function decidir(int $lote, array $compras, string $decision, ?string $motivo, ?string $fechaAplazamiento, mixed $usuario, mixed $negocio, string $origen = 'MANUAL', ?int $concepto = null): int|string
    {
        DB::beginTransaction();
        $cantidad = $this->ejecutar('SELECT dipei.fn_remate_decidir(?, ?::integer[], ?, ?, ?::date, ?, ?, ?) AS cantidad',
            [$lote, '{'.self::enteros($compras).'}', $decision, $motivo, $fechaAplazamiento, (int) $usuario, (int) $negocio, $origen]);
        if (! is_int($cantidad)) {
            DB::rollBack();

            return $cantidad;
        }
        if ($concepto) {
            DB::update('UPDATE dipei.remate_decision SET fk_concepto = ? WHERE fk_lote = ? AND fk_compra = ANY (?::integer[]) AND activo AND decision_fecha = now()',
                [$concepto, $lote, '{'.self::enteros($compras).'}']);
        }
        DB::commit();

        return $cantidad;
    }

    /**
     * Conceptos activos de remate (vacío si la tabla no existe).
     *
     * @return list<stdClass> concepto_id, nombre, orden, activo, usos
     */
    public function conceptos(): array
    {
        if (DB::selectOne("SELECT to_regclass('dipei.remate_concepto') IS NOT NULL AS hay")->hay !== true) {
            return [];
        }

        return ConsultaCi::filas('SELECT c.concepto_id, c.nombre, c.orden, c.activo, (SELECT count(*) FROM dipei.remate_decision d WHERE d.fk_concepto = c.concepto_id) AS usos
            FROM dipei.remate_concepto c WHERE c.activo = ? ORDER BY c.orden, lower(c.nombre)', ['t']);
    }

    public function conceptoActivo(int $concepto): ?stdClass
    {
        return ConsultaCi::fila('SELECT concepto_id, nombre FROM dipei.remate_concepto WHERE concepto_id = ? AND activo', [$concepto]);
    }

    /**
     * Retira los contratos seleccionados del lote y devuelve los demás a vigentes (dipei.fn_remate_retirar).
     *
     * @param  list<int>  $compras
     */
    public function retirar(int $lote, array $compras, mixed $usuario, mixed $negocio, mixed $fecha): int|string
    {
        return $this->ejecutar('SELECT dipei.fn_remate_retirar(?, ?::integer[], ?, ?, ?::date) AS cantidad',
            [$lote, '{'.self::enteros($compras).'}', (int) $usuario, (int) $negocio, ComprasService::fecha($fecha)]);
    }

    public function compraNegocio(int $compra, mixed $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT compra_id, compra_compra, fk_tipo_compra, fk_estado_compra FROM dipei.compra WHERE compra_id = ? AND fk_negocio = ?', [$compra, (int) $negocio]);
    }

    public function compraEnRemate(int $numero, mixed $negocio, int $tipoCompra): ?stdClass
    {
        return ConsultaCi::fila('SELECT compra_id FROM dipei.compra WHERE compra_compra = ? AND fk_negocio = ? AND fk_tipo_compra = ? AND fk_estado_compra = ?',
            [$numero, (int) $negocio, $tipoCompra, 8]);
    }

    /**
     * Decisiones de remate y cambios de estado del contrato, del más reciente al más antiguo (hasta 300).
     *
     * @return list<stdClass>
     */
    public function historial(int $compra): array
    {
        return ConsultaCi::filas("SELECT to_char(fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS fecha, tipo, valor, motivo, fecha_aplazamiento, origen, activo, usuario, lote, lote_estado FROM (
					SELECT d.decision_fecha AS fecha, 'DECISION' AS tipo, d.decision AS valor, d.decision_motivo AS motivo,
						d.decision_fecha_aplazamiento AS fecha_aplazamiento, d.decision_origen AS origen, d.activo,
						u.usuario_nombre AS usuario, d.fk_lote AS lote, l.lote_estado, d.decision_id AS orden
					FROM dipei.remate_decision d
					JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario
					LEFT JOIN dipei.remate_lote l ON l.lote_id = d.fk_lote
					WHERE d.fk_compra = ?
					UNION ALL
					SELECT h.fecha_hora_modificacion AT TIME ZONE 'America/Bogota', 'ESTADO',
						COALESCE(ea.estado_compra, h.estado_anterior) || ' -> ' || COALESCE(en.estado_compra, h.estado_nuevo), NULL,
						NULL, NULL, NULL, NULL, NULL, NULL, h.id
					FROM dipei.historial_estado_compra h
					LEFT JOIN dipei.estado_compra ea ON ea.estado_compra_id::text = h.estado_anterior
					LEFT JOIN dipei.estado_compra en ON en.estado_compra_id::text = h.estado_nuevo
					WHERE h.compra_id = ?
				) t
				ORDER BY t.fecha DESC, orden DESC
				LIMIT 300", [$compra, $compra]);
    }

    /**
     * Contratos del lote con su decisión: abierto, los que siguen en remate; cerrado, los que tuvieron decisión.
     *
     * @return list<stdClass>
     */
    public function listadoDecision(int $lote, mixed $negocio, mixed $tipoCompra, bool $abierto): array
    {
        $filtro = $abierto ? ' AND c.fk_estado_compra = ? AND c.fk_tipo_compra = ? AND c.compra_estado = ?' : ' AND d.decision_id IS NOT NULL';

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.compra_fechaco, c.compra_fecvenci, c.compra_valactual,
				(SELECT deco_descrip FROM dipei.deco WHERE fk_compra = c.compra_id ORDER BY deco_id LIMIT 1) AS deco_descrip,
				COALESCE(d.decision, 'PENDIENTE') AS decision, d.decision_motivo, d.decision_fecha_aplazamiento,
				to_char(d.decision_fecha, 'YYYY-MM-DD HH24:MI') AS decision_fecha, u.usuario_nombre
			FROM dipei.compra c
			LEFT JOIN dipei.remate_decision d ON d.fk_compra = c.compra_id AND d.activo AND d.fk_lote = $lote
			LEFT JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario
			WHERE c.fk_negocio = ?$filtro ORDER BY c.compra_compra", $abierto ? [(int) $negocio, 8, (int) $tipoCompra, 't'] : [(int) $negocio]);
    }

    /** Función de remate; el RAISE "REMATE: ..." vuelve como texto en lugar de la pantalla de error. */
    private function ejecutar(string $sql, array $parametros): int|string
    {
        try {
            return (int) DB::selectOne($sql, $parametros)->cantidad;
        } catch (QueryException $error) {
            $mensaje = ($error->getPrevious() ?? $error)->getMessage();
            Log::error('Remates: '.$mensaje);

            return preg_match('/REMATE: ([^\n]+)/', $mensaje, $m) ? ucfirst($m[1]) : 'No se pudo guardar, intente de nuevo';
        }
    }

    /** lista_enteros() de CodeIgniter: enteros separados por coma o NULL. */
    private static function enteros(array $valores): string
    {
        $enteros = [];
        foreach ($valores as $valor) {
            $valor = trim((string) $valor);
            if ($valor !== '' && preg_match('/^-?\d+$/', $valor)) {
                $enteros[] = (int) $valor;
            }
        }

        return $enteros ? implode(',', $enteros) : 'NULL';
    }
}
