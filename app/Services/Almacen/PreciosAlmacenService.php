<?php

namespace App\Services\Almacen;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

/**
 * M_PreciosAlmacen de Proyectodiamantes 3.9.0, con el mismo SQL y los mismos cálculos: precios de venta del
 * almacén propio (compras directas tipo 2 y 5, incluido lo rematado, activas y en estado 3 PARA VENTA; nunca
 * contratos). Cambia compra.compra_valsal y, si se pide, los mínimos deco.deco_valor_min_admin y
 * deco.deco_valminven; deja historial en dipei.ajuste_precio y ajuste_precio_detalle y permite reversar el
 * último ajuste. Costo = compra.compra_valorico. Peso = suma de deco_peso_oro o, si no hay, de deco_peso.
 *
 * Solo en Laravel (WCD-REQ-010, D-23): el mismo ajuste en varias sedes a la vez (un ajuste por sede, unidos por
 * ajuste_filtros.lote, todo en una transacción), rango de peso, artículos sueltos que se dejan por fuera y aviso
 * de las compras que también tienen artículos de otra categoría.
 */
class PreciosAlmacenService
{
    /** Valores de redondeo permitidos (múltiplo al que se redondea el precio nuevo). */
    public const REDONDEOS = [1, 100, 500, 1000];

    /** Tipos de compra del almacén propio. */
    public const TIPOS = [2 => 'Compra directa', 5 => 'Compra directa mayor'];

    private const PESO = 'COALESCE(NULLIF(sum(COALESCE(d.deco_peso_oro, 0)), 0), sum(COALESCE(d.deco_peso, 0)))';

