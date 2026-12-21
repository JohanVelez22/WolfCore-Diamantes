<?php

namespace App\Services\Parametrizacion;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * usuarios/M_Usuarios de Proyectodiamantes 3.9.0 (dipei.usuario y dipei.perfil), con el mismo SQL.
 * Las claves se cifran en la base (pgcrypto, bcrypt costo 12) y se verifican igual que en el ingreso.
 */
class UsuariosService
{
    /** Largo máximo de la contraseña (bcrypt usa los primeros 72 bytes). */
    public const PASSWORD_MAX = 72;

    /** Máximo de rango_fechas (días hacia atrás): 100 años. */
    public const RANGO_FECHAS_MAX = 36500;

    /**
     * Lista de usuarios con su punto y su perfil (una fila por usuario).
     *
     * @return list<stdClass>
     */
    public function usuarios(): array
    {
        return ConsultaCi::filas("SELECT u.usuario_id, u.usuario_usuario, u.usuario_estado, u.usuario_fallos, u.usuario_direccion,
                u.usuario_identificacion, u.usuario_telefono, u.usuario_email, u.usuario_admin, u.usuario_nombre,
                p.perfil_control AS usuario_control, u.rango_fechas, n.negocio_id, n.negocio_globus,
                (SELECT i.negocio_nombre FROM dipei.info_factura i WHERE i.fk_negocio = n.negocio_id ORDER BY i.info_estado DESC LIMIT 1) AS negocio_nombre,
                u.fk_perfil, p.perfil_nombre, pm.perfil_nombre AS perfil_mayor_nombre,
                (u.usuario_bloqueo_hasta IS NOT NULL AND u.usuario_bloqueo_hasta > now()) AS bloqueado,
                to_char(u.usuario_bloqueo_hasta, 'YYYY-MM-DD HH24:MI') AS bloqueo_hasta
            FROM dipei.usuario u
            LEFT JOIN dipei.negocio n ON u.fk_negocio_id = n.negocio_id
            LEFT JOIN dipei.perfil p ON u.fk_perfil = p.perfil_id
            LEFT JOIN dipei.perfil pm ON pm.perfil_id = u.fk_perfil - 1
            ORDER BY u.usuario_id");
    }

    /**
     * Crea el usuario y devuelve su id.
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.usuario
     */
    public function crear(array $datos): int
    {
        $columnas = implode(', ', array_keys($datos));
        $marcas = implode(', ', array_fill(0, count($datos), '?'));
        $fila = DB::selectOne("INSERT INTO dipei.usuario ($columnas) VALUES ($marcas) RETURNING usuario_id", array_values($datos));

        return (int) $fila->usuario_id;
    }

    /** Datos de un usuario para los formularios de edición y cambio de clave (o null). */
    public function usuario(int $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT usuario_id AS id, usuario_usuario AS usuario, usuario_estado AS estado, usuario_fallos AS fallos,
            usuario_direccion AS direccion, usuario_identificacion AS documento, usuario_telefono AS telefono, usuario_email AS email,
            usuario_admin AS admin, usuario_nombre AS nombre, rango_fechas AS fechas, fk_negocio_id AS negocio, U.fk_perfil AS perfil, P.perfil_nombre
            FROM dipei.usuario U LEFT JOIN dipei.perfil P ON U.fk_perfil = P.perfil_id WHERE usuario_id = ?', [$id]);
    }

    /** ¿Ya existe otro usuario con ese login (sin distinguir mayúsculas)? */
    public function loginExiste(string $login, int $excluir = 0): bool
    {
        return DB::select('SELECT 1 FROM dipei.usuario WHERE lower(usuario_usuario) = lower(?) AND usuario_id <> ? LIMIT 1', [$login, $excluir]) !== [];
    }

    /**
     * Todos los perfiles: [perfil_id => fila con perfil_nombre y perfil_control].
     *
     * @return array<int, stdClass>
     */
    public function perfiles(): array
    {
        $lista = [];
        foreach (ConsultaCi::filas('SELECT * FROM dipei.perfil ORDER BY perfil_id ASC') as $perfil) {
            $lista[(int) $perfil->perfil_id] = $perfil;
        }

        return $lista;
    }

    /**
     * Perfiles que puede asignar quien tiene la cadena de permisos $control: con el permiso 5, todos; si no,
     * ADMINISTRADOR (2), ESTANDAR (4) y CAJERO (6).
     *
     * @return array<int, string>
     */
    public function perfilesAsignables(string $control): array
    {
        $todos = $this->perfiles();
        $ids = (isset($control[4]) && $control[4] === '1') ? array_keys($todos) : [2, 4, 6];
        $lista = [];
        foreach ($ids as $id) {
            if (isset($todos[$id])) {
                $lista[$id] = $todos[$id]->perfil_nombre;
            }
        }

        return $lista;
    }

    /**
     * Permisos de cada perfil para la vista de solo lectura: [perfil_id => ['nombre', 'total', 'opciones' =>
     * [[menu_id, "Padre › Opción", permitido]]]]. Solo opciones activas del menú que abren una pantalla.
     *
     * @return array<int, array{nombre: string, total: int, opciones: list<array{0: int, 1: string, 2: bool}>}>
     */
    public function permisosPerfiles(): array
    {
        $menus = ConsultaCi::filas('SELECT m.menu_id, btrim(m.menu_nombre) AS nombre, m.menu_id_padre,
                btrim(p.menu_nombre) AS padre, btrim(a.menu_nombre) AS abuelo
            FROM dipei.menu m
            LEFT JOIN dipei.menu p ON p.menu_id = m.menu_id_padre
            LEFT JOIN dipei.menu a ON a.menu_id = p.menu_id_padre
            WHERE m.menu_estado AND m.menu_link
            ORDER BY COALESCE(a.menu_orden, p.menu_orden, m.menu_orden), COALESCE(a.menu_id, p.menu_id, m.menu_id), p.menu_orden, m.menu_orden, m.menu_id');
        $resultado = [];
        foreach ($this->perfiles() as $id => $perfil) {
            $opciones = [];
            $total = 0;
            foreach ($menus as $menu) {
                $permitido = isset($perfil->perfil_control[$menu->menu_id - 1]) && $perfil->perfil_control[$menu->menu_id - 1] === '1';
                $total += $permitido ? 1 : 0;
                $ruta = array_filter([$menu->abuelo, $menu->padre, $menu->nombre], fn ($valor) => (string) $valor !== '');
                $opciones[] = [(int) $menu->menu_id, implode(' › ', $ruta), $permitido];
            }
            $resultado[$id] = ['nombre' => $perfil->perfil_nombre, 'total' => $total, 'opciones' => $opciones];
        }

        return $resultado;
    }

    /** Hash bcrypt (pgcrypto) de costo 12, generado en la base como en CodeIgniter. */
    public function hashPassword(string $password): string
    {
        return (string) DB::selectOne("SELECT public.crypt(?, public.gen_salt('bf', 12)) AS hash", [$password])->hash;
    }

    /** ¿La clave coincide con la del usuario? Acepta hashes bcrypt y los md5 heredados. */
    public function passwordCoincide(int $id, string $password): bool
    {
        $fila = DB::selectOne("SELECT CASE WHEN usuario_password LIKE '$2%'
                THEN usuario_password = public.crypt(?, usuario_password)
                ELSE usuario_password = md5(?) END AS ok
            FROM dipei.usuario WHERE usuario_id = ?", [$password, $password, $id]);

        return $fila !== null && $fila->ok === true;
    }

    /** Regla de contraseña: 6 a 72 caracteres, mayúscula, minúscula y número, sin espacios. Devuelve el error o ''. */
    public static function errorPassword(mixed $password): string
    {
        $password = (string) $password;
        if (strlen($password) < 6 || strlen($password) > self::PASSWORD_MAX) {
            return 'La contraseña debe tener entre 6 y '.self::PASSWORD_MAX.' caracteres.';
        }
        if (! preg_match('/[A-Z]/', $password) || ! preg_match('/[a-z]/', $password) || ! preg_match('/[0-9]/', $password)) {
            return 'La contraseña debe tener mayúsculas, minúsculas y números.';
        }
        if (preg_match('/\s/', $password)) {
            return 'La contraseña no debe tener espacios.';
        }

        return '';
    }

    /**
     * Rango de fechas (días hacia atrás): entero de 0 a RANGO_FECHAS_MAX; quien no es administrador no puede dar
     * más días que los suyos, salvo conservar el valor que el usuario editado ya tenía. Devuelve el error o ''.
     */
    public function errorRangoFechas(mixed $valor, bool $esAdmin, int $usuarioSesion, ?int $actual = null): string
    {
        $valor = trim(is_array($valor) ? '' : (string) $valor);
        if (! ctype_digit($valor) || (int) $valor > self::RANGO_FECHAS_MAX) {
            return 'El rango de fechas debe ser un número de días entre 0 y '.self::RANGO_FECHAS_MAX.'.';
        }
        $valor = (int) $valor;
        if ($esAdmin || ($actual !== null && $valor === $actual)) {
            return '';
        }
        $propio = DB::selectOne('SELECT rango_fechas FROM dipei.usuario WHERE usuario_id = ?', [$usuarioSesion]);
        $maximo = $propio ? (int) $propio->rango_fechas : 0;
        if ($valor > $maximo) {
            return 'El rango de fechas no puede ser mayor que el suyo ('.$maximo.' días).';
        }

        return '';
    }

    /**
     * Actualiza el usuario $datos['usuario_id'] con las columnas dadas (el id también va en el SET, como en el
     * Query Builder de CodeIgniter).
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.usuario, con usuario_id
     */
    public function actualizar(array $datos): void
    {
        $asignaciones = implode(', ', array_map(fn (string $columna) => "$columna = ?", array_keys($datos)));
        DB::update("UPDATE dipei.usuario SET $asignaciones WHERE usuario_id = ?", [...array_values($datos), $datos['usuario_id']]);
    }
}
