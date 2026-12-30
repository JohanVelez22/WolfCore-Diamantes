<?php

namespace App\Services\Remates;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\PesoArticulo;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-REQ-011 · Lo que ya pasó: actas, historial, artículos rematados, informes y configuración del remate.
 * Las cifras de remates salen de los retiros (también los anteriores a este módulo); las de promesas, de los aplazamientos.
 */
class ActasRemateService
{
    /** Retiros de remate: a nombre de la propia sede, facturados (D) o no (R). */
    private const REMATADOS = "r.fk_tipo_compra = 1 AND r.retiro_tipo IN ('R', 'D') AND r.retiro_estado";

    /** @return list<stdClass> remates de la sede, el más nuevo primero */
    public function historial(int $negocio): array
    {
        return ConsultaCi::filas("SELECT l.lote_id, l.lote_estado, l.lote_fecha_vencidos AS fecha, u.usuario_nombre AS preparo, to_char(l.lote_creado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS creado,
                q.usuario_nombre AS cerro, to_char(l.lote_cerrado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS cerrado, l.lote_contratos, COALESCE(a.contratos, l.lote_retirados) AS rematados, a.acta_id, a.numero, a.capital, a.aplazados, a.por_revisar
            FROM dipei.remate_lote l JOIN dipei.usuario u ON u.usuario_id = l.fk_usuario LEFT JOIN dipei.usuario q ON q.usuario_id = l.fk_usuario_cierre LEFT JOIN dipei.remate_acta a ON a.fk_lote = l.lote_id
            WHERE l.fk_negocio = ? AND l.fk_tipo_compra = 1 ORDER BY l.lote_id DESC LIMIT 200", [$negocio]);
    }

    /** Acta con su detalle, o null si no es de la sede. Se puede pedir mil veces: solo lee. */
    public function acta(int $id, int $negocio): ?stdClass
    {
        $acta = ConsultaCi::fila("SELECT a.*, dipei.fn_sede_nombre(a.fk_negocio) AS sede, u.usuario_nombre AS usuario, to_char(a.creado AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS hora
            FROM dipei.remate_acta a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario WHERE a.acta_id = ? AND a.fk_negocio = ?", [$id, $negocio]);
        if ($acta === null) {
            return null;
        }
        $acta->detalle = ConsultaCi::filas("SELECT d.*, c.compra_compra AS numero, c.compra_fecvenci AS vence, btrim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula AS documento, r.retiro_retiro AS retiro, r.retiro_estado,
                (SELECT string_agg(btrim(x.deco_descrip), ' + ' ORDER BY x.deco_conse) FROM dipei.deco x WHERE x.fk_compra = d.fk_compra AND x.deco_estado) AS articulos,
                (SELECT string_agg(DISTINCT initcap(g.grupo_nombre), ', ') FROM dipei.deco x JOIN dipei.subgrupo s ON s.subgrupo_id = x.fk_subgrupo JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo WHERE x.fk_compra = d.fk_compra AND x.deco_estado) AS categoria,
                (SELECT count(*) FROM dipei.fn_remate_articulos(a.fk_negocio) q WHERE q.compra = d.fk_compra AND q.acta = d.fk_acta AND q.estado = 'EN_REMATE') AS por_comprar
            FROM dipei.remate_acta_detalle d JOIN dipei.remate_acta a ON a.acta_id = d.fk_acta JOIN dipei.compra c ON c.compra_id = d.fk_compra LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona LEFT JOIN dipei.retiro r ON r.retiro_id = d.fk_retiro
            WHERE d.fk_acta = ? ORDER BY d.grupo <> 'REMATADO', d.grupo, c.compra_compra", [$id]);

        return $acta;
    }

    /**
     * Artículos rematados en el rango, o los de un acta. estado: EN_REMATE, COMPRADO, REVISAR o ANULADO. Los remates sin acta
     * (hechos por las pantallas de siempre) solo se consultan: se compran donde siempre.
     *
     * @return list<stdClass>
     */
    public function articulos(int $negocio, string $desde, string $hasta, ?int $acta = null): array
    {
        return ConsultaCi::filas("SELECT r.retiro_fecha AS fecha, c.compra_id, c.compra_compra AS numero, d.deco_id, btrim(d.deco_descrip) AS articulo, initcap(g.grupo_nombre) AS categoria, d.deco_valor AS costo, q.acta, t.numero AS acta_numero,
                COALESCE(q.estado, CASE WHEN x.compra_id IS NULL THEN 'EN_REMATE' ELSE 'COMPRADO' END) AS estado, COALESCE(n.compra_compra, x.compra_compra) AS ingreso, COALESCE(q.precio, x.compra_valsal) AS precio
            FROM dipei.retiro r JOIN dipei.compra c ON c.compra_id = r.fk_compra JOIN dipei.deco d ON d.fk_compra = c.compra_id AND d.deco_estado LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo LEFT JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo
            LEFT JOIN dipei.fn_remate_articulos(?) q ON q.deco = d.deco_id LEFT JOIN dipei.remate_acta t ON t.acta_id = q.acta LEFT JOIN dipei.compra n ON n.compra_id = q.compra_nueva
            LEFT JOIN dipei.compra x ON q.deco IS NULL AND x.compra_id = dipei.fn_remate_ingresado(r.fk_negocio, c.compra_compra, r.retiro_fecha)
            WHERE r.fk_negocio = ? AND ".self::REMATADOS.($acta === null ? ' AND r.retiro_fecha BETWEEN ? AND ?' : ' AND q.acta = ?').' ORDER BY r.retiro_fecha DESC, c.compra_compra, d.deco_conse LIMIT 2000', [$negocio, $negocio, ...($acta === null ? [$desde, $hasta] : [$acta])]);
    }

    /**
     * WCD-REQ-019 · Libro de remate mayores: las compras de Compras Vencidas Almacén Mayores (tipo 5, R) con el contrato que se escribió al
     * comprar. Las anuladas aparecen, para que no falte ningún consecutivo, pero no suman.
     *
     * @return list<stdClass> fecha, numero, contrato, existe (ese contrato está en la sede), articulos, compra, venta, anulada
     */
    public function libroMayores(int $negocio, string $desde, string $hasta, ?int $numero = null): array
    {
        return ConsultaCi::filas('SELECT c.compra_fechaco AS fecha, c.compra_compra AS numero, c.fk_compra_origen AS contrato, c.compra_valorico AS compra, c.compra_valsal AS venta, NOT c.compra_estado AS anulada,
                EXISTS (SELECT 1 FROM dipei.compra o WHERE o.fk_negocio = c.fk_negocio AND o.compra_compra = c.fk_compra_origen AND o.fk_tipo_compra NOT IN (2, 5)) AS existe,
                (SELECT string_agg('.PesoArticulo::descripcion('d').", ' + ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id) AS articulos
            FROM dipei.compra c
            WHERE c.fk_negocio = ? AND c.fk_tipo_compra = 5 AND c.compra_tipo = 'R' AND c.fk_compra_origen IS NOT NULL".($numero === null ? ' AND c.compra_fechaco BETWEEN ? AND ?' : ' AND c.compra_compra = ?').'
            ORDER BY c.compra_compra', [$negocio, ...($numero === null ? [$desde, $hasta] : [$numero])]);
    }

    /**
     * Compra de artículos rematados: una compra por contrato (juntos) o una por artículo.
     *
     * @param  array<int, int>  $precios  precio de venta por artículo
     * @return list<stdClass> compra_id y origen de cada compra nueva
     */
    public function comprar(int $negocio, int $usuario, string $hoy, array $precios, bool $juntos): array
    {
        return DB::transaction(function () use ($negocio, $usuario, $hoy, $precios, $juntos): array {
            $nuevas = DB::scalar('SELECT dipei.fn_remate_comprar(?, ?, ?::date, ?::integer[], ?::numeric[], ?::boolean)', [$negocio, $usuario, $hoy, '{'.implode(',', array_keys($precios)).'}', '{'.implode(',', $precios).'}', $juntos ? 'true' : 'false']);

            return ConsultaCi::filas('SELECT DISTINCT a.fk_compra_nueva AS compra_id, a.fk_compra AS origen FROM dipei.remate_articulo a WHERE a.fk_compra_nueva = ANY (?::integer[])', [$nuevas]);
        });
    }

    /**
     * Informe del rango. Cada bloque: titulo, nota, columnas y filas [nombre, cantidad, capital o null].
     *
     * @param  int|null  $negocio  null = todas las sedes
     * @return array<string, array{titulo: string, nota: string, columnas: list<string>, filas: list<array{0: string, 1: int, 2: float|null}>}>
     */
    public function informe(?int $negocio, string $desde, string $hasta): array
    {
        $en = fn (string $t): string => $negocio === null ? '' : " AND $t.fk_negocio = ".$negocio;
        $rematado = 'FROM dipei.retiro r JOIN dipei.compra c ON c.compra_id = r.fk_compra WHERE '.self::REMATADOS.' AND r.retiro_fecha BETWEEN ? AND ?'.$en('r');
        $aplazado = "FROM dipei.remate_aplazamiento a JOIN dipei.compra c ON c.compra_id = a.fk_compra WHERE (a.creado AT TIME ZONE 'America/Bogota')::date BETWEEN ? AND ?".$en('a');
        $bloque = fn (string $titulo, string $nota, array $columnas, string $sql, array $p): array => ['titulo' => $titulo, 'nota' => $nota, 'columnas' => $columnas,
            'filas' => array_map(fn (stdClass $f): array => [(string) $f->nombre, (int) $f->cantidad, $f->capital === null ? null : (float) $f->capital], DB::select($sql, $p))];
        $rango = [$desde, $hasta];
        $contratos = ['Contratos', 'Capital'];
        $informe = [
            'meses' => $bloque('Rematado por mes', 'Contratos retirados por remate.', ['Mes', ...$contratos], "SELECT to_char(r.retiro_fecha, 'MM/YYYY') AS nombre, count(*) AS cantidad, sum(c.compra_valorico) AS capital $rematado GROUP BY 1 ORDER BY min(r.retiro_fecha)", $rango),
            'categorias' => $bloque('Rematado por categoría', 'Cuenta artículos: un contrato puede tener varios.', ['Categoría', 'Artículos', 'Capital'], "SELECT COALESCE(initcap(g.grupo_nombre), 'Sin categoría') AS nombre, count(*) AS cantidad, sum(d.deco_valor) AS capital
                FROM dipei.retiro r JOIN dipei.deco d ON d.fk_compra = r.fk_compra AND d.deco_estado LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo LEFT JOIN dipei.grupo g ON g.grupo_id = s.fk_grupo WHERE ".self::REMATADOS.' AND r.retiro_fecha BETWEEN ? AND ?'.$en('r').' GROUP BY 1 ORDER BY 2 DESC', $rango),
            'capital' => $bloque('Rematado por valor del contrato', 'Según el capital de cada contrato.', ['Valor', ...$contratos], "SELECT v.nombre, count(*) AS cantidad, sum(q.capital) AS capital FROM (SELECT c.compra_valorico AS capital $rematado) q
                JOIN (VALUES (1, 'Hasta \$200.000', 0, 200000), (2, 'De \$200.001 a \$500.000', 200000, 500000), (3, 'De \$500.001 a \$1.000.000', 500000, 1000000), (4, 'De \$1.000.001 a \$3.000.000', 1000000, 3000000), (5, 'Más de \$3.000.000', 3000000, NULL::integer)) v (orden, nombre, desde, hasta)
                ON q.capital > v.desde AND (v.hasta IS NULL OR q.capital <= v.hasta) GROUP BY v.orden, v.nombre ORDER BY v.orden", $rango),
            'motivos' => $bloque('Por qué se aplaza', 'Aplazamientos registrados en el Centro de Remates.', ['Motivo', 'Veces', 'Capital'], "SELECT a.motivo AS nombre, count(*) AS cantidad, sum(c.compra_valorico) AS capital $aplazado AND a.estado NOT IN ('PROPUESTO', 'RECHAZADO') GROUP BY 1 ORDER BY 2 DESC", $rango),
            'promesas' => $bloque('Qué pasó con las promesas', 'Solo promesas del cliente.', ['Resultado', 'Promesas', 'Capital'], "SELECT CASE WHEN a.estado = 'CUMPLIDO' AND a.resultado LIKE '%después de la fecha%' THEN 'Cumplió tarde' WHEN a.estado = 'CUMPLIDO' THEN 'Cumplió a tiempo' WHEN a.estado = 'INCUMPLIDO' THEN 'No cumplió'
                WHEN a.estado = 'VIGENTE' THEN 'Pendiente' ELSE 'Se cambió o se cerró' END AS nombre, count(*) AS cantidad, sum(c.compra_valorico) AS capital $aplazado AND a.es_promesa AND a.estado NOT IN ('PROPUESTO', 'RECHAZADO') GROUP BY 1 ORDER BY 2 DESC", $rango),
            'repetidos' => $bloque('Contratos aplazados varias veces', 'Los 20 con más aplazamientos en el rango.', ['Contrato', 'Veces', 'Capital'], "SELECT c.compra_compra::text AS nombre, count(*) AS cantidad, max(c.compra_valorico) AS capital $aplazado AND a.estado NOT IN ('PROPUESTO', 'RECHAZADO') GROUP BY c.compra_id, c.compra_compra HAVING count(*) > 1 ORDER BY 2 DESC, 3 DESC LIMIT 20", $rango),
            'recuperados' => $bloque('Recuperados antes del remate', 'Contratos que se habían aplazado y el cliente pagó.', ['Mes', ...$contratos], "SELECT to_char(a.cerrado AT TIME ZONE 'America/Bogota', 'MM/YYYY') AS nombre, count(DISTINCT a.fk_compra) AS cantidad, sum(c.compra_valorico) AS capital $aplazado AND a.estado = 'CUMPLIDO' GROUP BY 1 ORDER BY min(a.cerrado)", $rango),
            'renovados' => $bloque('Renovados en el periodo del remate', 'Lo que decía cada acta el día del remate.', ['Acta', ...$contratos], "SELECT 'N.º ' || a.numero || ' del ' || to_char(a.fecha, 'DD/MM/YYYY') AS nombre, count(*) AS cantidad, sum(d.capital) AS capital FROM dipei.remate_acta a JOIN dipei.remate_acta_detalle d ON d.fk_acta = a.acta_id AND d.grupo = 'RENOVADO'
                WHERE a.fecha BETWEEN ? AND ?".$en('a').' GROUP BY a.acta_id ORDER BY a.fecha', $rango),
        ];
        if ($negocio === null) {
            $informe = ['sedes' => $bloque('Rematado por sucursal', 'Contratos retirados por remate.', ['Sucursal', ...$contratos], "SELECT dipei.fn_sede_nombre(r.fk_negocio) AS nombre, count(*) AS cantidad, sum(c.compra_valorico) AS capital $rematado GROUP BY r.fk_negocio ORDER BY 2 DESC", $rango)] + $informe;
        }

        return $informe;
    }

    /** @return array<string, mixed> */
    public function configuracion(): array
    {
        return [
            'calendario' => ConsultaCi::filas('SELECT n.negocio_id AS id, dipei.fn_sede_nombre(n.negocio_id) AS sede, s.proxima_fecha, s.cada_dias, s.nota,
                    (SELECT max(r.retiro_fecha) FROM dipei.retiro r WHERE r.fk_negocio = n.negocio_id AND '.self::REMATADOS." AND r.retiro_fecha BETWEEN current_date - 800 AND current_date) AS ultimo
                FROM dipei.negocio n LEFT JOIN dipei.remate_sede s ON s.fk_negocio = n.negocio_id WHERE n.negocio_estado AND COALESCE((to_jsonb(n) ->> 'negocio_solo_consulta')::boolean, false) = false ORDER BY 2"),
            'reglas' => ConsultaCi::filas('SELECT g.*, COALESCE(dipei.fn_sede_nombre(g.fk_negocio), $$Todas$$) AS sede, COALESCE(initcap(p.grupo_nombre), $$Todas$$) AS categoria, u.usuario_nombre AS usuario FROM dipei.remate_regla g LEFT JOIN dipei.grupo p ON p.grupo_id = g.fk_grupo JOIN dipei.usuario u ON u.usuario_id = g.fk_usuario ORDER BY g.regla_id'),
            'categorias' => ConsultaCi::filas('SELECT grupo_id AS id, initcap(grupo_nombre) AS nombre FROM dipei.grupo ORDER BY 2'),
            'cambios' => ConsultaCi::filas("SELECT to_char(e.evento_fecha AT TIME ZONE 'America/Bogota', 'DD/MM/YYYY HH12:MI am') AS fecha, u.usuario_nombre AS usuario, e.evento_tabla AS tabla, e.evento_operacion AS operacion, e.evento_cambios AS cambios
                FROM dipei.evento e LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario WHERE e.evento_tabla IN ('remate_plantilla', 'remate_sede', 'remate_regla') AND e.fk_usuario IS NOT NULL ORDER BY e.evento_id DESC LIMIT 30"),
        ];
    }

    public function guardarMotivo(string $codigo, int $usuario, string $nombre, string $texto, bool $activo, bool $bloquea, bool $pideFecha): void
    {
        DB::select('SELECT dipei.fn_remate_plantilla_guardar(?, ?, ?, ?, ?::boolean, ?::boolean, ?::boolean)', [$codigo, $usuario, $nombre, $texto, $activo ? 'true' : 'false', $bloquea ? 'true' : 'false', $pideFecha ? 'true' : 'false']);
    }

    public function guardarCalendario(int $sede, int $usuario, ?string $fecha, ?int $cada, string $nota): void
    {
        DB::select('SELECT dipei.fn_remate_calendario_guardar(?, ?, ?::date, ?, ?)', [$sede, $usuario, $fecha, $cada, $nota]);
    }

    public function guardarRegla(?int $sede, ?int $categoria, int $usuario, int $meses, bool $activa, string $motivo): void
    {
        DB::select('SELECT dipei.fn_remate_regla_guardar(?, ?, ?, ?, ?::boolean, ?)', [$sede, $categoria, $usuario, $meses, $activa ? 'true' : 'false', $motivo]);
    }
}
