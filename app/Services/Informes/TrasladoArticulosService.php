<?php

namespace App\Services\Informes;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-007 (R-018) · Traslado de artículos de compra directa entre sedes, con entrega y recibido. Las reglas viven en la
 * base (dipei.fn_articulos_*): aquí solo se consulta y se llaman. No mueve dinero ni cambia la compra.
 * Ficha: docs/modulos/8-traslados-y-faltantes.md.
 */
class TrasladoArticulosService
{
    public const PERMISO = 157;

    /** Máximo de artículos que se listan para entregar. */
    public const LIMITE = 500;

    private const DESCRIPCION = "(SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado)";

    public function __construct(private UbicacionArticulo $ubicacion) {}

    public function disponible(): bool
    {
        return $this->ubicacion->disponible();
    }

    /** R-076: apagado (como nace), cada sede vende solo lo suyo; únicamente se termina o se devuelve lo que ya estaba trasladado. */
    public function activo(): bool
    {
        return DB::table('dipei.menu')->where('menu_id', self::PERMISO)->where('menu_estado', true)->exists();
    }

    /** @return array{llegan: int, salen: int, novedad: int, aqui: int} artículos */
    public function resumen(int $negocio): array
    {
        $f = ConsultaCi::fila('SELECT count(*) FILTER (WHERE f.sede IS NULL AND f.fk_negocio_recibe = n.id) AS llegan, count(*) FILTER (WHERE f.sede IS NULL AND f.fk_negocio_entrega = n.id) AS salen,
                count(*) FILTER (WHERE f.sede IS NULL AND d.novedad IS NOT NULL AND n.id IN (f.fk_negocio_recibe, f.fk_negocio_entrega)) AS novedad,
                count(*) FILTER (WHERE f.sede = n.id AND c.fk_estado_compra IN (3, 5)) AS aqui
            FROM (SELECT ?::integer AS id) n CROSS JOIN dipei.articulo_fuera f JOIN dipei.articulo_traslado_detalle d ON d.detalle_id = f.detalle_id JOIN dipei.compra c ON c.compra_id = f.fk_compra', [$negocio]);

        return ['llegan' => (int) $f?->llegan, 'salen' => (int) $f?->salen, 'novedad' => (int) $f?->novedad, 'aqui' => (int) $f?->aqui];
    }

    /**
     * Sedes que pueden recibir: activas, que operan y distintas de la propia.
     *
     * @return list<stdClass> id, sede
     */
    public function sedes(int $negocio): array
    {
        return ConsultaCi::filas("SELECT n.negocio_id AS id, dipei.fn_sede_nombre(n.negocio_id) AS sede FROM dipei.negocio n
            WHERE n.negocio_estado AND n.negocio_id <> ? AND COALESCE((to_jsonb(n) ->> 'negocio_solo_consulta')::boolean, false) = false ORDER BY 2", [$negocio]);
    }

    /**
     * Artículos para la venta que están hoy en la sede.
     *
     * @return list<stdClass> compra_id, numero, tipo, descripcion, peso, precio, sede_compra (si es de otra)
     */
    public function paraEntregar(int $negocio): array
    {
        return ConsultaCi::filas('SELECT c.compra_id, c.compra_compra AS numero, tc.descripcion_compra AS tipo, '.self::DESCRIPCION.' AS descripcion, c.compra_valsal AS precio,
                (SELECT sum(COALESCE(NULLIF(d.deco_peso_oro, 0), d.deco_peso, 0)) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS peso,
                CASE WHEN c.fk_negocio <> ? THEN dipei.fn_sede_nombre(c.fk_negocio) END AS sede_compra
            FROM dipei.compra c JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
            WHERE '.UbicacionArticulo::enSede('c', $negocio).' AND c.compra_estado AND c.fk_estado_compra = 3 AND c.fk_tipo_compra IN (2, 5)
            ORDER BY c.compra_compra DESC LIMIT '.(self::LIMITE + 1), [$negocio]);
    }

    /**
     * Traslados de la sede, el más nuevo primero, con sus artículos.
     *
     * @param  'recibir'|'camino'|'historial'  $cuales  por recibir aquí, en camino (ida y vuelta) o los últimos 100
     * @return list<stdClass> id, entrega_id, entrega, recibe_id, recibe, mensajero, observacion, usuario, fecha, articulos: list<stdClass>
     */
    public function traslados(int $negocio, string $cuales, ?int $id = null): array
    {
        $enCamino = "EXISTS (SELECT 1 FROM dipei.articulo_traslado_detalle d WHERE d.fk_traslado = t.traslado_id AND d.estado = 'TRANSITO')";
        $filtro = match ($cuales) {
            'recibir' => ' AND t.fk_negocio_recibe = '.$negocio.' AND '.$enCamino,
            'camino' => ' AND '.$enCamino,
            default => '',
        };
        $traslados = ConsultaCi::filas("SELECT t.traslado_id AS id, t.fk_negocio_entrega AS entrega_id, dipei.fn_sede_nombre(t.fk_negocio_entrega) AS entrega, t.fk_negocio_recibe AS recibe_id,
                dipei.fn_sede_nombre(t.fk_negocio_recibe) AS recibe, t.mensajero, t.observacion, u.usuario_nombre AS usuario, to_char(t.entregado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS fecha
            FROM dipei.articulo_traslado t JOIN dipei.usuario u ON u.usuario_id = t.fk_usuario_entrega
            WHERE ? IN (t.fk_negocio_entrega, t.fk_negocio_recibe)$filtro".($id === null ? '' : ' AND t.traslado_id = '.$id).' ORDER BY t.traslado_id DESC LIMIT 100', [$negocio]);
        if ($traslados === []) {
            return [];
        }
        $articulos = [];
        foreach (ConsultaCi::filas("SELECT d.fk_traslado, d.fk_compra AS compra_id, d.estado, d.valor_compra, d.novedad, to_char(d.novedad_fecha AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY') AS novedad_fecha, d.nota,
                u.usuario_nombre AS cerro, to_char(d.cerrado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS cerrado, c.compra_compra AS numero, tc.descripcion_compra AS tipo, ec.estado_compra AS hoy, "
                .self::DESCRIPCION.' AS descripcion, CASE WHEN c.fk_negocio <> t.fk_negocio_entrega THEN dipei.fn_sede_nombre(c.fk_negocio) END AS sede_compra
            FROM dipei.articulo_traslado_detalle d JOIN dipei.articulo_traslado t ON t.traslado_id = d.fk_traslado JOIN dipei.compra c ON c.compra_id = d.fk_compra
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            LEFT JOIN dipei.usuario u ON u.usuario_id = d.fk_usuario_cierra
            WHERE d.fk_traslado IN ('.implode(', ', array_map(fn (stdClass $t): int => (int) $t->id, $traslados)).') ORDER BY c.compra_compra') as $a) {
            $articulos[$a->fk_traslado][] = $a;
        }
        foreach ($traslados as $t) {
            $t->articulos = $articulos[$t->id] ?? [];
        }

        return $traslados;
    }

    /**
     * Artículos de otras sedes que están aquí, para la venta o separados.
     *
     * @return list<stdClass> compra_id, numero, tipo_id, estado_id, estado, descripcion, precio, sede, traslado
     */
    public function aqui(int $negocio): array
    {
        return ConsultaCi::filas('SELECT c.compra_id, c.compra_compra AS numero, c.fk_tipo_compra AS tipo_id, c.fk_estado_compra AS estado_id, ec.estado_compra AS estado, '.self::DESCRIPCION.' AS descripcion,
                c.compra_valsal AS precio, dipei.fn_sede_nombre(c.fk_negocio) AS sede, f.fk_traslado AS traslado
            FROM dipei.articulo_fuera f JOIN dipei.compra c ON c.compra_id = f.fk_compra JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            WHERE f.sede = ? AND c.fk_estado_compra IN (3, 5) AND c.compra_estado ORDER BY 8, c.compra_compra', [$negocio]);
    }

    /** @param list<int> $compras */
    public function entregar(array $compras, int $entrega, int $recibe, int $usuario, string $mensajero, string $observacion): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_articulos_entregar(?::integer[], ?, ?, ?, ?, ?) AS id', [self::enteros($compras), $entrega, $recibe, $usuario, $mensajero, $observacion])->id;
    }

    /**
     * @param  list<int>  $compras  los que llegaron
     * @return int cuántos siguen en camino
     */
    public function recibir(int $traslado, int $recibe, int $usuario, array $compras, string $nota): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_articulos_recibir(?, ?, ?, ?::integer[], ?) AS faltan', [$traslado, $recibe, $usuario, self::enteros($compras), $nota])->faltan;
    }

    /** @return int cuántos artículos vuelven a la sede */
    public function anular(int $traslado, int $entrega, int $usuario, string $motivo): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_articulos_anular_entrega(?, ?, ?, ?) AS vuelven', [$traslado, $entrega, $usuario, $motivo])->vuelven;
    }

    /**
     * Avisos del tablero y de la campana.
     *
     * @return list<array{clave: string, texto: string, detalle: string, url: string, icono: string, urgente: bool}>
     */
    public function avisos(int $negocio): array
    {
        if (! $this->disponible()) {
            return [];
        }
        $r = $this->resumen($negocio);
        $avisos = [];
        if ($r['llegan'] > 0) {
            $avisos[] = ['clave' => 'articulos_llegan', 'texto' => self::cuantos($r['llegan']).' en camino a esta sede', 'detalle' => 'Cuando lleguen, revíselos y confirme que los recibió.',
                'url' => base_url('traslado_articulos?ver=recibir'), 'icono' => 'fa-truck', 'urgente' => true];
        }
        if ($r['novedad'] > 0) {
            $avisos[] = ['clave' => 'articulos_novedad', 'texto' => self::cuantos($r['novedad']).' que no llegó en un traslado', 'detalle' => 'Averigüe dónde está con la otra sede y con quien lo llevaba.',
                'url' => base_url('traslado_articulos?ver=camino'), 'icono' => 'fa-triangle-exclamation', 'urgente' => true];
        }

        return $avisos;
    }

    public static function cuantos(int $cantidad): string
    {
        return $cantidad.($cantidad === 1 ? ' artículo' : ' artículos');
    }

    /** @param list<int> $valores */
    private static function enteros(array $valores): string
    {
        return '{'.implode(',', array_map('intval', $valores)).'}';
    }
}
