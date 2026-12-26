<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\UbicacionArticulo;
use stdClass;

/**
 * Artículos en otras compraventas (permiso 130): artículos de los negocios del grupo por grupo, texto, peso real y
 * valor (con rango), para venta (almacén) o en contrato vigente. Solo negocios que operan (activos y no de solo
 * consulta). Solo lee. Mismo SQL que compras/M_ArticulosOtras (Proyectodiamantes 3.9.0), con todos los valores
 * como parámetros (el original escribía el texto dentro del LIKE: ver H-07).
 */
class ArticulosOtrasService
{
    /** Máximo de filas por búsqueda (la pantalla avisa si hay más). */
    public const LIMITE = 300;

    private ?bool $haySoloConsulta = null;

    /**
     * Negocios del grupo que operan, para el filtro.
     *
     * @return array<int, stdClass>
     */
    public function negocios(): array
    {
        $soloConsulta = $this->conSoloConsulta() ? ' AND "negocio_solo_consulta" = false' : '';

        return ConsultaCi::filas("SELECT negocio_id, negocio_globus || ' - ' || COALESCE(NULLIF(trim(negocio_nombre_alias), ''), negocio_globus) AS nombre
            FROM \"dipei\".\"negocio\" WHERE \"negocio_estado\" = true{$soloConsulta} ORDER BY \"negocio_globus\"");
    }

    /**
     * Grupos de artículos para el filtro.
     *
     * @return array<int, stdClass>
     */
    public function grupos(): array
    {
        return ConsultaCi::filas('SELECT "grupo_id", "grupo_nombre" FROM "dipei"."grupo" ORDER BY "grupo_nombre"');
    }

    /**
     * Busca artículos. En venta el valor es el precio de venta; en contrato, el valor prestado del artículo.
     *
     * @param  array{negocios: list<int>, estado: string, grupo: int, texto: string, peso_min: ?float, peso_max: ?float, valor_min: ?float, valor_max: ?float}  $f
     * @return array{filas: array<int, stdClass>, mas: bool}
     */
    public function buscar(array $f, int $negocioSesion): array
    {
        $venta = $f['estado'] !== 'contrato';
        $where = ['d.deco_estado = true', 'c.compra_estado = true', 'n.negocio_estado = true', 'c.fk_estado_compra = '.($venta ? 3 : 1)];
        $valores = [];
        if ($this->conSoloConsulta()) {
            $where[] = 'n.negocio_solo_consulta = false';
        }
        if ($f['negocios']) {
            $where[] = 'n.negocio_id IN ('.implode(', ', array_fill(0, count($f['negocios']), '?')).')';
            array_push($valores, ...$f['negocios']);
        } else {
            $where[] = 'n.negocio_id != ?';
            $valores[] = $negocioSesion;
        }
        if ($f['grupo']) {
            $where[] = 'g.grupo_id = ?';
            $valores[] = $f['grupo'];
        }
        if ($f['texto'] !== '') {
            // Como el original: % y _ del texto siguen funcionando como comodines.
            $where[] = '(d.deco_descrip LIKE ? OR sg.subgrupo_nombre LIKE ?)';
            array_push($valores, '%'.$f['texto'].'%', '%'.$f['texto'].'%');
        }
        // Un artículo trasladado sale en la sede donde está; el que va en camino no está disponible en ninguna (WCD-REQ-007)
        $traslados = $venta && app(UbicacionArticulo::class)->disponible();
        if ($traslados) {
            $where[] = '(f.fk_compra IS NULL OR f.sede IS NOT NULL)';
        }
        $valor = $venta ? 'COALESCE(NULLIF(d.deco_valsal, 0), d.deco_valor)' : 'd.deco_valor';
        foreach ([['d.deco_peso', '>=', 'peso_min'], ['d.deco_peso', '<=', 'peso_max'], [$valor, '>=', 'valor_min'], [$valor, '<=', 'valor_max']] as [$columna, $operador, $campo]) {
            if ($f[$campo] !== null) {
                $where[] = "{$columna} {$operador} ?";
                $valores[] = $f[$campo];
            }
        }
        $filas = ConsultaCi::filas("SELECT n.negocio_globus AS codigo, COALESCE(NULLIF(trim(n.negocio_nombre_alias), ''), n.negocio_globus) AS negocio,
                c.compra_compra AS numero, tc.descripcion_compra AS tipo, ec.estado_compra AS estado, to_char(c.compra_fechaco, 'YYYY-MM-DD') AS fecha,
                g.grupo_nombre AS grupo, trim(sg.subgrupo_nombre) AS subgrupo, d.deco_descrip AS descripcion,
                d.deco_peso AS peso_real, d.deco_peso_oro AS peso_estimado, d.deco_valor AS valor,
                COALESCE(NULLIF(d.deco_valsal, 0), d.deco_valor) AS precio_venta".($traslados ? ', CASE WHEN f.sede IS NOT NULL THEN dipei.fn_sede_nombre(c.fk_negocio) END AS sede_compra' : '').'
            FROM dipei.deco d
            JOIN dipei.compra c ON c.compra_id = d.fk_compra
            '.($traslados ? 'LEFT JOIN dipei.articulo_fuera f ON f.fk_compra = c.compra_id JOIN dipei.negocio n ON n.negocio_id = COALESCE(f.sede, c.fk_negocio)' : 'JOIN dipei.negocio n ON n.negocio_id = c.fk_negocio').'
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
            JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
            LEFT JOIN dipei.grupo g ON g.grupo_id = sg.fk_grupo
            WHERE '.implode(' AND ', $where).'
            ORDER BY n.negocio_globus, d.deco_peso DESC NULLS LAST, c.compra_compra
            LIMIT '.(self::LIMITE + 1), $valores);

        return ['filas' => array_slice($filas, 0, self::LIMITE), 'mas' => count($filas) > self::LIMITE];
    }

    /** true si existe negocio.negocio_solo_consulta (sql/2026-11_diamante_negocio_consulta.sql). */
    private function conSoloConsulta(): bool
    {
        return $this->haySoloConsulta ??= ConsultaCi::fila("SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei'
            AND table_name = 'negocio' AND column_name = 'negocio_solo_consulta') AS hay")?->hay === 't';
    }
}
