<?php

namespace App\Services\Almacen;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * M_PreciosAlmacen de Proyectodiamantes 3.9.0, con el mismo SQL y los mismos cálculos: precios de venta del
 * almacén propio (compras directas tipo 2 y 5, incluido lo rematado, activas y en estado 3 PARA VENTA; nunca
 * contratos). Cambia compra.compra_valsal y, si se pide, los mínimos deco.deco_valor_min_admin y
 * deco.deco_valminven; deja historial en dipei.ajuste_precio y ajuste_precio_detalle y permite reversar el
 * último ajuste. Costo = compra.compra_valorico. Peso = suma de deco_peso_oro o, si no hay, de deco_peso.
 */
class PreciosAlmacenService
{
    /** Valores de redondeo permitidos (múltiplo al que se redondea el precio nuevo). */
    public const REDONDEOS = [1, 100, 500, 1000];

    /** Tipos de compra del almacén propio. */
    public const TIPOS = [2 => 'Compra directa', 5 => 'Compra directa mayor'];

    /**
     * Opciones de los filtros: grupos, subgrupos y kilatajes (sacados del nombre del subgrupo, p. ej. "ORO 18K
     * NAL") con artículos en el almacén del negocio.
     *
     * @return array{grupos: array<int|string, string>, subgrupos: list<stdClass>, kilatajes: list<int>}
     */
    public function opcionesFiltro(mixed $negocio): array
    {
        $sub = ConsultaCi::filas('SELECT sg.subgrupo_id, sg.subgrupo_nombre, g.grupo_id, g.grupo_nombre, count(DISTINCT c.compra_id) AS cantidad
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado
			JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
			LEFT JOIN dipei.grupo g ON g.grupo_id = sg.fk_grupo
			WHERE c.fk_negocio = ? AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)
			GROUP BY sg.subgrupo_id, sg.subgrupo_nombre, g.grupo_id, g.grupo_nombre
			ORDER BY g.grupo_nombre, sg.subgrupo_nombre', [(int) $negocio]);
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
     * SELECT ... FOR UPDATE de las compras y sus artículos (dentro de la transacción de aplicar).
     *
     * @param  array{tipo: int, origen: string, grupo: int, subgrupo: int, kilataje: int, desde: string, hasta: string}  $f
     * @return list<stdClass>
     */
    public function articulos(mixed $negocio, array $f, bool $bloquear = false): array
    {
        $where = ['c.fk_negocio = ?', 'c.compra_estado', 'c.fk_estado_compra = 3', 'c.fk_tipo_compra IN (2, 5)'];
        $p = [(int) $negocio];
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
        if (! empty($f['subgrupo'])) {
            $cond[] = 'x.fk_subgrupo = ?';
            $p[] = (int) $f['subgrupo'];
        }
        if (! empty($f['grupo'])) {
            $cond[] = 'xs.fk_grupo = ?';
            $p[] = (int) $f['grupo'];
        }
        if (! empty($f['kilataje'])) {
            $cond[] = 'xs.subgrupo_nombre ~* ?';
            $p[] = '(^|[^0-9])'.(int) $f['kilataje'].'\s*K([^A-Z]|$)';
        }
        if ($cond) {
            $where[] = 'EXISTS (SELECT 1 FROM dipei.deco x LEFT JOIN dipei.subgrupo xs ON xs.subgrupo_id = x.fk_subgrupo
				WHERE x.fk_compra = c.compra_id AND x.deco_estado AND '.implode(' AND ', $cond).')';
        }
        if ($bloquear) {
            // Condiciones fijas armadas arriba; todos los valores van con ?.
            DB::select('SELECT c.compra_id FROM dipei.compra c JOIN dipei.deco d ON d.fk_compra = c.compra_id WHERE '.implode(' AND ', $where).' FOR UPDATE', $p);
        }

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.compra_fechaco, c.compra_valorico, c.compra_valsal,
				(c.fk_compra_origen IS NOT NULL) AS rematado,
				string_agg(d.deco_descrip, ' / ' ORDER BY d.deco_conse) AS descripcion,
				string_agg(DISTINCT btrim(sg.subgrupo_nombre), ', ') AS subgrupo,
				COALESCE(NULLIF(sum(COALESCE(d.deco_peso_oro, 0)), 0), sum(COALESCE(d.deco_peso, 0))) AS peso,
				(array_agg(d.deco_valor_min_admin ORDER BY d.deco_id))[1] AS minimo,
				json_agg(json_build_object('deco_id', d.deco_id, 'admin', d.deco_valor_min_admin, 'minven', d.deco_valminven) ORDER BY d.deco_id) AS decos
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado
			LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
			WHERE ".implode(' AND ', $where).'
			GROUP BY c.compra_id
			ORDER BY c.compra_compra, c.compra_id', $p);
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
        $res = ['total' => count($articulos), 'aplica' => 0, 'sin_cambio' => 0, 'sin_peso' => 0, 'bajo_minimo' => 0,
            'bajo_costo' => 0, 'total_antes' => 0, 'total_despues' => 0];
        $firma = '';
        $filas = [];
        foreach ($articulos as $a) {
            $actual = (float) $a->compra_valsal;
            $peso = (float) $a->peso;
            $decos = is_string($a->decos) ? json_decode($a->decos, true) : (array) $a->decos;
            $fila = [
                'compra_id' => (int) $a->compra_id, 'numero' => (int) $a->compra_compra, 'tipo' => (int) $a->fk_tipo_compra,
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
                $res['bajo_costo'] += $fila['bajo_costo'] ? 1 : 0;
                $res['total_antes'] += $actual;
                $res['total_despues'] += $fila['nuevo'];
                $firma .= $fila['compra_id'].':'.$fila['nuevo'].':'.json_encode($fila['decos_nuevos']).';';
            }
            $res[$fila['estado']]++;
            $filas[] = $fila;
        }

        return ['filas' => $filas, 'resumen' => $res, 'firma' => md5($firma)];
    }