    /**
     * Sedes en las que se pueden cambiar precios (activas y que no están en solo consulta), de las permitidas al
     * usuario, con cuántas compras tienen para venta.
     *
     * @param  list<int>  $permitidas
     * @return array<int, array{nombre: string, corto: string, articulos: int}>
     */
    public function sedes(array $permitidas): array
    {
        if ($permitidas === []) {
            return [];
        }
        $sedes = [];
        foreach (ConsultaCi::filas("SELECT n.negocio_id, btrim(n.negocio_globus) AS corto, btrim(n.negocio_globus || ' · ' || COALESCE(n.negocio_nombre_alias, '')) AS nombre,
                (SELECT count(*) FROM dipei.compra c WHERE c.fk_negocio = n.negocio_id AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)) AS articulos
            FROM dipei.negocio n WHERE n.negocio_estado AND COALESCE((to_jsonb(n) ->> 'negocio_solo_consulta')::boolean, false) = false
                AND n.negocio_id IN (".self::marcas($permitidas).') ORDER BY n.negocio_index, n.negocio_id', array_values($permitidas)) as $f) {
            $sedes[(int) $f->negocio_id] = ['nombre' => rtrim($f->nombre, ' ·'), 'corto' => (string) $f->corto, 'articulos' => (int) $f->articulos];
        }

        return $sedes;
    }

    /** @param  array<mixed>  $valores */
    private static function marcas(array $valores): string
    {
        return implode(', ', array_fill(0, count($valores), '?'));
    }

    /**
     * Opciones de los filtros: grupos, subgrupos y kilatajes (sacados del nombre del subgrupo, p. ej. "ORO 18K
     * NAL") con artículos en el almacén de las sedes.
     *
     * @param  list<int>  $negocios
     * @return array{grupos: array<int|string, string>, subgrupos: list<stdClass>, kilatajes: list<int>}
     */
    public function opcionesFiltro(array $negocios): array
    {
        $sub = ConsultaCi::filas('SELECT sg.subgrupo_id, sg.subgrupo_nombre, g.grupo_id, g.grupo_nombre, count(DISTINCT c.compra_id) AS cantidad
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado
			JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
			LEFT JOIN dipei.grupo g ON g.grupo_id = sg.fk_grupo
			WHERE c.fk_negocio IN ('.self::marcas($negocios).') AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)
			GROUP BY sg.subgrupo_id, sg.subgrupo_nombre, g.grupo_id, g.grupo_nombre
			ORDER BY g.grupo_nombre, sg.subgrupo_nombre', $negocios);
        $grupos = [];
        $kilatajes = [];
        foreach ($sub as $s) {
            $s->subgrupo_nombre = trim((string) $s->subgrupo_nombre);
            if ($s->grupo_id !== null) {
                $grupos[$s->grupo_id] = trim((string) $s->grupo_nombre);
            }
            if (preg_match('/(?:^|[^0-9])([0-9]{1,2})\s*K(?:[^A-Z]|$)/i', $s->subgrupo_nombre, $m)) {
                $kilatajes[(int) $m[1]] = true;
            }
        }
        ksort($kilatajes);

        return ['grupos' => $grupos, 'subgrupos' => $sub, 'kilatajes' => array_keys($kilatajes)];
    }

    /**
     * Artículos del almacén propio que cumplen los filtros (una fila por compra). Con $bloquear, primero un
     * SELECT ... FOR UPDATE de las compras y sus artículos (dentro de la transacción de aplicar). El peso del rango
     * es el de toda la compra, el mismo que se multiplica por el valor del gramo. mixta = además tiene artículos que
     * no son del grupo, subgrupo o kilataje pedido (el precio de venta es uno solo por compra).
     *
     * @param  list<int>  $negocios
     * @param  array{tipo: int, origen: string, grupo: int, subgrupo: int, kilataje: int, desde: string, hasta: string, peso_min?: float, peso_max?: float}  $f
     * @return list<stdClass>
     */
    public function articulos(array $negocios, array $f, bool $bloquear = false): array
    {
        $where = ['c.fk_negocio IN ('.self::marcas($negocios).')', 'c.compra_estado', 'c.fk_estado_compra = 3', 'c.fk_tipo_compra IN (2, 5)'];
        $p = array_values($negocios);
        if (! empty($f['tipo'])) {
            $where[] = 'c.fk_tipo_compra = ?';
            $p[] = (int) $f['tipo'];
        }
        if ($f['origen'] === 'directa') {
            $where[] = 'c.fk_compra_origen IS NULL';
        } elseif ($f['origen'] === 'remate') {
            $where[] = 'c.fk_compra_origen IS NOT NULL';
        }
        if (! empty($f['desde'])) {
            $where[] = 'c.compra_fechaco >= ?';
            $p[] = $f['desde'];
        }
        if (! empty($f['hasta'])) {
            $where[] = 'c.compra_fechaco <= ?';
            $p[] = $f['hasta'];
        }
        $cond = [];
        $pCond = [];
        if (! empty($f['subgrupo'])) {
            $cond[] = 'x.fk_subgrupo = ?';
            $pCond[] = (int) $f['subgrupo'];
        }
        if (! empty($f['grupo'])) {
            $cond[] = 'xs.fk_grupo = ?';
            $pCond[] = (int) $f['grupo'];
        }
        if (! empty($f['kilataje'])) {
            $cond[] = 'xs.subgrupo_nombre ~* ?';
            $pCond[] = '(^|[^0-9])'.(int) $f['kilataje'].'\s*K([^A-Z]|$)';
        }
        $mixta = 'false';
        if ($cond) {
            $mixta = 'EXISTS (SELECT 1 FROM dipei.deco x LEFT JOIN dipei.subgrupo xs ON xs.subgrupo_id = x.fk_subgrupo
				WHERE x.fk_compra = c.compra_id AND x.deco_estado AND NOT COALESCE('.implode(' AND ', $cond).', false))';
            array_push($p, ...$pCond);
            $where[] = 'EXISTS (SELECT 1 FROM dipei.deco x LEFT JOIN dipei.subgrupo xs ON xs.subgrupo_id = x.fk_subgrupo
				WHERE x.fk_compra = c.compra_id AND x.deco_estado AND '.implode(' AND ', $cond).')';
        }
        if ($bloquear) {
            // Condiciones fijas armadas arriba; todos los valores van con ?.
            DB::select('SELECT c.compra_id FROM dipei.compra c JOIN dipei.deco d ON d.fk_compra = c.compra_id WHERE '.implode(' AND ', $where).' ORDER BY c.compra_id FOR UPDATE', $p);
        }
        $having = [];
        $pPeso = [];
        foreach (['peso_min' => '>=', 'peso_max' => '<='] as $campo => $signo) {
            if (! empty($f[$campo])) {
                $having[] = self::PESO.' '.$signo.' ?::numeric';
                $pPeso[] = $f[$campo];
            }
        }
        if ($having) {
            $having[] = self::PESO.' > 0'; // Lo que no tiene peso registrado no está en ningún rango
        }

