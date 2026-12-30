<?php

namespace App\Services\Imprimibles;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Datos de los PDF (contrato, contrato de vehículo, comprobante de movimiento, etiqueta y contratos vencidos): port de
 * misc/M_GlobalMisc, compras/M_ConsultaCompras::consultarContratoOrigen e informes/M_Vencidos::getContratosImpresion
 * (Proyectodiamantes 3.9.0), con el mismo SQL. Solo lectura.
 */
class DocumentosService
{
    /**
     * getMovimiento: ingreso o egreso con el cliente y el negocio.
     *
     * @param  list<int>  $negocios
     */
    public function movimiento(mixed $idMovimiento, array $negocios): ?stdClass
    {
        [$enNegocios, $ids] = self::negocios('m.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '') as persona, persona_cedula AS documento,
            movimiento_numero AS movimiento, movimiento_valor AS valor, movimiento_fecha AS fecha, movimiento_descripcion AS descripcion,
            movimiento_tipo AS tipo, movimiento_activo AS estado, fk_tipo_compra AS tico, negocio_nombre AS negocio, negocio_nit AS nit,
            negocio_direccion AS direccion, negocio_telefono AS telefono, negocio_regimen AS regimen
            FROM dipei.movimiento m JOIN dipei.persona p ON m.fk_persona=p.persona_id JOIN dipei.negocio n ON m.fk_negocio=n.negocio_id
            JOIN dipei.info_factura i ON i.info_id=m.fk_info_factura
            WHERE $enNegocios AND movimiento_id = ?", [...$ids, $idMovimiento]);
    }

    /**
     * getContrato: cliente, valores, plazo, artículos activos en un solo texto, avaluador y negocio. Sin $negocios
     * no filtra (contratos vencidos, como el original).
     *
     * @param  list<int>|null  $negocios
     */
    public function contrato(mixed $idCompra, ?array $negocios = null): ?stdClass
    {
        [$enNegocios, $ids] = $negocios === null ? ['TRUE', []] : self::negocios('c.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '') as persona,
            persona_cedula AS documento, persona_telefono AS telefono, persona_direccion AS direccion, compra_compra AS compra, c.sufijo AS sufijo,
            fk_compra_origen AS origen, compra_fechaco AS fecha, ".CapitalContrato::original('c')." AS valor, compra_valactual AS capital_vigente, compra_sobre AS sobrecosto, compra_plazo AS plazo,
            compra_obser AS descripcion, fk_tipo_compra AS tipo, fk_tipo_compra AS tico, compra_fecvenci AS vence,
            string_agg(subgrupo_nombre || ', ' || deco_descrip ||
                (CASE WHEN (deco_peso IS NOT NULL AND deco_peso > 0) THEN ('- PESO REAL: ' || deco_peso::text || ' GMS') ELSE '' END) ||
                (CASE WHEN (deco_peso_oro IS NOT NULL AND deco_peso_oro > 0) THEN ('- PESO ESTIMADO: ' || deco_peso_oro::text || ' GMS') ELSE '' END),
                '.- ' ORDER BY deco_conse) AS descripcion_deco,
            SUM(deco_peso) AS peso, cd.ciudad_nombre AS ciudad, a.avaluador_nombre AS avaluador, negocio_globus, negocio_nombre, negocio_nit,
            negocio_direccion, negocio_telefono, es.estado_nombre AS dpto, compra_fechaorig
            FROM dipei.compra c JOIN dipei.persona p ON c.fk_persona = p.persona_id JOIN dipei.deco d ON c.compra_id = d.fk_compra
            JOIN dipei.subgrupo s ON s.subgrupo_id = d.fk_subgrupo JOIN dipei.negocio n ON c.fk_negocio = n.negocio_id
            JOIN dipei.info_factura f ON n.negocio_id = f.fk_negocio JOIN dipei.ciudad cd ON n.fk_ciudad = cd.ciudad_id
            JOIN dipei.estado es ON es.estado_id = cd.fk_estado JOIN dipei.avaluador a ON c.fk_avaluador = a.avaluador_id
            WHERE $enNegocios AND compra_id = ? AND deco_estado = 'true' AND info_estado = 'true' AND es.estado_estado = 'true'
            GROUP BY compra_id, persona_id, ciudad_nombre, avaluador_nombre, negocio_globus, negocio_nombre, negocio_nit,
            negocio_direccion, negocio_telefono, es.estado_nombre
            LIMIT 1", [...$ids, $idCompra]);
    }

    /**
     * getContratoVehiculo: datos del contrato de vehículo.
     *
     * @param  list<int>  $negocios
     */
    public function contratoVehiculo(mixed $idCompra, array $negocios): ?stdClass
    {
        [$enNegocios, $ids] = self::negocios('c.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '') as persona, persona_cedula AS documento,
            persona_telefono AS telefono, persona_direccion AS direccion, compra_compra AS compra, compra_fechaco AS fecha, compra_valorico AS valor,
            compra_sobre AS sobrecosto, compra_plazo AS plazo, compra_obser AS descripcion, fk_tipo_compra AS tipo, fk_tipo_compra AS tico,
            compra_fecvenci AS vence, ciudad_nombre AS ciudad, avaluador_nombre AS avaluador, vehiculo_placa AS placa, vehiculo_modelo As modelo,
            vehiculo_clase As clase, vehiculo_color AS color, vehiculo_servicio AS servicio, vehiculo_marca AS marca, vehiculo_chasis AS chasis,
            vehiculo_motor AS motor, vehiculo_cilindraje AS cilindraje, vehiculo_kilometraje AS kilometraje, vehiculo_observacion AS observacion,
            vehiculo_linea AS linea, negocio_nombre AS negocio, negocio_nit AS nit
            FROM dipei.compra c JOIN dipei.persona p ON c.fk_persona=p.persona_id JOIN dipei.negocio n ON c.fk_negocio=n.negocio_id
            JOIN dipei.info_factura i ON i.info_id=c.fk_info_factura JOIN dipei.ciudad cd ON n.fk_ciudad=cd.ciudad_id
            JOIN dipei.avaluador a ON c.fk_avaluador=a.avaluador_id JOIN dipei.vehiculo v ON c.compra_id = v.fk_compra
            WHERE $enNegocios AND compra_id = ? LIMIT 1", [...$ids, $idCompra]);
    }

    /** getTipoImprimibleContrato: formato del contrato del negocio (1 = actual; otro = contratoOld). */
    public function tipoImprimible(int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT n.tipo_imprimible_contrato AS tipo_impresion FROM dipei.negocio n
            WHERE n.negocio_estado = 'true' AND n.negocio_id = ?", [$negocio]);
    }

    /**
     * consultarContratoOrigen(...)->data[0]->retiro_compra: sigue compra_rel_abono hasta el primer contrato y toma
     * el primer retiro de ese contrato en el negocio (null si no hay).
     */
    public function retiroCompraOrigen(mixed $compraId, int $negocio): ?string
    {
        $origen = $compraId;
        while (true) {
            $relacion = ConsultaCi::fila('SELECT compra_fk_origen FROM dipei.compra_rel_abono WHERE compra_fk_abono = ?', [$origen]);
            if (empty($relacion) || empty($relacion->compra_fk_origen)) {
                break;
            }
            $origen = $relacion->compra_fk_origen;
        }

        return ConsultaCi::fila('SELECT retiro_id, retiro_compra, retiro_valor_total, retiro_fecha, retiro_meses_vencido, retiro_retiro,
            retiro_fecha_creacion, "F".factura_factura as factura_numero
            FROM dipei.retiro "R" LEFT JOIN dipei.factura "F" ON "F".factura_id = "R".fk_factura
            LEFT JOIN dipei.retiro_detalle rd ON rd.fk_retiro = "R".retiro_id
            WHERE rd.fk_compra = ? AND "R".fk_negocio = ?', [$origen, $negocio])?->retiro_compra;
    }

    /**
     * getContratosImpresion: compras de los retiros tipo D (vencidos) del negocio en la fecha.
     *
     * @return list<stdClass>
     */
    public function contratosVencidos(int $negocio, mixed $fecha): array
    {
        return ConsultaCi::filas("SELECT fk_compra FROM dipei.retiro r WHERE r.fk_negocio = ? AND retiro_fecha = ? AND retiro_tipo = 'D'", [$negocio, $fecha]);
    }

    /**
     * filtrarNegocios(): IN con los negocios permitidos (ninguno = 0).
     *
     * @param  list<int>  $negocios
     * @return array{0: string, 1: list<int>}
     */
    private static function negocios(string $columna, array $negocios): array
    {
        $ids = array_values(array_filter(array_map('intval', $negocios))) ?: [0];

        return [$columna.' IN ('.implode(', ', array_fill(0, count($ids), '?')).')', $ids];
    }
}
