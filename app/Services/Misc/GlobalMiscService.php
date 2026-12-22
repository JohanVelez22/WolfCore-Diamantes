<?php

namespace App\Services\Misc;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas de misc/M_GlobalMisc (Proyectodiamantes 3.9.0) que usan las consultas AJAX compartidas y que no estaban ya en
 * otro servicio: ciudades sin orden, subgrupos, contratos y retiros de un cliente, número de compra y permisos del perfil
 * del cajero invitado. Solo lectura.
 */
class GlobalMiscService
{
    /**
     * Ciudades del departamento.
     *
     * @return array<int|string, string>
     */
    public function ciudades(int $estado): array
    {
        $lista = [];
        foreach (ConsultaCi::filas('SELECT ciudad_id,ciudad_nombre FROM dipei.ciudad WHERE fk_estado = '.$estado) as $fila) {
            $lista[$fila->ciudad_id] = $fila->ciudad_nombre;
        }

        return $lista;
    }

    /**
     * Subgrupos del grupo (id => nombre, o null si no tiene, como CI sin datos); con $grupos ("[1,2]") una lista de
     * filas por cada grupo.
     *
     * @return array<int|string, mixed>|null
     */
    public function subgrupos(mixed $grupo, mixed $grupos = ''): ?array
    {
        if ($grupos != '') {
            $listas = [];
            foreach (explode(',', str_replace(['[', ']'], '', (string) $grupos)) as $id) {
                $listas[] = ConsultaCi::filas('SELECT subgrupo_id, subgrupo_nombre FROM dipei.subgrupo WHERE fk_grupo = '.(int) $id);
            }

            return $listas;
        }
        $lista = null;
        foreach (ConsultaCi::filas('SELECT subgrupo_id, subgrupo_nombre FROM dipei.subgrupo WHERE fk_grupo = '.(int) $grupo) as $fila) {
            $lista[$fila->subgrupo_id] = $fila->subgrupo_nombre;
        }

        return $lista;
    }

    /** Número, fecha y valor de la compra por número y tipo en el negocio. */
    public function numeroCompra(mixed $negocio, mixed $numero, mixed $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT compra_compra, compra_fechaco, compra_valactual FROM dipei.compra WHERE compra_compra '.self::igual($numero)
            .' AND fk_negocio '.self::igual($negocio).' AND fk_tipo_compra '.self::igual($tipo), array_values(array_filter([$numero, $negocio, $tipo], fn ($v) => $v !== null)));
    }

    /**
     * Contratos vigentes o en remate (1 y 8) del cliente en el negocio, con sus artículos (1 y 3) o su vehículo (4).
     *
     * @return list<stdClass>
     */
    public function comprasCliente(mixed $cliente, mixed $negocio, mixed $tipo): array
    {
        $prorrogas = '(SELECT count(*) FROM dipei.prorroga P WHERE P.fk_compra = "C".compra_id AND P.prorroga_activa) AS renovaciones';
        $comunes = '"TC".descripcion_compra AS tipo_compra_nombre, estado_compra_id, "EC".estado_compra AS estado_compra_nombre, compra_sobre, compra_fecvenci, compra_valorico, round(compra_valactual * compra_sobre) AS cuota_mensual, '.$prorrogas;
        $uniones = '';
        $agrupar = '';
        if ($tipo == 1 || $tipo == 3) {
            $columnas = 'compra_id, compra_compra, compra_fechaco, compra_feculpago, compra_valactual, MIN("G".grupo_nombre) AS grupo, string_agg("SG".subgrupo_nombre, \', \') AS subgrupo, string_agg("D".deco_descrip, \', \') AS descripcion_compra, sum("D".deco_peso) AS peso_compra, sum("D".deco_peso_oro) AS peso_estimado, "TC".tipo_compra_id, '.$comunes;
            $uniones = ' JOIN dipei.deco "D" ON "C".compra_id = "D".fk_compra JOIN dipei.subgrupo "SG" ON "D".fk_subgrupo = "SG".subgrupo_id JOIN dipei.grupo "G" ON "G".grupo_id = "SG".fk_grupo';
            $agrupar = ' GROUP BY "C".compra_id, "TC".tipo_compra_id, estado_compra_id';
        } elseif ($tipo == 4) {
            $columnas = 'compra_id, compra_compra, compra_fechaco, compra_feculpago, compra_valactual, vehiculo_placa, vehiculo_modelo, vehiculo_clase, vehiculo_servicio, vehiculo_marca, vehiculo_linea, tipo_compra_id, '.$comunes;
            $uniones = ' JOIN dipei.vehiculo "V" ON "C".compra_id = "V".fk_compra';
        } else {
            $columnas = '*';
        }

        return ConsultaCi::filas("SELECT $columnas FROM dipei.compra \"C\"$uniones JOIN dipei.estado_compra \"EC\" ON \"C\".fk_estado_compra = \"EC\".estado_compra_id
            JOIN dipei.tipo_compra \"TC\" ON \"C\".fk_tipo_compra = \"TC\".tipo_compra_id
            WHERE \"C\".fk_persona = ? AND \"C\".fk_estado_compra IN(1, 8) AND \"C\".fk_negocio = ? AND \"C\".fk_tipo_compra = ?$agrupar", [$cliente, $negocio, $tipo]);
    }

    /**
     * Retiros activos del cliente en el negocio para el tipo de compra.
     *
     * @return list<stdClass>
     */
    public function retirosCliente(mixed $cliente, mixed $negocio, mixed $tipo): array
    {
        return ConsultaCi::filas('SELECT retiro_id, compra_id, compra_compra, compra_valactual, R.fk_negocio, R.fk_tipo_compra, retiro_fecha, retiro_valor_sobre, retiro_valor_total, retiro_tipo, retiro_meses_vencido, retiro_observacion, retiro_remate, retiro_retiro
            FROM dipei.retiro R JOIN dipei.compra C ON C.compra_id = R.fk_compra
            WHERE C.fk_persona = ? AND R.fk_negocio = ? AND R.fk_tipo_compra = ? AND R.retiro_estado = true', [$cliente, $negocio, $tipo]);
    }

    /** Cadena de permisos del perfil (cajero invitado en otro negocio: 11, o 12 si es mayor). */
    public function controlPerfil(string $perfil): ?string
    {
        return ConsultaCi::fila('SELECT perfil_control FROM dipei.perfil WHERE perfil_id = ?', [$perfil])?->perfil_control;
    }

    /** where() del Query Builder de CodeIgniter: con NULL es "IS NULL". */
    private static function igual(mixed $valor): string
    {
        return $valor === null ? 'IS NULL' : '= ?';
    }
}
