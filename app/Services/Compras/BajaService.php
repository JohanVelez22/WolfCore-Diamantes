<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * compras/M_BajaCompras de Proyectodiamantes 3.9.0. La baja la hace la base (ADR-002): dipei.fn_compra_baja (estado 6,
 * histórico, evento con el motivo; sin caja). Devuelve el id del evento o -996 a -999.
 */
class BajaService
{
    /** @var array<int, string> respuesta negativa de fn_compra_baja y fn_baja_solicitar => aviso */
    public const CODIGOS = [-995 => 'Esa compra ya tiene una solicitud de baja por aprobar', -996 => 'Escriba el motivo de la baja (mínimo 10 caracteres)',
        -997 => 'La compra no existe', -998 => 'La compra está anulada', -999 => 'La compra no está para venta'];

    /** Compra directa (tipo 2 o 5) por número en el negocio (la última si hay varias). */
    public function compra(mixed $numero, mixed $negocio, int $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT compra_id, compra_compra, fk_estado_compra AS estado_compra_id, compra_estado
            FROM dipei.compra WHERE compra_compra = ? AND fk_negocio = ? AND fk_tipo_compra = ? ORDER BY compra_id DESC LIMIT 1',
            [(int) $numero, (int) $negocio, $tipo]);
    }

    public function darBaja(mixed $compra, mixed $negocio, mixed $usuario, string $observacion): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_compra_baja(?, ?, ?, ?) AS respuesta', [(int) $compra, (int) $negocio, (int) $usuario, $observacion])->respuesta;
    }

    /** Solicita la baja (R-009, dipei.fn_baja_solicitar): devuelve el número de la petición o un código de CODIGOS. */
    public function solicitar(mixed $compra, mixed $negocio, mixed $usuario, string $observacion): int
    {
        return (int) DB::selectOne('SELECT dipei.fn_baja_solicitar(?, ?, ?, ?) AS respuesta', [(int) $compra, (int) $negocio, (int) $usuario, $observacion])->respuesta;
    }

    /** Petición con la que se aprobó la baja (null si fue directa o de un lote de oro). */
    public function solicitud(int $compra): ?stdClass
    {
        return ConsultaCi::fila("SELECT p.peticion_id, p.peticion_motivo, p.peticion_respuesta, to_char(p.peticion_fecha, 'YYYY-MM-DD HH24:MI') AS fecha,
                s.usuario_usuario AS solicita, s.usuario_nombre AS solicita_nombre
            FROM dipei.peticion p LEFT JOIN dipei.usuario s ON s.usuario_id = p.fk_usuario_solicita
            WHERE p.peticion_tipo = 'baja_articulo' AND p.peticion_estado = 'aprobada' AND p.peticion_datos::jsonb ->> 'compra_id' = ?
            ORDER BY p.peticion_id DESC LIMIT 1", [(string) $compra]);
    }

    /** Compra dada de baja del negocio con el motivo, quién y cuándo (para la constancia). */
    public function baja(int $compra, mixed $negocio): ?stdClass
    {
        return ConsultaCi::fila("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, c.compra_fechaco, c.compra_valorico, c.compra_valsal,
                c.fk_compra_origen, tc.descripcion_compra AS tipo,
                e.evento_observacion AS motivo, to_char(COALESCE(e.evento_fecha, h.fecha_hora_modificacion), 'YYYY-MM-DD HH24:MI') AS fecha_baja,
                u.usuario_usuario, u.usuario_nombre, n.negocio_globus
            FROM dipei.compra c
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
            LEFT JOIN dipei.negocio n ON n.negocio_id = c.fk_negocio
            LEFT JOIN LATERAL (SELECT ev.evento_observacion, ev.evento_fecha, ev.fk_usuario FROM dipei.evento ev
                WHERE ev.evento_tabla = 'compra' AND ev.evento_key = c.compra_id AND ev.evento_descripcion LIKE '{\"baja compra\"%'
                ORDER BY ev.evento_id DESC LIMIT 1) e ON true
            LEFT JOIN LATERAL (SELECT hc.fecha_hora_modificacion FROM dipei.historial_estado_compra hc
                WHERE hc.compra_id = c.compra_id AND hc.estado_nuevo = '6' ORDER BY hc.id DESC LIMIT 1) h ON true
            LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
            WHERE c.compra_id = ? AND c.fk_negocio = ? AND c.fk_tipo_compra IN (2, 5) AND c.fk_estado_compra = 6", [$compra, (int) $negocio]);
    }

    /** @return list<stdClass> artículos activos de la compra */
    public function articulos(mixed $compra): array
    {
        return ConsultaCi::filas('SELECT d.deco_conse, d.deco_descrip, d.deco_peso, d.deco_peso_oro, d.deco_valor,
                btrim(sg.subgrupo_nombre) AS subgrupo, btrim(g.grupo_nombre) AS grupo
            FROM dipei.deco d
            LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
            LEFT JOIN dipei.grupo g ON g.grupo_id = sg.fk_grupo
            WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_conse', [(int) $compra]);
    }
}
