<?php

namespace App\Services\Movimientos;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Cierre de Caja y arqueo (permiso 106; reabrir 108): movimientos/M_CierreCaja de Proyectodiamantes 3.9.0, mismo SQL.
 * Tabla dipei.caja_cierre (sql/2026-11_modificar_movimientos.sql). Las cifras del sistema salen de dipei.caja igual
 * que el Informe de Caja: saldo inicial = suma (ingreso - egreso) de la caja activa antes del día; ingresos/egresos =
 * caja activa del día; saldo del sistema = inicial + ingresos - egresos. Efectivo esperado = saldo del sistema - lo
 * cobrado ese día por banco (caja_valor_banco y, para ventas anteriores a esa columna, sus medios de pago).
 * Diferencia = contado - esperado. Fórmulas: docs/enterprise/FINANCIAL-FORMULAS.md §8.
 */
class CierreCajaService
{
    /** Billetes y monedas de Colombia para el arqueo (clave del formulario => valor). */
    public const DENOMINACIONES = [
        'b100000' => 100000, 'b50000' => 50000, 'b20000' => 20000, 'b10000' => 10000, 'b5000' => 5000, 'b2000' => 2000,
        'b1000' => 1000, 'm1000' => 1000, 'm500' => 500, 'm200' => 200, 'm100' => 100, 'm50' => 50,
    ];

    /** Cola compartida con dipei.fn_movimiento_modificar: un cierre y una corrección no se cruzan. */
    public const LLAVE_COLA = 20261105;

