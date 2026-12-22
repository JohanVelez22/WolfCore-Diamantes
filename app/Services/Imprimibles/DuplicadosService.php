<?php

namespace App\Services\Imprimibles;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Búsquedas por número para Duplicados: parte de imprimibles/M_Imprimibles, misc/M_GlobalMisc (getFactura,
 * getFacturaProrroga) y M_Negocio::getResoluciones de Proyectodiamantes 3.9.0, con el mismo SQL. Solo lectura.
 */
class DuplicadosService
{
    /** Columnas comunes de M_GlobalMisc::getFactura / getFacturaProrroga. */
    private const COLUMNAS_FACTURA = "COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '') as persona, persona_cedula AS documento,
        factura_factura AS factura, factura_id AS id, factura_total AS valor, factura_fecha AS fecha, tp.tipo_pago, negocio_nombre AS negocio,
        negocio_nit AS nit, negocio_direccion AS direccion, negocio_telefono AS telefono, negocio_regimen AS regimen, negocio_propietario AS propietario,
        resolucion_fecha AS res_fecha, resolucion_fecha_fin, resolucion_codigo AS resolucion, resolucion_prefijo AS prefijo, resolucion_iniciofact AS inicio,
        resolucion_finfact AS fin, resolucion_tipo, factura_estado AS estado, pie_legal_gravados, pie_legal_no_gravados, pie_comercial, impresora_pos";

    private const UNIONES_FACTURA = 'FROM dipei.factura f JOIN dipei.persona p ON f.fk_persona=p.persona_id
        JOIN dipei.tipo_pago tp ON f.fk_tipo_pago=tp.tipo_pago_id JOIN dipei.negocio n ON f.fk_negocio=n.negocio_id
        JOIN dipei.info_factura i ON i.info_id=f.fk_info_factura JOIN dipei.resolucion r ON f.fk_resolucion=r.resolucion_id';

