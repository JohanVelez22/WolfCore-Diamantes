<?php

namespace App\Services\ConsultaQr;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas de la consulta pública del contrato por QR: port de consulta_qr/M_vista_cliente (Proyectodiamantes
 * 3.9.0) con el mismo SQL. Solo lectura.
 */
class VistaClienteService
{
    /**
     * infoBasica: datos del contrato si la cédula (texto) coincide con su cliente.
     *
     * @return list<stdClass>
     */
    public function infoBasica(int $compraId, mixed $cedula): array
    {
        return ConsultaCi::filas('SELECT "C".compra_fechaco AS f_compra, "C".compra_fecvenci AS f_vencimiento, "C".compra_valorico AS valor_contrato,
            "C".compra_sobre AS porcentaje_compra, "C".compra_plazo AS compra_plazo, "C".compra_valpro, "C".compra_compra AS id_compra,
            "C".fk_tipo_compra AS tipo_compra, ec.estado_compra
            FROM dipei.compra "C" JOIN dipei.persona p ON p.persona_id = "C".fk_persona
            JOIN dipei.estado_compra ec ON ec.estado_compra_id = "C".fk_estado_compra
            WHERE "C".compra_id = ? AND persona_cedula = ?', [$compraId, $cedula]);
    }

    /**
     * detalleContratoVistaCliente: artículos del contrato.
     *
     * @return list<stdClass>
     */
    public function articulos(int $compraId): array
    {
        return ConsultaCi::filas('SELECT "G".grupo_nombre AS grupo_nombre , "S".subgrupo_nombre AS subgrupo, "D".deco_descrip AS descripcion,
            "D".deco_peso AS peso, "D".deco_valor AS valor, "D".deco_conse AS item, "S".subgrupo_iva AS iva
            FROM dipei.deco "D" JOIN dipei.subgrupo "S" ON "S".subgrupo_id = "D".fk_subgrupo JOIN dipei.grupo "G" ON "G".grupo_id = "S".fk_grupo
            WHERE "D".fk_compra = ? ORDER BY "D".deco_descrip DESC', [$compraId]);
    }

    /**
     * detalleContratoVistaClienteVehiculos: datos del vehículo del contrato.
     *
     * @return list<stdClass>
     */
    public function vehiculos(int $compraId): array
    {
        return ConsultaCi::filas('SELECT "V".vehiculo_clase AS clase , "V".vehiculo_placa AS placa , "V".vehiculo_marca AS marca ,
            "V".vehiculo_cilindraje AS cilindraje, "V".vehiculo_modelo AS modelo, "V".vehiculo_chasis AS chasis, "V".vehiculo_motor AS motor
            FROM dipei.vehiculo "V" JOIN dipei.compra "C" ON "C".compra_id = "V".fk_compra WHERE "C".compra_id = ?', [$compraId]);
    }

    /**
     * prorrogasPagasRestriccion: renovaciones facturadas (con el número de factura).
     *
     * @return list<stdClass>
     */
    public function prorrogasFacturadas(int $compraId): array
    {
        return ConsultaCi::filas('SELECT "F".factura_factura, "P".prorroga_fecha, "P".prorroga_valor, "P".prorroga_meses
            FROM dipei.prorroga "P" JOIN dipei.factura "F" ON "F".factura_id = "P".fk_factura WHERE "P".fk_compra = ?', [$compraId]);
    }

    /**
     * prorrogasPagasRestriccionMayor_O_Vehiculos: renovaciones de mayores o vehículos (con su número).
     *
     * @return list<stdClass>
     */
    public function prorrogasNumeradas(int $compraId): array
    {
        return ConsultaCi::filas('SELECT "P".prorroga_numero AS numero_prorroga, "P".prorroga_fecha, "P".prorroga_valor, "P".prorroga_meses
            FROM dipei.prorroga "P" JOIN dipei.compra "C" ON "C".compra_id = "P".fk_compra WHERE "P".fk_compra = ?', [$compraId]);
    }

    /**
     * informacionTipoCompra: tipo de compra, negocio y número del contrato (la última fila, como el foreach original).
     */
    public function tipoCompra(int $compraId): ?stdClass
    {
        $filas = ConsultaCi::filas('SELECT "C".fk_tipo_compra AS tipo_compra, "C".fk_negocio AS id_negocio, "C".compra_compra AS id_contrato,
            "N".negocio_globus AS negocio_globus
            FROM dipei.compra "C" JOIN dipei.negocio "N" ON "N".negocio_id = "C".fk_negocio WHERE compra_id = ?', [$compraId]);

        return $filas === [] ? null : $filas[count($filas) - 1];
    }

    /** creadaAntesDe: la compra existe y se creó antes de $fecha (QR impreso sin firma). */
    public function creadaAntesDe(int $compraId, string $fecha): bool
    {
        return ConsultaCi::fila('SELECT 1 AS si FROM dipei.compra WHERE compra_id = ? AND fecha_creacion_compra < ?::date', [$compraId, $fecha]) !== null;
    }

    /** getNegocioGlobus: código del negocio de la compra (carpeta del logo) o null. */
    public function negocioGlobus(?int $compraId): ?string
    {
        return ConsultaCi::fila('SELECT negocio_globus FROM dipei.compra "C" JOIN dipei.negocio "N" ON "N".negocio_id = "C".fk_negocio
            WHERE compra_id = ?', [$compraId])?->negocio_globus;
    }
}
