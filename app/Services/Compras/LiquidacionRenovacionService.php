<?php

namespace App\Services\Compras;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use App\Support\PesoArticulo;
use stdClass;

/**
 * WCD-REN-001 · Lectura para renovar: buscar contratos por número, documento o nombre, cuánto debe cada uno a la fecha,
 * el vencimiento que tendría por cada número de meses y su historial (renovaciones y abonos a capital). Los meses, el
 * interés y el vencimiento salen de las mismas funciones con las que dipei.fn_prorroga_nueva cobra (ADR-002): la
 * pantalla no calcula. No escribe. Ficha: docs/modulos/4-renovaciones.md.
 */
class LiquidacionRenovacionService
{
    /** Contratos que devuelve una búsqueda. */
    public const LIMITE = 20;

    /** Contrato con sus artículos (y sus gramos) y su liquidación a una fecha: falta la condición. */
    private static function sqlContrato(): string
    {
        return "SELECT c.compra_id AS id, c.compra_compra AS numero, c.fk_persona AS persona, c.fk_estado_compra AS estado, e.estado_compra AS estado_nombre,
            to_char(c.compra_fechaco, 'YYYY-MM-DD') AS fecha, to_char(c.compra_fecvenci, 'YYYY-MM-DD') AS vence, c.compra_valactual AS capital, ".CapitalContrato::original('c')." AS original,
            round(c.compra_sobre * 100, 2) AS porcentaje, p.persona_cedula AS cedula, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_telefono AS telefono,
            COALESCE((SELECT string_agg(".PesoArticulo::descripcion('d').", ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado),
                (SELECT string_agg(concat_ws(' ', v.vehiculo_clase, v.vehiculo_placa), ', ') FROM dipei.vehiculo v WHERE v.fk_compra = c.compra_id AND v.vehiculo_estado)) AS articulos,
            l.meses, l.valor_mes, l.pagado, l.debe,
            CASE WHEN l.valor_mes > 0 THEN GREATEST(0, ceil(l.meses - l.pagado / l.valor_mes - 0.0001)) ELSE 0 END AS meses_debe,
            CASE WHEN l.valor_mes > 0 THEN l.meses - l.pagado / l.valor_mes ELSE 0 END AS debe_exacto
        FROM dipei.compra c
        JOIN dipei.persona p ON p.persona_id = c.fk_persona
        JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
        CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, ?::date) l
        WHERE c.fk_negocio = ? AND c.fk_tipo_compra = ? AND c.compra_estado";
    }

    public function __construct(private Configuracion $configuracion, private DescuentoGraciaService $gracia, private MesesContratoService $meses) {}

    /** Meses que el cliente puede pagar por adelantado, sin devolución (WCD-FIN-013). 0 = no se reciben. */
    public function adelanto(): int
    {
        return $this->configuracion->entero('renovacion_meses_adelanto', 0);
    }

