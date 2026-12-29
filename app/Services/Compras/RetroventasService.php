<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Permisos;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * compras/M_Retroventas de Proyectodiamantes 3.9.0 y las consultas que usa el abono a capital
 * (M_ConsultaCompras::consultarCompraXid / consultarCompraDetalle, M_GuardarCompras::guardarRelAbono). La plata la
 * calcula y valida la base (ADR-002): dipei.fn_retiro_nuevo y dipei.fn_compra_vencida_retiro_manual.
 */
class RetroventasService
{
    /** M_Retroventas::consultaNumeroRetroventas(): siguiente número de retiro (tipos C, D y R), informativo. */
    public function numeroRetiro(mixed $negocio, int $tipoCompra): int
    {
        return (int) ConsultaCi::fila('SELECT MAX(retiro_retiro) AS retiro_retiro FROM dipei.retiro WHERE fk_negocio='.(int) $negocio
            .' AND fk_tipo_compra='.$tipoCompra." AND retiro_tipo IN ('C', 'D' ,'R')")?->retiro_retiro + 1;
    }

    /**
     * dipei.fn_retiro_nuevo: devuelve el arreglo como texto ("[0:2]={retiro,factura,egreso}"). Los errores de la base
     * suben como QueryException.
     */
    public function nueva(mixed $negocio, mixed $usuario, mixed $compra, string $fecha, mixed $valor, mixed $sobrecosto, mixed $meses, ?string $factura, mixed $descuento): ?string
    {
        return DB::selectOne('SELECT dipei.fn_retiro_nuevo(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer, ?::numeric, ?::integer, ?::numeric) AS retiro', [
            ComprasService::numero($compra), ComprasService::numero($negocio), ComprasService::numero($usuario), ComprasService::fecha($fecha),
            ComprasService::numero($valor, false), ComprasService::numero($meses), ComprasService::numero($sobrecosto, false),
            ComprasService::numero($factura), ComprasService::numero($descuento, false),
        ])?->retiro;
    }

    /** Tipo de compra guardado del contrato (null si no existe): el permiso se revisa con él y no con lo que envía la pantalla. */
    public function tipoContrato(mixed $compra): ?int
    {
        $tipo = ConsultaCi::fila('SELECT fk_tipo_compra FROM dipei.compra WHERE compra_id = ?', [ComprasService::numero($compra)])?->fk_tipo_compra;

        return $tipo === null ? null : (int) $tipo;
    }

    /**
     * WCD-SEC-018 (decisión 066): ¿el usuario tiene, para el tipo guardado de cada contrato, alguno de estos permisos? Un número mal
     * escrito se rechaza; el que no existe o es de otro tipo lo rechaza la base con su motivo.
     *
     * @param  array<int, mixed>  $contratos
     * @param  array<int, list<int>>  $porTipo  permisos que sirven, por tipo de contrato
     */
    public function permitidos(array $contratos, array $porTipo, Permisos $permisos): bool
    {
        foreach ($contratos as $contrato) {
            if ((string) $contrato !== '' && ! ctype_digit((string) $contrato)) {
                return false;
            }
            $sirven = $porTipo[$this->tipoContrato($contrato)] ?? [];
            if ($sirven !== [] && array_filter($sirven, $permisos->tiene(...)) === []) {
                return false;
            }
        }

        return true;
    }