    /**
     * M_Negocio::getResoluciones: [0 => 'Seleccione Resolución', id => 'prefijo código'] o null si no hay.
     *
     * @return array<int|string, string>|null
     */
    public function resoluciones(int $negocio): ?array
    {
        $filas = ConsultaCi::filas("SELECT resolucion_id, resolucion_prefijo || ' ' || resolucion_codigo AS resolucion
            FROM dipei.resolucion WHERE fk_negocio = ? ORDER BY resolucion_id DESC", [$negocio]);
        if ($filas === []) {
            return null;
        }
        $lista = [0 => 'Seleccione Resolución'];
        foreach ($filas as $fila) {
            $lista[$fila->resolucion_id] = $fila->resolucion;
        }

        return $lista;
    }

    /** getIdFactura: factura_id por número, tipo y negocio (y resolución si viene con valor "verdadero" en PHP). */
    public function idFactura(mixed $factura, mixed $tipo, int $negocio, mixed $resolucion = null): ?string
    {
        $sql = 'SELECT factura_id FROM dipei.factura WHERE factura_factura = ? AND fk_tipo_compra = ? AND fk_negocio = ?';
        $parametros = [$factura, $tipo, $negocio];
        if ($resolucion) {
            $sql .= ' AND fk_resolucion = ?';
            $parametros[] = $resolucion;
        }

        return ConsultaCi::fila($sql, $parametros)?->factura_id;
    }

    /** M_GlobalMisc::getFactura (sin filtro de negocios, como lo llama Duplicados). */
    public function factura(string $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT '.self::COLUMNAS_FACTURA.' '.self::UNIONES_FACTURA.' WHERE factura_id = ?', [$id]);
    }

    /** M_GlobalMisc::getFacturaProrroga: la factura y la llave de la renovación facturada. */
    public function facturaProrroga(string $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT '.self::COLUMNAS_FACTURA.', pr.prorroga_key '.self::UNIONES_FACTURA.'
            LEFT JOIN dipei.prorroga pr ON f.factura_id=pr.fk_factura WHERE factura_id = ?', [$id]);
    }

    /**
     * getCompra: compra activa por número y tipo con el sufijo más alto de ese número en el negocio.
     *
     * @return list<stdClass>
     */
    public function compras(mixed $numero, int $negocio, mixed $tipo): array
    {
        return ConsultaCi::filas('SELECT compra_id, compra_compra, compra_valabon, compra_fechaco, compra_valactual, compra_valsal, compra_valpro, tipo_compra_id,
            descripcion_compra, estado_compra_id, estado_compra, sufijo
            FROM dipei.compra "C" JOIN dipei.estado_compra "EC" ON "C".fk_estado_compra = "EC".estado_compra_id
            JOIN dipei.tipo_compra "TC" ON "C".fk_tipo_compra = "TC".tipo_compra_id
            WHERE compra_compra = ? AND "C".fk_negocio = ? AND tipo_compra_id = ? AND compra_estado = \'true\'
            AND sufijo = (SELECT MAX(c2.sufijo) FROM dipei.compra c2 WHERE c2.compra_compra = "C".compra_compra AND c2.fk_negocio = "C".fk_negocio AND c2.fk_tipo_compra = "C".fk_tipo_compra)',
            [$numero, $negocio, $tipo]);
    }

    /** getRetiro: retiro activo por número y tipo. */
    public function retiro(mixed $numero, int $negocio, mixed $tipo): ?stdClass
    {
        return ConsultaCi::fila("SELECT retiro_id AS id, retiro_fecha AS fecha, retiro_valor_sobre AS sobrecosto, retiro_valor_total AS valor,
            retiro_tipo AS tipo, retiro_estado AS estado, retiro_retiro AS consecutivo
            FROM dipei.retiro WHERE retiro_retiro = ? AND fk_tipo_compra = ? AND fk_negocio = ? AND retiro_estado = 'true'", [$numero, $tipo, $negocio]);
    }

    /** getProrroga: renovación activa por número y tipo. */
    public function prorroga(mixed $numero, int $negocio, mixed $tipo): ?stdClass
    {
        return ConsultaCi::fila("SELECT prorroga_key, prorroga_id AS id, prorroga_fecha AS fecha, prorroga_valor AS valor, prorroga_activa AS estado
            FROM dipei.prorroga WHERE prorroga_numero = ? AND fk_tipo_compra = ? AND fk_nego = ? AND prorroga_activa = 'true'", [$numero, $tipo, $negocio]);
    }

    /** getMovimiento: movimiento por número, tipo (1/-1) y tipo de compra (activo o no). */
    public function movimiento(mixed $numero, int $negocio, int $tipo, mixed $tipoCompra): ?stdClass
    {
        return ConsultaCi::fila('SELECT movimiento_id AS id, movimiento_valor AS valor, movimiento_fecha AS fecha, movimiento_activo AS estado
            FROM dipei.movimiento WHERE movimiento_numero = ? AND movimiento_tipo = ? AND fk_negocio = ? AND fk_tipo_compra = ?', [$numero, $tipo, $negocio, $tipoCompra]);
    }

    /** getSeparado: separado por consecutivo y tipo de compra. */
    public function separado(mixed $numero, int $negocio, mixed $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT separado_id AS id, separado_valor AS valor, separado_fecha AS fecha, separado_estado AS estado
            FROM dipei.separado WHERE separado_id = ? AND fk_negocio = ? AND fk_tipo_compra = ?', [$numero, $negocio, $tipo]);
    }

    /** getAbono: abono por número y tipo de compra. */
    public function abono(mixed $numero, int $negocio, mixed $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT abono_id AS id, abono_valor AS valor, abono_fecha AS fecha, abono_estado AS estado
            FROM dipei.abono WHERE abono_id = ? AND fk_negocio = ? AND fk_tipo_compra = ?', [$numero, $negocio, $tipo]);
    }

    /** getIdCompra: compra_id activa por número y tipo. */
    public function idCompra(mixed $numero, string $tipo, int $negocio): ?string
    {
        return ConsultaCi::fila("SELECT compra_id FROM dipei.compra WHERE compra_compra = ? AND fk_tipo_compra = ? AND fk_negocio = ? AND compra_estado = 'true'",
            [$numero, $tipo, $negocio])?->compra_id;
    }

    /** getIdMovimiento: movimiento_id activo por número y tipo (1 ingreso, -1 egreso). */
    public function idMovimiento(mixed $numero, string $tipo, int $negocio): ?string
    {
        return ConsultaCi::fila("SELECT movimiento_id FROM dipei.movimiento WHERE movimiento_numero = ? AND movimiento_tipo = ? AND fk_negocio = ? AND movimiento_activo = 'true'",
            [$numero, $tipo, $negocio])?->movimiento_id;
    }
}
