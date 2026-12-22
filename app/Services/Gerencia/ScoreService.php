<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Score de clientes 0-1000 (Gerencia › Score de Clientes, permiso 115). Las reglas están en dipei.fn_cliente_score_calcular;
 * la tabla cliente_score la llena dipei.fn_cliente_score_recalcular (eso sigue en CodeIgniter). Aquí solo se lee:
 * mismo SQL que gerencia/M_Score (Proyectodiamantes 3.9.0). Para un cliente sin fila, se calcula al vuelo (función estable, sin escrituras).
 */
class ScoreService
{
    /**
     * Segmentos: clave => [nombre, tono de la insignia, rango].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const SEGMENTOS = [
        'MINIMO' => ['Riesgo mínimo', 'success', '800 a 1000'],
        'BAJO' => ['Riesgo bajo', 'green', '650 a 799'],
        'MEDIO' => ['Riesgo medio', 'warning', '450 a 649'],
        'ALTO' => ['Riesgo alto', 'danger', '0 a 449'],
    ];

    /** Resumen: clientes, promedio, máximo, mínimo, cantidad por segmento y fecha del último cálculo. */
    public function resumen(int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT count(*) AS clientes, round(avg(score)) AS promedio, max(score) AS maximo, min(score) AS minimo,
                to_char(max(calculado), 'YYYY-MM-DD HH24:MI') AS calculado,
                count(*) FILTER (WHERE segmento = 'MINIMO') AS minimo_n, count(*) FILTER (WHERE segmento = 'BAJO') AS bajo_n,
                count(*) FILTER (WHERE segmento = 'MEDIO') AS medio_n, count(*) FILTER (WHERE segmento = 'ALTO') AS alto_n
            FROM dipei.cliente_score WHERE fk_negocio = ?", [$negocio]);
    }

    /**
     * Ranking filtrado. $limite filas por página (0 = sin límite).
     *
     * @param  array{segmento: string, q: string, min_contratos: int, orden: string, pagina: int}  $f
     * @return array{filas: array<int, stdClass>, total: int}
     */
    public function lista(int $negocio, array $f, int $limite = 100): array
    {
        $where = 's.fk_negocio = ?';
        $p = [$negocio];
        if (isset(self::SEGMENTOS[$f['segmento']])) {
            $where .= ' AND s.segmento = ?';
            $p[] = $f['segmento'];
        }
        if (mb_strlen($f['q']) >= 3) {
            $where .= " AND (pe.persona_cedula LIKE ? ESCAPE '!' OR (pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) ILIKE ? ESCAPE '!')";
            $p[] = VitrinaService::escaparLike($f['q']).'%';
            $p[] = '%'.VitrinaService::escaparLike($f['q']).'%';
        }
        if ($f['min_contratos'] > 0) {
            $where .= ' AND s.contratos >= ?';
            $p[] = $f['min_contratos'];
        }
        $orden = ['mayor' => 's.score DESC, s.capital DESC', 'menor' => 's.score ASC, s.capital DESC',
            'capital' => 's.capital DESC', 'contratos' => 's.contratos DESC, s.score DESC'];
        $ord = $orden[$f['orden']] ?? $orden['mayor'];
        $total = (int) ConsultaCi::fila("SELECT count(*) AS n FROM dipei.cliente_score s JOIN dipei.persona pe ON pe.persona_id = s.fk_persona WHERE $where", $p)?->n;
        $sql = "SELECT s.fk_persona, pe.persona_cedula AS cedula, btrim(pe.persona_nombre || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente,
                pe.persona_telefono AS telefono, s.score, s.segmento, s.contratos, s.retiros_tiempo, s.retiros_tarde, s.perdidos, s.vigentes, s.vencidos,
                s.prorrogas, s.separados_ok, s.separados_cancel, s.capital, s.primer_contrato, s.ultimo_contrato
            FROM dipei.cliente_score s JOIN dipei.persona pe ON pe.persona_id = s.fk_persona
            WHERE $where ORDER BY $ord, s.fk_persona";
        if ($limite > 0) {
            $sql .= ' LIMIT ? OFFSET ?';
            $p[] = $limite;
            $p[] = $limite * max(0, $f['pagina'] - 1);
        }

        return ['filas' => ConsultaCi::filas($sql, $p), 'total' => $total];
    }

    /** Score de un cliente por cédula (o id de persona): la fila guardada o, si no hay, calculado al vuelo. */
    public function cliente(int $negocio, string $cedula, int $personaId, string $fecha): ?stdClass
    {
        $pe = $personaId > 0
            ? ConsultaCi::fila("SELECT persona_id, persona_cedula, btrim(persona_nombre || ' ' || COALESCE(persona_apellido, '')) AS cliente FROM dipei.persona WHERE persona_id = ?", [$personaId])
            : ConsultaCi::fila("SELECT persona_id, persona_cedula, btrim(persona_nombre || ' ' || COALESCE(persona_apellido, '')) AS cliente FROM dipei.persona WHERE persona_cedula = ? ORDER BY persona_id LIMIT 1", [$cedula]);
        if (! $pe) {
            return null;
        }
        $s = ConsultaCi::fila("SELECT score, segmento, contratos, retiros_tiempo, retiros_tarde, perdidos, vigentes, vencidos, prorrogas,
                separados_ok, separados_cancel, capital, primer_contrato, to_char(calculado, 'YYYY-MM-DD HH24:MI') AS calculado
            FROM dipei.cliente_score WHERE fk_negocio = ? AND fk_persona = ?", [$negocio, (int) $pe->persona_id]);
        if (! $s) {
            $s = ConsultaCi::fila("SELECT score, segmento, contratos, retiros_tiempo, retiros_tarde, perdidos, vigentes, vencidos, prorrogas,
                    separados_ok, separados_cancel, capital, primer_contrato, 'al vuelo' AS calculado
                FROM dipei.fn_cliente_score_calcular(?, ?::date, ?)", [$negocio, $fecha, (int) $pe->persona_id]);
        }
        if (! $s) {
            return (object) ['persona_id' => (int) $pe->persona_id, 'cedula' => $pe->persona_cedula, 'cliente' => $pe->cliente, 'score' => null];
        }
        $s->persona_id = (int) $pe->persona_id;
        $s->cedula = $pe->persona_cedula;
        $s->cliente = $pe->cliente;

        return $s;
    }

    /**
     * Recalcula y guarda el score de todos los clientes del negocio a la fecha (dipei.fn_cliente_score_recalcular).
     *
     * @return array{clientes: int, ms: float}
     */
    public function recalcular(int $negocio, string $fecha): array
    {
        $t = microtime(true);
        $n = (int) ConsultaCi::fila('SELECT dipei.fn_cliente_score_recalcular(?, ?::date) AS n', [$negocio, $fecha])?->n;

        return ['clientes' => $n, 'ms' => round((microtime(true) - $t) * 1000)];
    }
}
