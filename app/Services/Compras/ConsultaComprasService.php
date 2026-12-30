<?php

namespace App\Services\Compras;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas de una compra de compras/M_ConsultaCompras (Proyectodiamantes 3.9.0) que usan las pantallas de consulta y de
 * operaciones por AJAX: la compra con lo que debe a una fecha, sus artículos, vehículo, renovaciones, retiros, separados,
 * abonos y la cadena de contratos por abono a capital. Solo lectura.
 */
class ConsultaComprasService
{
    /**
     * M_ConsultaCompras::consultarCompra(): compra por número del negocio y tipo con cliente, avaluador, estado y los
     * meses que lleva a la fecha (a hoy si no se da). La última si hay varias.
     */
    public function compra(mixed $numero, mixed $negocio, mixed $tipoCompra, ?string $fecha = null): ?stdClass
    {
        // Igual que CI: la fecha validada va como literal (now() o 'AAAA-MM-DD '), así AGE() resuelve los mismos tipos.
        $hasta = $fecha === null ? 'now()' : "'".ComprasService::fecha($fecha)." '";
        $edad = "AGE($hasta, compra_fechaco)";
        $meses = "(CASE WHEN (DATE_PART('year', $edad) * 12 ) + DATE_PART('month', $edad) + CASE WHEN DATE_PART('days', $edad) > 0 THEN 1 ELSE 0 END > 0 THEN (DATE_PART('year', $edad) * 12 ) + DATE_PART('month', $edad) + CASE WHEN DATE_PART('days', $edad) > 0 THEN 1 ELSE 0 END ELSE 1 END) AS meses_activa";
        $uniones = 'FROM dipei.compra C JOIN dipei.persona P ON C.fk_persona = P.persona_id JOIN dipei.ciudad M ON M.ciudad_id = P.fk_ciudad
            JOIN dipei.estado D ON D.estado_id = M.fk_estado JOIN dipei.avaluador A ON C.fk_avaluador = A.avaluador_id
            JOIN dipei.estado_compra EC ON C.fk_estado_compra = EC.estado_compra_id JOIN dipei.tipo_compra TC ON C.fk_tipo_compra = TC.tipo_compra_id';
        $filtro = 'WHERE C.compra_compra = ? AND C.fk_negocio = ? AND tipo_compra_id = ? ORDER BY C.compra_id DESC LIMIT 1';
        if ($tipoCompra == 4) {
            return ConsultaCi::fila("SELECT C.compra_id, C.compra_compra, avaluador_id, avaluador_nombre, persona_id, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, estado_id, ciudad_id, C.compra_sobre, C.compra_valabon, C.compra_fechaco, C.compra_plazo, C.compra_fecvenci, C.compra_feculpago, C.compra_valorico, C.compra_valactual, C.compra_valsal, C.compra_valpro, C.compra_obser, C.compra_fechaorig, tipo_compra_id, descripcion_compra, estado_compra_id, estado_compra, fk_compra_origen AS compra_origen, $meses, (SELECT null) AS valor_min_venta_admin
                $uniones $filtro", [$numero, $negocio, $tipoCompra]);
        }

        return ConsultaCi::fila('SELECT C.compra_id, C.compra_compra, avaluador_id, avaluador_nombre, persona_id, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, estado_id, ciudad_id, C.compra_sobre, C.compra_valabon, C.compra_fechaco, C.compra_plazo, C.compra_fecvenci, C.compra_feculpago, '.CapitalContrato::original('c')." AS compra_valorico, C.compra_valactual, C.compra_valsal, C.compra_valpro, C.compra_fechaorig, tipo_compra_id, descripcion_compra, estado_compra_id, estado_compra, fk_compra_origen AS compra_origen, DC.deco_valor_min_admin AS valor_min_venta_admin, $meses,
            C.fk_persona, C.fk_negocio, C.fk_usuario, C.fk_avaluador, C.fk_tipo_compra, C.compra_fechaco, C.compra_obser, fk_estado_compra
            $uniones JOIN dipei.deco DC ON DC.fk_compra = C.compra_id $filtro", [$numero, $negocio, $tipoCompra]);
    }

    /** Meses empezados del contrato a una fecha, los mismos con los que cobran las funciones de la base. */
    public function mesesALaFecha(mixed $compraId, string $fecha): int
    {
        return (int) ConsultaCi::fila('SELECT meses FROM dipei.fn_compra_liquidacion(?::integer, ?::date)', [$compraId, ComprasService::fecha($fecha)])?->meses;
    }

    /**
     * Artículos activos de la compra.
     *
     * @return list<stdClass>
     */
    public function detalle(mixed $compraId, mixed $negocio): array
    {
        return ConsultaCi::filas('SELECT C.compra_id AS compra, G.grupo_id, G.grupo_nombre AS grupo, SG.subgrupo_id, SG.subgrupo_nombre AS subgrupo, D.deco_descrip AS descripcion, D.deco_conse AS item, D.deco_peso AS peso, D.deco_valor AS valor, D.deco_valminven AS minimo, D.deco_valsal AS valsal, SG.subgrupo_iva AS iva, compra_valsal AS venta, D.deco_peso_oro, D.deco_estado, deco_valor_min_admin, C.compra_obser, C.compra_sobre, C.compra_plazo, D.fk_subgrupo,
            (SELECT MAX(fk_compra) FROM dipei.deco) AS ultimo_fk_compraid
            FROM dipei.compra C JOIN dipei.deco D ON C.compra_id = D.fk_compra JOIN dipei.subgrupo SG ON D.fk_subgrupo = SG.subgrupo_id
            JOIN dipei.grupo G ON G.grupo_id = SG.fk_grupo
            WHERE C.compra_id = ? AND C.fk_negocio = ? AND D.deco_estado = ? ORDER BY D.deco_conse ASC', [$compraId, $negocio, 'true']);
    }

    /**
     * Vehículo activo de la compra.
     *
     * @return list<stdClass>
     */
    public function vehiculo(mixed $compraId, mixed $negocio): array
    {
        return ConsultaCi::filas('SELECT * FROM dipei.vehiculo WHERE fk_compra = ? AND fk_negocio = ? AND vehiculo_estado = ?', [$compraId, $negocio, 'true']);
    }

    /**
     * Renovaciones de la compra; en contratos (tipo 1) el número es el de la factura si la tiene.
     *
     * @return list<stdClass>
     */
    public function renovaciones(mixed $compraId, mixed $negocio, mixed $tipo): array
    {
        if ($tipo == 1) {
            return ConsultaCi::filas('SELECT prorroga_id, prorroga_fecha, prorroga_valor, prorroga_meses, prorroga_activa, prorroga_importado, prorroga_fecha_vence, COALESCE(factura_factura, prorroga_numero) AS prorroga_numero
                FROM dipei.prorroga P LEFT JOIN dipei.factura F ON F.factura_id = P.fk_factura WHERE fk_compra = ? AND fk_nego = ?', [$compraId, $negocio]);
        }

        return ConsultaCi::filas('SELECT * FROM dipei.prorroga P WHERE fk_compra = ? AND fk_nego = ?', [$compraId, $negocio]);
    }

    /**
     * Retiros o ventas de la compra (por retiro_detalle); en contratos (tipo 1) el número es el de la factura.
     *
     * @return list<stdClass>
     */
    public function retiros(mixed $compraId, mixed $negocio, mixed $tipo): array
    {
        if ($tipo == 1) {
            return ConsultaCi::filas('SELECT retiro_id, retiro_fecha, retiro_valor_sobre, retiro_valor_total, retiro_tipo, retiro_meses_vencido, retiro_observacion, retiro_estado, retiro_remate, retiro_retiro, retiro_compra, fk_factura, retiro_fecha_creacion, COALESCE(factura_factura, retiro_retiro) AS retiro_retiro
                FROM dipei.retiro R LEFT JOIN dipei.factura F ON F.factura_id = R.fk_factura LEFT JOIN dipei.retiro_detalle rd ON rd.fk_retiro=R.retiro_id
                WHERE rd.fk_compra = ? AND R.fk_negocio = ?', [$compraId, $negocio]);
        }

        return ConsultaCi::filas('SELECT * FROM dipei.retiro R LEFT JOIN dipei.retiro_detalle rd ON rd.fk_retiro=R.retiro_id WHERE rd.fk_compra = ? AND R.fk_negocio = ?', [$compraId, $negocio]);
    }

    /**
     * Separados de la compra directa.
     *
     * @return list<stdClass>
     */
    public function separados(mixed $compraId, mixed $negocio): array
    {
        return ConsultaCi::filas('SELECT * FROM dipei.separado WHERE fk_compra = ? AND fk_negocio = ?', [$compraId, $negocio]);
    }

    /**
     * Abonos a los separados de la compra directa.
     *
     * @return list<stdClass>
     */
    public function abonos(mixed $compraId, mixed $negocio): array
    {
        return ConsultaCi::filas('SELECT * FROM dipei.abono A JOIN dipei.separado S ON A.fk_separado = S.separado_id WHERE S.fk_compra = ? AND A.fk_negocio = ?', [$compraId, $negocio]);
    }

    /**
     * M_ConsultaCompras::consultarHistorialAbonosCompleto(): los contratos de origen, la compra y los que nacieron de ella
     * por abono a capital, sin repetidos, cada uno con sus retiros. Los abonos que bajaron el capital del mismo contrato (FIN-007)
     * van en `abonos_capital`, solo cuando los hay (WCD-FIX-052).
     *
     * @return list<array<string, mixed>>
     */
    public function historialAbono(mixed $compraId, mixed $negocio): array
    {
        $historial = [];
        $actual = $this->compraConAbono($compraId, $negocio);
        if ($actual) {
            $historial = array_merge($this->historialAtras($actual['compra_fk_origen'] ?? null, $negocio), [$actual], $this->historialAdelante($compraId, $negocio));
        }
        $unico = [];
        $vistos = [];
        foreach ($historial as $item) {
            if (! in_array($item['compra_id'], $vistos)) {
                $abonos = $this->abonosDelContrato($item['compra_id']);
                $unico[] = $abonos ? $item + ['abonos_capital' => $abonos] : $item;
                $vistos[] = $item['compra_id'];
            }
        }

        return $unico;
    }

    /**
     * Abonos que bajaron el capital del mismo contrato, del primero al último. La tabla solo existe con el SQL de FIN-007.
     *
     * @return list<stdClass>
     */
    private function abonosDelContrato(mixed $compraId): array
    {
        if (ConsultaCi::fila("SELECT to_regclass('dipei.abono_capital') IS NOT NULL AS hay")?->hay !== 't') {
            return [];
        }

        return ConsultaCi::filas("SELECT to_char(abono_fecha, 'YYYY-MM-DD') AS fecha, abono_valor AS valor, capital_antes, capital_despues, abono_activo AS activo
            FROM dipei.abono_capital WHERE fk_compra = ? ORDER BY abono_capital_id", [$compraId]);
    }

    /**
     * Número del contrato que originó la compra por abono a capital, o el texto de por qué no hay.
     */
    public function abonoOrigen(mixed $numero, mixed $negocio, mixed $tipo): string
    {
        $compra = ConsultaCi::fila('SELECT compra_id FROM dipei.compra WHERE compra_compra = ? AND fk_negocio = ? AND fk_tipo_compra = ?', [$numero, $negocio, $tipo]);
        if (! $compra) {
            return 'No se encontró la compra.';
        }
        $relacion = ConsultaCi::fila('SELECT cra.compra_fk_origen FROM dipei.compra_rel_abono cra WHERE cra.compra_fk_abono = ? AND cra.compra_fk_negocio = ?', [$compra->compra_id, $negocio]);
        if (! $relacion || ! isset($relacion->compra_fk_origen)) {
            return 'No fue creado por un abono.';
        }
        $original = ConsultaCi::fila('SELECT c.compra_compra FROM dipei.compra c WHERE c.compra_id = ? AND c.fk_negocio = ?', [$relacion->compra_fk_origen, $negocio]);

        return $original && isset($original->compra_compra) ? $original->compra_compra : 'No se encontró el contrato original.';
    }

    /**
     * Meses entre el contrato y su retiro activo (mismo conteo que meses_activa). Se une por fk_compra: el original usa
     * retiro_compra, que es el número del contrato y no su id, y toma el retiro de otro (WCD-FIX-025).
     */
    public function mesesHastaRetiro(mixed $compraId): int
    {
        $edad = 'AGE(retiro_fecha, compra_fechaco)';
        $fila = ConsultaCi::fila("SELECT COALESCE((CASE WHEN (DATE_PART('year', $edad) * 12 ) + DATE_PART('month', $edad) + CASE WHEN DATE_PART('days', $edad) > 0 THEN 1 ELSE 0 END > 0 THEN (DATE_PART('year', $edad) * 12 ) + DATE_PART('month', $edad) + CASE WHEN DATE_PART('days', $edad) > 0 THEN 1 ELSE 0 END ELSE 1 END), 0) AS meses_activa
            FROM dipei.compra JOIN dipei.retiro ON fk_compra = compra_id
            WHERE compra_id = ? AND retiro_estado = ? ORDER BY retiro_id DESC LIMIT 1", [$compraId, 'true']);

        return $fila ? (int) $fila->meses_activa : 0;
    }

    /** @return array<string, mixed>|null */
    private function compraConAbono(mixed $compraId, mixed $negocio): ?array
    {
        $fila = ConsultaCi::fila('SELECT c.compra_id, c.compra_compra, c.compra_valactual, c.compra_fechaco, cra.total_abono, cra.compra_fk_origen
            FROM dipei.compra c LEFT JOIN dipei.compra_rel_abono cra ON cra.compra_fk_abono = c.compra_id WHERE c.compra_id = ? AND c.fk_negocio = ?', [$compraId, $negocio]);
        if (! $fila) {
            return null;
        }
        $compra = (array) $fila;
        $compra['data'] = $this->retirosConFactura($compraId, $negocio);

        return $compra;
    }

    /**
     * Contratos que nacieron de la compra por abono, recursivamente. Como en CI, la unión compara compra_fk_abono con
     * el número (compra_compra), no con compra_id.
     *
     * @return list<array<string, mixed>>
     */
    private function historialAdelante(mixed $origenId, mixed $negocio): array
    {
        $adelante = [];
        $filas = ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, c.compra_valactual, c.compra_fechaco, cra.total_abono
            FROM dipei.compra c JOIN dipei.compra_rel_abono cra ON cra.compra_fk_abono = c.compra_compra WHERE cra.compra_fk_origen = ? AND c.fk_negocio = ? ORDER BY c.compra_compra ASC', [$origenId, $negocio]);
        foreach ($filas as $fila) {
            $compra = (array) $fila;
            $compra['data'] = $this->retirosConFactura($compra['compra_id'], $negocio);
            $adelante[] = $compra;
            $adelante = array_merge($adelante, $this->historialAdelante($compra['compra_id'], $negocio));
        }

        return $adelante;
    }

    /**
     * Contratos de origen de la cadena, del más antiguo al más reciente.
     *
     * @return list<array<string, mixed>>
     */
    private function historialAtras(mixed $origenId, mixed $negocio): array
    {
        $atras = [];
        $actual = $origenId;
        while ($actual) {
            $anterior = $this->compraConAbono($actual, $negocio);
            if (! $anterior) {
                break;
            }
            $atras[] = $anterior;
            $actual = $anterior['compra_fk_origen'];
        }

        return array_reverse($atras);
    }

    /** @return list<array<string, mixed>> */
    private function retirosConFactura(mixed $compraId, mixed $negocio): array
    {
        return array_map(fn (stdClass $fila): array => (array) $fila, ConsultaCi::filas('SELECT retiro_id, retiro_compra, retiro_valor_total, retiro_fecha, retiro_meses_vencido, retiro_retiro, retiro_fecha_creacion, F.factura_factura as factura_numero
            FROM dipei.retiro R LEFT JOIN dipei.factura F ON F.factura_id = R.fk_factura LEFT JOIN dipei.retiro_detalle rd ON rd.fk_retiro = R.retiro_id
            WHERE rd.fk_compra = ? AND R.fk_negocio = ?', [$compraId, $negocio]));
    }
}
