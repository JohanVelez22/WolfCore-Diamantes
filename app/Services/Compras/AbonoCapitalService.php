<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-FIN-007 · Abono a capital en el mismo contrato (respuesta Q-02 B del dueño): el contrato sigue con su número y su
 * fecha (y por eso su día de corte), solo baja el capital. La plata la calcula y valida la base
 * (dipei.fn_abono_capital_*, database/sql/2026-12_abono_capital_mismo_contrato.sql). Ficha: docs/modulos/4-retroventas.md.
 */
class AbonoCapitalService
{
    public function __construct(private Configuracion $configuracion) {}

    /** El ajuste solo existe si la base tiene la migración; sin él se usa el flujo de CodeIgniter (contrato nuevo). */
    public function mismoContrato(): bool
    {
        return $this->configuracion->booleano('abono_capital_mismo_contrato', false);
    }

    /** Pesos enteros escritos con separadores de miles ("400.000"); 0 si no es un número. */
    public static function pesosEnteros(mixed $valor): int
    {
        $texto = str_replace(['.', ',', '$', ' '], '', is_scalar($valor) ? (string) $valor : '');

        return ctype_digit($texto) && strlen($texto) <= 12 ? (int) $texto : 0;
    }

    /**
     * WCD-FIN-017 · Lo que debe el contrato a la fecha y los mínimos (R-021 y R-022), para repartir lo que trae el cliente:
     * primero el interés y el resto a capital. No escribe.
     */
    public function deuda(int $compra, int $negocio, string $fecha): ?stdClass
    {
        $deuda = DB::selectOne('SELECT c.compra_valactual::bigint AS capital, i.meses_cobrar, i.interes::bigint AS interes
            FROM dipei.compra c, dipei.fn_abono_capital_interes(c.compra_id, ?::date) i WHERE c.compra_id = ?::integer AND c.fk_negocio = ?::integer',
            [ComprasService::fecha($fecha), $compra, $negocio]);
        if ($deuda === null) {
            return null;
        }
        $deuda->abono_minimo = max(1, $this->configuracion->entero('abono_capital_minimo', 0));
        $deuda->capital_minimo = max(1, $this->configuracion->entero('abono_capital_restante_min', 0));

        return $deuda;
    }

    /** Lo que se cobraría y cómo quedaría el contrato, con los tres cortes siguientes. No escribe. */
    public function calcular(int $compra, int $negocio, string $fecha, int $abono): stdClass
    {
        $calculo = DB::selectOne("SELECT k.capital::bigint AS capital, k.capital_nuevo::bigint AS capital_nuevo, round(k.valor_mes)::bigint AS valor_mes,
                round(k.valor_mes_nuevo)::bigint AS valor_mes_nuevo, k.meses_cobrar, k.interes::bigint AS interes, k.total::bigint AS total,
                to_char(k.vigente_desde, 'DD/MM/YYYY') AS pago_hasta,
                (SELECT string_agg(to_char(c.compra_fechaco + make_interval(months => k.meses + n), 'DD/MM/YYYY'), ',' ORDER BY n) FROM generate_series(1, 3) n) AS cortes
            FROM dipei.fn_abono_capital_calcular(?::integer, ?::integer, ?::date, ?::numeric) k JOIN dipei.compra c ON c.compra_id = ?::integer",
            [$compra, $negocio, ComprasService::fecha($fecha), $abono, $compra]);
        $calculo->cortes = explode(',', (string) $calculo->cortes);

        return $calculo;
    }

    /** Registra el abono (y el interés del mes empezado) dentro de la transacción abierta. */
    public function nuevo(int $compra, int $negocio, int $usuario, string $fecha, int $abono): stdClass
    {
        $id = DB::selectOne('SELECT dipei.fn_abono_capital_nuevo(?::integer, ?::integer, ?::integer, ?::date, ?::numeric) AS id',
            [$compra, $negocio, $usuario, ComprasService::fecha($fecha), $abono])->id;

        return DB::selectOne('SELECT abono_capital_id AS id, fk_factura AS factura FROM dipei.abono_capital WHERE abono_capital_id = ?', [$id]);
    }

    public function anular(int $id, int $usuario, int $negocio, string $motivo): void
    {
        DB::select('SELECT dipei.fn_abono_capital_anular(?::integer, ?::integer, ?::integer, ?)', [$id, $usuario, $negocio, $motivo]);
    }

    /** Un abono de la sede con los datos de su tiquete. */
    public function abono(int $id, int $negocio): ?stdClass
    {
        return $this->filas('a.abono_capital_id = ? AND a.fk_negocio = ?', [$id, $negocio])[0] ?? null;
    }

    /**
     * Últimos abonos de la sede, o los de un contrato.
     *
     * @return list<stdClass>
     */
    public function lista(int $negocio, int $contrato = 0): array
    {
        return $contrato > 0
            ? $this->filas('a.fk_negocio = ? AND c.compra_compra = ?', [$negocio, $contrato])
            : $this->filas('a.fk_negocio = ?', [$negocio]);
    }

    /**
     * @param  list<int>  $valores
     * @return list<stdClass>
     */
    private function filas(string $condicion, array $valores): array
    {
        return ConsultaCi::filas("SELECT a.abono_capital_id AS id, a.abono_numero AS numero, a.abono_fecha AS fecha, a.abono_valor AS valor, a.capital_antes, a.capital_despues,
                a.meses_cobrados, a.interes_cobrado AS interes, a.abono_valor + a.interes_cobrado AS total, a.vigente_desde AS pago_hasta, a.abono_activo AS activo,
                a.anulacion_motivo AS motivo, c.compra_compra AS contrato, c.compra_fechaco AS fecha_contrato, round(a.capital_despues * c.compra_sobre) AS valor_mes_nuevo,
                i.negocio_nombre AS negocio, pe.persona_cedula AS documento, trim(COALESCE(pe.persona_nombre, '') || ' ' || COALESCE(pe.persona_apellido, '')) AS cliente,
                u.usuario_usuario AS usuario, a.abono_activo AND NOT EXISTS (SELECT 1 FROM dipei.abono_capital b WHERE b.fk_compra = a.fk_compra AND b.abono_activo AND b.abono_capital_id > a.abono_capital_id) AS ultimo
            FROM dipei.abono_capital a
            JOIN dipei.compra c ON c.compra_id = a.fk_compra
            LEFT JOIN dipei.info_factura i ON i.fk_negocio = a.fk_negocio AND i.info_estado
            JOIN dipei.persona pe ON pe.persona_id = c.fk_persona
            JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
            WHERE $condicion ORDER BY a.abono_capital_id DESC LIMIT 100", $valores);
    }
}
