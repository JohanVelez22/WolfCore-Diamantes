<?php

namespace App\Services\Acceso;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Consultas del inicio de sesión: traducción 1:1 de M_Login (CodeIgniter). La validación de la clave, el
 * bloqueo temporal del usuario y el registro en dipei.conexion los hace la base (dipei.loguear).
 */
class IngresoService
{
    /**
     * dipei.loguear(usuario, clave, ip, max_fallos, minutos_bloqueo): usuario_id o NULL.
     */
    public function verificarUsuario(string $usuario, string $password, string $ip): ?string
    {
        $fila = ConsultaCi::fila('SELECT dipei.loguear(?, ?, ?, ?, ?) AS loguear', [
            $usuario, $password, substr($ip, 0, 100),
            (int) config('wolfcore.login.max_fallos'), (int) config('wolfcore.login.bloqueo_minutos'),
        ]);

        return $fila?->loguear;
    }

    /**
     * Diamantes (V-16, ventana fija): fallos desde la IP en los últimos $minutos.
     */
    public function fallosRecientesIp(string $ip, int $minutos): int
    {
        $fila = ConsultaCi::fila('SELECT count(*) AS n FROM dipei.conexion WHERE conexion_ip = ? AND NOT conexion_resultado AND conexion_fecha > now() - make_interval(mins => ?)', [substr($ip, 0, 45), $minutos]);

        return (int) $fila?->n;
    }

    /**
     * Dollar (V-16, ventana deslizante): segundos que le faltan a la IP para volver a intentar, 0 si puede.
     */
    public function segundosBloqueoIp(string $ip): int
    {
        $max = (int) config('wolfcore.login.ip_max_fallos');
        $minutos = max(1, (int) config('wolfcore.login.ip_minutos'));
        if ($max <= 0) {
            return 0;
        }
        $fila = ConsultaCi::fila('SELECT GREATEST(0, ceil(extract(epoch FROM conexion_fecha + make_interval(mins => ?) - now())))::int AS segundos
			FROM dipei.conexion
			WHERE conexion_ip = ? AND NOT conexion_resultado AND conexion_fecha > now() - make_interval(mins => ?)
			ORDER BY conexion_fecha DESC OFFSET ? LIMIT 1', [$minutos, substr($ip, 0, 45), $minutos, $max - 1]);

        return $fila ? (int) $fila->segundos : 0;
    }

    /**
     * Segundos que le faltan al bloqueo temporal del usuario (0 si no está bloqueado).
     */
    public function segundosBloqueo(string $usuario): int
    {
        $fila = ConsultaCi::fila('SELECT dipei.login_bloqueo_segundos(?, ?) AS segundos', [$usuario, (int) config('wolfcore.login.max_fallos')]);

        return (int) $fila?->segundos;
    }

    /**
     * M_Login::getUsuario(): usuario activo con su negocio, perfil (normal y "mayores") y datos de factura.
     *
     * @return list<stdClass>
     */
    public function getUsuario(string $id): array
    {
        $like = (string) config('funciones.funciones.negocio_defecto_like', '%DIAMANTE%');
        $sub = fn (string $col, string $tabla, string $estado) => "(SELECT $col FROM dipei.$tabla WHERE $estado = TRUE AND negocio_nombre LIKE ? ORDER BY negocio_index OFFSET 0 LIMIT 1)";

        $sql = 'SELECT "u"."usuario_id", "u"."usuario_usuario", "u"."usuario_admin", "u"."cajero_invitado",'
            .' COALESCE(n.negocio_id, '.$sub('negocio_id', 'negocio', 'negocio_estado').') AS negocio_id,'
            .' COALESCE(i.negocio_nombre, '.$sub('negocio_nombre', 'info_factura', 'info_estado').') AS negocio_nombre,'
            .' COALESCE(i.negocio_propietario, '.$sub('negocio_propietario', 'info_factura', 'info_estado').') AS negocio_propietario,'
            .' COALESCE(i.negocio_nit, '.$sub('negocio_nit', 'info_factura', 'info_estado').') AS negocio_nit,'
            .' COALESCE(i.negocio_direccion, '.$sub('negocio_direccion', 'info_factura', 'info_estado').') AS negocio_direccion,'
            .' COALESCE(i.negocio_telefono, '.$sub('negocio_telefono', 'info_factura', 'info_estado').') AS negocio_telefono,'
            .' p.perfil_control AS usuario_control,'
            .' (SELECT perfil.perfil_control FROM dipei.perfil WHERE (u.fk_perfil - 1) = perfil.perfil_id) AS usuario_control_mayor,'
            .' n.negocio_plazo, n.negocio_sobre, n.negocio_manual, n.negocio_globus, n.fk_persona,'
            .' COALESCE(n.negocio_id, -999) AS senia, u.rango_fechas, negocio_factura'
            .' FROM dipei.usuario u'
            .' JOIN dipei.negocio n ON n.negocio_id=COALESCE(u.fk_negocio_id, 13)'
            .' JOIN dipei.perfil p ON fk_perfil=perfil_id'
            .' JOIN dipei.info_factura i ON i.fk_negocio=n.negocio_id'
            .' WHERE u.usuario_id = ? AND u.usuario_estado = true AND i.info_estado = true'
            .' ORDER BY i.negocio_nombre ASC';

        return ConsultaCi::filas($sql, [$like, $like, $like, $like, $like, $like, (int) $id]);
    }

    /**
     * M_Login::adquirirMenu(): opciones activas con los ids permitidos.
     *
     * @return list<stdClass>
     */
    public function adquirirMenu(string $control): array
    {
        $ids = [];
        for ($i = 0; $i < strlen($control); $i++) {
            if ($control[$i] == 1) {
                $ids[] = $i + 1;
            }
        }
        if ($ids === []) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));

        return ConsultaCi::filas("SELECT * FROM dipei.menu M WHERE M.menu_estado=true AND M.menu_id IN ($marcas) ORDER BY menu_id_padre ASC, menu_orden ASC", $ids);
    }

    /**
     * M_Login::getNegocios(): id => "código- nombre". En Diamantes se guardan escapados (como su M_Login);
     * en Dollar sin escapar (su form_dropdown los escapa).
     *
     * @return array<string, string>|null
     */
    public function getNegocios(): ?array
    {
        $filas = ConsultaCi::filas("SELECT negocio_id, negocio_globus || '- ' || negocio_nombre AS negocio FROM dipei.negocio JOIN dipei.info_factura ON fk_negocio=negocio_id WHERE negocio_estado=true AND info_estado=true ORDER BY negocio_index ASC");
        if ($filas === []) {
            return null;
        }
        $escapar = (bool) config('funciones.funciones.negocios_sesion_escapados');
        $datos = [];
        foreach ($filas as $f) {
            $clave = $escapar ? htmlspecialchars((string) $f->negocio_id, ENT_QUOTES) : $f->negocio_id;
            $datos[$clave] = $escapar ? htmlspecialchars((string) $f->negocio, ENT_QUOTES) : $f->negocio;
        }

        return $datos;
    }
}
