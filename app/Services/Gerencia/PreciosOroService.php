<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Precios del oro por pureza (Contrato / Compra directa), dólar del día, historial de cambios y pureza de cada subgrupo
 * (Gerencia › Avalúo de Joyas). Mismo SQL que la parte de lectura de gerencia/M_PreciosOro (Proyectodiamantes 3.9.0).
 * También guarda precios (con historial) y la pureza de cada subgrupo, como gerencia/M_PreciosOro.
 *
 * Igual que el original, vigentes() y dolar() crean en 0 las filas que falten del negocio (INSERT ... ON CONFLICT
 * DO NOTHING): no cambian precios existentes, solo dejan la fila "sin valor" de un negocio o una pureza nuevos.
 */
class PreciosOroService
{
    /**
     * Purezas activas con su precio vigente en el negocio y los subgrupos asignados.
     *
     * @return array<int, stdClass>
     */
    public function vigentes(int $negocio): array
    {
        DB::insert('INSERT INTO dipei.oro_precio (fk_negocio, fk_pureza)
			SELECT ?, pureza_id FROM dipei.oro_pureza WHERE pureza_estado ON CONFLICT DO NOTHING', [$negocio]);

        return ConsultaCi::filas("SELECT p.pureza_id, p.pureza_codigo, p.pureza_nombre, p.pureza_clase, p.pureza_ley,
				op.valor_contrato, op.valor_compra, to_char(op.actualizado, 'YYYY-MM-DD HH24:MI') AS actualizado,
				u.usuario_usuario AS usuario,
				(SELECT string_agg(btrim(s.subgrupo_nombre), ', ' ORDER BY s.subgrupo_nombre)
				   FROM dipei.oro_pureza_subgrupo x JOIN dipei.subgrupo s ON s.subgrupo_id = x.fk_subgrupo
				  WHERE x.fk_pureza = p.pureza_id) AS subgrupos
			FROM dipei.oro_pureza p
			JOIN dipei.oro_precio op ON op.fk_pureza = p.pureza_id AND op.fk_negocio = ?
			LEFT JOIN dipei.usuario u ON u.usuario_id = op.fk_usuario
			WHERE p.pureza_estado
			ORDER BY p.pureza_orden, p.pureza_id", [$negocio]);
    }

    /** Dólar del día del negocio: {valor, actualizado, usuario} (valor 0 = sin registrar). */
    public function dolar(int $negocio): ?stdClass
    {
        DB::insert('INSERT INTO dipei.oro_dolar (fk_negocio) VALUES (?) ON CONFLICT DO NOTHING', [$negocio]);

        return ConsultaCi::fila("SELECT d.valor, to_char(d.actualizado, 'YYYY-MM-DD HH24:MI') AS actualizado, u.usuario_usuario AS usuario
			FROM dipei.oro_dolar d LEFT JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario
			WHERE d.fk_negocio = ?", [$negocio]);
    }

    /**
     * Referencia histórica: mediana del valor por gramo pagado en los 180 días anteriores a $fecha, por pureza, en
     * contratos (tipos 1 y 3) y compras directas propias (2 y 5, sin rematados).
     *
     * @return array<int|string, array{contrato: ?float, compra: ?float, n_contrato: int, n_compra: int}>
     */
    public function referencias(int $negocio, string $fecha): array
    {
        $filas = ConsultaCi::filas("SELECT ps.fk_pureza,
				CASE WHEN c.fk_tipo_compra IN (1, 3) THEN 'contrato' ELSE 'compra' END AS columna,
				count(*) AS n,
				round(percentile_cont(0.5) WITHIN GROUP (ORDER BY d.deco_valor / COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso))::numeric, -2) AS mediana
			FROM dipei.compra c
			JOIN dipei.deco d ON d.fk_compra = c.compra_id
			JOIN dipei.oro_pureza_subgrupo ps ON ps.fk_subgrupo = d.fk_subgrupo
			WHERE c.fk_negocio = ? AND c.compra_estado AND c.compra_fechaco BETWEEN ?::date - 180 AND ?::date
			  AND (c.fk_tipo_compra IN (1, 3) OR (c.fk_tipo_compra IN (2, 5) AND c.fk_compra_origen IS NULL))
			  AND COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso) > 0
			GROUP BY 1, 2", [$negocio, $fecha, $fecha]);
        $r = [];
        foreach ($filas as $f) {
            if (! isset($r[$f->fk_pureza])) {
                $r[$f->fk_pureza] = ['contrato' => null, 'compra' => null, 'n_contrato' => 0, 'n_compra' => 0];
            }
            $r[$f->fk_pureza][$f->columna] = (float) $f->mediana;
            $r[$f->fk_pureza]['n_'.$f->columna] = (int) $f->n;
        }

        return $r;
    }

    /**
     * Últimos $limite cambios de precios del negocio (más reciente primero).
     *
     * @return array<int, stdClass>
     */
    public function historial(int $negocio, int $limite = 200): array
    {
        return ConsultaCi::filas("SELECT to_char(h.fecha, 'YYYY-MM-DD HH24:MI') AS fecha, COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario,
				COALESCE(p.pureza_nombre, 'Dólar') AS concepto, h.campo, h.valor_antes, h.valor_despues, h.observacion
			FROM dipei.oro_precio_historial h
			LEFT JOIN dipei.usuario u ON u.usuario_id = h.fk_usuario
			LEFT JOIN dipei.oro_pureza p ON p.pureza_id = h.fk_pureza
			WHERE h.fk_negocio = ?
			ORDER BY h.fecha DESC, h.historial_id DESC LIMIT ?", [$negocio, $limite]);
    }

    /**
     * Subgrupos de los grupos de joyería (oro) con la pureza asignada (o null).
     *
     * @return array<int, stdClass>
     */
    public function subgruposJoyeria(): array
    {
        return ConsultaCi::filas('SELECT s.subgrupo_id, btrim(s.subgrupo_nombre) AS subgrupo_nombre, x.fk_pureza, s.subgrupo_estado
			FROM dipei.subgrupo s
			JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo AND g.oro
			LEFT JOIN dipei.oro_pureza_subgrupo x ON x.fk_subgrupo = s.subgrupo_id
			ORDER BY btrim(s.subgrupo_nombre)');
    }

    /**
     * Subgrupo => código de pureza (para la sugerencia en compras y Precios Almacén).
     *
     * @return array<int, string>
     */
    public function mapaSubgrupos(): array
    {
        $r = [];
        foreach (ConsultaCi::filas('SELECT x.fk_subgrupo, p.pureza_codigo FROM dipei.oro_pureza_subgrupo x
				JOIN dipei.oro_pureza p ON p.pureza_id = x.fk_pureza AND p.pureza_estado') as $f) {
            $r[(int) $f->fk_subgrupo] = $f->pureza_codigo;
        }

        return $r;
    }

    /**
     * Guarda los precios por gramo (pureza => [contrato, compra]) y el dólar del día en una transacción; cada valor
     * que cambia queda en oro_precio_historial con la observación.
     *
     * @param  array<int, array{contrato?: float, compra?: float}>  $precios
     * @return array{ok: bool, cambios: int, mensaje: string}
     */
    public function guardar(int $negocio, int $usuario, array $precios, ?float $dolar, ?string $observacion): array
    {
        $cambios = 0;
        $this->vigentes($negocio);
        $this->dolar($negocio);
        DB::transaction(function () use ($negocio, $usuario, $precios, $dolar, $observacion, &$cambios): void {
            foreach ($precios as $id => $v) {
                $actual = ConsultaCi::fila('SELECT valor_contrato, valor_compra FROM dipei.oro_precio WHERE fk_negocio = ? AND fk_pureza = ? FOR UPDATE',
                    [$negocio, (int) $id]);
                if (! $actual) {
                    continue;
                }
                foreach (['contrato' => 'CONTRATO', 'compra' => 'COMPRA'] as $campo => $nombre) {
                    if (! isset($v[$campo]) || round((float) $actual->{'valor_'.$campo}, 2) == round((float) $v[$campo], 2)) {
                        continue;
                    }
                    // sql-seguro: $campo sale de una lista fija (contrato|compra)
                    DB::update('UPDATE dipei.oro_precio SET valor_'.$campo.' = ?, actualizado = now(), fk_usuario = ? WHERE fk_negocio = ? AND fk_pureza = ?',
                        [$v[$campo], $usuario, $negocio, (int) $id]);
                    DB::insert('INSERT INTO dipei.oro_precio_historial (fk_negocio, fk_usuario, fk_pureza, campo, valor_antes, valor_despues, observacion)
					VALUES (?, ?, ?, ?, ?, ?, ?)', [$negocio, $usuario, (int) $id, $nombre, $actual->{'valor_'.$campo}, $v[$campo], $observacion]);
                    $cambios++;
                }
            }
            if ($dolar !== null) {
                $actual = ConsultaCi::fila('SELECT valor FROM dipei.oro_dolar WHERE fk_negocio = ? FOR UPDATE', [$negocio]);
                if (round((float) $actual?->valor, 2) != round($dolar, 2)) {
                    DB::update('UPDATE dipei.oro_dolar SET valor = ?, actualizado = now(), fk_usuario = ? WHERE fk_negocio = ?', [$dolar, $usuario, $negocio]);
                    DB::insert("INSERT INTO dipei.oro_precio_historial (fk_negocio, fk_usuario, campo, valor_antes, valor_despues, observacion)
					VALUES (?, ?, 'DOLAR', ?, ?, ?)", [$negocio, $usuario, $actual?->valor, $dolar, $observacion]);
                    $cambios++;
                }
            }
        });

        return ['ok' => true, 'cambios' => $cambios,
            'mensaje' => $cambios ? 'Precios guardados ('.$cambios.' cambio'.($cambios > 1 ? 's' : '').').' : 'No hubo cambios.'];
    }

    /**
     * Pureza de un subgrupo de joyería (0 = sin pureza: se borra la asignación).
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function asignarSubgrupo(int $subgrupo, int $pureza): array
    {
        $s = ConsultaCi::fila('SELECT s.subgrupo_id FROM dipei.subgrupo s JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo AND g.oro WHERE s.subgrupo_id = ?', [$subgrupo]);
        if (! $s) {
            return ['ok' => false, 'mensaje' => 'El subgrupo no existe o no es de joyería.'];
        }
        if ($pureza === 0) {
            DB::delete('DELETE FROM dipei.oro_pureza_subgrupo WHERE fk_subgrupo = ?', [$subgrupo]);

            return ['ok' => true, 'mensaje' => 'El subgrupo quedó sin pureza (no se sugiere valor).'];
        }
        if (! ConsultaCi::fila('SELECT 1 FROM dipei.oro_pureza WHERE pureza_id = ? AND pureza_estado', [$pureza])) {
            return ['ok' => false, 'mensaje' => 'La pureza no existe.'];
        }
        DB::insert('INSERT INTO dipei.oro_pureza_subgrupo (fk_subgrupo, fk_pureza) VALUES (?, ?)
			ON CONFLICT (fk_subgrupo) DO UPDATE SET fk_pureza = EXCLUDED.fk_pureza', [$subgrupo, $pureza]);

        return ['ok' => true, 'mensaje' => 'Pureza del subgrupo guardada.'];
    }
}
