<?php

namespace App\Support\Qr;

/**
 * Ofuscación y firma del parámetro del QR del contrato: port de application/libraries/Metodos.php
 * (Proyectodiamantes 3.9.0). No es cifrado: base64 con texto de relleno, y desde v10 una firma HMAC-SHA256
 * (f=, 16 caracteres) con APP_ENCRYPTION_KEY, la misma llave que CodeIgniter, para que los QR impresos por
 * cualquiera de las dos aplicaciones sirvan en la otra.
 */
class Metodos
{
    /** encriptar(): base64 de semilla + relleno + parámetros + firma + semilla. */
    public static function encriptar(string $valor, string $semilla = 'semilla'): string
    {
        $valor = mb_convert_encoding($valor, 'UTF-8', 'ISO-8859-1');
        $valor = $valor.'&f='.self::firma($valor);

        return base64_encode($semilla.'da=7089&di=456&'.$valor.$semilla);
    }

    /** firma(): HMAC-SHA256 (16 caracteres hex) de 'qr|'.$parametros; '' si no hay llave. */
    public static function firma(string $parametros): string
    {
        $llave = (string) config('wolfcore.qr.llave');
        if ($llave === '') {
            logger()->error('Metodos::firma: no hay APP_ENCRYPTION_KEY; los QR de contrato no se pueden firmar ni verificar.');

            return '';
        }

        return substr(hash_hmac('sha256', 'qr|'.$parametros, $llave), 0, 16);
    }

    /**
     * estadoFirma(): true si la firma de CompraId es correcta, false si es incorrecta (o no hay llave) y null si
     * el QR no traía firma (contrato impreso antes de v10).
     *
     * @param  array<string, mixed>  $get  parámetros ya desencriptados
     */
    public static function estadoFirma(array $get): ?bool
    {
        if (! isset($get['f'])) {
            return null;
        }
        $esperada = self::firma('CompraId='.(isset($get['CompraId']) ? (string) $get['CompraId'] : ''));
        if ($esperada === '') {
            return false;
        }

        return hash_equals($esperada, (string) $get['f']);
    }

    /**
     * desencriptar(): lo que sigue al '?' de la URL, decodificado, como pares nombre=valor (en CodeIgniter
     * quedaban en $_GET, encima de los parámetros normales).
     *
     * @return array<string, string>
     */
    public static function desencriptar(string $uri, string $semilla = 'semilla'): array
    {
        $partes = explode('?', $uri);
        if (! isset($partes[1])) {
            return [];
        }
        $cadena = str_replace('da=7089&di=456&', '', str_replace($semilla, '', (string) base64_decode($partes[1])));
        $variables = [];
        foreach (explode('&', $cadena) as $par) {
            $valor = explode('=', $par);
            if (isset($valor[1])) {
                $variables[$valor[0]] = mb_convert_encoding($valor[1], 'ISO-8859-1', 'UTF-8');
            }
        }

        return $variables;
    }
}
