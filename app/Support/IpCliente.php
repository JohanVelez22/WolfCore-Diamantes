<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * getRealIP() de CodeIgniter (AUDITORIA_SEGURIDAD V-05): X-Forwarded-For solo se acepta si la petición
 * llega desde un proxy de confianza (127.0.0.1, ::1 o PROXY_IPS) y su primer valor es una IP válida.
 * No se usa Request::ip() porque depende de la configuración de proxys de Laravel.
 */
class IpCliente
{
    public static function de(Request $request): string
    {
        $remota = (string) $request->server('REMOTE_ADDR', '');
        $confiables = ['127.0.0.1', '::1', ...config('wolfcore.login.proxys', [])];
        $reenviada = (string) $request->server('HTTP_X_FORWARDED_FOR', '');
        if (in_array($remota, $confiables, true) && $reenviada !== '') {
            $candidata = trim(explode(',', $reenviada)[0]);
            if (filter_var($candidata, FILTER_VALIDATE_IP)) {
                return $candidata;
            }
        }

        return $remota;
    }
}