    /** dipei.fn_compra_vencida_retiro_manual: retiro manual de un contrato vencido; devuelve el id del retiro (<= 0 si no). */
    public function vencida(mixed $compra, mixed $negocio, mixed $usuario, mixed $fecha, mixed $valor, mixed $meses, mixed $sobrecosto): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_compra_vencida_retiro_manual(?::integer, ?::integer, ?::integer, ?::date, ?::numeric, ?::integer, ?::numeric) AS retiro', [
            ComprasService::numero($compra), ComprasService::numero($negocio), ComprasService::numero($usuario), ComprasService::fecha($fecha),
            ComprasService::numero($valor, false), ComprasService::numero($meses), ComprasService::numero($sobrecosto, false),
        ])?->retiro;
    }

    /**
     * M_Retroventas::retroventaVencidosAutomatica(): dipei.fn_retiro_vencidos_tico1 pasa los retiros por remate (R) de la
     * lista a retroventa (D) con su factura en los contratos (tipo 1) y devuelve el arreglo de facturas como texto
     * ("[0:n]={...}"). La lista se limpia como lista_enteros() de CI ('NULL' si no trae enteros).
     */
    public function vencidosAutomatica(string $retiros, mixed $negocio, mixed $usuario, mixed $fecha, string $iva): ?string
    {
        $enteros = [];
        foreach (explode(',', $retiros) as $valor) {
            $valor = trim($valor);
            if ($valor !== '' && preg_match('/^-?\d+$/', $valor)) {
                $enteros[] = (int) $valor;
            }
        }
        $fila = ConsultaCi::fila('SELECT dipei.fn_retiro_vencidos_tico1(?, ?, ?, ?, ?) AS facturas', [
            $enteros ? implode(',', $enteros) : 'NULL', (string) ComprasService::numero($negocio, false), (string) ComprasService::numero($usuario, false),
            ComprasService::fecha($fecha), (string) ComprasService::numero($iva, false),
        ]);

        return $fila?->facturas;
    }

    /** Cabecera del contrato para el abono a capital (consultarCompraXid sin los datos de pantalla); null si no existe. */
    public function contrato(mixed $compra): ?stdClass
    {
        return DB::selectOne('SELECT C.compra_id, C.fk_persona, C.fk_negocio, C.fk_usuario, C.fk_avaluador, C.fk_tipo_compra, C.compra_sobre, C.compra_obser,
                C.fk_estado_compra, C.fk_compra_origen AS compra_origen, C.sufijo, C.compra_fechaco, C.compra_valactual
            FROM dipei.compra C
            JOIN dipei.persona P ON C.fk_persona = P.persona_id
            JOIN dipei.ciudad M ON M.ciudad_id = P.fk_ciudad
            JOIN dipei.estado D ON D.estado_id = M.fk_estado
            JOIN dipei.avaluador A ON C.fk_avaluador = A.avaluador_id
            JOIN dipei.estado_compra EC ON C.fk_estado_compra = EC.estado_compra_id
            JOIN dipei.tipo_compra TC ON C.fk_tipo_compra = TC.tipo_compra_id
            WHERE C.compra_id = ? AND C.fk_tipo_compra <> 4', [ComprasService::numero($compra, false)]);
    }

    /**
     * Artículos activos del contrato (consultarCompraDetalle) en orden de consecutivo.
     *
     * @return list<stdClass>
     */
    public function articulos(mixed $compra, mixed $negocio): array
    {
        return DB::select('SELECT D.deco_conse AS item, D.fk_subgrupo, D.deco_descrip AS descripcion, D.deco_peso AS peso, D.deco_peso_oro
            FROM dipei.compra C
            JOIN dipei.deco D ON C.compra_id = D.fk_compra
            JOIN dipei.subgrupo SG ON D.fk_subgrupo = SG.subgrupo_id
            JOIN dipei.grupo G ON G.grupo_id = SG.fk_grupo
            WHERE C.compra_id = ? AND C.fk_negocio = ? AND D.deco_estado = true
            ORDER BY D.deco_conse ASC', [ComprasService::numero($compra, false), ComprasService::numero($negocio, false)]);
    }

    /** M_GuardarCompras::guardarRelAbono(): relaciona el contrato nuevo con el que le dio origen. */
    public function relacionarAbono(int $origen, int $nuevo, int $abono, int $negocio): void
    {
        DB::table('dipei.compra_rel_abono')->insert([
            'compra_fk_origen' => $origen, 'compra_fk_abono' => $nuevo, 'total_abono' => $abono, 'compra_fk_negocio' => $negocio,
        ]);
    }
}
