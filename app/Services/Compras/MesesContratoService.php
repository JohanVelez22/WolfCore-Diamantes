<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use stdClass;

/**
 * WCD-UX-026 · Meses que debe un contrato, los que quedan al pagar y si con eso sale de remate (regla de Alejandra del
 * 28-dic-2026). La cuenta es de dipei.fn_contrato_meses y la historia de dipei.fn_contrato_remates (WCD-REQ-012): aquí solo
 * se leen. Sin el ajuste renovacion_resultado en 1 o sin esas funciones, las pantallas quedan como antes. No escribe.
 */
class MesesContratoService
{
    /** @var array<string, string> */
    public const ESTADOS = ['REMATE' => 'En remate', 'CANDIDATO' => 'Candidato a remate', 'APLAZADO' => 'Remate aplazado', 'DESBLOQUEADO' => 'Desbloqueado',
        'VIGENTE' => 'Vigente con saldo pendiente', 'AL_DIA' => 'Al día', 'CERRADO' => 'Retirado o anulado'];

    private ?bool $activo = null;

    public function __construct(private Configuracion $configuracion) {}

    public function activo(): bool
    {
        return $this->activo ??= $this->configuracion->entero('renovacion_resultado', 0) === 1
            && ConsultaCi::fila("SELECT to_regprocedure('dipei.fn_contrato_meses(integer,date,integer)') IS NOT NULL AS hay")?->hay === 't';
    }

    /**
     * Cómo queda un contrato al pagar cada número de meses de 0 (hoy) a $hasta; vacío si la regla no está activa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function porMeses(int $compra, string $fecha, int $hasta): array
    {
        if (! $this->activo()) {
            return [];
        }
        $filas = ConsultaCi::filas('SELECT n, m.* FROM generate_series(0, ?::integer) n CROSS JOIN LATERAL dipei.fn_contrato_meses(?::integer, ?::date, n) m ORDER BY n', [$hasta, $compra, $fecha]);

        return array_combine(array_map(fn (stdClass $f): int => (int) $f->n, $filas), array_map($this->situacion(...), $filas));
    }

    /**
     * Resultado de renovar varios contratos de una sede (y de un tipo, si se pide), en el orden pedido: [id del contrato => meses que paga].
     *
     * @param  array<int, int>  $pagos
     * @return list<array<string, mixed>>
     */
    public function resultado(array $pagos, int $negocio, ?int $tipo, string $fecha): array
    {
        $pagos = array_filter($pagos, fn (int $compra): bool => $compra > 0 && $compra <= 2147483647, ARRAY_FILTER_USE_KEY);
        if ($pagos === [] || ! $this->activo()) {
            return [];
        }
        $filas = ConsultaCi::filas('SELECT c.compra_id AS id, c.compra_compra AS numero, round(l.valor_mes) AS valor_mes, round(l.valor_mes * k.meses) AS valor, m.*
            FROM unnest(?::integer[], ?::integer[]) WITH ORDINALITY k(compra, meses, orden)
            JOIN dipei.compra c ON c.compra_id = k.compra AND c.fk_negocio = ? AND c.fk_tipo_compra = COALESCE(?::integer, c.fk_tipo_compra) AND c.compra_estado AND c.fk_estado_compra IN (1, 8)
            CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, ?::date) l CROSS JOIN LATERAL dipei.fn_contrato_meses(c.compra_id, ?::date, k.meses) m ORDER BY k.orden',
            ['{'.implode(',', array_keys($pagos)).'}', '{'.implode(',', $pagos).'}', $negocio, $tipo, $fecha, $fecha]);

