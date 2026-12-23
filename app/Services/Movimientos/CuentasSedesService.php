<?php

namespace App\Services\Movimientos;

use App\Services\Compras\ComprasService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-FIN-008 · Prórrogas pagadas en una sede distinta a la del contrato (respuesta Q-03 B del dueño). La plata queda en
 * la caja que la recibió, como ajena, hasta que la sede del contrato confirma que le llegó. Los movimientos y sus
 * validaciones están en la base (dipei.fn_prorroga_sede_*, database/sql/2026-12_prorrogas_entre_sedes.sql).
 * Ficha: docs/modulos/4-cuentas-entre-sedes.md.
 */
class CuentasSedesService
{
    /** Ver la pantalla y los avisos. */
    public const PERMISO_VER = 150;

    /** Confirmar que la plata llegó y deshacer una confirmación. */
    public const PERMISO_CONFIRMAR = 151;

    public function __construct(private Configuracion $configuracion) {}

    /** El ajuste solo existe si la base tiene la migración; sin él todo queda como en CodeIgniter. */
    public function activo(): bool
    {
        return $this->configuracion->booleano('prorroga_entre_sedes', false);
    }

    /** Turnos de consecutivos de las dos sedes, antes de la primera renovación de la operación. */
    public function esperar(int $dueno, int $recibe): void
    {
        DB::select('SELECT dipei.fn_sedes_esperar(?::integer, ?::integer)', [$dueno, $recibe]);
    }

    /** Registra como ajena la renovación que se acaba de hacer al contrato (misma transacción). Devuelve su valor. */
    public function registrar(int $compra, int $recibe, int $usuario): float
    {
        $id = DB::selectOne('SELECT dipei.fn_prorroga_sede_nueva((SELECT max(p.prorroga_id) FROM dipei.prorroga p WHERE p.fk_compra = ?::integer AND p.prorroga_activa),
            ?::integer, ?::integer) AS id', [$compra, $recibe, $usuario])->id;

        return (float) DB::selectOne('SELECT valor FROM dipei.prorroga_sede WHERE prorroga_sede_id = ?', [$id])->valor;
    }

    /** La sede del contrato confirma que recibió la plata de esas prórrogas. Devuelve el total. @param list<int> $ids */
    public function confirmar(array $ids, int $dueno, int $usuario, string $fecha): float
    {
        return (float) DB::selectOne('SELECT dipei.fn_prorroga_sede_confirmar(?::integer[], ?::integer, ?::integer, ?::date) AS total',
            ['{'.implode(',', $ids).'}', $dueno, $usuario, ComprasService::fecha($fecha)])->total;
    }

    public function deshacer(int $id, int $dueno, int $usuario, string $motivo): float
    {
        return (float) DB::selectOne('SELECT dipei.fn_prorroga_sede_deshacer(?::integer, ?::integer, ?::integer, ?) AS valor', [$id, $dueno, $usuario, $motivo])->valor;
    }

    /**
     * Pendientes de la sede: 'cobrar' = prórrogas de sus contratos que tiene otra sede; 'entregar' = plata que tiene y es
     * de otra. Una fila por sede con cuántas son y cuánto suman.
     *
     * @return array{cobrar: list<stdClass>, entregar: list<stdClass>}
     */
    public function resumen(int $negocio): array
    {
        if (! $this->activo()) {
            return ['cobrar' => [], 'entregar' => []];
        }
        $consulta = fn (string $mia, string $otra): array => ConsultaCi::filas("SELECT dipei.fn_sede_nombre(s.$otra) AS sede, count(*) AS cantidad, sum(s.valor) AS total
            FROM dipei.prorroga_sede s WHERE s.$mia = ? AND s.estado = 'PENDIENTE' GROUP BY s.$otra ORDER BY 1", [$negocio]);

        return ['cobrar' => $consulta('fk_negocio_dueno', 'fk_negocio_recibe'), 'entregar' => $consulta('fk_negocio_recibe', 'fk_negocio_dueno')];
    }

    /**
     * Avisos del tablero.
     *
     * @return list<array{texto: string, detalle: string, url: string, icono: string, urgente: bool}>
     */
    public function avisos(int $negocio): array
    {
        $resumen = $this->resumen($negocio);
        $avisos = [];
        foreach ($resumen['entregar'] as $r) {
            $avisos[] = ['texto' => 'Tiene $'.pesos((float) $r->total).' que NO son de esta sede: son de '.$r->sede,
                'detalle' => (int) $r->cantidad.' prórroga(s) de contratos de '.$r->sede.' pagadas aquí. Entregue la plata al mensajero.',
                'url' => base_url('cuentas_sedes'), 'icono' => 'fa-people-arrows', 'urgente' => true];
        }
        foreach ($resumen['cobrar'] as $r) {
            $avisos[] = ['texto' => $r->sede.' le tiene $'.pesos((float) $r->total).' de '.(int) $r->cantidad.' prórroga(s)',
                'detalle' => 'El cliente ya pagó allá. Cuando le llegue la plata, confírmelo aquí.',
                'url' => base_url('cuentas_sedes'), 'icono' => 'fa-hand-holding-dollar', 'urgente' => true];
        }

        return $avisos;
    }

    /**
     * Prórrogas entre la sede y las demás. $mia = columna de la sede ('dueno' o 'recibe').
     *
     * @return list<stdClass>
     */
    public function pendientes(int $negocio, string $mia): array
    {
        return $this->filas($mia === 'dueno' ? 's.fk_negocio_dueno = ?' : 's.fk_negocio_recibe = ?', "s.estado = 'PENDIENTE'", [$negocio], 's.fecha_pago, s.prorroga_sede_id', 500);
    }

    /**
     * Últimas prórrogas ya entregadas o anuladas en las que participó la sede.
     *
     * @return list<stdClass>
     */
    public function historial(int $negocio): array
    {
        return $this->filas('? IN (s.fk_negocio_dueno, s.fk_negocio_recibe)', "s.estado <> 'PENDIENTE'", [$negocio], 's.prorroga_sede_id DESC', 100);
    }

    /**
     * @param  list<int>  $valores
     * @return list<stdClass>
     */
    private function filas(string $sede, string $estado, array $valores, string $orden, int $limite): array
    {
        return ConsultaCi::filas("SELECT s.prorroga_sede_id AS id, s.fk_negocio_dueno AS dueno_id, dipei.fn_sede_nombre(s.fk_negocio_dueno) AS dueno,
                dipei.fn_sede_nombre(s.fk_negocio_recibe) AS recibe, c.compra_compra AS contrato, p.prorroga_meses AS meses, s.valor, s.estado, s.fecha_pago,
                to_char(s.creado, 'HH24:MI') AS hora_pago, s.fecha_entrega, to_char(s.entregado, 'HH24:MI') AS hora_entrega,
                trim(COALESCE(pe.persona_nombre, '') || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente, u.usuario_usuario AS usuario_pago, e.usuario_usuario AS usuario_entrega
            FROM dipei.prorroga_sede s
            JOIN dipei.prorroga p ON p.prorroga_id = s.fk_prorroga
            JOIN dipei.compra c ON c.compra_id = s.fk_compra
            LEFT JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            JOIN dipei.usuario u ON u.usuario_id = s.fk_usuario_pago
            LEFT JOIN dipei.usuario e ON e.usuario_id = s.fk_usuario_entrega
            WHERE $sede AND $estado ORDER BY $orden LIMIT $limite", $valores);
    }
}
