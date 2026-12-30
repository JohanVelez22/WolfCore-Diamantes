<?php

namespace App\Services\Imprimibles;

use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\MesesContratoService;
use App\Support\CodeIgniter\ConsultaCi;
use InvalidArgumentException;
use stdClass;

/**
 * Consultas de los tiquetes POS (factura, comprobante, historial, zeta e informe diario): port de las funciones de
 * misc/M_GlobalMisc e imprimibles/M_Imprimibles que usa imprimibles/C_Imprimibles (Proyectodiamantes 3.9.0), con
 * el mismo SQL. Solo lectura.
 */
class TiquetesService
{
    public function __construct(private DescuentoGraciaService $gracia, private MesesContratoService $meses) {}

    /**
     * getFactura con el filtro de negocios permitidos (null: sin filtro, como la llama el retiro automático de vencidos).
     *
     * @param  list<int>|null  $negocios
     */
    public function factura(mixed $idFactura, ?array $negocios): ?stdClass
    {
        [$enNegocios, $ids] = $negocios === null ? ['TRUE', []] : $this->negocios('f.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT COALESCE(persona_nombre, '') || ' ' || COALESCE(persona_apellido, '') as persona, persona_cedula AS documento,
            factura_factura AS factura, factura_id AS id, factura_total AS valor, factura_fecha AS fecha, tp.tipo_pago, negocio_nombre AS negocio,
            negocio_nit AS nit, negocio_direccion AS direccion, negocio_telefono AS telefono, negocio_regimen AS regimen, negocio_propietario AS propietario,
            resolucion_fecha AS res_fecha, resolucion_fecha_fin, resolucion_codigo AS resolucion, resolucion_prefijo AS prefijo, resolucion_iniciofact AS inicio,
            resolucion_finfact AS fin, resolucion_tipo, factura_estado AS estado, pie_legal_gravados, pie_legal_no_gravados, pie_comercial, impresora_pos
            FROM dipei.factura f JOIN dipei.persona p ON f.fk_persona=p.persona_id JOIN dipei.tipo_pago tp ON f.fk_tipo_pago=tp.tipo_pago_id
            JOIN dipei.negocio n ON f.fk_negocio=n.negocio_id JOIN dipei.info_factura i ON i.info_id=f.fk_info_factura
            JOIN dipei.resolucion r ON f.fk_resolucion=r.resolucion_id
            WHERE $enNegocios AND factura_id = ?", [...$ids, $idFactura]);
    }

    /**
     * getFacturaDetalles: líneas con la descripción de los artículos y los medios de pago de cada compra.
     *
     * WCD-FIX-023: el programa original guarda en facturas_medios_pago.fk_compra_id el id del retiro, no el de la compra. Un pago
     * es de esos si coincide con una venta de ese id y ese valor; entonces se une por el retiro de la línea (fk_numero). Las
     * renovaciones y sobrecostos no tienen filas en esa tabla: antes salían con el pago de otra venta cuando los ids coincidían.
     *
     * @return list<stdClass>
     */
    public function detallesFactura(mixed $idFactura): array
    {
        return ConsultaCi::filas("SELECT factura_detalle_id, fk_factura, fk_compra, detalle_factura_descripcion, detalle_factura_meses, detalle_factura_valor,
            detalle_factura_iva, globus_numero, globus_negocio, cod_compra, globus_clase, detalle_factura_importado, cod_numero, fk_numero, fk_tipo_compra,
            (select string_agg(deco_descrip, ', ') from dipei.deco d where d.fk_compra=fd.fk_compra group by fk_compra) AS detalle,
            string_agg(tp.tipo_pago || ':' || mp.valor, ', ') AS medios_pago
            FROM dipei.factura_detalle fd LEFT JOIN dipei.facturas_medios_pago mp ON mp.fk_compra_id IN (fd.fk_compra, fd.fk_numero)
                AND fd.detalle_factura_descripcion NOT IN ('PRORROGA', 'SOBRECOSTO')
                AND mp.fk_compra_id = CASE WHEN EXISTS (SELECT 1 FROM dipei.retiro x WHERE x.retiro_id = mp.fk_compra_id AND x.retiro_tipo = 'V'
                    AND (x.retiro_valor_total = mp.valor OR EXISTS (SELECT 1 FROM dipei.retiro_detalle rd WHERE rd.fk_retiro = x.retiro_id AND rd.retiro_detalle_valor = mp.valor)))
                    THEN fd.fk_numero ELSE fd.fk_compra END
            LEFT JOIN dipei.tipo_pago tp ON tp.tipo_pago_id = mp.fk_tipo_pago
            WHERE fk_factura = ?
            GROUP BY factura_detalle_id, fk_factura, fk_compra, detalle_factura_descripcion, detalle_factura_meses, detalle_factura_valor, detalle_factura_iva,
            globus_numero, globus_negocio, cod_compra, globus_clase, detalle_factura_importado, cod_numero, fk_numero, fk_tipo_compra", [$idFactura]);
    }

    /**
     * WCD-REN-002 · Cómo se pagó una renovación y hasta cuándo queda cada contrato, por factura o, si no hubo, por la llave del
     * comprobante.
     *
     * @return array{descuento: float, efectivo: float, banco: float, contratos: list<stdClass>}|null
     */
    public function pagoRenovacion(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): ?array
    {
        $porFactura = ctype_digit((string) $idFactura);
        $filas = ConsultaCi::filas("SELECT p.prorroga_id AS id, c.compra_compra AS numero, to_char(c.compra_fechaco, 'FMDD') AS corte, to_char(p.prorroga_fecha_vence, 'DD/MM/YYYY') AS vence, k.caja_ingreso AS valor, k.caja_valor_banco AS banco
            FROM dipei.prorroga p JOIN dipei.compra c ON c.compra_id = p.fk_compra JOIN dipei.caja k ON k.caja_id = p.fk_caja
            WHERE p.prorroga_activa AND ".($porFactura ? 'p.fk_factura = ?' : 'p.prorroga_key = ? AND p.fk_tipo_compra = ? AND p.fk_nego = ?').' ORDER BY p.prorroga_id',
            $porFactura ? [$idFactura] : [$llave, $tipoCompra, $negocio]);
        if ($filas === []) {
            return null;
        }
        $banco = (float) array_sum(array_column($filas, 'banco'));
        $descuento = (float) array_sum($this->gracia->dados(array_map(intval(...), array_column($filas, 'id'))));

        return ['descuento' => $descuento, 'efectivo' => (float) array_sum(array_column($filas, 'valor')) - $banco - $descuento, 'banco' => $banco, 'contratos' => $filas];
    }

    /**
     * WCD-FIN-013 · Meses adelantados de una renovación, para el aviso del recibo: por factura o por la llave del comprobante.
     *
     * @return list<stdClass>
     */
    public function adelantos(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): array
    {
        $porFactura = ctype_digit((string) $idFactura);
        if ((! $porFactura && ! ctype_digit((string) $llave)) || ConsultaCi::fila("SELECT to_regclass('dipei.prorroga_adelanto') IS NOT NULL AS hay")?->hay !== 't') {
            return [];
        }

        return ConsultaCi::filas('SELECT c.compra_compra AS numero, a.meses, a.valor
            FROM dipei.prorroga_adelanto a JOIN dipei.prorroga p ON p.prorroga_id = a.fk_prorroga JOIN dipei.compra c ON c.compra_id = p.fk_compra
            WHERE p.prorroga_activa AND '.($porFactura ? 'p.fk_factura = ?' : 'p.prorroga_key = ? AND p.fk_tipo_compra = ? AND p.fk_nego = ?').' ORDER BY p.prorroga_id',
            $porFactura ? [$idFactura] : [$llave, $tipoCompra, $negocio]);
    }

    /**
     * WCD-UX-026 · Contratos que esta renovación sacó de remate, por factura o por la llave del comprobante.
     *
     * @return list<stdClass>
     */
    public function salidasRemate(mixed $idFactura, mixed $llave = null, mixed $tipoCompra = null, ?int $negocio = null): array
    {
        $porFactura = ctype_digit((string) $idFactura);
        if (! $porFactura && ! ctype_digit((string) $llave)) {
            return [];
        }
        $filas = ConsultaCi::filas('SELECT p.prorroga_id AS id FROM dipei.prorroga p WHERE p.prorroga_activa AND '.($porFactura ? 'p.fk_factura = ?' : 'p.prorroga_key = ? AND p.fk_tipo_compra = ? AND p.fk_nego = ?'),
            $porFactura ? [$idFactura] : [$llave, $tipoCompra, $negocio]);

        return $this->meses->salidasDe(array_map(fn (stdClass $f): int => (int) $f->id, $filas));
    }

    /** getProrroga: comprobante de una renovación por su llave, tipo y negocio. */
    public function prorroga(mixed $llave, mixed $tipoCompra, int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT prorroga_fecha as fecha, prorroga_valor as valor, prorroga_key as comprobante, i.negocio_nombre AS negocio,
            pie_comercial, impresora_pos
            FROM dipei.prorroga p JOIN dipei.negocio n ON p.fk_nego=n.negocio_id JOIN dipei.info_factura i ON i.info_id=p.fk_info_factura
            WHERE prorroga_key = ? AND fk_tipo_compra = ? AND fk_nego = ? AND prorroga_activa = 'true' LIMIT 1", [$llave, $tipoCompra, $negocio]);
    }

    /**
     * getProrrogaDetalles: contratos incluidos en la renovación (misma llave).
     *
     * @return list<stdClass>
     */
    public function detallesProrroga(mixed $llave, mixed $tipoCompra, int $negocio): array
    {
        return ConsultaCi::filas("SELECT compra_compra AS compra, p.prorroga_fecha_vence as vence,
            (p.prorroga_fecha_vence - (c.compra_plazo || ' month')::interval) as hasta, prorroga_valor AS valor, prorroga_meses as meses,
            prorroga_numero AS numero, persona_cedula
            FROM dipei.prorroga p JOIN dipei.compra c ON p.fk_compra=c.compra_id JOIN dipei.persona pe ON c.fk_persona=pe.persona_id
            WHERE prorroga_key = ? AND p.fk_tipo_compra = ? AND fk_nego = ? AND prorroga_activa = 'true'", [$llave, $tipoCompra, $negocio]);
    }

    /**
     * getRetiro: comprobante de un retiro o salida de almacén con el cliente.
     *
     * @param  list<int>  $negocios
     */
    public function retiro(mixed $idRetiro, array $negocios): ?stdClass
    {
        [$enNegocios, $ids] = $this->negocios('r.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT retiro_fecha as fecha, retiro_valor_total as valor, retiro_retiro as comprobante, i.negocio_nombre AS negocio,
            pie_comercial, impresora_pos, p.persona_cedula, CONCAT(p.persona_nombre,' ',p.persona_apellido) AS persona_nombre, p.persona_telefono
            FROM dipei.retiro r JOIN dipei.negocio n ON r.fk_negocio=n.negocio_id JOIN dipei.info_factura i ON i.info_id=r.fk_info_factura
            JOIN dipei.persona p ON p.persona_id=(COALESCE(r.fk_persona,(SELECT fk_persona FROM dipei.compra WHERE compra_id=r.fk_compra)))
            WHERE $enNegocios AND retiro_id = ? LIMIT 1", [...$ids, $idRetiro]);
    }

    /**
     * getRetiroDetalles: contratos incluidos en el retiro. Un retiro de vehículo no tiene retiro_detalle: sus valores
     * salen del propio retiro (antes el comprobante salía con TOTAL $0 y sin ítems; corrección del hilo de
     * conciliación, parche 0002 de Proyectodiamantes, sin publicar).
     *
     * @return list<stdClass>
     */
    public function detallesRetiro(mixed $idRetiro): array
    {
        $detalles = ConsultaCi::filas('SELECT compra_compra AS compra, compra_fecvenci AS vence, compra_feculpago AS hasta, retiro_detalle_sobrecosto AS valor,
            retiro_detalle_valor AS total, retiro_meses_vencido AS meses, retiro_retiro AS numero,
            (select string_agg(deco_descrip, \', \') from dipei.deco d where d.fk_compra=c.compra_id group by fk_compra) AS detalle
            FROM dipei.retiro_detalle r JOIN dipei.compra c ON r.fk_compra=c.compra_id JOIN dipei.retiro rt ON r.fk_retiro=rt.retiro_id
            WHERE fk_retiro = ?', [$idRetiro]);
        if ($detalles !== []) {
            return $detalles;
        }

        return ConsultaCi::filas('SELECT compra_compra AS compra, compra_fecvenci AS vence, compra_feculpago AS hasta, retiro_valor_sobre AS valor,
            retiro_valor_total AS total, retiro_meses_vencido AS meses, retiro_retiro AS numero,
            (select string_agg(concat_ws(\' \', vehiculo_clase, vehiculo_placa), \', \') from dipei.vehiculo v where v.fk_compra=c.compra_id and vehiculo_estado) AS detalle
            FROM dipei.retiro rt JOIN dipei.compra c ON rt.fk_compra=c.compra_id
            WHERE retiro_id = ? AND rt.fk_tipo_compra = 4', [$idRetiro]);
    }

    /**
     * getAbono: comprobante de un abono a separado con el cliente y el saldo.
     *
     * @param  list<int>  $negocios
     */
    public function abono(mixed $idAbono, array $negocios): ?stdClass
    {
        [$enNegocios, $ids] = $this->negocios('a.fk_negocio', $negocios);

        return ConsultaCi::fila("SELECT abono_fecha as fecha, abono_valor as valor, abono_numero as comprobante, abono_saldo as saldo, i.negocio_nombre AS negocio,
            pie_comercial, impresora_pos, p.persona_cedula, CONCAT(p.persona_nombre,' ',p.persona_apellido) AS persona_nombre, p.persona_telefono,
            s.separado_consecutivo AS separado, compra_compra as compra
            FROM dipei.abono a JOIN dipei.negocio n ON a.fk_negocio=n.negocio_id JOIN dipei.info_factura i ON i.info_id=a.fk_info_factura
            JOIN dipei.separado s ON a.fk_separado=s.separado_id JOIN dipei.compra c ON s.fk_compra=c.compra_id JOIN dipei.persona p ON p.persona_id=s.fk_persona
            WHERE $enNegocios AND abono_id = ? LIMIT 1", [...$ids, $idAbono]);
    }

    /** getDataCompra: compra y cliente del negocio de la sesión para el historial. */
    public function compra(mixed $compraId, int $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT compra_id, compra_compra AS compra, compra_fechaco, persona_cedula, persona_telefono, persona_nombre,
            i.negocio_nombre AS negocio, pie_comercial, impresora_pos
            FROM dipei.compra c JOIN dipei.negocio n ON c.fk_negocio=n.negocio_id JOIN dipei.info_factura i ON i.info_id=c.fk_info_factura
            JOIN dipei.persona pe ON c.fk_persona=pe.persona_id
            WHERE compra_id = ? AND c.fk_negocio = ?', [$compraId, $negocio]);
    }

    /**
     * getProrrogas: renovaciones activas de la compra, la más reciente primero.
     *
     * @return list<stdClass>
     */
    public function prorrogas(mixed $compraId): array
    {
        return ConsultaCi::filas("SELECT prorroga_fecha as fecha, prorroga_valor as valor, p.prorroga_fecha_vence as vence,
            (p.prorroga_fecha_vence - (c.compra_plazo || ' month')::interval) as hasta, prorroga_valor AS valor, prorroga_meses as meses, prorroga_numero AS numero
            FROM dipei.prorroga p JOIN dipei.compra c ON c.compra_id=p.fk_compra
            WHERE fk_compra = ? AND prorroga_activa = 'true' ORDER BY prorroga_fecha DESC", [$compraId]);
    }

    /** getNegocio: datos del negocio con su información de factura activa. */
    public function negocio(int $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT negocio_nombre AS negocio, negocio_nit AS nit, negocio_propietario AS propietario, negocio_direccion As direccion,
            negocio_telefono AS telefono, pie_comercial, impresora_pos
            FROM dipei.negocio n JOIN dipei.info_factura i ON i.fk_negocio=n.negocio_id WHERE negocio_id = ? AND info_estado = 'true'", [$negocio]);
    }

    /**
     * getResolucionesFechaMenor: resoluciones del negocio con facturas (tipos 1 y 2) en la fecha, con factura mínima,
     * máxima, cantidad y anuladas. Lista vacía si no hay (el original devolvía NULL).
     *
     * @return list<stdClass>
     */
    public function resolucionesDelDia(mixed $fecha, int $negocio, mixed $tipoResolucion, mixed $estado): array
    {
        [$filtro, $parametros] = $this->filtroResolucion($tipoResolucion, $estado);
        $dia = self::fechaSql($fecha);

        return ConsultaCi::filas("SELECT resolucion_id AS id, resolucion_codigo AS resolucion, MIN(factura_factura) AS minima,MAX(factura_factura) AS maxima,
            count(*) AS registros, now() AS fecha, resolucion_tipo AS rt,
            (SELECT COUNT(*) FROM dipei.factura f2 WHERE factura_fecha = ?::date AND f2.factura_estado=FALSE AND f2.fk_resolucion=f.fk_resolucion $filtro) AS anulados
            FROM dipei.factura f JOIN dipei.resolucion r ON f.fk_resolucion=r.resolucion_id
            WHERE f.fk_tipo_compra IN(1, 2) AND factura_fecha = ?::date $filtro AND f.fk_negocio=?
            GROUP BY resolucion_id, fk_resolucion ORDER BY resolucion_tipo ASC", [$dia, ...$parametros, $dia, ...$parametros, $negocio]);
    }

    /**
     * getFacturasFechaMenor: facturas (distintas por línea) de la resolución en la fecha.
     *
     * @return list<stdClass>
     */
    public function facturasDelDia(mixed $fecha, mixed $resolucion, mixed $estado): array
    {
        [$filtro, $parametros] = $this->filtroFacturas($fecha, $resolucion, $estado);

        return ConsultaCi::filas("SELECT DISTINCT factura_factura AS factura, factura_total AS valor, factura_estado AS estado,
            fd.detalle_factura_descripcion AS descripcion
            FROM dipei.factura f JOIN dipei.factura_detalle fd ON f.factura_id=fd.fk_factura
            WHERE f.fk_tipo_compra IN(1, 2) AND $filtro", $parametros);
    }

    /**
     * getSumaFacturasFechaMenor: suma de las facturas de la resolución en la fecha.
     *
     * @return list<stdClass>
     */
    public function sumaDelDia(mixed $fecha, mixed $resolucion, mixed $estado): array
    {
        [$filtro, $parametros] = $this->filtroFacturas($fecha, $resolucion, $estado);

        return ConsultaCi::filas("SELECT SUM(factura_total) AS total, SUM(factura_iva) AS iva, SUM(factura_subtotal) AS subtotal
            FROM dipei.factura f WHERE f.fk_tipo_compra IN(1, 2) AND $filtro", $parametros);
    }

    /**
     * getSumaFacturasFechaMenorAgrupadas: sumas de las ventas de la resolución en la fecha por oro / electrodomésticos.
     *
     * @return list<stdClass>
     */
    public function sumaAgrupadaDelDia(mixed $fecha, mixed $resolucion, mixed $estado): array
    {
        [$filtro, $parametros] = $this->filtroFacturas($fecha, $resolucion, $estado);

        return ConsultaCi::filas("SELECT SUM(detalle_factura_valor) AS total, SUM(detalle_factura_valor -(detalle_factura_valor / (1 + (detalle_factura_iva / 100)))) AS iva,
            SUM(detalle_factura_valor / (1 +(detalle_factura_iva / 100))) AS subtotal,
            CASE WHEN g.oro=TRUE THEN 'ORO Y JOYERIA' ELSE 'ELECTRODOMESTICOS' END AS grupo
            FROM dipei.factura f JOIN dipei.factura_detalle fd ON f.factura_id=fd.fk_factura JOIN dipei.deco d ON d.fk_compra=fd.fk_compra
            JOIN dipei.subgrupo s ON d.fk_subgrupo=s.subgrupo_id JOIN dipei.grupo g ON s.fk_grupo=g.grupo_id
            WHERE f.fk_tipo_compra IN(1, 2) AND $filtro AND d.deco_estado = true
            GROUP BY oro ORDER BY 4 DESC", $parametros);
    }

    /**
     * filtrarNegocios(): IN con los negocios permitidos (ninguno = 0, sin resultados).
     *
     * @param  list<int>  $negocios
     * @return array{0: string, 1: list<int>}
     */
    private function negocios(string $columna, array $negocios): array
    {
        $ids = array_values(array_filter(array_map('intval', $negocios))) ?: [0];

        return [$columna.' IN ('.implode(', ', array_fill(0, count($ids), '?')).')', $ids];
    }

    /**
     * Filtros opcionales de getResolucionesFechaMenor: tipo de resolución (texto) y estado (sql_booleano).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function filtroResolucion(mixed $tipoResolucion, mixed $estado): array
    {
        $filtro = '';
        $parametros = [];
        if ($tipoResolucion != '') {
            $filtro .= ' AND resolucion_tipo= ? ';
            $parametros[] = (string) $tipoResolucion;
        }
        if ($estado != '') {
            $texto = strtolower(trim(var_export($estado, true), "'"));
            $filtro .= ' AND factura_estado= '.(in_array($texto, ['true', 't', '1', 'on', 'si', 'yes'], true) ? 'TRUE' : 'FALSE');
        }

        return [$filtro, $parametros];
    }

    /**
     * Filtro de fecha, resolución y estado (si viene) de las consultas por resolución del día.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function filtroFacturas(mixed $fecha, mixed $resolucion, mixed $estado): array
    {
        $filtro = 'f.factura_fecha = ? AND f.fk_resolucion = ?';
        $parametros = [$fecha, $resolucion];
        if ($estado != '') {
            $filtro .= ' AND factura_estado = ?';
            $parametros[] = $estado;
        }

        return [$filtro, $parametros];
    }

    /** fecha_sql(): AAAA-MM-DD (o con /) válida; si no, la misma excepción que CodeIgniter. */
    private static function fechaSql(mixed $valor): string
    {
        $texto = trim((string) $valor);
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }
}
