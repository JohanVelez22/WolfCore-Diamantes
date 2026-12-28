<?php

namespace App\Services\Compras;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Peticiones\ReglasAprobacion;
use Illuminate\Support\Facades\DB;

/**
 * WCD-FIN-015 · Contrato desde cierto valor aprobado por un administrador (R-013). El cajero lo pide por Peticiones; al
 * aprobarlo queda una fila en dipei.contrato_alto que dipei.fn_compra_nueva comprueba y gasta en la misma transacción. La
 * regla la aplica la base; aquí se consulta y se registra la aprobación. Ficha: docs/modulos/4-contratos.md.
 * WCD-FIN-018 · La misma aprobación sirve cuando un artículo queda por su valor sugerido o por menos (R-015).
 */
class ContratoAltoService
{
    /** Tipos de contrato a los que aplica (los mismos de dipei.fn_contrato_alto_usar): no las compras directas. */
    public const TIPOS = [1 => 'Contrato', 3 => 'Contrato mayor', 4 => 'Contrato de vehículo'];

    public function __construct(private ReglasAprobacion $reglas) {}

    /** Valor desde el que un contrato necesita aprobación; 0 si la regla está apagada. */
    public function desde(): int
    {
        return $this->reglas->contratoDesde();
    }

    public function exigeAprobacion(mixed $tipoCompra, int $valor): bool
    {
        return $this->desde() > 0 && isset(self::TIPOS[(int) $tipoCompra]) && $valor >= $this->desde();
    }

    /**
     * Valor por gramo de cada subgrupo con precio en la sede, para comparar en pantalla el valor escrito con el sugerido.
     * Vacío si la regla R-015 está apagada o no cuenta para ese tipo de contrato.
     *
     * @return array<int, array{gramo: float, pureza: string}>
     */
    public function sugeridos(int $tipoCompra, int $negocio): array
    {
        if (! $this->comparaSugerido($tipoCompra)) {
            return [];
        }
        $precios = [];
        foreach (ConsultaCi::filas('SELECT x.fk_subgrupo, p.pureza_nombre, op.valor_contrato FROM dipei.oro_pureza_subgrupo x
            JOIN dipei.oro_pureza p ON p.pureza_id = x.fk_pureza AND p.pureza_estado
            JOIN dipei.oro_precio op ON op.fk_pureza = p.pureza_id AND op.fk_negocio = ? WHERE op.valor_contrato > 0', [$negocio]) as $fila) {
            $precios[(int) $fila->fk_subgrupo] = ['gramo' => (float) $fila->valor_contrato, 'pureza' => (string) $fila->pureza_nombre];
        }

        return $precios;
    }

    /**
     * Artículos que quedan por su valor sugerido o por menos, con el mismo cálculo que exige la base (dipei.fn_valor_sugerido).
     *
     * @param  array<int|string, mixed>  $articulos  como los arma ComprasService::detalle()
     * @return list<array{articulo: string, valor: int, sugerido: int}>
     */
    public function hastaElSugerido(int $tipoCompra, int $negocio, array $articulos): array
    {
        if (! $this->comparaSugerido($tipoCompra)) {
            return [];
        }
        $numero = fn (mixed $peso): ?string => is_numeric($peso) ? (string) $peso : null;
        $bajos = [];
        foreach ($articulos as $articulo) {
            $sugerido = ConsultaCi::fila('SELECT dipei.fn_valor_sugerido(?, ?::integer, ?::numeric(8,2), ?::numeric(8,2)) AS valor',
                [$negocio, $numero($articulo['fk_subgrupo']), $numero($articulo['deco_peso']), $numero($articulo['deco_peso_oro'])])?->valor;
            if ($sugerido !== null && (int) $articulo['deco_valor'] <= (int) $sugerido) {
                $bajos[] = ['articulo' => (string) $articulo['deco_descrip'], 'valor' => (int) $articulo['deco_valor'], 'sugerido' => (int) $sugerido];
            }
        }

        return $bajos;
    }

    private function comparaSugerido(int $tipoCompra): bool
    {
        return in_array($tipoCompra, [1, 3], true) && $this->reglas->contratoSugerido();
    }

    /** Valor aprobado y sin usar para el cliente en esa sede y ese tipo de contrato; 0 si no hay. */
    public function aprobado(int $persona, int $negocio, int $tipoCompra): float
    {
        return (float) (ConsultaCi::fila('SELECT valor FROM dipei.contrato_alto WHERE fk_negocio = ? AND fk_persona = ? AND fk_tipo_compra = ?
            AND fk_compra IS NULL AND NOT reemplazado', [$negocio, $persona, $tipoCompra])?->valor ?? 0);
    }

    /**
     * Valor aprobado y sin usar de cada cliente en la sede y el tipo (lista de precontratos).
     *
     * @return array<int, float> por persona_id
     */
    public function aprobados(int $negocio, int $tipoCompra): array
    {
        return array_map(floatval(...), array_column(ConsultaCi::filas('SELECT fk_persona, valor FROM dipei.contrato_alto WHERE fk_negocio = ? AND fk_tipo_compra = ?
            AND fk_compra IS NULL AND NOT reemplazado', [$negocio, $tipoCompra]), 'valor', 'fk_persona'));
    }

    /** Guarda la aprobación. Reemplaza la que ese cliente tuviera sin usar: nunca quedan dos vigentes. */
    public function autorizar(int $persona, int $negocio, int $tipoCompra, int $valor, int $administrador, int $peticion): void
    {
        DB::update('UPDATE dipei.contrato_alto SET reemplazado = true WHERE fk_negocio = ? AND fk_persona = ? AND fk_tipo_compra = ? AND fk_compra IS NULL AND NOT reemplazado',
            [$negocio, $persona, $tipoCompra]);
        DB::insert('INSERT INTO dipei.contrato_alto (fk_negocio, fk_persona, fk_tipo_compra, valor, fk_usuario_aprueba, fk_peticion) VALUES (?, ?, ?, ?, ?, ?)',
            [$negocio, $persona, $tipoCompra, $valor, $administrador, $peticion]);
    }
}
