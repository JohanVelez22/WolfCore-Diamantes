<?php

namespace App\Services\Admin;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas del visor de Eventos (dipei.evento, auditoría). Solo lectura: mismo SQL que admin/M_Admin
 * (Proyectodiamantes 3.9.0). Vistas: operaciones (eventos agrupados por petición, cursor por fecha), detalle técnico
 * (un evento por fila, LIMIT/OFFSET) y línea de tiempo de un contrato (tablas de operación + auditoría).
 * Los valores siempre van enlazados; las listas "IN ?" de CodeIgniter se expanden a un marcador por elemento.
 */
class EventosService
{
    /** Eventos que se revisan como máximo para armar una página de operaciones */
    public const CANDIDATOS_OPERACIONES = 5000;

    /** Columnas de evento que necesitan las tres vistas */
    public const COLUMNAS = "e.evento_id, e.fk_usuario, e.fk_negocio, COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario_usuario,
					e.evento_key, e.evento_tabla, e.evento_descripcion, e.evento_observacion, e.evento_fecha, e.evento_operacion,
					e.evento_cambios, e.evento_ip, e.evento_compra, e.evento_peticion, e.evento_origen, c.compra_compra";

    /**
     * Condiciones de los filtros sobre dipei.evento (alias e): fechaInicio, fechaFin, usuario (0 = SISTEMA), tabla,
     * operacion ('EVENTO' = eventos de la aplicación) y contrato. También se ven los eventos sin negocio (SISTEMA).
     *
     * @param  array<string, string>  $filtros
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected function condiciones(int $idNegocio, array $filtros): array
    {
        $sql = ' WHERE (e.fk_negocio = ? OR e.fk_negocio IS NULL)';
        $parametros = [$idNegocio];
        if (! empty($filtros['fechaInicio'])) {
            $sql .= ' AND e.evento_fecha >= ?::date';
            $parametros[] = $filtros['fechaInicio'];
        }
        if (! empty($filtros['fechaFin'])) {
            $sql .= ' AND e.evento_fecha < ?::date + 1';
            $parametros[] = $filtros['fechaFin'];
        }
        if (isset($filtros['usuario']) && $filtros['usuario'] !== '') {
            if ((int) $filtros['usuario'] === 0) {
                $sql .= ' AND e.fk_usuario IS NULL';
            } else {
                $sql .= ' AND e.fk_usuario = ?';
                $parametros[] = (int) $filtros['usuario'];
            }
        }
        if (! empty($filtros['tabla'])) {
            $sql .= ' AND e.evento_tabla = ?';
            $parametros[] = $filtros['tabla'];
        }
        if (! empty($filtros['operacion'])) {
            if ($filtros['operacion'] === 'EVENTO') {
                $sql .= ' AND e.evento_operacion IS NULL';
            } else {
                $sql .= ' AND e.evento_operacion = ?';
                $parametros[] = $filtros['operacion'];
            }
        }
        if (! empty($filtros['contrato'])) {
            $sql .= ' AND e.evento_compra IN (SELECT compra_id FROM dipei.compra WHERE compra_compra = ? AND fk_negocio = ?)';
            $parametros[] = (int) $filtros['contrato'];
            $parametros[] = $idNegocio;
        }

        return [$sql, $parametros];
    }

    /**
     * Marcadores "(?, ?, ...)" para una lista (equivale a "IN ?" con un arreglo en CodeIgniter).
     *
     * @param  array<int, mixed>  $lista
     */
    private static function marcadores(array $lista): string
    {
        return '('.implode(', ', array_fill(0, count($lista), '?')).')';
    }

