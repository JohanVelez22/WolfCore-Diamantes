<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * WCD-CON-001 · Consulta de contratos: buscar por número, documento o nombre en cualquier estado y la ficha con lo que
 * debe a la fecha, sus artículos o vehículo y la historia completa (creación con su egreso de caja, renovaciones, abonos a
 * capital y retiros). La deuda sale de dipei.fn_compra_liquidacion, la misma con la que se cobra. Solo lectura y siempre
 * de una sede: quien llama revisa que el usuario pueda verla. Ficha: docs/modulos/4-consultas-compra.md.
 */
class ConsultaContratoService
{
    /** Contratos que devuelve una búsqueda. */
    public const LIMITE = 20;

    /** Contratos con meses por cobrar: vigente y en proceso de remate. */
    private const ABIERTOS = [1, 8];

    private const TIPOS_RETIRO = ['C' => 'Retiro del cliente', 'R' => 'Retiro por remate', 'D' => 'Retiro dual', 'M' => 'Retiro migrado', 'V' => 'Venta', 'B' => 'Baja'];

    public function __construct(private LiquidacionRenovacionService $liquidacion, private MesesContratoService $meses) {}

    /**
     * Contratos de la sede y el tipo por número, documento o nombre; los abiertos primero y luego los más nuevos.
     *
     * @return list<array<string, mixed>>
     */
    public function buscar(string $texto, int $negocio, int $tipo, bool $soloAbiertos): array
    {
        $condicion = $soloAbiertos ? ' AND c.fk_estado_compra IN (1, 8) AND c.compra_estado' : '';
        $valores = [$negocio, $tipo];
        $orden = '(c.fk_estado_compra IN (1, 8)) DESC, c.compra_fechaco DESC, c.compra_id DESC';
        if (ctype_digit($texto)) {
            if ($soloAbiertos || strlen($texto) < 3) {
                $condicion .= " AND (c.compra_compra::text = ? OR p.persona_cedula LIKE ? || '%')";
                array_push($valores, $texto, $texto);
            } else {
                // Un camino por el número y otro por el documento, cada uno con su índice: el OR entre las dos tablas recorría todos los contratos de la sede
                $condicion .= " AND c.compra_id IN (SELECT n.compra_id FROM dipei.compra n WHERE n.fk_negocio = ? AND n.fk_tipo_compra = ? AND n.compra_compra = ?::integer
                    UNION ALL SELECT k.compra_id FROM dipei.persona d JOIN dipei.compra k ON k.fk_persona = d.persona_id WHERE d.persona_cedula LIKE ? || '%' AND k.fk_negocio = ? AND k.fk_tipo_compra = ?)";
                array_push($valores, $negocio, $tipo, (string) (int) $texto === $texto && (int) $texto <= 2147483647 ? (int) $texto : -1, $texto, $negocio, $tipo);
            }
            $orden = "c.compra_compra::text = ? DESC, $orden";
            $valores[] = $texto;
        } else {
            foreach (array_slice(preg_split('/\s+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 4) as $palabra) {
                $condicion .= " AND concat_ws(' ', p.persona_nombre, p.persona_apellido, p.persona_cedula) ILIKE ?";
                $valores[] = '%'.addcslashes($palabra, '\\%_').'%';
            }
        }

        return array_map(fn (stdClass $c): array => [
            'numero' => (int) $c->numero, 'cliente' => $c->cliente, 'cedula' => $c->cedula, 'estado' => $c->estado, 'abierto' => in_array((int) $c->estado_id, self::ABIERTOS, true),
            'fecha' => $c->fecha, 'vence' => $c->vence, 'capital' => (float) $c->capital, 'articulos' => $c->articulos,
        ], ConsultaCi::filas("SELECT c.compra_compra AS numero, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula AS cedula, e.estado_compra AS estado,
                c.fk_estado_compra AS estado_id, to_char(c.compra_fechaco, 'YYYY-MM-DD') AS fecha, to_char(c.compra_fecvenci, 'YYYY-MM-DD') AS vence, c.compra_valactual AS capital,
                COALESCE((SELECT string_agg(d.deco_descrip, ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado),
                    (SELECT string_agg(concat_ws(' ', v.vehiculo_clase, v.vehiculo_placa), ', ') FROM dipei.vehiculo v WHERE v.fk_compra = c.compra_id AND v.vehiculo_estado)) AS articulos
            FROM dipei.compra c JOIN dipei.persona p ON p.persona_id = c.fk_persona JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
            WHERE c.fk_negocio = ? AND c.fk_tipo_compra = ?$condicion ORDER BY $orden LIMIT ".self::LIMITE, $valores));
    }

    /**
     * La ficha de un contrato, o null si ese número no existe en la sede y el tipo.
     *
     * @return array<string, mixed>|null
     */
    public function ficha(int $numero, int $negocio, int $tipo, string $fecha): ?array
    {
        $c = ConsultaCi::fila("SELECT c.compra_id AS id, c.compra_compra AS numero, c.fk_estado_compra AS estado_id, e.estado_compra AS estado, to_char(c.compra_fechaco, 'YYYY-MM-DD') AS fecha,
                to_char(c.compra_fecvenci, 'YYYY-MM-DD') AS vence, c.compra_plazo AS plazo, c.compra_valactual AS capital, c.compra_valorico AS original, round(c.compra_sobre * 100, 2) AS porcentaje,
                c.compra_obser AS observaciones, a.avaluador_nombre AS avaluador, u.usuario_usuario AS usuario, p.persona_cedula AS cedula, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente,
                p.persona_telefono AS telefono, p.persona_direccion AS direccion, l.meses, l.valor_mes, l.pagado, l.debe, k.caja_id, k.caja_egreso, k.caja_activa,
                (SELECT o.compra_compra FROM dipei.compra_rel_abono r JOIN dipei.compra o ON o.compra_id = r.compra_fk_origen WHERE r.compra_fk_abono = c.compra_id AND o.fk_negocio = c.fk_negocio LIMIT 1) AS viene_de,
                (SELECT n.compra_compra FROM dipei.compra_rel_abono r JOIN dipei.compra n ON n.compra_id = r.compra_fk_abono WHERE r.compra_fk_origen = c.compra_id AND n.fk_negocio = c.fk_negocio
                    ORDER BY n.compra_id DESC LIMIT 1) AS sigue_en
            FROM dipei.compra c JOIN dipei.persona p ON p.persona_id = c.fk_persona JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
            LEFT JOIN dipei.avaluador a ON a.avaluador_id = c.fk_avaluador LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
            LEFT JOIN dipei.caja k ON k.caja_id = c.fk_caja AND k.fk_negocio = c.fk_negocio
            CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, ?::date) l
            WHERE c.compra_compra = ? AND c.fk_negocio = ? AND c.fk_tipo_compra = ? ORDER BY c.compra_id DESC LIMIT 1", [ComprasService::fecha($fecha), $numero, $negocio, $tipo]);
        if (! $c) {
            return null;
        }
        $abierto = in_array((int) $c->estado_id, self::ABIERTOS, true);
        $debe = $abierto ? round((float) $c->debe) : 0.0;
        $valorMes = round((float) $c->valor_mes);

        return [
            'contrato' => [
                'id' => (int) $c->id, 'numero' => (int) $c->numero, 'estado' => $c->estado, 'estado_id' => (int) $c->estado_id, 'abierto' => $abierto, 'fecha' => $c->fecha, 'vence' => $c->vence,
                'plazo' => (int) $c->plazo, 'capital' => (float) $c->capital, 'original' => (float) $c->original, 'porcentaje' => (float) $c->porcentaje, 'valor_mes' => $valorMes,
                'meses' => (int) $c->meses, 'pagado' => (float) $c->pagado, 'debe' => $debe,
                'meses_debe' => $debe > 0 && $valorMes > 0 ? (int) ceil($debe / (float) $c->valor_mes - 0.0001) : 0,
                // Retirar cuesta el capital más lo que debe; lo pagado por adelantado no lo baja (igual que consultarCompras)
                'retirar' => $abierto ? (float) $c->capital + max(0.0, $debe) : 0.0,
                'observaciones' => $c->observaciones, 'avaluador' => $c->avaluador, 'cedula' => $c->cedula, 'cliente' => $c->cliente, 'telefono' => $c->telefono, 'direccion' => $c->direccion,
                'viene_de' => $c->viene_de === null ? null : (int) $c->viene_de, 'sigue_en' => $c->sigue_en === null ? null : (int) $c->sigue_en,
            ],
            'situacion' => $abierto ? $this->meses->porMeses((int) $c->id, (string) ComprasService::fecha($fecha), 0)[0] ?? null : null,
            'remates' => $this->meses->remates((int) $c->id),
            'articulos' => $tipo === 4 ? [] : $this->articulos((int) $c->id),
            'vehiculo' => $tipo === 4 ? $this->vehiculo((int) $c->id) : null,
            'historial' => $this->historial($c, $negocio),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function articulos(int $compra): array
    {
        return array_map(fn (stdClass $d): array => ['item' => (int) $d->item, 'grupo' => $d->grupo, 'detalle' => $d->detalle, 'peso' => (float) $d->peso, 'estimado' => (float) $d->estimado, 'valor' => (float) $d->valor],
            ConsultaCi::filas("SELECT d.deco_conse AS item, concat_ws(' · ', g.grupo_nombre, s.subgrupo_nombre) AS grupo, d.deco_descrip AS detalle, d.deco_peso AS peso, d.deco_peso_oro AS estimado, d.deco_valor AS valor
                FROM dipei.deco d LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo LEFT JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo
                WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_conse", [$compra]));
    }

    /** @return array<string, ?string>|null */
    private function vehiculo(int $compra): ?array
    {
        $v = ConsultaCi::fila('SELECT vehiculo_placa, vehiculo_clase, vehiculo_marca, vehiculo_linea, vehiculo_modelo, vehiculo_color, vehiculo_servicio, vehiculo_cilindraje, vehiculo_kilometraje, vehiculo_motor, vehiculo_chasis
            FROM dipei.vehiculo WHERE fk_compra = ? AND vehiculo_estado ORDER BY vehiculo_id DESC LIMIT 1', [$compra]);

        return $v ? ['Placa' => $v->vehiculo_placa, 'Clase' => $v->vehiculo_clase, 'Marca' => $v->vehiculo_marca, 'Línea' => $v->vehiculo_linea, 'Modelo' => $v->vehiculo_modelo, 'Color' => $v->vehiculo_color,
            'Servicio' => $v->vehiculo_servicio, 'Cilindraje' => $v->vehiculo_cilindraje, 'Kilometraje' => $v->vehiculo_kilometraje, 'Motor N.º' => $v->vehiculo_motor, 'Chasis N.º' => $v->vehiculo_chasis] : null;
    }

    /**
     * Todo lo que ha pasado con el contrato, lo más nuevo primero.
     *
     * @return list<array<string, mixed>>
     */
    private function historial(stdClass $contrato, int $negocio): array
    {
        $eventos = array_map(fn (stdClass $r): array => [
            'clase' => 'RETIRO', 'titulo' => self::TIPOS_RETIRO[$r->tipo] ?? 'Retiro', 'numero' => (int) $r->numero, 'fecha' => $r->fecha, 'valor' => (float) $r->valor, 'activo' => $r->activo === 't',
            'usuario' => $r->usuario, 'sede' => null, 'meses' => null, 'vence' => null, 'capital' => null, 'caja' => null,
        ], ConsultaCi::filas("SELECT DISTINCT r.retiro_id, r.retiro_tipo AS tipo, COALESCE(f.factura_factura, r.retiro_retiro) AS numero, to_char(r.retiro_fecha, 'YYYY-MM-DD') AS fecha, r.retiro_valor_total AS valor,
                r.retiro_estado AS activo, u.usuario_usuario AS usuario
            FROM dipei.retiro r JOIN dipei.retiro_detalle rd ON rd.fk_retiro = r.retiro_id LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura LEFT JOIN dipei.usuario u ON u.usuario_id = r.fk_usuario
            WHERE rd.fk_compra = ? AND r.fk_negocio = ? ORDER BY r.retiro_id DESC", [(int) $contrato->id, $negocio]));
        foreach ($this->liquidacion->historial((int) $contrato->id) as $h) {
            $eventos[] = $h + ['titulo' => $h['clase'] === 'ABONO' ? 'Abono a capital' : 'Renovación', 'caja' => null];
        }
        // usort conserva el orden de llegada en fechas iguales: retiro, renovaciones y abonos; la creación siempre al final
        usort($eventos, fn (array $a, array $b): int => strcmp((string) $b['fecha'], (string) $a['fecha']));
        // Cada abono a capital también baja compra_valorico (fn_abono_capital_crear): se suman para mostrar por cuánto se hizo el contrato
        $abonos = array_filter($eventos, fn (array $e): bool => $e['clase'] === 'ABONO' && $e['activo']);
        $valorInicial = (float) $contrato->original + array_sum(array_column($abonos, 'valor'));
        $eventos[] = [
            'clase' => 'CONTRATO', 'titulo' => 'Contrato', 'numero' => (int) $contrato->numero, 'fecha' => $contrato->fecha, 'valor' => $valorInicial, 'activo' => (int) $contrato->estado_id !== 7,
            'usuario' => $contrato->usuario, 'sede' => null, 'meses' => null, 'vence' => null, 'capital' => null,
            'caja' => $contrato->caja_id === null ? null : ['id' => (int) $contrato->caja_id, 'egreso' => (float) $contrato->caja_egreso, 'activa' => $contrato->caja_activa === 't'],
        ];

        return $eventos;
    }
}