        return array_map(fn (stdClass $f): array => ['id' => (int) $f->id, 'numero' => (int) $f->numero, 'valor_mes' => (float) $f->valor_mes, 'valor' => (float) $f->valor] + $this->situacion($f), $filas);
    }

    /**
     * Lo que se le dice a la cajera después de guardar. Compara lo de antes con lo que quedó de verdad en la base: si el
     * contrato no salió de remate, no lo dice.
     *
     * @param  list<array<string, mixed>>  $antes  resultado() con los meses pagados, tomado antes de guardar
     * @param  list<array<string, mixed>>  $despues  resultado() con cero meses, tomado después de guardar
     */
    public static function aviso(array $antes, array $despues): string
    {
        $quedo = array_column($despues, null, 'id');
        $lineas = [];
        foreach ($antes as $a) {
            $d = $quedo[$a['id']] ?? null;
            if ($d === null) {
                continue;
            }
            $meses = $d['debidos'].($d['debidos'] === 1 ? ' mes pendiente' : ' meses pendientes');
            $salio = $a['sale_remate'] && ! in_array($d['estado_antes'], ['REMATE', 'CANDIDATO'], true);
            $lineas[] = 'El contrato'.(count($antes) > 1 ? ' '.$a['numero'] : '').match (true) {
                $d['debidos'] === 0 => ($salio ? ' salió de remate y' : '').' se encuentra al día.',
                $salio => ' salió de remate y conserva '.$meses.'.',
                default => ' queda con '.$meses.'.',
            };
        }

        return $lineas === [] ? '' : 'Renovación realizada correctamente. '.implode(' ', $lineas);
    }

    /**
     * Entradas y salidas de remate de un contrato, las más nuevas primero. Una salida cuyo pago se anuló se conserva y lo dice.
     *
     * @return list<array<string, mixed>>
     */
    public function remates(int $compra): array
    {
        if (! $this->hayHistorial()) {
            return [];
        }

        return array_map(fn (stdClass $r): array => ['fecha' => $r->fecha, 'movimiento' => ($r->movimiento === 'ENTRADA' ? 'Entró a remate' : 'Salió de remate').($r->anulada === 't' ? ' (pago anulado)' : ''), 'motivo' => $r->motivo, 'usuario' => $r->usuario, 'sede' => $r->sede,
            'pendientes' => self::entero($r->pendientes)],
            ConsultaCi::filas("SELECT to_char(r.fecha, 'YYYY-MM-DD') AS fecha, r.movimiento, r.motivo, r.usuario, r.sede, r.pendientes, r.anulada
                FROM dipei.fn_contrato_remates(?::integer) r WHERE r.movimiento IN ('ENTRADA', 'SALIDA')", [$compra]));
    }

    /**
     * Salidas de remate que hizo cada renovación, para su recibo: la foto del día del pago, igual en un duplicado.
     *
     * @param  list<int>  $renovaciones
     * @return list<stdClass>
     */
    public function salidasDe(array $renovaciones): array
    {
        if ($renovaciones === [] || ! $this->hayHistorial()) {
            return [];
        }

        return ConsultaCi::filas("SELECT c.compra_compra AS numero, r.pendientes, r.habiles, to_char(r.remate_desde, 'DD/MM/YYYY') AS remate_desde
            FROM dipei.prorroga p JOIN dipei.compra c ON c.compra_id = p.fk_compra CROSS JOIN LATERAL dipei.fn_contrato_remates(p.fk_compra) r
            WHERE p.prorroga_id = ANY (?::integer[]) AND r.fk_prorroga = p.prorroga_id AND r.movimiento = 'SALIDA' ORDER BY p.prorroga_id", ['{'.implode(',', $renovaciones).'}']);
    }

    private function hayHistorial(): bool
    {
        return $this->activo() && ConsultaCi::fila("SELECT to_regprocedure('dipei.fn_contrato_remates(integer)') IS NOT NULL AS hay")?->hay === 't';
    }

    /** @return array<string, mixed> */
    private function situacion(stdClass $f): array
    {
        return [
            'debidos' => (int) $f->debidos, 'pagados' => (int) $f->pagados, 'pendientes' => (int) $f->pendientes, 'habiles' => self::entero($f->habiles), 'habiles_hasta' => $f->habiles_hasta,
            'remate_desde' => $f->remate_desde, 'estado_antes' => $f->estado_antes, 'estado_antes_nombre' => self::ESTADOS[$f->estado_antes] ?? $f->estado_antes,
            'estado_despues' => $f->estado_despues, 'estado_despues_nombre' => self::ESTADOS[$f->estado_despues] ?? $f->estado_despues,
            'sale_remate' => $f->sale_remate === 't', 'ultima_renovacion' => $f->ultima_renovacion,
        ];
    }

    private static function entero(mixed $valor): ?int
    {
        return $valor === null ? null : (int) $valor;
    }
}
