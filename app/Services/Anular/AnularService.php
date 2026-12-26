<?php

namespace App\Services\Anular;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * anular/M_Anular de Proyectodiamantes 3.9.0. Cada anulación la hace la base (ADR-002) con una función
 * dipei.fn_*_inactivar(id, usuario, negocio, observación): marca inactivos la operación, su caja y su factura,
 * devuelve la compra al estado anterior y responde -998 si ya estaba anulada (doble envío). El retiro de vehículo lo
 * cubre fn_retiro_inactivar con sql/2026-12_anular_retiro_vehiculo.sql de Proyectodiamantes (aún sin publicar).
 */
class AnularService
{
    /**
     * Función de la base por anulación y tipo del id.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const FUNCIONES = [
        'compra' => ['fn_compra_inactivar', 'numeric'],
        'movimiento' => ['fn_movimiento_inactivar', 'integer'],
        'prorroga_factura' => ['fn_prorroga_factura_inactivar', 'integer'],
        'prorroga' => ['fn_prorroga_inactivar', 'integer'],
        'retiro_factura' => ['fn_retiro_factura_inactivar', 'integer'],
        'retiro' => ['fn_retiro_inactivar', 'integer'],
        'venta' => ['fn_venta_inactivar', 'integer'],
        'venta_factura' => ['fn_venta_factura_inactivar', 'integer'],
        'separado' => ['fn_separado_inactivar', 'integer'],
        'abono' => ['fn_abono_inactivar', 'integer'],
    ];

    /**
     * Aviso cuando se intenta anular un separado con abonos activos (regla A-1, opción 3 elegida por el dueño el
     * 2026-12-22). Mismo texto que C_AnularCompras::AVISO_SEPARADO_CON_ABONOS y separado_con_abonos() de diamond.js.
     */
    public const AVISO_SEPARADO_CON_ABONOS = 'Este separado tiene abonos activos y no se puede anular. Para devolver lo abonado, cancélelo en Separados (registra el egreso de devolución). Si los abonos fueron un error, anúlelos primero en Anular › Abono y después anule el separado.';

    /**
     * Abonos activos de un separado (incluido el primer pago, que también es un abono con su caja). fn_separado_inactivar
     * no reversa la caja de los abonos, así que con alguno activo el separado no se anula (regla A-1, opción 3).
     */
    public function abonosActivosSeparado(mixed $separado): int
    {
        return (int) ConsultaCi::fila('SELECT COUNT(*) AS n FROM dipei.abono WHERE fk_separado = ? AND abono_estado', [(int) $separado])?->n;
    }

