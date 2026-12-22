<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use DateTime;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * compras/M_ComprasVencidas y la parte de lotes de informes/M_Remates de Proyectodiamantes 3.9.0. Lo que cambia contratos
 * lo hace la base (ADR-002): dipei.fn_compras_vencidas (con modificar_tabla fija la fecha de retiro), fn_remate_lote_abrir
 * y fn_compras_vencidas_retiro_automatico (retiro R, caja tipo 22 y estado 2). Las dos actualizaciones directas (estado 8
 * y vuelta a vigentes) son las mismas que hace CodeIgniter.
 */
class ComprasVencidasService
{
    /**
     * Contratos vencidos según un parámetro (dipei.fn_compras_vencidas). Cada fila trae el registro como texto
     * "(compra_id,fecha,...)" en la columna fn_compras_vencidas, igual que en CodeIgniter.
     *
     * @return list<stdClass>|null
     */
    public function vencidas(mixed $fecha, mixed $negocio, mixed $tipoCompra, mixed $meses, mixed $desde, mixed $hasta, mixed $grupos, mixed $fechaCorte, string $modificaTabla = 'false'): ?array
    {
        $filas = ConsultaCi::filas('SELECT dipei.fn_compras_vencidas(?::date, ?::integer, ?::integer, ?::integer, ?::integer, ?::integer, ?::integer, ?::date, ?::boolean)', [
            ComprasService::fecha($fecha), ComprasService::numero($negocio), ComprasService::numero($tipoCompra), ComprasService::numero($meses),
            ComprasService::numero($desde), ComprasService::numero($hasta), ComprasService::numero($grupos), ComprasService::fecha($fechaCorte), $modificaTabla,
        ]);

        return $filas ?: null;
    }

