<?php

namespace App\Support\Pagos;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * pagos_helper de Proyectodiamantes 3.9.0 (sql/2026-11_diamante_medio_pago.sql): cómo pagó el cliente
 * (efectivo, banco o mixto) en renovaciones, retroventas, separados y abonos. El disparador tr_caja_medio_pago lee
 * dipei.medio_pago y dipei.pago_banco_restante de la transacción y reparte lo cobrado entre efectivo y banco.
 */
class MedioPago
{
    public function __construct(private SesionCi $sesion) {}

    /**
     * medio_pago_leer(): ['medio' => EFECTIVO|BANCO|MIXTO, 'banco' => pesos] o ['error' => aviso].
     *
     * @return array{medio?: string, banco?: int, error?: string}
     */
    public static function leer(Request $request): array
    {
        $valor = $request->request->get('medio_pago');
        $medio = strtoupper(trim(is_scalar($valor) ? (string) $valor : ''));
        if ($medio === '') {
            $medio = 'EFECTIVO';
        }
        if (! in_array($medio, ['EFECTIVO', 'BANCO', 'MIXTO'], true)) {
            return ['error' => 'Elija cómo pagó el cliente: efectivo, banco o mixto.'];
        }
        $banco = 0;
        if ($medio === 'MIXTO') {
            $valorBanco = $request->request->get('valor_banco');
            $texto = str_replace(['.', ',', '$', ' '], '', is_scalar($valorBanco) ? (string) $valorBanco : '');
            if ($texto === '' || ! ctype_digit($texto) || (int) $texto < 1) {
                return ['error' => 'En un pago mixto escriba cuánto pagó por banco.'];
            }
            $banco = (int) $texto;
        }

        return ['medio' => $medio, 'banco' => $banco];
    }

    /** medio_pago_preparar(): '' o el aviso; fija el medio en la transacción abierta. */
    public function preparar(Request $request): string
    {
        $m = self::leer($request);
        if (isset($m['error'])) {
            return $m['error'];
        }
        $this->fijar($m['medio'], $m['banco']);

        return '';
    }

    /** medio_pago_fijar(): solo si la base ya tiene el disparador del medio de pago. */
    public function fijar(string $medio, int $banco): void
    {
        if (! DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'tr_caja_medio_pago') AS hay")->hay) {
            return;
        }
        DB::select("SELECT set_config('dipei.medio_pago', ?, true), set_config('dipei.pago_banco_restante', ?, true)", [$medio, (string) $banco]);
    }

    /** @var array{0: string, 1: string}|null */
    private ?array $apartado = null;

    /**
     * WCD-FIN-008: guarda el medio de pago (con lo que falta por repartir del mixto) y deja la transacción en efectivo,
     * para que un registro contable de otra sede no gaste lo que el cliente pagó por banco. retomar() lo devuelve.
     */
    public function apartar(): void
    {
        $fila = DB::selectOne("SELECT current_setting('dipei.medio_pago', true) AS medio, current_setting('dipei.pago_banco_restante', true) AS banco");
        $this->apartado = [(string) $fila->medio, (string) $fila->banco];
        DB::select("SELECT set_config('dipei.medio_pago', 'EFECTIVO', true), set_config('dipei.pago_banco_restante', '0', true)");
    }

    public function retomar(): void
    {
        DB::select("SELECT set_config('dipei.medio_pago', ?, true), set_config('dipei.pago_banco_restante', ?, true)", $this->apartado ?? ['', '']);
        $this->apartado = null;
    }

    /**
     * medio_pago_cerrar(): limpia el medio de la transacción. En un pago mixto cuyo valor por banco supera lo cobrado
     * devuelve el aviso (y lo deja en la sesión): el llamador deshace la transacción.
     */
    public function cerrar(Request $request): string
    {
        $m = self::leer($request);
        $restante = DB::selectOne("SELECT current_setting('dipei.pago_banco_restante', true) AS restante")?->restante;
        DB::select("SELECT set_config('dipei.medio_pago', '', true), set_config('dipei.pago_banco_restante', '', true)");
        if (! isset($m['error']) && $m['medio'] === 'MIXTO' && (float) $restante > 0) {
            $mensaje = 'El valor por banco ($'.number_format($m['banco'], 0, ',', '.').') es mayor que lo que se cobra. Revise el pago mixto: no se guardó nada.';
            $this->sesion->flash('error', $mensaje);

            return $mensaje;
        }

        return '';
    }
}