    /**
     * Contratos de una renovación o retroventa (WCD-FIX-019). Con facturación las dos se buscan por el número de factura,
     * que comparten: la fila dice de cuál de las dos es.
     *
     * @param  bool  $porFactura  el id es de dipei.factura; si no, es de la renovación o del retiro
     * @return list<stdClass> tipo (renovacion o retroventa), meses, contrato, cliente
     */
    public function contratosDe(string $operacion, mixed $id, bool $porFactura): array
    {
        $sql = "SELECT o.tipo, o.meses, c.compra_compra AS contrato, trim(COALESCE(pe.persona_nombre, '') || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente
            FROM (SELECT 'renovacion' AS tipo, p.fk_compra, p.prorroga_meses AS meses FROM dipei.prorroga p WHERE p.".($porFactura ? 'fk_factura' : 'prorroga_id')." = ?
                UNION SELECT 'retroventa', COALESCE(d.fk_compra, r.fk_compra), NULL FROM dipei.retiro r
                    LEFT JOIN dipei.retiro_detalle d ON d.fk_retiro = r.retiro_id WHERE r.".($porFactura ? 'fk_factura' : 'retiro_id').' = ?) o
            JOIN dipei.compra c ON c.compra_id = o.fk_compra
            LEFT JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            ORDER BY o.tipo, c.compra_compra';
        $parametros = $porFactura ? [(int) $id, (int) $id] : [$operacion === 'renovacion' ? (int) $id : null, $operacion === 'retroventa' ? (int) $id : null];

        return ConsultaCi::filas($sql, $parametros);
    }

    /**
     * Motivo por el que no se anula: la factura es de la otra operación, o de ninguna de las dos. Null si corresponde.
     * Sin esto, fn_prorroga_factura_inactivar y fn_retiro_factura_inactivar dejan anulada la factura y no reversan nada más.
     * Una compra se revisa con compraNoAnulable.
     */
    public function operacionDistinta(string $anulacion, mixed $id): ?string
    {
        if ($anulacion === 'compra') {
            return $this->compraNoAnulable($id);
        }
        $operacion = ['retiro_factura' => 'retroventa', 'prorroga_factura' => 'renovacion'][$anulacion] ?? null;
        if ($operacion === null) {
            return null;
        }
        $contratos = $this->contratosDe($operacion, $id, true);
        if (in_array($operacion, array_column($contratos, 'tipo'), true)) {
            return null;
        }

        return self::avisoOperacionDistinta($operacion, $contratos);
    }

    /**
     * Motivo por el que una compra ya no se puede anular, o null (WCD-FIX-021). fn_compra_inactivar responde -999 si ya
     * estaba anulada o cambió de estado y -998 si tiene renovaciones, aunque estén anuladas; en los dos casos deja además
     * una copia en el histórico. Las demás funciones usan -998 para «ya estaba anulada».
     */
    public function compraNoAnulable(mixed $id): ?string
    {
        $compra = ConsultaCi::fila('SELECT fk_estado_compra AS estado, EXISTS (SELECT 1 FROM dipei.prorroga WHERE fk_compra = compra_id)::int AS renovada
            FROM dipei.compra WHERE compra_id = ?', [(int) $id]);

        return match (true) {
            $compra === null => 'Esa compra ya no existe. No se anuló nada.',
            (int) $compra->estado === 7 => 'Esta operación ya estaba anulada. No se hizo ningún cambio.',
            ! in_array((int) $compra->estado, [1, 3], true) => 'Esta compra cambió después de consultarla: ya no está vigente ni para venta. No se anuló nada.',
            (int) $compra->renovada === 1 => 'Este contrato tiene renovaciones registradas y no se puede anular, aunque estén anuladas. No se anuló nada.',
            default => null,
        };
    }

    /** Si el número es de una compra de esta sucursal ya anulada: la consulta solo trae las activas y decía que no existe. */
    public function compraAnulada(mixed $numero, int $negocio, mixed $tipo): bool
    {
        return ConsultaCi::fila('SELECT 1 AS n FROM dipei.compra WHERE compra_compra = ? AND fk_negocio = ? AND fk_tipo_compra = ? AND fk_estado_compra = 7 LIMIT 1',
            [(int) $numero, $negocio, (int) $tipo]) !== null;
    }

    public static function avisoCompraAnulada(mixed $numero): string
    {
        return 'La compra '.(int) $numero.' ya fue anulada: su salida de caja quedó sin efecto. No hay nada más que anular.';
    }

    /** @param list<stdClass> $contratos contratos de la operación encontrada (vacío si no es ninguna de las dos) */
    public static function avisoOperacionDistinta(string $operacion, array $contratos): string
    {
        $nombres = ['renovacion' => 'una renovación', 'retroventa' => 'una retroventa'];
        if ($contratos === []) {
            return 'Ese número no es de '.$nombres[$operacion].': corresponde a otra operación. No se anuló nada.';
        }
        $otra = $contratos[0]->tipo;

        return 'Ese número es de '.$nombres[$otra].' ('.self::listaContratos($contratos).'), no de '.$nombres[$operacion]
            .'. No se anuló nada. Para anularla escoja «'.($otra === 'renovacion' ? 'Renovación' : 'Retroventa').'» en Operación a anular.';
    }

    /**
     * Lo que se va a anular, para leerlo antes de confirmar.
     *
     * @param  list<stdClass>  $contratos
     */
    public static function detalleOperacion(string $operacion, array $contratos): string
    {
        $contratos = array_values(array_filter($contratos, fn (stdClass $fila) => $fila->tipo === $operacion));
        if ($contratos === []) {
            return '';
        }
        $cliente = $contratos[0]->cliente !== '' ? ' de '.$contratos[0]->cliente : '';
        $plural = count($contratos) > 1;

        return $operacion === 'renovacion'
            ? 'Va a anular una RENOVACIÓN: '.self::listaContratos($contratos).$cliente.'. '.($plural ? 'Los contratos siguen vigentes y pierden' : 'El contrato sigue vigente y pierde').' los meses de esta renovación.'
            : 'Va a anular una RETROVENTA: '.self::listaContratos($contratos).$cliente.'. '.($plural ? 'Los contratos dejan' : 'El contrato deja').' de estar '.($plural ? 'retirados y vuelven a quedar activos.' : 'retirado y vuelve a quedar activo.');
    }

    /** @param list<stdClass> $contratos */
    private static function listaContratos(array $contratos): string
    {
        $textos = array_map(fn (stdClass $fila) => $fila->contrato.($fila->meses === null ? '' : ' por '.$fila->meses.($fila->meses == 1 ? ' mes' : ' meses')), $contratos);

        return (count($textos) > 1 ? 'contratos ' : 'contrato ').implode(', ', $textos);
    }

    /** Llama la función de anulación; devuelve su resultado como texto (o null). */
    public function inactivar(string $anulacion, mixed $id, mixed $usuario, mixed $negocio, string $observacion): ?string
    {
        [$funcion, $tipoId] = self::FUNCIONES[$anulacion];

        return ConsultaCi::fila("SELECT dipei.{$funcion}(?::{$tipoId}, ?::integer, ?::integer, ?::varchar) AS anular",
            [$id, (int) $usuario, (int) $negocio, $observacion])?->anular;
    }
}
