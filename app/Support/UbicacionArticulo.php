<?php

namespace App\Support;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-007 · En qué sede está hoy un artículo de compra directa. Un traslado no cambia la compra (conserva su sede, su
 * número y su historia): solo anota dónde está (dipei.articulo_fuera). Sin la migración 2026-12_inventario_traslados_faltantes
 * todo responde como antes: el artículo está en la sede de su compra. Ficha: docs/modulos/8-traslados-y-faltantes.md.
 */
#[Scoped]
class UbicacionArticulo
{
    private ?bool $hay = null;

    public function disponible(): bool
    {
        return $this->hay ??= DB::getDriverName() === 'pgsql' && ConsultaCi::fila("SELECT to_regclass('dipei.articulo_fuera') IS NOT NULL AS hay")?->hay === 't';
    }

    /** Condición SQL: la compra $alias está hoy en la sede (suya y sin trasladar, o recibida de otra). */
    public static function enSede(string $alias, mixed $negocio): string
    {
        $negocio = (int) $negocio;

        return app(self::class)->disponible()
            ? "(($alias.fk_negocio = $negocio AND ".self::enCasa($alias).") OR $alias.compra_id IN (SELECT af.fk_compra FROM dipei.articulo_fuera af WHERE af.sede = $negocio))"
            : "$alias.fk_negocio = $negocio";
    }

    /** Condición SQL: la compra $alias no está en otra sede ni en camino. */
    public static function enCasa(string $alias): string
    {
        return app(self::class)->disponible() ? "NOT EXISTS (SELECT 1 FROM dipei.articulo_fuera af WHERE af.fk_compra = $alias.compra_id)" : 'true';
    }

    /** Sede con la que quedó registrada la compra si el artículo está hoy en $negocio; si no, $negocio. */
    public function dueno(mixed $compra, mixed $negocio): int
    {
        $fila = $this->disponible() && is_numeric($compra)
            ? ConsultaCi::fila('SELECT dipei.fn_articulo_dueno(?::integer, ?::integer) AS dueno', [(int) $compra, (int) $negocio]) : null;

        return (int) ($fila?->dueno ?? $negocio);
    }

    /**
     * Artículos de otras sedes, recibidos en $negocio, con ese número.
     *
     * @return list<stdClass> compra_id, dueno_id, sede, descripcion
     */
    public function recibidos(mixed $numero, mixed $negocio, mixed $tipo): array
    {
        if (! $this->disponible() || ! ctype_digit((string) $numero) || strlen((string) $numero) > 9) {
            return [];
        }

        return ConsultaCi::filas("SELECT c.compra_id, c.fk_negocio AS dueno_id, dipei.fn_sede_nombre(c.fk_negocio) AS sede,
                (SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS descripcion
            FROM dipei.articulo_fuera f JOIN dipei.compra c ON c.compra_id = f.fk_compra
            WHERE f.sede = ? AND c.compra_compra = ? AND c.fk_tipo_compra = ? ORDER BY c.compra_id", [(int) $negocio, (int) $numero, (int) $tipo]);
    }

    /** Dónde está el artículo si no está en la sede de su compra, en una frase; null si está en su sede. */
    public function aviso(mixed $compra): ?string
    {
        $f = $this->disponible() ? ConsultaCi::fila('SELECT f.sede, f.fk_traslado, dipei.fn_sede_nombre(f.fk_negocio_recibe) AS nombre, c.fk_estado_compra AS estado
            FROM dipei.articulo_fuera f JOIN dipei.compra c ON c.compra_id = f.fk_compra WHERE f.fk_compra = ?', [(int) $compra]) : null;
        if ($f === null) {
            return null;
        }
        if ($f->estado == 4) {
            return "Este artículo se trasladó a {$f->nombre} (traslado N.º {$f->fk_traslado}) y allá se vendió.";
        }

        return $f->sede === null ? "Este artículo va en camino a {$f->nombre} (traslado N.º {$f->fk_traslado}). Se puede usar cuando esa sede confirme que llegó."
            : "Este artículo está en {$f->nombre} (traslado N.º {$f->fk_traslado}). Para usarlo aquí, esa sede debe devolverlo.";
    }
}
