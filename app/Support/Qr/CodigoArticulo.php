<?php

namespace App\Support\Qr;

/**
 * WCD-REQ-017 · Entiende lo que trae una etiqueta, venga de la cámara, de un lector USB o digitado. No mira el dominio: las
 * etiquetas impresas con una dirección anterior del programa siguen sirviendo. Ficha: docs/modulos/9-conteo-qr.md.
 */
class CodigoArticulo
{
    /**
     * Etiqueta (…/i?c=ID) y contrato impreso (…/consulta_vista_cliente?…): el id de la compra. Código de barras o digitado: el número.
     *
     * @return array{compra: int}|array{numero: int}|null null si no es un código del programa
     */
    public static function leer(string $texto): ?array
    {
        $texto = trim($texto);
        if (preg_match('/^\d{1,9}$/', $texto)) {
            return ['numero' => (int) $texto];
        }
        // Un lector USB configurado en inglés cambia los signos con el teclado en español: «i?c=» llega como «i_c¿»
        if (preg_match('/(?:^|[^\p{L}\d])i[^\p{L}\d]c[^\p{L}\d](\d{1,9})$/iu', $texto, $m)) {
            return ['compra' => (int) $m[1]];
        }
        if (str_contains($texto, 'consulta_vista_cliente?')) {
            $datos = Metodos::desencriptar($texto);
            $id = (string) ($datos['CompraId'] ?? '');
            if (preg_match('/^\d{1,9}$/', $id) && Metodos::estadoFirma($datos) !== false) {
                return ['compra' => (int) $id];
            }
        }

        return null;
    }
}