    /**
     * Detalle técnico: un evento por fila, los más recientes primero ($limite + 1 filas para saber si hay más).
     *
     * @param  array<string, string>  $filtros
     * @return array<int, stdClass>
     */
    public function listarEventos(int $idNegocio, array $filtros = [], int $limite = 500, int $desde = 0): array
    {
        [$where, $parametros] = $this->condiciones($idNegocio, $filtros);
        $parametros[] = $limite + 1;
        $parametros[] = $desde;

        return ConsultaCi::filas('SELECT '.self::COLUMNAS.'
				FROM dipei.evento e
				LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
				LEFT JOIN dipei.compra c ON c.compra_id = e.evento_compra'.$where.'
				ORDER BY e.evento_fecha DESC, e.evento_id DESC LIMIT ? OFFSET ?', $parametros);
    }

    /**
     * Operaciones (eventos agrupados por petición), las más recientes primero. Se toman los CANDIDATOS_OPERACIONES
     * eventos más recientes que cumplen los filtros (anteriores a $antes si viene), se eligen las $limite operaciones
     * más recientes y se traen TODOS sus eventos. La página siguiente empieza antes del evento más antiguo mostrado.
     *
     * @param  array<string, string>  $filtros
     * @return array{eventos: array<int, stdClass>, haySiguiente: bool, siguiente: ?string}
     */
    public function listarOperaciones(int $idNegocio, array $filtros = [], int $limite = 100, ?string $antes = null): array
    {
        $vacio = ['eventos' => [], 'haySiguiente' => false, 'siguiente' => null];
        [$where, $parametros] = $this->condiciones($idNegocio, $filtros);
        if ($antes !== null && $antes !== '') {
            $where .= ' AND e.evento_fecha < ?::timestamptz';
            $parametros[] = $antes;
        }
        $parametros[] = self::CANDIDATOS_OPERACIONES;
        $parametros[] = $limite + 1;
        $grupos = ConsultaCi::filas("WITH cand AS (
					SELECT COALESCE(e.evento_peticion, 'e' || e.evento_id) AS grupo, e.evento_peticion, e.evento_id, e.evento_fecha
					FROM dipei.evento e".$where.'
					ORDER BY e.evento_fecha DESC, e.evento_id DESC LIMIT ?)
				SELECT grupo, max(evento_fecha) AS fecha, max(evento_peticion) AS peticion, max(evento_id) AS evento_id,
					(SELECT count(*) FROM cand) AS candidatos
				FROM cand GROUP BY grupo ORDER BY max(evento_fecha) DESC, max(evento_id) DESC LIMIT ?', $parametros);
        if (! $grupos) {
            return $vacio;
        }
        $haySiguiente = count($grupos) > $limite || (int) $grupos[0]->candidatos >= self::CANDIDATOS_OPERACIONES;
        $grupos = array_slice($grupos, 0, $limite);
        $peticiones = [];
        $sueltos = [];
        $orden = [];
        foreach ($grupos as $i => $g) {
            $orden[$g->grupo] = $i;
            if ($g->peticion !== null) {
                $peticiones[] = $g->peticion;
            } else {
                $sueltos[] = (string) $g->evento_id;
            }
        }
        $partes = [];
        $p = [];
        if ($peticiones) {
            $partes[] = 'e.evento_peticion IN '.self::marcadores($peticiones);
            array_push($p, ...$peticiones);
        }
        if ($sueltos) {
            $partes[] = '(e.evento_peticion IS NULL AND e.evento_id IN '.self::marcadores($sueltos).')';
            array_push($p, ...array_map('intval', $sueltos));
        }
        $eventos = ConsultaCi::filas('SELECT '.self::COLUMNAS.'
				FROM dipei.evento e
				LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
				LEFT JOIN dipei.compra c ON c.compra_id = e.evento_compra
				WHERE '.implode(' OR ', $partes).'
				ORDER BY e.evento_fecha, e.evento_id', $p);
        // En el orden de las operaciones (más reciente primero); el cursor es el evento más antiguo mostrado
        $siguiente = null;
        usort($eventos, function (stdClass $a, stdClass $b) use ($orden): int {
            $ga = $a->evento_peticion !== null ? $a->evento_peticion : 'e'.$a->evento_id;
            $gb = $b->evento_peticion !== null ? $b->evento_peticion : 'e'.$b->evento_id;

            return ($orden[$ga] - $orden[$gb]) ?: strcmp($a->evento_fecha, $b->evento_fecha);
        });
        foreach ($eventos as $ev) {
            if ($siguiente === null || strcmp($ev->evento_fecha, $siguiente) < 0) {
                $siguiente = $ev->evento_fecha;
            }
        }

        return ['eventos' => $eventos, 'haySiguiente' => $haySiguiente, 'siguiente' => $siguiente];
    }

    /**
     * Contratos del negocio con ese número (un mismo número puede existir en varios tipos de compra).
     *
     * @return array<int, stdClass>
     */
    public function contratosPorNumero(int $idNegocio, int $numero): array
    {
        return ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, c.compra_fechaco, c.compra_plazo, c.compra_fecvenci, c.compra_feculpago,
					'.CapitalContrato::original('c')." AS compra_valorico, c.compra_valactual, c.compra_valpro, c.compra_valabon, c.compra_valsal, c.compra_sobre,
					c.compra_estado, c.fecha_creacion_compra, c.fk_usuario, t.descripcion_compra, ec.estado_compra, c.fk_tipo_compra,
					c.fk_estado_compra, TRIM(COALESCE(p.persona_nombre, '') || ' ' || COALESCE(p.persona_apellido, '')) AS cliente,
					p.persona_cedula, COALESCE(u.usuario_usuario, '') AS usuario_usuario
				FROM dipei.compra c
				LEFT JOIN dipei.tipo_compra t ON t.tipo_compra_id = c.fk_tipo_compra
				LEFT JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
				LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona
				LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
				WHERE c.fk_negocio = ? AND c.compra_compra = ?
				ORDER BY c.fk_tipo_compra, c.compra_id", [$idNegocio, $numero]);
    }

    /**
     * Historia de operación de un contrato, leída de las tablas de operación (también lo anterior a la auditoría).
     *
     * @return array<int, stdClass>
     */
    public function historiaContrato(int $compraId): array
    {
        return ConsultaCi::filas("SELECT * FROM (
				SELECT 'prorroga' AS tipo, (p.prorroga_fecha + COALESCE(p.prorroga_fecha_creacion::time, '00:00'::time))::timestamp AS fecha,
					p.prorroga_activa AS activo, p.prorroga_valor AS valor, p.prorroga_meses AS meses, p.prorroga_numero::text AS numero,
					p.prorroga_fecha_vence::text AS extra, u.usuario_usuario AS usuario
				FROM dipei.prorroga p LEFT JOIN dipei.usuario u ON u.usuario_id = p.fk_usuario WHERE p.fk_compra = ?
				UNION ALL
				SELECT 'retiro', (r.retiro_fecha + COALESCE(r.retiro_fecha_creacion::time, '00:00'::time))::timestamp, r.retiro_estado,
					r.retiro_valor_total, r.retiro_meses_vencido, r.retiro_retiro::text, r.retiro_tipo, u.usuario_usuario
				FROM dipei.retiro r LEFT JOIN dipei.usuario u ON u.usuario_id = r.fk_usuario WHERE r.fk_compra = ?
				UNION ALL
				SELECT 'separado', s.separado_fecha::timestamp, s.separado_estado, s.separado_valor, NULL, s.separado_consecutivo::text,
					CASE WHEN s.cancelado_tipo IS NOT NULL THEN 'cancelado ' || s.cancelado_tipo::text END, u.usuario_usuario
				FROM dipei.separado s LEFT JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario WHERE s.fk_compra = ?
				UNION ALL
				SELECT 'abono', a.abono_fecha::timestamp, a.abono_estado, a.abono_valor, NULL, a.abono_numero::text, a.abono_saldo::text, u.usuario_usuario
				FROM dipei.abono a JOIN dipei.separado s ON s.separado_id = a.fk_separado
				LEFT JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario WHERE s.fk_compra = ?
				UNION ALL
				SELECT 'abono_capital', r.fecha::timestamp, TRUE, r.total_abono, NULL, NULL, NULL, NULL
				FROM dipei.compra_rel_abono r WHERE r.compra_fk_origen = ?
				UNION ALL
				SELECT 'remate', d.decision_fecha::timestamp, d.activo, NULL, NULL, d.decision, COALESCE(d.decision_motivo, ''), u.usuario_usuario
				FROM dipei.remate_decision d LEFT JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario WHERE d.fk_compra = ?
				UNION ALL
				SELECT 'estado', h.fecha_hora_modificacion, TRUE, NULL, NULL, h.estado_anterior, h.estado_nuevo, NULL
				FROM dipei.historial_estado_compra h WHERE h.compra_id = ?
			) x ORDER BY fecha, tipo", array_fill(0, 7, $compraId));
    }

    /**
     * Eventos de auditoría de un contrato (evento_compra), en orden cronológico.
     *
     * @param  array<int, int|string>  $compraIds
     * @return array<int, stdClass>
     */
    public function eventosContrato(array $compraIds): array
    {
        $ids = array_map('intval', $compraIds);
        if (! $ids) {
            return [];
        }

        return ConsultaCi::filas('SELECT '.self::COLUMNAS.'
				FROM dipei.evento e
				LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
				LEFT JOIN dipei.compra c ON c.compra_id = e.evento_compra
				WHERE e.evento_compra IN '.self::marcadores($ids).'
				ORDER BY e.evento_fecha, e.evento_id', $ids);
    }

    /**
     * Usuarios para el filtro de la pantalla de eventos.
     *
     * @return array<int, stdClass>
     */
    public function listarUsuariosEventos(): array
    {
        return ConsultaCi::filas('SELECT usuario_id, usuario_usuario FROM dipei.usuario ORDER BY usuario_usuario ASC');
    }

    /**
     * Tablas para el filtro: las auditadas más las que ya registraba la aplicación.
     *
     * @return array<int, string>
     */
    public function listarTablasEventos(): array
    {
        return array_column(array_map('get_object_vars', ConsultaCi::filas("SELECT c.relname AS tabla FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid
					WHERE t.tgname = 'tr_auditoria_update'
				UNION SELECT unnest(ARRAY['compra', 'deco', 'retiro', 'prorroga', 'movimiento', 'persona', 'separado', 'abono', 'mensaje'])
				ORDER BY 1")), 'tabla');
    }

    /**
     * Catálogos id => nombre para describir los eventos (EventosNegocio) y los nombres de los clientes que aparecen
     * en los eventos recibidos (compras y separados nuevos).
     *
     * @param  array<int, stdClass>  $eventos
     * @return array<string, array<int|string, string|null>>
     */
    public function catalogosEventos(array $eventos = []): array
    {
        $lista = function (string $sql): array {
            $r = [];
            foreach (ConsultaCi::filas($sql) as $f) {
                $r[$f->id] = $f->nombre;
            }

            return $r;
        };
        $personas = [];
        foreach ($eventos as $ev) {
            if (in_array($ev->evento_tabla, ['compra', 'separado'], true) && $ev->evento_operacion === 'CREACION' && $ev->evento_cambios) {
                $c = json_decode($ev->evento_cambios, true);
                if (isset($c['despues']['fk_persona']) && ctype_digit((string) $c['despues']['fk_persona'])) {
                    $personas[(int) $c['despues']['fk_persona']] = true;
                }
            }
        }
        $clientes = [];
        if ($personas) {
            $ids = array_keys($personas);
            foreach (ConsultaCi::filas("SELECT persona_id AS id, TRIM(COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '')) AS nombre
					FROM dipei.persona WHERE persona_id IN ".self::marcadores($ids), $ids) as $f) {
                $clientes[$f->id] = $f->nombre;
            }
        }

        return [
            'estado_compra' => $lista('SELECT estado_compra_id AS id, estado_compra AS nombre FROM dipei.estado_compra'),
            'tipo_compra' => $lista('SELECT tipo_compra_id AS id, descripcion_compra AS nombre FROM dipei.tipo_compra'),
            'movimiento_tipo' => $lista('SELECT movimiento_tipo_id AS id, movimiento_tipo_nombre AS nombre FROM dipei.movimiento_tipo'),
            'negocio' => $lista("SELECT negocio_id AS id, COALESCE(NULLIF(TRIM(negocio_nombre_alias), ''), negocio_globus, 'Negocio ' || negocio_id) AS nombre FROM dipei.negocio"),
            'tipo_pago' => $lista('SELECT tipo_pago_id AS id, tipo_pago AS nombre FROM dipei.tipo_pago'),
            'pureza' => $this->purezas(),
            'persona' => $clientes,
        ];
    }

    /**
     * Purezas del oro (vacío si la tabla no existe).
     *
     * @return array<int|string, string|null>
     */
    protected function purezas(): array
    {
        $existe = ConsultaCi::fila("SELECT to_regclass('dipei.oro_pureza') IS NOT NULL AS e");
        if (! $existe || $existe->e !== 't') {
            return [];
        }
        $r = [];
        foreach (ConsultaCi::filas('SELECT pureza_id AS id, pureza_nombre AS nombre FROM dipei.oro_pureza') as $f) {
            $r[$f->id] = $f->nombre;
        }

        return $r;
    }
}
