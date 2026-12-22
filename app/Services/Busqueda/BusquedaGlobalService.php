<?php

namespace App\Services\Busqueda;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Búsqueda global (Ctrl+K): clientes por documento o nombre y contratos/compras por número, siempre del
 * negocio de la sesión. Traducción 1:1 de misc/M_BusquedaGlobal (Proyectodiamantes 3.9.0). Solo lectura.
 */
class BusquedaGlobalService
{
    /**
     * Clientes: documento que empieza por $q (si es numérico) o cuyo nombre contiene todas las palabras
     * (máximo 4), con sus contratos vigentes en el negocio.
     *
     * @return list<stdClass> persona_id, persona_cedula, nombre, persona_telefono, vigentes
     */
    public function clientes(int $negocio, string $q, int $limite = 6): array
    {
        $sql = "SELECT p.persona_id, p.persona_cedula, trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS nombre, p.persona_telefono,
				(SELECT count(*) FROM dipei.compra c WHERE c.fk_persona = p.persona_id AND c.fk_negocio = ? AND c.compra_estado
				   AND c.fk_estado_compra = 1 AND c.fk_tipo_compra IN (1, 3, 4)) AS vigentes
			FROM dipei.persona p WHERE ";
        $parametros = [$negocio];
        if (ctype_digit($q)) {
            $sql .= 'p.persona_cedula LIKE ?';
            $parametros[] = self::escaparLike($q).'%';
            $orden = 'length(p.persona_cedula), p.persona_cedula';
        } else {
            $condiciones = [];
            foreach (array_slice(preg_split('/\s+/u', $q) ?: [], 0, 4) as $palabra) {
                $condiciones[] = "concat_ws(' ', p.persona_nombre, p.persona_apellido) ILIKE ?";
                $parametros[] = '%'.self::escaparLike($palabra).'%';
            }
            $sql .= implode(' AND ', $condiciones);
            $orden = 'p.persona_nombre, p.persona_apellido';
        }

        return ConsultaCi::filas($sql.' ORDER BY '.$orden.' LIMIT '.$limite, $parametros);
    }

    /**
     * Contratos y compras directas activos con ese número en el negocio, de los tipos indicados.
     *
     * @param  list<int>  $tipos
     * @return list<stdClass>
     */
    public function compras(int $negocio, string $numero, array $tipos): array
    {
        if (! $tipos) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($tipos), '?'));

        return ConsultaCi::filas("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.fk_estado_compra, e.estado_compra AS estado,
				c.compra_valactual, c.compra_fecvenci, c.compra_fechaco, c.fk_persona,
				trim(concat_ws(' ', p.persona_nombre, p.persona_apellido)) AS cliente, p.persona_cedula,
				(SELECT string_agg(d.deco_descrip, ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS descripcion
			FROM dipei.compra c
			LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona
			LEFT JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
			WHERE c.fk_negocio = ? AND c.compra_compra = ? AND c.compra_estado AND c.fk_tipo_compra IN ($marcas)
			ORDER BY c.fk_tipo_compra LIMIT 10", [$negocio, (int) $numero, ...array_map('intval', $tipos)]);
    }

    /**
     * escape_like_str() del driver postgre de CodeIgniter: antepone "!" a "!", "%" y "_". La consulta no lleva
     * cláusula ESCAPE (como en el original), así que PostgreSQL usa su escape por defecto.
     */
    private static function escaparLike(string $texto): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $texto);
    }
}