        return ConsultaCi::filas("SELECT c.compra_id, c.fk_negocio, c.compra_compra, c.fk_tipo_compra, c.compra_fechaco, c.compra_valorico, c.compra_valsal,
				(c.fk_compra_origen IS NOT NULL) AS rematado, {$mixta} AS mixta,
				string_agg(d.deco_descrip, ' / ' ORDER BY d.deco_conse) AS descripcion,
				string_agg(DISTINCT btrim(sg.subgrupo_nombre), ', ') AS subgrupo,
				".self::PESO." AS peso,
				(array_agg(d.deco_valor_min_admin ORDER BY d.deco_id))[1] AS minimo,
				json_agg(json_build_object('deco_id', d.deco_id, 'admin', d.deco_valor_min_admin, 'minven', d.deco_valminven) ORDER BY d.deco_id) AS decos
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado
			LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
			WHERE ".implode(' AND ', $where).'
			GROUP BY c.compra_id'.($having ? ' HAVING '.implode(' AND ', $having) : '').'
			ORDER BY c.compra_compra, c.compra_id', [...($cond ? $pCond : []), ...$p, ...$pPeso]);
    }

    /** Redondea $valor al múltiplo más cercano de $redondeo (mínimo un múltiplo). */
    public static function redondear(float $valor, int $redondeo): float
    {
        $r = round($valor / $redondeo) * $redondeo;

        return $r < $redondeo ? (float) $redondeo : (float) $r;
    }

