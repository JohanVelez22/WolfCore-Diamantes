<?php

namespace App\Services\Informes;

use App\Services\Dashboard\CifrasTableroService;
use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Informe de caja (Operaciones Diarias): movimientos de dipei.caja, saldos y operaciones por tipo.
 * Traducción 1:1 de M_CajaDiario (Proyectodiamantes 3.9.0): mismas condiciones, mismo orden y mismos
 * GROUP BY. Solo lectura. Las fechas llegan ya validadas por el controlador (fechas_validas).
 *
 * Criterio único de caja (helpers/caja_helper.php): el informe "Mayor" (5) cuenta todos los tipos de
 * compra; cualquier otro, solo los de menores (1 y 2). Los saldos no se filtran: son el efectivo total.
 */
class CajaDiarioService
{
    private ?bool $medioPago = null;

    /**
     * dipei.caja tiene el medio de pago (sql/2026-11_diamante_medio_pago.sql).
     */
    public function conMedioPago(): bool
    {
        if ($this->medioPago === null) {
            $fila = ConsultaCi::fila("SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'caja' AND column_name = 'caja_medio') AS hay");
            $this->medioPago = $fila !== null && $fila->hay === 't';
        }

        return $this->medioPago;
    }

    /**
     * Movimientos de caja de un día con su tipo y usuario.
     *
     * @return list<stdClass>
     */
    public function cajaDetallado(int $negocioId, string $informeTipo, string $fecha): array
    {
        $medio = $this->conMedioPago() ? 'c.caja_medio, c.caja_valor_banco' : "'EFECTIVO' AS caja_medio, 0 AS caja_valor_banco";
        $sql = 'SELECT caja_id, ct.caja_tipo, caja_descripcion, caja_vinicial, caja_vsobre, caja_ingreso, caja_egreso, caja_fecha, caja_activa,
				cod_compra, cod_numero, u.usuario_usuario, '.$medio.'
			FROM dipei.caja c
			JOIN dipei.caja_tipo ct ON c.fk_caja_tipo = ct.caja_tipo_id
			LEFT JOIN dipei.usuario u ON c.fk_usuario = u.usuario_id
			WHERE '.$this->filtroTipos($informeTipo).'c.fk_negocio = ? AND caja_fecha = ?
			ORDER BY ct.caja_operacion ASC, ct.caja_tipo_id ASC, c.cod_compra ASC';

        return ConsultaCi::filas($sql, [$negocioId, $fecha]);
    }

