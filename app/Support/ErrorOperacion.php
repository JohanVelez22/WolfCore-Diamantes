<?php

namespace App\Support;

use Throwable;

/**
 * error_operacion() de CodeIgniter (core/MY_Log.php): las funciones de dinero rechazan una operación con
 * RAISE EXCEPTION 'DL: <motivo>' (o el disparador 'NEGOCIO CERRADO: <motivo>'); ese motivo se le muestra a la
 * persona. Si la base no dio un motivo de negocio, se usa el mensaje por defecto.
 */
class ErrorOperacion
{
    public static function mensaje(Throwable $error, string $defecto): string
    {
        if (preg_match('/(DL: |NEGOCIO CERRADO: )([^\r\n]+)/', $error->getMessage(), $m)) {
            $motivo = trim((string) preg_replace('/\s+(-\s+Invalid query:|\(Connection: ).*$/s', '', $m[2]));

            return ($m[1] === 'NEGOCIO CERRADO: ' ? 'Negocio cerrado: ' : '').$motivo.' No se registró ningún cambio.';
        }

        return $defecto;
    }
}
