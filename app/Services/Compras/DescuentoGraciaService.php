<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\ReglasAprobacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * WCD-FIN-019 · Descuento por días de gracia (R-019): el cliente se pasó del corte y un administrador aprueba cuánto se le
 * descuenta y cuántos días le da. En una renovación la aprobación queda en dipei.prorroga_descuento y la gasta
 * dipei.fn_prorroga_descontar; en un retiro, en dipei.retiro_descuento con su vencimiento. Ficha: docs/modulos/4-renovaciones.md.
 */
class DescuentoGraciaService
{
    /** El máximo es solo para atajar un número mal escrito: los días los decide el administrador. */
    private const DIAS_TOPE = 365;

    public function __construct(private ReglasAprobacion $reglas) {}

    public function activo(): bool
    {
        return $this->reglas->diasDeGracia();
    }

    /**
     * Contrato de la sede con lo que debe, el corte en que empezó el último mes y los días que lleva pasado. Null si no está
     * vigente, no debe o está en su primer mes: ahí no hay días de gracia.
     */
    public function contrato(int $compra, int $negocio, string $fecha): ?stdClass
    {
        if (! $this->activo()) {
            return null;
        }

        return ConsultaCi::fila("SELECT c.compra_id AS id, c.compra_compra AS numero, round(l.debe) AS debe, to_char(g.corte, 'YYYY-MM-DD') AS corte, f.dia - g.corte AS dias
            FROM (SELECT ?::date AS dia) f JOIN dipei.compra c ON c.compra_id = ? AND c.fk_negocio = ?
            CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, f.dia) l
            CROSS JOIN LATERAL (SELECT dipei.fn_gracia_corte(c.compra_id, f.dia) AS corte) g
            WHERE c.fk_estado_compra IN (1, 8) AND c.fk_tipo_compra IN (1, 3, 4) AND c.compra_estado AND g.corte IS NOT NULL", [ComprasService::fecha($fecha), $compra, $negocio]);
    }

    /**
     * Descuento aprobado y sin usar que todavía sirve para esa fecha y esa deuda.
     *
     * @return array{valor: int, vence: string, dias: int}|null
     */
    public function aprobado(int $compra, float $debe, string $fecha): ?array
    {
        if (! $this->activo()) {
            return null;
        }
        $fila = ConsultaCi::fila("SELECT valor, to_char(vence, 'YYYY-MM-DD') AS vence, dias_gracia AS dias FROM dipei.prorroga_descuento
            WHERE fk_compra = ? AND fk_prorroga IS NULL AND NOT reemplazado AND abs(debe - ?::numeric) <= 1 AND vence >= ?::date", [$compra, (string) $debe, ComprasService::fecha($fecha)]);

        return $fila ? ['valor' => (int) $fila->valor, 'vence' => (string) $fila->vence, 'dias' => (int) $fila->dias] : null;
    }

    /**
     * Días que escribió el administrador, contados desde el corte.
     *
     * @throws PeticionInvalida
     */
    public static function dias(mixed $escrito, int $lleva): int
    {
        $dias = is_scalar($escrito) && ctype_digit(trim((string) $escrito)) ? (int) $escrito : 0;
        if ($dias < 1 || $dias > self::DIAS_TOPE) {
            throw new PeticionInvalida('Escriba cuántos días de gracia le da al cliente, contados desde el corte.');
        }
        if ($dias < $lleva) {
            throw new PeticionInvalida("El cliente ya lleva $lleva ".($lleva === 1 ? 'día' : 'días')." desde el corte: con $dias el descuento no le serviría. Escriba $lleva o más, o rechace la petición.");
        }

        return $dias;
    }

    /** Días desde el corte a la fecha de pago o a hoy, lo que sea mayor: la petición pudo esperar. */
    public static function lleva(string $corte, int $alPagar): int
    {
        return max($alPagar, (int) CarbonImmutable::parse($corte)->diffInDays(CarbonImmutable::today()));
    }

    /** Último día para usar el descuento. */
    public static function vence(string $corte, int $dias): string
    {
        return CarbonImmutable::parse($corte)->addDays($dias)->format('Y-m-d');
    }

    /** Guarda la aprobación para una renovación. Reemplaza la que ese contrato tuviera sin usar. */
    public function autorizar(stdClass $contrato, int $valor, int $dias, int $administrador, ?int $peticion): string
    {
        $vence = self::vence((string) $contrato->corte, $dias);
        DB::update('UPDATE dipei.prorroga_descuento SET reemplazado = true WHERE fk_compra = ? AND fk_prorroga IS NULL AND NOT reemplazado', [(int) $contrato->id]);
        DB::insert('INSERT INTO dipei.prorroga_descuento (fk_compra, valor, debe, corte, dias_gracia, vence, fk_usuario_aprueba, fk_peticion) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $contrato->id, $valor, (string) $contrato->debe, $contrato->corte, $dias, $vence, $administrador, $peticion]);

        return $vence;
    }

    /** Descuenta de la renovación recién guardada, en la misma transacción. Lo que no cuadre lo rechaza la base. */
    public function descontar(int $compra, int $usuario, int $valor): void
    {
        DB::selectOne('SELECT dipei.fn_prorroga_descontar(?, ?, ?::numeric) AS egreso', [$compra, $usuario, (string) $valor]);
    }

    /**
     * Descuentos ya dados en renovaciones activas, por id de renovación.
     *
     * @param  list<int>  $prorrogas
     * @return array<int, float>
     */
    public function dados(array $prorrogas): array
    {
        if ($prorrogas === [] || ConsultaCi::fila("SELECT to_regclass('dipei.prorroga_descuento') IS NOT NULL AS hay")?->hay !== 't') {
            return [];
        }

        return array_map(floatval(...), array_column(ConsultaCi::filas('SELECT fk_prorroga, descontado FROM dipei.prorroga_descuento WHERE fk_prorroga IN ('
            .implode(',', array_fill(0, count($prorrogas), '?')).')', $prorrogas), 'descontado', 'fk_prorroga'));
    }
}