    /**
     * Caja activa entre dos fechas sumada por tipo de caja.
     *
     * @return list<stdClass> ingresos, egresos, inicial, sobrecosto, caja_tipo, caja_operacion
     */
    public function cajaAcumulado(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT sum(caja_ingreso) AS ingresos, sum(caja_egreso) AS egresos, sum(caja_vinicial) AS inicial, sum(caja_vsobre) AS sobrecosto,
				caja_tipo, caja_operacion
			FROM dipei.caja c
			JOIN dipei.caja_tipo ct ON c.fk_caja_tipo = ct.caja_tipo_id
			WHERE '.$this->filtroTipos($informeTipo).'fk_negocio = ? AND caja_fecha >= ? AND caja_fecha <= ? AND caja_activa = true
			GROUP BY caja_tipo_id
			ORDER BY caja_operacion ASC, caja_tipo ASC';

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Igual que cajaAcumulado pero también por día.
     *
     * @return list<stdClass>
     */
    public function cajaAcumuladoFechas(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT sum(caja_ingreso) AS ingresos, sum(caja_egreso) AS egresos, sum(caja_vinicial) AS inicial, sum(caja_vsobre) AS sobrecosto,
				caja_fecha, caja_tipo, caja_operacion
			FROM dipei.caja c
			JOIN dipei.caja_tipo ct ON c.fk_caja_tipo = ct.caja_tipo_id
			WHERE '.$this->filtroTipos($informeTipo).'fk_negocio = ? AND caja_fecha >= ? AND caja_fecha <= ? AND caja_activa = true
			GROUP BY caja_tipo_id, caja_fecha
			ORDER BY caja_fecha ASC, caja_operacion ASC, caja_tipo ASC';

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Saldo de caja antes de la fecha: efectivo total del negocio (todas las filas activas).
     */
    public function saldoInicial(int $negocioId, string $fecha): ?string
    {
        return ConsultaCi::fila('SELECT sum(caja_ingreso-caja_egreso) AS total FROM dipei.caja c WHERE fk_negocio = ? AND caja_fecha < ? AND caja_activa = true',
            [$negocioId, $fecha])?->total;
    }

    /**
     * Saldo de caja hasta la fecha incluida: efectivo total del negocio.
     */
    public function saldoFinal(int $negocioId, string $fecha): ?string
    {
        return ConsultaCi::fila('SELECT sum(caja_ingreso-caja_egreso) AS total FROM dipei.caja c WHERE fk_negocio = ? AND caja_fecha <= ? AND caja_activa = true',
            [$negocioId, $fecha])?->total;
    }

    /**
     * Renovaciones entre fechas con su contrato.
     *
     * @return list<stdClass>
     */
    public function renovaciones(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT compra_compra, compra_fechaco AS compra_fecha, compra_fecvenci AS compra_vencimiento, prorroga_fecha, prorroga_valor,
				prorroga_meses, prorroga_activa, prorroga_numero
			FROM dipei.prorroga P
			JOIN dipei.compra C ON C.compra_id = P.fk_compra
			WHERE '.($informeTipo == '1' ? 'P.fk_tipo_compra IN (1) AND ' : '').'P.fk_nego = ? AND prorroga_fecha >= ? AND prorroga_fecha <= ?
			ORDER BY prorroga_fecha ASC, prorroga_numero ASC';

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Retiros (no ventas) entre fechas con su contrato.
     *
     * @return list<stdClass>
     */
    public function retroventas(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT compra_compra, compra_fechaco AS compra_fecha, retiro_fecha, retiro_valor_sobre, retiro_valor_total, retiro_tipo,
				retiro_meses_vencido, retiro_estado, retiro_retiro
			FROM dipei.retiro R
			JOIN dipei.compra C ON C.compra_id = R.fk_compra
			WHERE '.($informeTipo == '1' ? 'R.fk_tipo_compra = 1 AND ' : '')."R.fk_negocio = ? AND retiro_fecha >= ? AND retiro_fecha <= ? AND retiro_tipo NOT IN ('V')
			ORDER BY retiro_fecha ASC, retiro_retiro ASC";

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Contratos recibidos (creados) entre fechas con cliente y avaluador.
     *
     * @return list<stdClass>
     */
    public function recibidos(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT compra_compra, avaluador_nombre, persona_cedula, persona_nombre, persona_apellido, compra_sobre, compra_fechaco, compra_plazo,
				compra_fecvenci, '.CapitalContrato::original('c', 'compra_valactual').' AS compra_valactual, '.CapitalContrato::pagado('c').' AS compra_valpro, compra_estado, fk_estado_compra
			FROM dipei.compra C
			JOIN dipei.persona P ON C.fk_persona = P.persona_id
			JOIN dipei.avaluador A ON C.fk_avaluador = A.avaluador_id
			WHERE '.($informeTipo == '1' ? 'C.fk_tipo_compra = 1' : 'C.fk_tipo_compra IN (1, 3, 4)').'
			  AND C.fk_negocio = ? AND C.compra_fechaco >= ? AND C.compra_fechaco <= ?
			ORDER BY C.compra_fechaco ASC, C.compra_compra ASC';

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Ventas (retiro tipo V) entre fechas con el detalle de cada compra.
     *
     * @return list<stdClass>
     */
    public function ventas(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT compra_compra, compra_fechaco AS compra_fecha, compra_valactual AS compra_valor, retiro_fecha,
				retiro_detalle_sobrecosto AS retiro_valor_sobre, retiro_detalle_valor AS retiro_valor_total, retiro_estado, retiro_retiro
			FROM dipei.retiro R
			JOIN dipei.retiro_detalle RD ON R.retiro_id = RD.fk_retiro
			JOIN dipei.compra C ON C.compra_id = RD.fk_compra
			WHERE '.($informeTipo == '1' ? "R.fk_tipo_compra IN ('1', '2') AND " : '')."R.fk_negocio = ? AND retiro_fecha >= ? AND retiro_fecha <= ? AND retiro_tipo = 'V'
			ORDER BY retiro_fecha ASC, retiro_retiro ASC";

        return ConsultaCi::filas($sql, [$negocioId, $desde, $hasta]);
    }

    /**
     * Ventas de oro por gramo (caja tipo 24; con mayores también 25 y 26) con artículos y peso.
     *
     * @return list<stdClass>
     */
    public function detalladoGramo(int $negocioId, string $informeTipo, string $desde, string $hasta): array
    {
        $sql = 'SELECT cod_compra, cod_numero, caja_tipo AS "Venta", caja_vinicial, caja_vsobre, caja_ingreso, deco_descrip, subgrupo_nombre, deco_peso AS peso
			FROM dipei.caja CJ
			JOIN dipei.compra C ON CJ.fk_compra = C.compra_id
			JOIN dipei.negocio N ON CJ.fk_negocio = N.negocio_id
			JOIN dipei.deco D ON C.compra_id = D.fk_compra
			JOIN dipei.subgrupo S ON D.fk_subgrupo = S.subgrupo_id
			JOIN dipei.tipo_compra T ON CJ.fk_tipo_compra = T.tipo_compra_id
			JOIN dipei.caja_tipo CT ON CJ.fk_caja_tipo = CT.caja_tipo_id
			WHERE caja_fecha >= ? AND caja_fecha <= ? AND N.negocio_id = ? AND caja_activa = true
			  AND '.($informeTipo == '1' ? 'fk_caja_tipo = 24' : 'fk_caja_tipo IN (24, 25, 26)').'
			ORDER BY negocio_globus ASC, compra_fechaco DESC';

        return ConsultaCi::filas($sql, [$desde, $hasta, $negocioId]);
    }

    /**
     * Ingresos ($tipoMovimiento 1) o egresos (-1) entre fechas con cliente y concepto.
     *
     * @return list<stdClass>
     */
    public function movimientos(int $negocioId, string $informeTipo, int $tipoMovimiento, string $desde, string $hasta): array
    {
        $sql = 'SELECT movimiento_numero, movimiento_fecha, movimiento_tipo_nombre, movimiento_tipo, movimiento_descripcion, movimiento_valor,
				movimiento_activo, persona_cedula, persona_nombre, persona_apellido
			FROM dipei.movimiento M
			JOIN dipei.persona P ON M.fk_persona = P.persona_id
			JOIN dipei.movimiento_tipo MT ON M.fk_movimiento_tipo = MT.movimiento_tipo_id
			WHERE '.($informeTipo == '1' ? 'M.fk_tipo_compra = 1' : 'M.fk_tipo_compra IN (1, 3, 4)').'
			  AND fk_negocio = ? AND movimiento_tipo = ? AND movimiento_fecha >= ? AND movimiento_fecha <= ?
			ORDER BY movimiento_fecha ASC, movimiento_numero ASC';

        return ConsultaCi::filas($sql, [$negocioId, $tipoMovimiento, $desde, $hasta]);
    }

    /**
     * Condición del criterio único de caja (con " AND " al final) o '' para el informe Mayor.
     */
    private function filtroTipos(string $informeTipo): string
    {
        return $informeTipo === '5' ? '' : 'c.fk_tipo_compra IN ('.implode(',', CifrasTableroService::TIPOS_COMPRA_MENOR).') AND ';
    }
}
