<?php

namespace App\Services\Informes;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use App\Support\UbicacionArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-008 (R-017) · Artículos que faltaron en el último conteo cerrado de cada sede. Es seguimiento: no cambia el conteo
 * ni el artículo. Ficha: docs/modulos/8-traslados-y-faltantes.md.
 */
class FaltantesInventarioService
{
    public const PERMISO = 158;

    /** Máximo de artículos por pantalla. */
    public const LIMITE = 100;

    /** @var array<string, string> cómo se cierra un faltante */
    public const RESULTADOS = [
        'APARECIO' => 'Apareció: está en la sede',
        'EXPLICADO' => 'Se sabe dónde está',
        'NO_APARECE' => 'No aparece',
    ];

    public function __construct(private UbicacionArticulo $ubicacion, private Configuracion $configuracion) {}

    public function disponible(): bool
    {
        return $this->ubicacion->disponible();
    }

    /**
     * Por sede: último conteo cerrado, contados, pendientes y si ya toca contar otra vez (conteo_inventario_dias; 0 no avisa).
     *
     * @param  list<int>  $negocios
     * @return array<int, stdClass> negocio_id => sede, conteo, fecha, dias, articulos, pendientes, cerrados, toca
     */
    public function resumen(array $negocios): array
    {
        if ($negocios === []) {
            return [];
        }
        $maximo = $this->configuracion->entero('conteo_inventario_dias', 30);
        $sedes = [];
        foreach (ConsultaCi::filas("SELECT n.negocio_id AS id, dipei.fn_sede_nombre(n.negocio_id) AS sede, i.inventario_id AS conteo, to_char(i.inv_fecha_cierre AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY') AS fecha,
                (now() AT TIME ZONE 'America/Bogota')::date - (i.inv_fecha_cierre AT TIME ZONE 'America/Bogota')::date AS dias,
                (SELECT count(*) FROM dipei.inventario_detalle d WHERE d.fk_inventario = i.inventario_id) AS articulos, COALESCE(f.pendientes, 0) AS pendientes, COALESCE(f.cerrados, 0) AS cerrados
            FROM dipei.negocio n
            LEFT JOIN LATERAL (SELECT x.inventario_id, x.inv_fecha_cierre FROM dipei.inventario x WHERE x.fk_negocio = n.negocio_id AND x.inv_estado
                ORDER BY x.inv_fecha_cierre DESC NULLS LAST, x.inventario_id DESC LIMIT 1) i ON true
            LEFT JOIN (SELECT v.fk_negocio, count(*) FILTER (WHERE v.cierre_id IS NULL) AS pendientes, count(v.cierre_id) AS cerrados FROM dipei.inventario_faltante v GROUP BY 1) f ON f.fk_negocio = n.negocio_id
            WHERE n.negocio_id IN (".implode(', ', array_map('intval', $negocios)).') ORDER BY 2') as $s) {
            $s->toca = $maximo > 0 && ($s->conteo === null || ($s->dias !== null && (int) $s->dias > $maximo));
            $sedes[(int) $s->id] = $s;
        }

        return $sedes;
    }

    /**
     * Faltantes del último conteo de la sede, pendientes o cerrados, con su bitácora (también la de conteos anteriores).
     *
     * @return list<stdClass> id, compra_id, numero, tipo, directa, descripcion, valor, estado_conteo, hoy, cambio, cerrado, bitacora: list<stdClass>
     */
    public function lista(int $negocio, bool $cerrados): array
    {
        $filas = ConsultaCi::filas("SELECT v.invdetalle_id AS id, v.fk_compra AS compra_id, c.compra_compra AS numero, tc.descripcion_compra AS tipo, c.fk_tipo_compra IN (2, 5) AS directa,
                COALESCE((SELECT string_agg(btrim(d.deco_descrip), ' + ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado), 'Sin descripción') AS descripcion,
                c.compra_valactual AS valor, ec.estado_compra AS hoy, c.fk_estado_compra <> v.fk_compra_estado AS cambio, v.cierre_id IS NOT NULL AS cerrado
            FROM dipei.inventario_faltante v JOIN dipei.compra c ON c.compra_id = v.fk_compra
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            WHERE v.fk_negocio = ? AND v.cierre_id IS ".($cerrados ? 'NOT NULL' : 'NULL').' ORDER BY c.compra_valactual DESC NULLS LAST, c.compra_compra LIMIT '.self::LIMITE, [$negocio]);
        if ($filas === []) {
            return [];
        }
        $bitacora = [];
        foreach (ConsultaCi::filas("SELECT d.fk_compra, d.fk_inventario AS conteo, s.tipo, s.resultado, s.explica, s.texto, u.usuario_nombre AS usuario, to_char(s.fecha AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH24:MI') AS fecha
            FROM dipei.inventario_seguimiento s JOIN dipei.inventario_detalle d ON d.invdetalle_id = s.fk_invdetalle JOIN dipei.inventario i ON i.inventario_id = d.fk_inventario
            JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario
            WHERE i.fk_negocio = ? AND d.fk_compra IN (".implode(', ', array_map(fn (stdClass $f): int => (int) $f->compra_id, $filas)).') ORDER BY s.seguimiento_id', [$negocio]) as $b) {
            $bitacora[$b->fk_compra][] = $b;
        }
        foreach ($filas as $f) {
            $f->bitacora = $bitacora[$f->compra_id] ?? [];
            $f->ubicacion = $f->directa === 't' ? $this->ubicacion->aviso($f->compra_id) : null;
        }

        return $filas;
    }

    /** Sede del artículo de un conteo; null si no existe. */
    public function sede(int $detalle): ?int
    {
        $f = ConsultaCi::fila('SELECT i.fk_negocio FROM dipei.inventario_detalle d JOIN dipei.inventario i ON i.inventario_id = d.fk_inventario WHERE d.invdetalle_id = ?', [$detalle]);

        return $f === null ? null : (int) $f->fk_negocio;
    }

    /** @param 'NOTA'|'CIERRE'|'REABRE' $tipo */
    public function registrar(int $usuario, int $detalle, string $tipo, string $texto, ?string $resultado = null, ?string $explica = null): void
    {
        DB::selectOne('SELECT dipei.fn_faltante_registrar(?, ?, ?, ?, ?, ?)', [$usuario, $detalle, $tipo, $resultado, $explica, $texto]);
    }

    /**
     * Avisos del tablero y de la campana.
     *
     * @return list<array{clave: string, texto: string, detalle: string, url: string, icono: string, urgente: bool}>
     */
    public function avisos(int $negocio): array
    {
        $pendientes = $this->disponible() ? (int) ($this->resumen([$negocio])[$negocio] ?? null)?->pendientes : 0;

        return $pendientes === 0 ? [] : [['clave' => 'faltantes', 'texto' => TrasladoArticulosService::cuantos($pendientes).' sin explicar en el último conteo',
            'detalle' => 'Averigüe qué pasó. Un administrador escribe la explicación y lo cierra.', 'url' => base_url('faltantes_inventario'), 'icono' => 'fa-magnifying-glass', 'urgente' => false]];
    }
}