    /**
     * Calcula el precio nuevo de cada artículo sin escribir. PORCENTAJE: nuevo = actual × (1 + valor / 100);
     * GRAMO: nuevo = peso × valor. Con $ajustaMinimo los mínimos cambian en la misma proporción (sin superar el
     * precio nuevo); sin él se mantienen y se omite el artículo si el precio quedaría por debajo del mínimo.
     * Estados: aplica, sin_cambio, sin_peso, bajo_minimo. La firma es el md5 de lo que se aplicaría.
     *
     * @param  list<stdClass>  $articulos
     * @return array{filas: list<array<string, mixed>>, resumen: array<string, int|float>, firma: string}
     */
    public function calcular(array $articulos, string $modo, float $valor, int $redondeo, bool $ajustaMinimo): array
    {
        $firma = '';
        $filas = [];
        foreach ($articulos as $a) {
            $actual = (float) $a->compra_valsal;
            $peso = (float) $a->peso;
            $decos = is_string($a->decos) ? json_decode($a->decos, true) : (array) $a->decos;
            $fila = [
                'compra_id' => (int) $a->compra_id, 'negocio' => (int) $a->fk_negocio, 'mixta' => $a->mixta === 't', 'numero' => (int) $a->compra_compra, 'tipo' => (int) $a->fk_tipo_compra,
                'fecha' => $a->compra_fechaco, 'descripcion' => $a->descripcion, 'subgrupo' => $a->subgrupo,
                'rematado' => $a->rematado === 't', 'peso' => $peso, 'costo' => (float) $a->compra_valorico,
                'actual' => $actual, 'minimo' => $a->minimo === null ? null : (float) $a->minimo,
                'nuevo' => $actual, 'minimo_nuevo' => $a->minimo === null ? null : (float) $a->minimo,
                'decos' => $decos, 'decos_nuevos' => $decos, 'estado' => 'aplica', 'bajo_costo' => false,
            ];
            if ($modo === 'GRAMO' && $peso <= 0) {
                $fila['estado'] = 'sin_peso';
            } else {
                $nuevo = self::redondear($modo === 'GRAMO' ? $peso * $valor : $actual * (1 + $valor / 100), $redondeo);
                $fila['nuevo'] = $nuevo;
                if ($nuevo == $actual) {
                    $fila['estado'] = 'sin_cambio';
                } elseif ($ajustaMinimo) {
                    // Si el precio era 0, mínimo = precio; un mínimo vacío o en 0 (sin mínimo) se deja igual.
                    $factor = $actual > 0 ? $nuevo / $actual : null;
                    $proporcional = function (mixed $minimo) use ($factor, $nuevo, $redondeo): mixed {
                        if ($minimo === null || (float) $minimo <= 0) {
                            return $minimo;
                        }

                        return min($nuevo, $factor === null ? $nuevo : self::redondear((float) $minimo * $factor, $redondeo));
                    };
                    $nuevos = [];
                    foreach ($decos as $d) {
                        $nuevos[] = ['deco_id' => (int) $d['deco_id'], 'admin' => $proporcional($d['admin']), 'minven' => $proporcional($d['minven'])];
                    }
                    $fila['decos_nuevos'] = $nuevos;
                    $fila['minimo_nuevo'] = $nuevos ? $nuevos[0]['admin'] : null;
                } else {
                    // La venta exige vender por lo menos al mínimo: si el precio queda por debajo, no se aplica.
                    foreach ($decos as $d) {
                        if ($d['admin'] !== null && $nuevo < (float) $d['admin']) {
                            $fila['estado'] = 'bajo_minimo';
                        }
                    }
                }
            }
            if ($fila['estado'] === 'aplica') {
                $fila['bajo_costo'] = $fila['nuevo'] < $fila['costo'] || ($fila['minimo_nuevo'] !== null && $fila['minimo_nuevo'] < $fila['costo']);
                $firma .= $fila['compra_id'].':'.$fila['nuevo'].':'.json_encode($fila['decos_nuevos']).';';
            }
            $filas[] = $fila;
        }

        return ['filas' => $filas, 'resumen' => self::resumen($filas), 'firma' => md5($firma)];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, int|float>
     */
    private static function resumen(array $filas): array
    {
        $res = ['total' => count($filas), 'aplica' => 0, 'sin_cambio' => 0, 'sin_peso' => 0, 'bajo_minimo' => 0,
            'bajo_costo' => 0, 'total_antes' => 0, 'total_despues' => 0];
        foreach ($filas as $f) {
            $res[$f['estado']]++;
            if ($f['estado'] === 'aplica') {
                $res['bajo_costo'] += $f['bajo_costo'] ? 1 : 0;
                $res['total_antes'] += $f['actual'];
                $res['total_despues'] += $f['nuevo'];
            }
        }

        return $res;
    }

    /**
     * Aplica el ajuste en una transacción: bloquea las compras, recalcula con los mismos filtros, exige que el
     * resultado sea el de la vista previa ($firma), deja por fuera las compras de 'excluir' y escribe compra, deco y,
     * por cada sede, ajuste_precio y ajuste_precio_detalle. O cambian todas las sedes o ninguna.
     *
     * @param  list<int>  $negocios
     * @param  array{modo: string, valor: float, redondeo: int, minimo: bool, filtros: array<string, int|float|string>, criterio: string, bajo_costo: bool, excluir?: list<int>}  $p
     * @return array<string, mixed> ok, mensaje y, si se aplicó, ajuste_id (el primero), articulos y sedes
     */
    public function aplicar(array $negocios, mixed $usuario, array $p, string $firma): array
    {
        DB::beginTransaction();
        try {
            $calc = $this->calcular($this->articulos($negocios, $p['filtros'], true), $p['modo'], $p['valor'], $p['redondeo'], $p['minimo']);
            $fuera = array_flip($p['excluir'] ?? []);
            $filas = array_values(array_filter($calc['filas'], fn (array $f): bool => $f['estado'] === 'aplica' && ! isset($fuera[$f['compra_id']])));
            $r = self::resumen($filas);
            $rechazo = match (true) {
                $calc['firma'] !== $firma => 'El almacén cambió desde la vista previa (ventas, separados o modificaciones). Vuelva a generar la vista previa.',
                $r['aplica'] === 0 => 'No hay artículos para cambiar con este criterio.',
                $r['bajo_costo'] > 0 && ! $p['bajo_costo'] => $r['bajo_costo'].' artículo(s) quedarían por debajo del costo: confirme expresamente para continuar.',
                default => null,
            };
            if ($rechazo !== null) {
                DB::commit();

                return ['ok' => false, 'mensaje' => $rechazo];
            }
            $porSede = [];
            foreach ($filas as $f) {
                $porSede[$f['negocio']][] = $f;
            }
            ksort($porSede);
            $omitidas = $calc['resumen']['aplica'] - $r['aplica'];
            $criterio = $p['criterio'].($omitidas ? '. Se dejaron por fuera '.$omitidas.' artículo(s)' : '');
            $filtros = $p['filtros'] + (count($porSede) > 1 ? ['lote' => (string) Str::uuid()] : []);
            $ajustes = [];
            foreach ($porSede as $negocio => $deLaSede) {
                $ajustes[] = $this->aplicarEnSede($negocio, $usuario, $p, $filtros, $criterio, $deLaSede);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo aplicar el ajuste; no se cambió ningún precio.'];
        }
        $sedes = count($ajustes);

        return ['ok' => true, 'mensaje' => $sedes > 1 ? 'Ajuste aplicado a '.$r['aplica'].' artículo(s) en '.$sedes.' sedes.'
            : 'Ajuste #'.$ajustes[0].' aplicado a '.$r['aplica'].' artículo(s).', 'ajuste_id' => $ajustes[0], 'articulos' => $r['aplica']]
            + ($sedes > 1 ? ['sedes' => $sedes] : []);
    }

    /**
     * Escribe el ajuste de una sede y devuelve su número.
     *
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $filtros
     * @param  list<array<string, mixed>>  $filas
     */
    private function aplicarEnSede(int $negocio, mixed $usuario, array $p, array $filtros, string $criterio, array $filas): int
    {
        $this->sedeEnEventos($negocio);
        $r = self::resumen($filas);
        $ajuste = (int) DB::selectOne('INSERT INTO dipei.ajuste_precio (fk_usuario, fk_negocio, ajuste_modo, ajuste_valor, ajuste_redondeo,
                ajuste_minimo, ajuste_bajo_costo, ajuste_filtros, ajuste_criterio, ajuste_articulos, ajuste_total_antes, ajuste_total_despues)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING ajuste_id', [
            $usuario ? (int) $usuario : null, $negocio, $p['modo'], $p['valor'], $p['redondeo'],
            $p['minimo'] ? 't' : 'f', $r['bajo_costo'] > 0 ? 't' : 'f', json_encode($filtros), mb_substr($criterio, 0, 500),
            $r['aplica'], $r['total_antes'], $r['total_despues'],
        ])->ajuste_id;
        // Por tandas: una sola sentencia para cientos de artículos (Eventos sigue anotando cada uno)
        foreach (array_chunk($filas, 500) as $tanda) {
            DB::update('UPDATE dipei.compra c SET compra_valsal = x.valor FROM jsonb_to_recordset(?::jsonb) AS x(id integer, valor numeric) WHERE c.compra_id = x.id',
                [json_encode(array_map(fn (array $f): array => ['id' => $f['compra_id'], 'valor' => $f['nuevo']], $tanda))]);
            if ($p['minimo']) {
                DB::update('UPDATE dipei.deco d SET deco_valor_min_admin = x.admin, deco_valminven = x.minven
                    FROM jsonb_to_recordset(?::jsonb) AS x(deco_id integer, admin numeric, minven numeric) WHERE d.deco_id = x.deco_id',
                    [json_encode(array_merge(...array_column($tanda, 'decos_nuevos')))]);
            }
            DB::insert('INSERT INTO dipei.ajuste_precio_detalle (fk_ajuste, fk_compra, valsal_antes, valsal_despues, decos_antes, decos_despues)
                SELECT ?::integer, x.compra, x.antes, x.despues, x.decos_antes, x.decos_despues
                FROM jsonb_to_recordset(?::jsonb) AS x(compra integer, antes numeric, despues numeric, decos_antes jsonb, decos_despues jsonb)',
                [$ajuste, json_encode(array_map(fn (array $f): array => ['compra' => $f['compra_id'], 'antes' => $f['actual'], 'despues' => $f['nuevo'],
                    'decos_antes' => $f['decos'], 'decos_despues' => $p['minimo'] ? $f['decos_nuevos'] : $f['decos']], $tanda))]);
        }

        return $ajuste;
    }

