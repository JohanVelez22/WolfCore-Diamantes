<?php

namespace App\Support;

use App\Support\CodeIgniter\SesionCi;
use Illuminate\Database\Events\ConnectionEstablished;

/**
 * MY_Loader::contexto_auditoria() de CodeIgniter: al abrir la conexión fija con set_config lo que los
 * disparadores dipei.tr_auditoria_* y los valores por omisión de dipei.evento usan para saber quién hizo
 * cada cambio (diamond.usuario_id, diamond.negocio_id, diamond.ip, diamond.peticion y diamond.origen).
 * Sin esto, lo que Laravel escriba quedaría en Eventos como hecho por SISTEMA y se perdería la trazabilidad.
 */
class ContextoAuditoria
{
    public function handle(ConnectionEstablished $evento): void
    {
        if ($evento->connection->getDriverName() !== 'pgsql') {
            return;
        }
        $sesion = app(SesionCi::class);
        $usuario = (string) $sesion->get('usuarioId', '');
        $negocio = (string) $sesion->get('negocioId', '');
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $ip = '';
            $origen = 'TAREA '.implode(' ', array_slice((array) ($_SERVER['argv'] ?? []), 1));
        } else {
            $ip = IpCliente::de(request());
            $origen = request()->path();
        }
        $evento->connection->select(
            "SELECT set_config('diamond.usuario_id', ?, false), set_config('diamond.negocio_id', ?, false), set_config('diamond.ip', ?, false),"
            ." set_config('diamond.peticion', ?, false), set_config('diamond.origen', ?, false)",
            [
                ctype_digit($usuario) ? $usuario : '',
                ctype_digit($negocio) ? $negocio : '',
                $ip,
                bin2hex(random_bytes(8)),
                substr((string) preg_replace('/[^\x20-\x7E]/', '', $origen), 0, 120),
            ]
        );
    }
}