    /**
     * M_ComprasVencidas::consultarRetiros(): retiros por remate (tipo R) activos del día, tipo de compra y negocio, con el
     * primer artículo de cada compra.
     *
     * @return list<stdClass>
     */
    public function retirosRemate(mixed $fecha, mixed $tipoCompra, mixed $negocio): array
    {
        return ConsultaCi::filas("SELECT retiro_id, retiro_valor_sobre, retiro_valor_total, compra_compra, compra_valactual, (SELECT deco_descrip FROM dipei.deco WHERE compra_id = fk_compra ORDER BY deco_id ASC LIMIT 1)
            FROM dipei.retiro R JOIN dipei.compra C ON C.compra_id = R.fk_compra
            WHERE R.retiro_fecha = ? AND R.retiro_tipo = 'R' AND R.fk_tipo_compra = ? AND R.fk_negocio = ? AND R.retiro_estado = true", [$fecha, $tipoCompra, $negocio]);
    }

    /**
     * Parámetros de vencimiento activos del tipo de compra.
     *
     * @return list<stdClass>|null parametro_meses, parametro_desde, parametro_hasta, adicional
     */
    public function parametros(mixed $tipo): ?array
    {
        $filas = $tipo === null ? [] : ConsultaCi::filas('SELECT parametro_meses, parametro_desde, parametro_hasta, adicional FROM dipei.parametros_vencidos
            WHERE tipo_compra = ? AND parametro_activo = ? ORDER BY parametro_id', [$tipo, 't']);

        return $filas ?: null;
    }

    /**
     * Artículos activos de los contratos para el listado (o la descripción del vehículo con el grupo 4).
     *
     * @param  list<string>  $compras
     * @return list<stdClass>|null
     */
    public function detalles(array $compras, mixed $grupos): ?array
    {
        $marcas = implode(',', array_fill(0, count($compras), '?'));
        $filas = $grupos != 4
            ? ConsultaCi::filas("SELECT fk_compra, deco_conse, deco_valor, deco_peso, deco_descrip, subgrupo_nombre FROM dipei.deco
                JOIN dipei.subgrupo ON fk_subgrupo=subgrupo_id WHERE fk_compra IN ($marcas) AND deco_estado = ?", [...$compras, 't'])
            : ConsultaCi::filas("SELECT fk_compra, 1 as deco_conse, 0 AS deco_valor, 0 AS deco_peso, vehiculo_marca || ' ' || vehiculo_linea || ' ' || vehiculo_placa || ' ' || ' ' || vehiculo_color || ' ' || vehiculo_modelo AS deco_descrip, vehiculo_clase AS subgrupo_nombre
                FROM dipei.vehiculo WHERE fk_compra IN ($marcas)", $compras);

        return $filas ?: null;
    }

    /**
     * Proceso de remate: deshace el remate anterior, pasa a estado 8 los contratos vencidos (todos los grupos) y abre el
     * lote para las decisiones, todo o nada. Devuelve cuántos contratos del negocio quedaron en proceso de remate.
     */
    public function procesoRemate(mixed $negocio, mixed $tipoCompra, mixed $fechaVencidos, mixed $usuario): int
    {
        $fecha2 = date_add(new DateTime((string) $fechaVencidos), date_interval_create_from_date_string('-1 days'));
        $fecha = $fecha2->format('Y-m-d');
        $fecha3 = date_add($fecha2, date_interval_create_from_date_string('-1 month'));
        [$ano, $mes] = explode('-', $fecha3->format('Y-m-d'));
        $fechaCorte = $ano.'/'.$mes.'/17';
        $parametros = $this->parametros($tipoCompra);
        try {
            $actualizadas = DB::transaction(function () use ($negocio, $tipoCompra, $fecha, $fechaCorte, $parametros, $usuario): bool {
                $this->cancelarRemate($negocio);
                $compras = [];
                foreach ((array) $parametros as $parametro) {
                    foreach ((array) $this->vencidas($fecha, $negocio, $tipoCompra, $parametro->parametro_meses, $parametro->parametro_desde,
                        $parametro->parametro_hasta, 3, $fechaCorte, 'true') as $fila) {
                        foreach ((array) $fila as $registro) {
                            $compras[] = explode(',', str_replace(['(', ')'], '', (string) $registro))[0];
                        }
                    }
                }
                $actualizadas = $compras ? $this->aRemate($compras, $negocio) : false;
                DB::selectOne('SELECT dipei.fn_remate_lote_abrir(?, ?, ?, ?) AS lote', [(int) $negocio, (int) $tipoCompra,
                    ComprasService::fecha(date('Y-m-d', strtotime($fecha.' +1 day'))), $usuario ? (int) $usuario : null]);

                return $actualizadas;
            });
        } catch (Throwable) {
            return 0;
        }

        return $actualizadas ? (int) DB::selectOne('SELECT count(*) AS n FROM dipei.compra WHERE fk_negocio = ? AND fk_estado_compra = 8', [(int) $negocio])->n : 0;
    }

    /**
     * Retiro automático de las compras en estado 8 (dipei.fn_compras_vencidas_retiro_automatico).
     *
     * @return int|null cantidad retirada; -999 si el tipo no admite retiro automático
     */
    public function retirarVencidas(mixed $tipos, mixed $negocio, mixed $usuario, mixed $fecha): ?int
    {
        $fila = DB::selectOne('SELECT dipei.fn_compras_vencidas_retiro_automatico(?::integer, ?::integer, ?::integer, ?::date) AS retirados', [
            ComprasService::numero($tipos), ComprasService::numero($negocio), ComprasService::numero($usuario), ComprasService::fecha($fecha),
        ]);

        return $fila ? (int) $fila->retirados : null;
    }

    /** Devuelve a VIGENTE (1) todas las compras del negocio en estado 8. Verdadero si la actualización corrió. */
    public function cancelarRemate(mixed $negocio): bool
    {
        DB::update("UPDATE dipei.compra SET fk_estado_compra = '1' WHERE fk_estado_compra = '8' AND fk_negocio = ?", [$negocio]);

        return true;
    }

    /** "Cancelar Remate": el lote abierto del negocio queda cancelado (estado C). */
    public function cancelarLotes(mixed $negocio, mixed $usuario): int
    {
        return DB::update("UPDATE dipei.remate_lote SET lote_estado = 'C', fk_usuario_cierre = ?, lote_cerrado = now() WHERE fk_negocio = ? AND lote_estado = 'A'",
            [(int) $usuario, (int) $negocio]);
    }

    /**
     * Pasa las compras del negocio a estado 8 EN PROCESO DE REMATE.
     *
     * @param  list<string>  $compras
     */
    private function aRemate(array $compras, mixed $negocio): bool
    {
        $marcas = implode(',', array_fill(0, count($compras), '?'));
        DB::update("UPDATE dipei.compra SET fk_estado_compra = '8' WHERE compra_id IN ($marcas) AND fk_negocio = ?", [...$compras, $negocio]);

        return true;
    }
}