    /**
     * Aplica el ajuste en una transacción: bloquea las compras, recalcula con los mismos filtros, exige que el
     * resultado sea el de la vista previa ($firma) y escribe compra, deco, ajuste_precio y ajuste_precio_detalle.
     *
     * @param  array{modo: string, valor: float, redondeo: int, minimo: bool, filtros: array<string, int|string>, criterio: string, bajo_costo: bool}  $p
     * @return array<string, mixed> ok, mensaje y, si se aplicó, ajuste_id y articulos
     */
    public function aplicar(mixed $negocio, mixed $usuario, array $p, string $firma): array
    {
        DB::beginTransaction();
        try {
            $calc = $this->calcular($this->articulos($negocio, $p['filtros'], true), $p['modo'], $p['valor'], $p['redondeo'], $p['minimo']);
            $r = $calc['resumen'];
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
            $ajuste = (int) DB::selectOne('INSERT INTO dipei.ajuste_precio (fk_usuario, fk_negocio, ajuste_modo, ajuste_valor, ajuste_redondeo,
                    ajuste_minimo, ajuste_bajo_costo, ajuste_filtros, ajuste_criterio, ajuste_articulos, ajuste_total_antes, ajuste_total_despues)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING ajuste_id', [
                $usuario ? (int) $usuario : null, (int) $negocio, $p['modo'], $p['valor'], $p['redondeo'],
                $p['minimo'] ? 't' : 'f', $r['bajo_costo'] > 0 ? 't' : 'f', json_encode($p['filtros']), mb_substr($p['criterio'], 0, 500),
                $r['aplica'], $r['total_antes'], $r['total_despues'],
            ])->ajuste_id;
            foreach ($calc['filas'] as $f) {
                if ($f['estado'] !== 'aplica') {
                    continue;
                }
                DB::update('UPDATE dipei.compra SET compra_valsal = ? WHERE compra_id = ?', [$f['nuevo'], $f['compra_id']]);
                if ($p['minimo']) {
                    foreach ($f['decos_nuevos'] as $d) {
                        DB::update('UPDATE dipei.deco SET deco_valor_min_admin = ?, deco_valminven = ? WHERE deco_id = ?',
                            [$d['admin'], $d['minven'], $d['deco_id']]);
                    }
                }
                DB::insert('INSERT INTO dipei.ajuste_precio_detalle (fk_ajuste, fk_compra, valsal_antes, valsal_despues, decos_antes, decos_despues)
                    VALUES (?, ?, ?, ?, ?, ?)', [$ajuste, $f['compra_id'], $f['actual'], $f['nuevo'],
                    json_encode($f['decos']), json_encode($p['minimo'] ? $f['decos_nuevos'] : $f['decos'])]);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo aplicar el ajuste; no se cambió ningún precio.'];
        }

        return ['ok' => true, 'mensaje' => 'Ajuste #'.$ajuste.' aplicado a '.$r['aplica'].' artículo(s).', 'ajuste_id' => $ajuste, 'articulos' => $r['aplica']];
    }

    /**
     * Últimos ajustes del negocio, con el usuario que aplicó y el que reversó.
     *
     * @return list<stdClass>
     */
    public function historial(mixed $negocio, int $limite = 30): array
    {
        return ConsultaCi::filas('SELECT a.*, u.usuario_usuario AS usuario, ur.usuario_usuario AS usuario_reversa
			FROM dipei.ajuste_precio a
			LEFT JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
			LEFT JOIN dipei.usuario ur ON ur.usuario_id = a.fk_usuario_reversa
			WHERE a.fk_negocio = ? ORDER BY a.ajuste_id DESC LIMIT ?', [(int) $negocio, $limite]);
    }

    /** Último ajuste APLICADO del negocio (el único que se puede reversar) o null. */
    public function ultimoAplicado(mixed $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT * FROM dipei.ajuste_precio WHERE fk_negocio = ? AND ajuste_estado = 'APLICADO'
			ORDER BY ajuste_id DESC LIMIT 1", [(int) $negocio]);
    }

    /**
     * Reversa el último ajuste aplicado del negocio ($ajusteId debe ser ese). Cada compra vuelve al precio y a
     * los mínimos de antes solo si sigue PARA VENTA y conserva los valores que dejó el ajuste; si no, se omite.
     *
     * @return array<string, mixed> ok, mensaje y, si se reversó, revertidos y omitidos
     */
    public function reversar(mixed $negocio, mixed $usuario, int $ajusteId): array
    {
        DB::beginTransaction();
        try {
            $ajuste = ConsultaCi::fila("SELECT * FROM dipei.ajuste_precio WHERE fk_negocio = ? AND ajuste_estado = 'APLICADO'
				ORDER BY ajuste_id DESC LIMIT 1 FOR UPDATE", [(int) $negocio]);
            if (! $ajuste || (int) $ajuste->ajuste_id !== $ajusteId) {
                DB::commit();

                return ['ok' => false, 'mensaje' => 'Solo se puede reversar el último ajuste aplicado.'];
            }
            $detalle = ConsultaCi::filas('SELECT ad.*, c.compra_valsal, c.fk_estado_compra, c.compra_estado
				FROM dipei.ajuste_precio_detalle ad JOIN dipei.compra c ON c.compra_id = ad.fk_compra
				WHERE ad.fk_ajuste = ? ORDER BY ad.fk_compra FOR UPDATE OF c', [(int) $ajuste->ajuste_id]);
            $revertidos = 0;
            $omitidos = 0;
            foreach ($detalle as $d) {
                if ($d->fk_estado_compra != 3 || $d->compra_estado !== 't' || (float) $d->compra_valsal != (float) $d->valsal_despues) {
                    $omitidos++;

                    continue;
                }
                DB::update('UPDATE dipei.compra SET compra_valsal = ? WHERE compra_id = ?', [$d->valsal_antes, $d->fk_compra]);
                $despues = [];
                foreach (json_decode((string) $d->decos_despues, true) as $x) {
                    $despues[(int) $x['deco_id']] = $x;
                }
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
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo reversar; no se cambió nada.'];
        }

        return ['ok' => true, 'revertidos' => $revertidos, 'omitidos' => $omitidos,
            'mensaje' => 'Ajuste #'.$ajuste->ajuste_id.' reversado: '.$revertidos.' artículo(s) volvieron al precio anterior'
                .($omitidos ? '; '.$omitidos.' se omitieron porque ya no están para venta o cambiaron después.' : '.')];
    }
}