    /**
     * Cifras del sistema para el día.
     *
     * @return array{fecha: string, saldo_inicial: float, ingresos: float, egresos: float, saldo_sistema: float, no_efectivo: float,
     *     banco: float, efectivo_esperado: float, operaciones: int, menores: float, mayores: float, detalle: list<stdClass>}
     */
    public function resumen(int $negocio, string $fecha): array
    {
        $r = ConsultaCi::fila('SELECT
				coalesce((SELECT sum(caja_ingreso - caja_egreso) FROM dipei.caja WHERE fk_negocio = ? AND caja_fecha < ? AND caja_activa), 0) AS saldo_inicial,
				coalesce(sum(caja_ingreso), 0) AS ingresos, coalesce(sum(caja_egreso), 0) AS egresos, count(*) AS operaciones,
				coalesce(sum(caja_ingreso - caja_egreso) FILTER (WHERE fk_tipo_compra IN (1, 2)), 0) AS menores,
				coalesce(sum(caja_ingreso - caja_egreso) FILTER (WHERE fk_tipo_compra NOT IN (1, 2) OR fk_tipo_compra IS NULL), 0) AS mayores
			FROM dipei.caja WHERE fk_negocio = ? AND caja_fecha = ? AND caja_activa', [$negocio, $fecha, $negocio, $fecha]);
        $conBanco = ConsultaCi::fila("SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'caja' AND column_name = 'caja_valor_banco') AS hay")->hay === 't';
        $ventasSql = "SELECT coalesce(sum(mp.valor), 0) AS total
			FROM dipei.retiro r JOIN dipei.facturas_medios_pago mp ON mp.fk_compra_id = r.fk_compra
			WHERE r.fk_negocio = ? AND r.retiro_fecha = ? AND r.retiro_estado AND r.retiro_tipo = 'V' AND mp.fk_tipo_pago <> 1";
        if ($conBanco) {
            // Solo ventas cuya caja no trae el valor de banco (anteriores a la columna): las nuevas ya suman abajo
            $ventasSql = "SELECT coalesce(sum(mp.valor), 0) AS total
				FROM dipei.retiro r JOIN dipei.facturas_medios_pago mp ON mp.fk_compra_id = r.fk_compra
				WHERE r.fk_negocio = ? AND r.retiro_fecha = ? AND r.retiro_estado AND r.retiro_tipo = 'V' AND mp.fk_tipo_pago <> 1
				  AND NOT EXISTS (SELECT 1 FROM dipei.caja c WHERE c.fk_negocio = r.fk_negocio AND c.caja_fecha = r.retiro_fecha
				                  AND c.fk_compra = r.fk_compra AND c.caja_activa AND c.caja_valor_banco > 0)";
        }
        $noEfectivo = ConsultaCi::fila($ventasSql, [$negocio, $fecha])->total;
        $banco = $conBanco ? (float) ConsultaCi::fila('SELECT coalesce(sum(caja_valor_banco), 0) AS banco FROM dipei.caja WHERE fk_negocio = ? AND caja_fecha = ? AND caja_activa',
            [$negocio, $fecha])->banco : 0.0;
        $noEfectivo = (float) $noEfectivo + $banco;
        $detalle = ConsultaCi::filas("SELECT ct.caja_tipo AS tipo, sum(c.caja_ingreso) AS ingresos, sum(c.caja_egreso) AS egresos, count(*) AS cantidad,
				sum(CASE WHEN ?::boolean THEN (to_jsonb(c) ->> 'caja_valor_banco')::numeric ELSE 0 END) AS banco
			FROM dipei.caja c JOIN dipei.caja_tipo ct ON ct.caja_tipo_id = c.fk_caja_tipo
			WHERE c.fk_negocio = ? AND c.caja_fecha = ? AND c.caja_activa
			GROUP BY ct.caja_tipo_id, ct.caja_tipo, ct.caja_operacion ORDER BY ct.caja_operacion, ct.caja_tipo", [$conBanco ? 't' : 'f', $negocio, $fecha]);
        $saldo = (float) $r->saldo_inicial + (float) $r->ingresos - (float) $r->egresos;

        return [
            'fecha' => $fecha,
            'saldo_inicial' => (float) $r->saldo_inicial,
            'ingresos' => (float) $r->ingresos,
            'egresos' => (float) $r->egresos,
            'saldo_sistema' => $saldo,
            'no_efectivo' => $noEfectivo,
            'banco' => $banco,
            'efectivo_esperado' => $saldo - $noEfectivo,
            'operaciones' => (int) $r->operaciones,
            'menores' => (float) $r->menores,
            'mayores' => (float) $r->mayores,
            'detalle' => $detalle,
        ];
    }

    /** Cierre activo del negocio en la fecha (null si no hay), con el usuario que cerró. */
    public function cierreActivo(int $negocio, string $fecha): ?stdClass
    {
        return ConsultaCi::fila('SELECT k.*, u.usuario_usuario AS usuario FROM dipei.caja_cierre k LEFT JOIN dipei.usuario u ON u.usuario_id = k.fk_usuario
			WHERE k.fk_negocio = ? AND k.cierre_fecha = ? AND k.cierre_activo', [$negocio, $fecha]);
    }

    /** Un cierre del negocio por id (activo o reabierto), con los usuarios. */
    public function obtener(int $negocio, int $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT k.*, u.usuario_usuario AS usuario, u.usuario_nombre AS usuario_nombre, ur.usuario_usuario AS usuario_reabre
			FROM dipei.caja_cierre k LEFT JOIN dipei.usuario u ON u.usuario_id = k.fk_usuario LEFT JOIN dipei.usuario ur ON ur.usuario_id = k.fk_usuario_reabre
			WHERE k.cierre_id = ? AND k.fk_negocio = ?', [$id, $negocio]);
    }

    /**
     * Cierres del rango (activos y reabiertos), los más recientes primero, con el saldo que el sistema da hoy para ese
     * día (saldo_actual): si difiere del guardado, algo cambió después del cierre.
     *
     * @return list<stdClass>
     */
    public function lista(int $negocio, string $desde, string $hasta): array
    {
        return ConsultaCi::filas('WITH base AS (
				SELECT coalesce(sum(c.caja_ingreso - c.caja_egreso), 0) AS saldo FROM dipei.caja c
				 WHERE c.fk_negocio = ? AND c.caja_fecha < ?::date AND c.caja_activa
			), dias AS (
				SELECT c.caja_fecha, sum(c.caja_ingreso - c.caja_egreso) AS neto FROM dipei.caja c
				 WHERE c.fk_negocio = ? AND c.caja_fecha BETWEEN ?::date AND ?::date AND c.caja_activa
				 GROUP BY c.caja_fecha
			)
			SELECT k.cierre_id, k.cierre_fecha, k.cierre_creado, k.cierre_saldo_sistema, k.cierre_efectivo_esperado,
				k.cierre_efectivo_contado, k.cierre_diferencia, k.cierre_observacion, k.cierre_activo, k.cierre_reabierto,
				k.cierre_motivo_reabre, u.usuario_usuario AS usuario, ur.usuario_usuario AS usuario_reabre,
				(SELECT saldo FROM base) + (SELECT coalesce(sum(d.neto), 0) FROM dias d WHERE d.caja_fecha <= k.cierre_fecha) AS saldo_actual
			FROM dipei.caja_cierre k
			LEFT JOIN dipei.usuario u ON u.usuario_id = k.fk_usuario
			LEFT JOIN dipei.usuario ur ON ur.usuario_id = k.fk_usuario_reabre
			WHERE k.fk_negocio = ? AND k.cierre_fecha BETWEEN ? AND ?
			ORDER BY k.cierre_fecha DESC, k.cierre_id DESC', [$negocio, $desde, $negocio, $desde, $hasta, $negocio, $desde, $hasta]);
    }

    /**
     * Guarda el cierre del día. Las cifras del sistema se recalculan aquí (no se confía en las del navegador).
     *
     * @param  array{negocio: int, usuario: int, fecha: string, contado: int, denominaciones: array<string, int>, observacion: string, fotos_pendientes?: string}  $d
     * @return array<string, mixed> ok, mensaje, id, diferencia
     */
    public function guardar(array $d): array
    {
        try {
            $resultado = DB::transaction(function () use ($d): array {
                DB::select('SELECT pg_advisory_xact_lock(?::integer, ?::integer)', [self::LLAVE_COLA, $d['negocio']]);
                if ($this->cierreActivo($d['negocio'], $d['fecha'])) {
                    return ['ok' => false, 'mensaje' => 'La caja de ese día ya está cerrada.'];
                }
                $r = $this->resumen($d['negocio'], $d['fecha']);
                $id = (int) DB::table('dipei.caja_cierre')->insertGetId([
                    'fk_negocio' => $d['negocio'],
                    'cierre_fecha' => $d['fecha'],
                    'fk_usuario' => $d['usuario'],
                    'cierre_saldo_inicial' => $r['saldo_inicial'],
                    'cierre_ingresos' => $r['ingresos'],
                    'cierre_egresos' => $r['egresos'],
                    'cierre_saldo_sistema' => $r['saldo_sistema'],
                    'cierre_no_efectivo' => $r['no_efectivo'],
                    'cierre_efectivo_esperado' => $r['efectivo_esperado'],
                    'cierre_efectivo_contado' => $d['contado'],
                    'cierre_diferencia' => $d['contado'] - $r['efectivo_esperado'],
                    'cierre_denominaciones' => json_encode($d['denominaciones']),
                    'cierre_operaciones' => $r['operaciones'],
                    'cierre_observacion' => $d['observacion'] !== '' ? $d['observacion'] : null,
                ] + (empty($d['fotos_pendientes']) ? [] : [
                    'fk_usuario_autoriza_fotos' => $d['usuario'],
                    'cierre_fotos_pendientes' => mb_substr($d['fotos_pendientes'], 0, 2000),
                ]), 'cierre_id');

                return ['ok' => true, 'mensaje' => 'Caja cerrada.', 'id' => $id, 'diferencia' => $d['contado'] - $r['efectivo_esperado']];
            });
        } catch (QueryException $e) {
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo guardar el cierre.'];
        }
        if ($resultado['ok'] && $resultado['id'] < 1) {
            return ['ok' => false, 'mensaje' => 'No se pudo guardar el cierre.'];
        }

        return $resultado;
    }

    /**
     * Compras nuevas del día con menos fotos que $minimas (P-3). Cuenta los archivos <id>_N.jpg de
     * public/imagen/<negocio>/compras/<id> (el QR no cuenta). No incluye las anuladas, las importadas ni los contratos
     * que nacen de otro (abono a capital).
     *
     * @return list<array{id: int, contrato: string, tipo: string, fotos: int}>
     */
    public function comprasSinFotos(int $negocio, string $fecha, int $minimas): array
    {
        if ($minimas < 1) {
            return [];
        }
        $filas = ConsultaCi::filas('SELECT c.compra_id, c.compra_compra, t.descripcion_compra
			FROM dipei.compra c LEFT JOIN dipei.tipo_compra t ON t.tipo_compra_id = c.fk_tipo_compra
			WHERE c.fk_negocio = ? AND c.compra_fechaco = ? AND c.compra_estado = ? AND COALESCE(c.compra_importado, FALSE) = FALSE AND c.fk_compra_origen IS NULL
			ORDER BY c.compra_compra', [$negocio, $fecha, 't']);
        $carpeta = rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\').'/public/imagen/'.$negocio.'/compras/';
        $faltan = [];
        foreach ($filas as $f) {
            $id = (int) $f->compra_id;
            $fotos = count(preg_grep('/^'.$id.'_\d*\.jpg$/i', array_map('basename', glob($carpeta.$id.'/*.jpg') ?: [])));
            if ($fotos < $minimas) {
                $faltan[] = ['id' => $id, 'contrato' => $f->compra_compra, 'tipo' => (string) $f->descripcion_compra, 'fotos' => $fotos];
            }
        }

        return $faltan;
    }

    /**
     * Reabre (inactiva) un cierre activo con el motivo.
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function reabrir(int $negocio, int $id, int $usuario, string $motivo): array
    {
        try {
            $filas = DB::transaction(function () use ($negocio, $id, $usuario, $motivo): int {
                DB::select('SELECT pg_advisory_xact_lock(?::integer, ?::integer)', [self::LLAVE_COLA, $negocio]);

                return DB::table('dipei.caja_cierre')->where(['cierre_id' => $id, 'fk_negocio' => $negocio, 'cierre_activo' => true])
                    ->update(['cierre_activo' => false, 'fk_usuario_reabre' => $usuario, 'cierre_reabierto' => date('Y-m-d H:i:sP'), 'cierre_motivo_reabre' => $motivo]);
            });
        } catch (QueryException $e) {
            report($e);
            $filas = 0;
        }
        if ($filas !== 1) {
            return ['ok' => false, 'mensaje' => 'El cierre no existe o ya estaba reabierto.'];
        }

        return ['ok' => true, 'mensaje' => 'Cierre reabierto: ya se pueden corregir los movimientos de ese día.'];
    }

    /**
     * Aprobación de la diferencia de un cierre (R-006): la última petición de cada cierre, con quién la
     * resolvió. Un cierre que no la necesitó no aparece.
     *
     * @param  list<int>  $cierres
     * @return array<int, stdClass>
     */
    public function aprobaciones(array $cierres): array
    {
        if ($cierres === []) {
            return [];
        }
        $filas = ConsultaCi::filas("SELECT DISTINCT ON (p.peticion_datos::jsonb ->> 'cierre_id') (p.peticion_datos::jsonb ->> 'cierre_id')::integer AS cierre_id,
				p.peticion_id, p.peticion_estado, p.peticion_respuesta, to_char(p.peticion_fecha_resuelve AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS resuelta, u.usuario_usuario AS resuelve
			FROM dipei.peticion p LEFT JOIN dipei.usuario u ON u.usuario_id = p.fk_usuario_resuelve
			WHERE p.peticion_tipo = 'diferencia_caja' AND p.peticion_datos::jsonb ->> 'cierre_id' IN (".implode(', ', array_fill(0, count($cierres), '?')).')
			ORDER BY p.peticion_datos::jsonb ->> \'cierre_id\', p.peticion_id DESC', array_map('strval', $cierres));

        return array_column($filas, null, 'cierre_id');
    }

    /**
     * Días con operaciones de caja y sin cierre activo entre $desde y $hasta (incluidos): fecha, operaciones y neto.
     *
     * @return list<stdClass>
     */
    public function diasSinCierre(int $negocio, string $desde, string $hasta, int $limite = 10): array
    {
        return ConsultaCi::filas('SELECT c.caja_fecha AS fecha, count(*) AS operaciones, sum(c.caja_ingreso - c.caja_egreso) AS neto
			FROM dipei.caja c
			WHERE c.fk_negocio = ? AND c.caja_fecha BETWEEN ? AND ? AND c.caja_activa
			  AND NOT EXISTS (SELECT 1 FROM dipei.caja_cierre k WHERE k.fk_negocio = c.fk_negocio AND k.cierre_fecha = c.caja_fecha AND k.cierre_activo)
			GROUP BY c.caja_fecha ORDER BY c.caja_fecha DESC LIMIT '.$limite, [$negocio, $desde, $hasta]);
    }

    /** Datos del negocio para el comprobante (NIT y dirección de la información de facturación activa). */
    public function negocio(int $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT n.negocio_globus, i.negocio_nombre, i.negocio_direccion, i.negocio_telefono, i.negocio_nit AS nit, i.negocio_propietario
			FROM dipei.negocio n LEFT JOIN dipei.info_factura i ON i.fk_negocio = n.negocio_id AND i.info_estado
			WHERE n.negocio_id = ? LIMIT 1', [$negocio]);
    }
}
