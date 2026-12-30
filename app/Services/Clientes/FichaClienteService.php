<?php

namespace App\Services\Clientes;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Ficha del Cliente (permiso 107): todo lo del cliente en el negocio de la sesión, de solo lectura.
 * Mismo SQL que clientes/M_FichaCliente (Proyectodiamantes 3.9.0). Cada lista trae como máximo LIMITE filas
 * (las más recientes).
 */
class FichaClienteService
{
    public const LIMITE = 300;

    /** Cliente por documento exacto con su ciudad (null si no existe). */
    public function persona(string $cedula): ?stdClass
    {
        return ConsultaCi::fila('SELECT p.persona_id, p.persona_cedula, p.persona_nombre, p.persona_apellido, p.persona_telefono,
				p.persona_direccion, p.persona_email, p.persona_fecha, c.ciudad_nombre AS ciudad
			FROM dipei.persona p LEFT JOIN dipei.ciudad c ON c.ciudad_id = p.fk_ciudad
			WHERE p.persona_cedula = ?', [$cedula]);
    }

    /**
     * Contratos (tipos 1, 3, 4) del cliente: número, tipo, estado, fechas, valores, artículos o placa.
     *
     * @return array<int, stdClass>
     */
    public function contratos(int $negocio, int $persona): array
    {
        return ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.fk_estado_compra, e.estado_compra AS estado, c.compra_estado,
				c.compra_fechaco, c.compra_fecvenci, c.compra_plazo, '.CapitalContrato::original('c')." AS compra_valorico, c.compra_valactual, c.compra_valpro, c.compra_valabon,
				coalesce((SELECT string_agg(d.deco_descrip, ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado),
				         (SELECT 'PLACA ' || v.vehiculo_placa || ' ' || coalesce(v.vehiculo_marca, '') FROM dipei.vehiculo v WHERE v.fk_compra = c.compra_id AND v.vehiculo_estado LIMIT 1)) AS descripcion
			FROM dipei.compra c LEFT JOIN dipei.estado_compra e ON e.estado_compra_id = c.fk_estado_compra
			WHERE c.fk_negocio = ? AND c.fk_persona = ? AND c.fk_tipo_compra IN (1, 3, 4)
			ORDER BY c.compra_fechaco DESC, c.compra_id DESC LIMIT ".self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Renovaciones (prórrogas) de los contratos del cliente.
     *
     * @return array<int, stdClass>
     */
    public function renovaciones(int $negocio, int $persona): array
    {
        return ConsultaCi::filas('SELECT r.prorroga_id, r.prorroga_fecha, r.prorroga_valor, r.prorroga_meses, r.prorroga_activa, r.prorroga_fecha_vence,
				c.compra_compra, c.fk_tipo_compra, f.factura_factura
			FROM dipei.prorroga r JOIN dipei.compra c ON c.compra_id = r.fk_compra LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura
			WHERE c.fk_negocio = ? AND c.fk_persona = ?
			ORDER BY r.prorroga_fecha DESC, r.prorroga_id DESC LIMIT '.self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Retiros del cliente (C retroventa, V venta, R remate, D/M retiro de vencido) y sus compras en el almacén.
     *
     * @return array<int, stdClass>
     */
    public function retiros(int $negocio, int $persona): array
    {
        return ConsultaCi::filas("SELECT r.retiro_id, r.retiro_fecha, r.retiro_tipo, r.retiro_valor_total, r.retiro_valor_sobre, r.retiro_estado,
				c.compra_compra, c.fk_tipo_compra, f.factura_factura,
				(SELECT string_agg(d.deco_descrip, ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS descripcion
			FROM dipei.retiro r JOIN dipei.compra c ON c.compra_id = r.fk_compra LEFT JOIN dipei.factura f ON f.factura_id = r.fk_factura
			WHERE r.fk_negocio = ? AND r.fk_persona = ?
			ORDER BY r.retiro_fecha DESC, r.retiro_id DESC LIMIT ".self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Separados del cliente con su saldo.
     *
     * @return array<int, stdClass>
     */
    public function separados(int $negocio, int $persona): array
    {
        return ConsultaCi::filas("SELECT s.separado_id, s.separado_fecha, s.separado_fecha_max, s.separado_valor, s.separado_abono, s.separado_saldo,
				s.separado_estado, s.separado_cancelado, c.compra_compra, c.fk_tipo_compra, c.fk_estado_compra,
				(SELECT string_agg(d.deco_descrip, ', ' ORDER BY d.deco_conse) FROM dipei.deco d WHERE d.fk_compra = c.compra_id AND d.deco_estado) AS descripcion
			FROM dipei.separado s JOIN dipei.compra c ON c.compra_id = s.fk_compra
			WHERE s.fk_negocio = ? AND s.fk_persona = ?
			ORDER BY s.separado_fecha DESC, s.separado_id DESC LIMIT ".self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Facturas del cliente (renovaciones, retroventas, ventas) con su estado electrónico.
     *
     * @return array<int, stdClass>
     */
    public function facturas(int $negocio, int $persona): array
    {
        return ConsultaCi::filas('SELECT f.factura_id, f.factura_factura, f.factura_fecha, f.factura_total, f.factura_estado, f.fe_estado, f.fk_tipo_compra
			FROM dipei.factura f WHERE f.fk_negocio = ? AND f.fk_persona = ?
			ORDER BY f.factura_fecha DESC, f.factura_id DESC LIMIT '.self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Ingresos y egresos de caja a nombre del cliente.
     *
     * @return array<int, stdClass>
     */
    public function movimientos(int $negocio, int $persona): array
    {
        return ConsultaCi::filas('SELECT m.movimiento_id, m.movimiento_numero, m.movimiento_tipo, m.movimiento_fecha, m.movimiento_valor,
				m.movimiento_descripcion, m.movimiento_activo, trim(mt.movimiento_tipo_nombre) AS concepto
			FROM dipei.movimiento m JOIN dipei.movimiento_tipo mt ON mt.movimiento_tipo_id = m.fk_movimiento_tipo
			WHERE m.fk_negocio = ? AND m.fk_persona = ?
			ORDER BY m.movimiento_fecha DESC, m.movimiento_id DESC LIMIT '.self::LIMITE, [$negocio, $persona]);
    }

    /**
     * Totales del cliente en el negocio (sobre todas sus filas, no solo las listadas).
     */
    public function totales(int $negocio, int $persona): ?stdClass
    {
        return ConsultaCi::fila('SELECT
				(SELECT count(*) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND fk_estado_compra = 1) AS vigentes,
				(SELECT coalesce(sum(compra_valactual), 0) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND fk_estado_compra = 1) AS capital_vigente,
				(SELECT count(*) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4)) AS contratos,
				(SELECT coalesce(sum('.CapitalContrato::original('compra')."), 0) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4)) AS prestado,
				(SELECT count(*) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado AND fk_tipo_compra IN (1, 3, 4) AND fk_estado_compra = 8) AS en_remate,
				(SELECT count(*) FROM dipei.prorroga r JOIN dipei.compra c ON c.compra_id = r.fk_compra WHERE c.fk_negocio = ? AND c.fk_persona = ? AND r.prorroga_activa) AS renovaciones,
				(SELECT coalesce(sum(r.prorroga_valor), 0) FROM dipei.prorroga r JOIN dipei.compra c ON c.compra_id = r.fk_compra WHERE c.fk_negocio = ? AND c.fk_persona = ? AND r.prorroga_activa) AS valor_renovaciones,
				(SELECT count(*) FROM dipei.retiro WHERE fk_negocio = ? AND fk_persona = ? AND retiro_estado AND retiro_tipo <> 'V') AS retiros,
				(SELECT count(*) FROM dipei.retiro WHERE fk_negocio = ? AND fk_persona = ? AND retiro_estado AND retiro_tipo = 'V') AS compras,
				(SELECT coalesce(sum(retiro_valor_total), 0) FROM dipei.retiro WHERE fk_negocio = ? AND fk_persona = ? AND retiro_estado AND retiro_tipo = 'V') AS valor_compras,
				(SELECT count(*) FROM dipei.separado WHERE fk_negocio = ? AND fk_persona = ? AND separado_estado AND separado_saldo > 0) AS separados,
				(SELECT coalesce(sum(separado_saldo), 0) FROM dipei.separado WHERE fk_negocio = ? AND fk_persona = ? AND separado_estado AND separado_saldo > 0) AS saldo_separados,
				(SELECT min(compra_fechaco) FROM dipei.compra WHERE fk_negocio = ? AND fk_persona = ? AND compra_estado) AS cliente_desde", array_merge(...array_fill(0, 13, [$negocio, $persona])));
    }
}