    /**
     * Contratos por renovar (vigentes o en remate) por número, documento o nombre.
     *
     * @return list<array<string, mixed>>
     */
    public function buscar(string $texto, int $negocio, int $tipo, string $fecha): array
    {
        $condicion = '';
        $valores = [ComprasService::fecha($fecha), $negocio, $tipo];
        if (ctype_digit($texto)) {
            $condicion = " AND (c.compra_compra::text = ? OR p.persona_cedula LIKE ? || '%') ORDER BY c.compra_compra::text = ? DESC, c.compra_fecvenci";
            array_push($valores, $texto, $texto, $texto);
        } else {
            foreach (array_slice(preg_split('/\s+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 4) as $palabra) {
                $condicion .= " AND concat_ws(' ', p.persona_nombre, p.persona_apellido, p.persona_cedula) ILIKE ?";
                $valores[] = '%'.addcslashes($palabra, '\\%_').'%';
            }
            $condicion .= ' ORDER BY p.persona_nombre, p.persona_apellido, c.compra_fecvenci';
        }

        return array_map($this->resumen(...), ConsultaCi::filas(self::sqlContrato()." AND c.fk_estado_compra IN (1, 8)$condicion LIMIT ".self::LIMITE, $valores));
    }

    /**
     * Todo lo que hace falta para renovar un contrato, o null si no existe en esa sede y tipo.
     *
     * @return array<string, mixed>|null
     */
    public function liquidar(int $numero, int $negocio, int $tipo, string $fecha): ?array
    {
        $fecha = (string) ComprasService::fecha($fecha);
        $fila = ConsultaCi::fila(self::sqlContrato().' AND c.compra_compra = ? ORDER BY c.compra_id DESC LIMIT 1', [$fecha, $negocio, $tipo, $numero]);
        if (! $fila) {
            return null;
        }
        $renovable = in_array((int) $fila->estado, [1, 8], true);
        $efectos = $renovable ? $this->meses->porMeses((int) $fila->id, $fecha, $this->maximo($fila)) : [];
        $otros = $renovable ? ConsultaCi::filas(self::sqlContrato().' AND c.fk_estado_compra IN (1, 8) AND c.fk_persona = ? AND c.compra_id <> ? ORDER BY c.compra_fecvenci LIMIT '.self::LIMITE,
            [$fecha, $negocio, $tipo, (int) $fila->persona, (int) $fila->id]) : [];

        return [
            'contrato' => $this->resumen($fila) + ['original' => (float) $fila->original, 'telefono' => $fila->telefono, 'pagado' => (float) $fila->pagado, 'meses' => (int) $fila->meses, 'situacion' => $efectos[0] ?? null],
            'renovable' => $renovable,
            'opciones' => $renovable ? array_map(fn (array $o): array => $o + ['resultado' => $efectos[$o['meses']] ?? null], $this->opciones($fila)) : [],
            'otros' => array_values(array_filter(array_map($this->resumen(...), $otros), fn (array $c): bool => $c['meses_debe'] > 0)),
            'historial' => $this->historial((int) $fila->id),
        ];
    }

    /**
     * Por cada número de meses que se puede pagar: valor, corte (el día original del contrato) y vencimiento nuevo (el
     * corte, o el día hábil siguiente si cae en domingo o festivo).
     *
     * @return list<array{meses: int, adelanto: int, valor: float, corte: string, vence: string}>
     */
    private function opciones(stdClass $contrato): array
    {
        return array_map(fn (stdClass $o): array => ['meses' => (int) $o->meses, 'adelanto' => max(0, (int) $o->meses - (int) $contrato->meses_debe), 'valor' => (float) $o->valor, 'corte' => $o->corte, 'vence' => $o->vence],
            ConsultaCi::filas("SELECT n AS meses, round(k.valor * n) AS valor, to_char(dipei.fn_vencimiento_mover(k.fecha, k.vence, n), 'YYYY-MM-DD') AS vence,
                    to_char(k.fecha + make_interval(months => round((k.vence - k.fecha) / 30.436875)::integer + n), 'YYYY-MM-DD') AS corte
                FROM (SELECT ?::numeric AS valor, ?::date AS fecha, ?::date AS vence) k, generate_series(1, ?::integer) n ORDER BY n",
                [$contrato->valor_mes, $contrato->fecha, $contrato->vence ?? $contrato->fecha, $this->maximo($contrato)]));
    }

    /**
     * Renovaciones y abonos a capital del contrato, los más nuevos primero, con la sede donde se pagó cada uno.
     *
     * @return list<array<string, mixed>>
     */
    public function historial(int $compra): array
    {
        $hay = ConsultaCi::fila("SELECT to_regclass('dipei.prorroga_sede') IS NOT NULL AS sedes, to_regclass('dipei.abono_capital') IS NOT NULL AS abonos");
        $sede = $hay?->sedes === 't'
            ? 'COALESCE((SELECT s.fk_negocio_recibe FROM dipei.prorroga_sede s WHERE s.fk_prorroga = p.prorroga_id), p.fk_nego)'
            : 'p.fk_nego';
        $nombre = $hay?->sedes === 't' ? 'dipei.fn_sede_nombre(h.negocio)'
            : '(SELECT i.negocio_nombre FROM dipei.info_factura i WHERE i.fk_negocio = h.negocio AND i.info_estado LIMIT 1)';
        $sql = "SELECT 'RENOVACION' AS clase, p.prorroga_id AS id, COALESCE(f.factura_factura, p.prorroga_numero) AS numero, p.prorroga_fecha AS dia, p.prorroga_fecha_creacion AS creado,
                p.prorroga_meses AS meses, p.prorroga_valor AS valor, p.prorroga_fecha_vence AS vence, p.prorroga_activa AS activo, p.fk_usuario AS usuario, $sede AS negocio, NULL::numeric AS capital
            FROM dipei.prorroga p LEFT JOIN dipei.factura f ON f.factura_id = p.fk_factura WHERE p.fk_compra = ?";
        $valores = [$compra];
        if ($hay?->abonos === 't') {
            $sql .= " UNION ALL SELECT 'ABONO', a.abono_capital_id, a.abono_numero, a.abono_fecha, NULL, NULL, a.abono_valor, NULL, a.abono_activo, a.fk_usuario, a.fk_negocio, a.capital_despues
                FROM dipei.abono_capital a WHERE a.fk_compra = ?";
            $valores[] = $compra;
        }

        $filas = ConsultaCi::filas("SELECT h.clase, h.id, h.numero, to_char(h.dia, 'YYYY-MM-DD') AS fecha, h.meses, h.valor, to_char(h.vence, 'YYYY-MM-DD') AS vence, h.activo, h.capital,
                u.usuario_usuario AS usuario, $nombre AS sede
            FROM ($sql) h LEFT JOIN dipei.usuario u ON u.usuario_id = h.usuario
            ORDER BY h.dia DESC, h.clase, h.id DESC LIMIT 200", $valores);
        $descuentos = $this->gracia->dados(array_map(fn (stdClass $h): int => (int) $h->id, array_values(array_filter($filas, fn (stdClass $h): bool => $h->clase === 'RENOVACION'))));

        return array_map(fn (stdClass $h): array => [
            'descuento' => $h->clase === 'RENOVACION' ? $descuentos[(int) $h->id] ?? null : null,
            'clase' => $h->clase, 'numero' => (int) $h->numero, 'fecha' => $h->fecha, 'meses' => $h->meses === null ? null : (int) $h->meses, 'valor' => (float) $h->valor,
            'vence' => $h->vence, 'activo' => $h->activo === 't', 'usuario' => $h->usuario, 'sede' => $h->sede, 'capital' => $h->capital === null ? null : (float) $h->capital,
        ], $filas);
    }

    /** Los meses que debe y los adelantados que todavía se reciben: la regla de dipei.fn_renovacion_maximo. */
    private function maximo(stdClass $contrato): int
    {
        return (float) $contrato->valor_mes > 0 ? (int) max((int) $contrato->meses_debe, floor((float) $contrato->debe_exacto + $this->adelanto() + 0.0001)) : 0;
    }

    /** @return array<string, mixed> */
    private function resumen(stdClass $c): array
    {
        return [
            'id' => (int) $c->id, 'numero' => (int) $c->numero, 'cedula' => $c->cedula, 'cliente' => $c->cliente, 'articulos' => $c->articulos, 'estado' => $c->estado_nombre,
            'fecha' => $c->fecha, 'vence' => $c->vence, 'capital' => (float) $c->capital, 'porcentaje' => (float) $c->porcentaje, 'valor_mes' => round((float) $c->valor_mes),
            'debe' => round((float) $c->debe), 'meses_debe' => (int) $c->meses_debe,
            // Negativo si ya pagó por adelantado; meses_max suma los adelantados que se reciben hoy
            'debe_neto' => round((float) $c->debe_exacto * (float) $c->valor_mes), 'meses_max' => $this->maximo($c),
            'adelantados' => max(0, (int) round(-(float) $c->debe_exacto)),
            // Lo que vale pagar 1, 2, 3... meses, redondeado una sola vez como en dipei.fn_prorroga_nueva
            'valores' => array_map(fn (int $n): float => round((float) $c->valor_mes * $n), range(1, max(1, $this->maximo($c)))),
        ];
    }
}