    /** Lo que se escriba en esta transacción queda en Eventos como de esa sede, no como de la sede de la sesión. */
    private function sedeEnEventos(int $negocio): void
    {
        DB::select("SELECT set_config('diamond.negocio_id', ?, true)", [(string) $negocio]);
    }

    /**
     * Últimos ajustes de las sedes: los que se aplicaron juntos salen en una sola fila, con sus sedes, los totales
     * sumados, quién aplicó y quién reversó. 'reversables' = cuántos son todavía el último ajuste de su sede.
     *
     * @param  list<int>  $negocios
     * @return list<stdClass>
     */
    public function historial(array $negocios, int $limite = 30): array
    {
        $en = self::marcas($negocios);

        return ConsultaCi::filas("SELECT min(a.ajuste_id) AS ajuste_id, a.ajuste_filtros ->> 'lote' AS lote, min(a.ajuste_fecha) AS ajuste_fecha, max(u.usuario_usuario) AS usuario,
				(array_agg(a.ajuste_criterio ORDER BY a.ajuste_id))[1] AS ajuste_criterio, bool_or(a.ajuste_bajo_costo) AS ajuste_bajo_costo,
				sum(a.ajuste_articulos) AS ajuste_articulos, sum(a.ajuste_total_antes) AS ajuste_total_antes, sum(a.ajuste_total_despues) AS ajuste_total_despues,
				count(*) AS cuantas, string_agg(btrim(n.negocio_globus), ', ' ORDER BY n.negocio_index, n.negocio_id) AS sedes,
				count(*) FILTER (WHERE a.ajuste_estado = 'REVERSADO') AS reversados, max(a.ajuste_reversa_fecha) AS ajuste_reversa_fecha,
				max(ur.usuario_usuario) AS usuario_reversa, sum(a.ajuste_reversa_omitidos) AS ajuste_reversa_omitidos,
				count(*) FILTER (WHERE a.ajuste_id = ult.id) AS reversables
			FROM dipei.ajuste_precio a
			JOIN dipei.negocio n ON n.negocio_id = a.fk_negocio
			LEFT JOIN (SELECT fk_negocio, max(ajuste_id) AS id FROM dipei.ajuste_precio WHERE ajuste_estado = 'APLICADO' GROUP BY fk_negocio) ult ON ult.fk_negocio = a.fk_negocio
			LEFT JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
			LEFT JOIN dipei.usuario ur ON ur.usuario_id = a.fk_usuario_reversa
			WHERE a.fk_negocio IN ({$en}) GROUP BY COALESCE(a.ajuste_filtros ->> 'lote', a.ajuste_id::text), a.ajuste_filtros ->> 'lote'
			ORDER BY 1 DESC LIMIT ?", [...$negocios, $limite]);
    }

    /**
     * Reversa un ajuste, que debe ser el último aplicado de su sede. Si se aplicó junto con otras sedes, reversa el de
     * todas; la sede que ya tiene un ajuste posterior se deja como está y se dice cuál es. Cada compra vuelve al precio
     * y a los mínimos de antes solo si sigue PARA VENTA y conserva los valores que dejó el ajuste; si no, se omite.
     *
     * @param  list<int>  $negocios  sedes en las que el usuario puede cambiar precios
     * @return array<string, mixed> ok, mensaje y, si se reversó, revertidos y omitidos
     */
    public function reversar(array $negocios, mixed $usuario, int $ajusteId): array
    {
        $revertidos = $omitidos = 0;
        $hechos = $quedan = [];
        DB::beginTransaction();
        try {
            $en = self::marcas($negocios);
            // Un ajuste a la vez por sede: el orden fijo evita que dos personas se bloqueen entre sí
            $ajustes = ConsultaCi::filas("SELECT a.*, btrim(n.negocio_globus) AS sede,
					a.fk_negocio IN ({$en}) AND a.ajuste_id = (SELECT max(b.ajuste_id) FROM dipei.ajuste_precio b WHERE b.fk_negocio = a.fk_negocio AND b.ajuste_estado = 'APLICADO') AS ultimo
				FROM dipei.ajuste_precio a JOIN dipei.negocio n ON n.negocio_id = a.fk_negocio
				WHERE a.ajuste_estado = 'APLICADO' AND (a.ajuste_id = ? OR a.ajuste_filtros ->> 'lote' = (SELECT o.ajuste_filtros ->> 'lote' FROM dipei.ajuste_precio o WHERE o.ajuste_id = ?))
				ORDER BY a.fk_negocio FOR UPDATE OF a", [...$negocios, $ajusteId, $ajusteId]);
            foreach ($ajustes as $ajuste) {
                if ($ajuste->ultimo !== 't') {
                    $quedan[] = $ajuste->sede;

                    continue;
                }
                $this->sedeEnEventos((int) $ajuste->fk_negocio);
                [$si, $no] = $this->reversarEnSede($ajuste, $usuario);
                $revertidos += $si;
                $omitidos += $no;
                $hechos[] = $ajuste;
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo reversar; no se cambió nada.'];
        }
        if ($hechos === []) {
            return ['ok' => false, 'mensaje' => 'Solo se puede reversar el último ajuste aplicado.'];
        }

        return ['ok' => true, 'revertidos' => $revertidos, 'omitidos' => $omitidos,
            'mensaje' => (count($ajustes) > 1 ? 'Ajuste reversado en '.count($hechos).' sede(s): ' : 'Ajuste #'.$hechos[0]->ajuste_id.' reversado: ')
                .$revertidos.' artículo(s) volvieron al precio anterior'
                .($omitidos ? '; '.$omitidos.' se omitieron porque ya no están para venta o cambiaron después.' : '.')
                .($quedan ? ' No se reversó en '.implode(', ', $quedan).': tiene un ajuste posterior o no admite cambios.' : '')];
    }

    /** @return array{int, int} artículos que volvieron al precio anterior y artículos omitidos */
    private function reversarEnSede(stdClass $ajuste, mixed $usuario): array
    {
        $detalle = ConsultaCi::filas('SELECT ad.*, c.compra_valsal, c.fk_estado_compra, c.compra_estado
			FROM dipei.ajuste_precio_detalle ad JOIN dipei.compra c ON c.compra_id = ad.fk_compra
			WHERE ad.fk_ajuste = ? ORDER BY ad.fk_compra FOR UPDATE OF c', [(int) $ajuste->ajuste_id]);
        $revertidos = $omitidos = 0;
        foreach ($detalle as $d) {
            if ($d->fk_estado_compra != 3 || $d->compra_estado !== 't' || (float) $d->compra_valsal != (float) $d->valsal_despues) {
                $omitidos++;

                continue;
            }
            DB::update('UPDATE dipei.compra SET compra_valsal = ? WHERE compra_id = ?', [$d->valsal_antes, $d->fk_compra]);
            $despues = array_column(json_decode((string) $d->decos_despues, true), null, 'deco_id');
            foreach (json_decode((string) $d->decos_antes, true) as $x) {
                // Solo si el mínimo sigue como lo dejó el ajuste.
                if (isset($despues[(int) $x['deco_id']])) {
                    DB::update('UPDATE dipei.deco SET deco_valor_min_admin = ?, deco_valminven = ?
						WHERE deco_id = ? AND deco_valor_min_admin IS NOT DISTINCT FROM ?::numeric AND deco_valminven IS NOT DISTINCT FROM ?::numeric',
                        [$x['admin'], $x['minven'], (int) $x['deco_id'], $despues[(int) $x['deco_id']]['admin'], $despues[(int) $x['deco_id']]['minven']]);
                }
            }
            $revertidos++;
        }
        DB::update("UPDATE dipei.ajuste_precio SET ajuste_estado = 'REVERSADO', ajuste_reversa_fecha = now(),
			fk_usuario_reversa = ?, ajuste_reversa_omitidos = ? WHERE ajuste_id = ?",
            [$usuario ? (int) $usuario : null, $omitidos, (int) $ajuste->ajuste_id]);

        return [$revertidos, $omitidos];
    }
}
