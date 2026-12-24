<?php

namespace App\Support\CodeIgniter;

use App\Support\Vista;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La sesión de CodeIgniter 3 (driver "files") leída y escrita desde Laravel.
 *
 * Mientras convivan las dos aplicaciones, este archivo es la ÚNICA sesión: CodeIgniter y Laravel leen y
 * escriben el mismo archivo <ruta>/<cookie><id>, con el mismo formato (session.serialize_handler = php),
 * el mismo bloqueo exclusivo (flock durante toda la petición, como Session_files_driver) y las mismas
 * marcas de flashdata (__ci_vars: 'new' → 'old' → se borra).
 *
 * Seguridad: el id solo se acepta si cumple el patrón de CodeIgniter y el archivo existe y no venció
 * (equivale a session.use_strict_mode=1, que CodeIgniter activa). Al deserializar solo se permite stdClass
 * (las filas del menú). Si el archivo no se puede decodificar se trata como sesión vacía y no se reescribe.
 */
class SesionCi
{
    /** @var array<string, mixed> */
    private array $datos = [];

    private ?string $id = null;

    /** Id que traía la cookie si esta petición lo rotó por tiempo: su archivo sigue vivo hasta cerrar o ingresar. */
    private ?string $rotado = null;

    /** @var resource|null */
    private $archivo = null;

    private string $original = '';

    private bool $legible = true;

    /** Clave de la sesión con los ids rotados por tiempo (opción 2 de la política de sesión). */
    public const IDS_ROTADOS = '__wc_ids_rotados';

    private bool $enviarCookie = false;

    private bool $borrarCookie = false;

    private bool $iniciada = false;

    /**
     * @param  array{cookie: string, ruta: string, expiracion: int, patron_id: string, bits_por_caracter: int, largo_id: int, samesite: string, borrar_rotados?: bool}  $config
     */
    public function __construct(private array $config) {}

    public function __destruct()
    {
        $this->soltar();
    }

    // ------------------------------------------------------------------ ciclo de la petición

    /**
     * Abre la sesión indicada por la cookie (si es válida) y aplica el envejecimiento de flashdata.
     */
    public function iniciar(Request $peticion): void
    {
        $this->soltar();
        $this->datos = [];
        $this->id = null;
        $this->rotado = null;
        $this->original = '';
        $this->legible = true;
        $this->enviarCookie = false;
        $this->borrarCookie = false;
        $this->iniciada = true;
        $id = $peticion->cookies->get($this->config['cookie']);
        if (! is_string($id) || ! preg_match('#\A'.$this->config['patron_id'].'\z#', $id)) {
            return;
        }
        $ruta = $this->rutaArchivo($id);
        clearstatcache(true, $ruta);
        if (! is_file($ruta) || filemtime($ruta) < time() - $this->config['expiracion']) {
            return; // id desconocido o vencido: no se adopta (strict mode)
        }
        $this->abrir($id);
        // Entre is_file() y el bloqueo, CodeIgniter pudo borrar el archivo (cierre de sesión, recolector) y
        // fopen('c+b') lo habría recreado vacío con el id viejo. Una sesión de CodeIgniter nunca queda vacía
        // (siempre guarda __ci_last_regenerate), así que un archivo vacío no se adopta.
        if ($this->original === '') {
            $this->soltar();
            @unlink($ruta);
            $this->id = null;

            return;
        }
        // sess_time_to_update (300 s): nuevo id cada 5 minutos en peticiones que no son AJAX, sin borrar el
        // archivo anterior (sess_regenerate_destroy = FALSE), igual que CI_Session::__construct()
        $ajax = strtolower((string) $peticion->headers->get('X-Requested-With', '')) === 'xmlhttprequest';
        $cada = (int) ($this->config['regenerar_cada'] ?? 300);
        // CI_Session::__construct() solo reenvía la cookie (para extender su vencimiento) en las peticiones AJAX o si
        // no hay regeneración; en las demás la envía únicamente al regenerar el id (WCD-FEAT-061).
        $this->enviarCookie = $ajax || $cada <= 0;
        if (! $ajax && $cada > 0 && $this->legible) {
            if (! isset($this->datos['__ci_last_regenerate'])) {
                $this->datos['__ci_last_regenerate'] = time();
            } elseif ($this->datos['__ci_last_regenerate'] < time() - $cada) {
                $this->regenerar(false);
                $this->rotado = $id;
                $this->anotarRotado($id);
            }
        }
        $this->envejecerFlash($ajax);
    }

    /**
     * Guarda (si cambió), suelta el bloqueo y agrega la cookie a la respuesta.
     */
    public function cerrar(Response $respuesta): Response
    {
        if ($this->archivo !== null) {
            $contenido = $this->legible ? self::codificar($this->datos) : $this->original;
            if ($contenido !== $this->original) {
                ftruncate($this->archivo, 0);
                rewind($this->archivo);
                fwrite($this->archivo, $contenido);
                fflush($this->archivo);
                $this->original = $contenido;
            } elseif (is_file($this->rutaArchivo((string) $this->id))) {
                touch($this->rutaArchivo((string) $this->id)); // como updateTimestamp()
            }
        }
        $this->soltar();
        if ($this->enviarCookie && $this->id !== null) {
            $respuesta->headers->setCookie($this->cookie($this->id, time() + $this->config['expiracion']));
        } elseif ($this->borrarCookie) {
            $respuesta->headers->setCookie($this->cookie('', 1)); // _cookie_destroy(): cookie vacía y vencida
        }

        return $respuesta;
    }

    // ------------------------------------------------------------------ datos

    /**
     * session_start() de CodeIgniter en una pantalla sin sesión (p. ej. el inicio de sesión): crea la sesión si no
     * existe, con __ci_last_regenerate, y envía su cookie.
     */
    public function crear(): void
    {
        $this->asegurar();
    }

    /**
     * sess_destroy(): borra el archivo de la sesión y la cookie del navegador.
     */
    public function destruir(): void
    {
        $id = $this->id;
        $this->soltar();
        if ($id !== null) {
            @unlink($this->rutaArchivo($id));
        }
        $this->id = null;
        $this->datos = [];
        $this->original = '';
        $this->enviarCookie = false;
        $this->borrarCookie = true;
    }

    public function existe(): bool
    {
        return $this->id !== null;
    }

    public function id(): ?string
    {
        return $this->id;
    }

    public function get(string $clave, mixed $defecto = null): mixed
    {
        return array_key_exists($clave, $this->datos) ? $this->datos[$clave] : $defecto;
    }

    public function has(string $clave): bool
    {
        return isset($this->datos[$clave]);
    }

    /** @return array<string, mixed> */
    public function todo(): array
    {
        return $this->datos;
    }

    /**
     * set_userdata(): crea la sesión si aún no existe.
     *
     * @param  string|array<string, mixed>  $clave
     */
    public function put(string|array $clave, mixed $valor = null): void
    {
        $this->asegurar();
        foreach (is_array($clave) ? $clave : [$clave => $valor] as $k => $v) {
            $this->datos[$k] = $v;
        }
    }

    public function forget(string $clave): void
    {
        unset($this->datos[$clave]);
        if (isset($this->datos['__ci_vars'][$clave])) {
            unset($this->datos['__ci_vars'][$clave]);
            if ($this->datos['__ci_vars'] === []) {
                unset($this->datos['__ci_vars']);
            }
        }
    }

    /**
     * set_flashdata(): disponible en la siguiente petición (CodeIgniter o Laravel).
     *
     * @param  string|array<string, mixed>  $clave
     */
    public function flash(string|array $clave, mixed $valor = null): void
    {
        foreach (is_array($clave) ? $clave : [$clave => $valor] as $k => $v) {
            $this->put($k, $v);
            $this->datos['__ci_vars'][$k] = 'new';
        }
    }

    /**
     * flashdata(): solo devuelve claves marcadas como flash.
     */
    public function flashdata(string $clave): mixed
    {
        $marcas = $this->datos['__ci_vars'] ?? [];

        return (is_array($marcas) && isset($marcas[$clave]) && ! is_int($marcas[$clave]))
            ? ($this->datos[$clave] ?? null)
            : null;
    }

    /**
     * limpiarSesion() de C_Login: borra todo menos la marca de regeneración.
     */
    public function vaciar(): void
    {
        $this->datos = array_intersect_key($this->datos, ['__ci_last_regenerate' => true, self::IDS_ROTADOS => true]);
    }

    /**
     * sess_regenerate($destruir): nuevo id con los mismos datos. Con $destruir (inicio y cierre de sesión) el
     * archivo anterior se borra; sin él (rotación cada 5 minutos) queda como estaba, igual que
     * session_regenerate_id(FALSE). Si esta misma petición ya había rotado el id por tiempo, $destruir borra también
     * ese archivo: si no, la cookie de antes de cerrar la sesión seguiría abriendo el sistema.
     */
    public function regenerar(bool $destruir = true): void
    {
        $anterior = $this->id;
        if ($this->archivo !== null) {
            $this->soltar();
            if ($destruir && $anterior !== null) {
                @unlink($this->rutaArchivo($anterior));
            }
        }
        if ($destruir && $this->rotado !== null) {
            @unlink($this->rutaArchivo($this->rotado));
            $this->rotado = null;
        }
        if ($destruir) {
            $this->borrarRotados();
        }
        $this->id = null;
        $this->original = '';
        $this->legible = true;
        $this->asegurar();
        $this->datos['__ci_last_regenerate'] = time();
    }

    // ------------------------------------------------------------------ formato de sesión de PHP

    /**
     * session_encode() con serialize_handler = php: clave|valor_serializado...
     *
     * @param  array<string, mixed>  $datos
     */
    public static function codificar(array $datos): string
    {
        $salida = '';
        foreach ($datos as $clave => $valor) {
            $salida .= $clave.'|'.serialize($valor);
        }

        return $salida;
    }

    /**
     * session_decode() sin sesión de PHP activa. Devuelve null si el contenido no es válido.
     *
     * @return array<string, mixed>|null
     */
    public static function decodificar(string $contenido): ?array
    {
        $datos = [];
        $pos = 0;
        $largo = strlen($contenido);
        while ($pos < $largo) {
            $barra = strpos($contenido, '|', $pos);
            if ($barra === false) {
                return null;
            }
            $clave = substr($contenido, $pos, $barra - $pos);
            $resto = substr($contenido, $barra + 1);
            $valor = @unserialize($resto, ['allowed_classes' => ['stdClass']]);
            if ($valor === false && ! str_starts_with($resto, 'b:0;')) {
                return null;
            }
            // serialize() es canónico: su largo es exactamente lo consumido por unserialize()
            $consumido = serialize($valor);
            if (substr($resto, 0, strlen($consumido)) !== $consumido) {
                return null;
            }
            $datos[$clave] = $valor;
            $pos = $barra + 1 + strlen($consumido);
        }

        return $datos;
    }

    // ------------------------------------------------------------------ interno

    /**
     * Opción 2 de la política de sesión (activa por defecto; CI_SESION_BORRAR_ROTADOS=0 en los dos .env la apaga): anota en la
     * sesión el id que se acaba de rotar por tiempo, para borrar su archivo al cerrar sesión. Se guardan los últimos 60
     * (cada 5 minutos, más de las 4 horas que dura una sesión). La misma clave la usa CodeIgniter (hook Ids_rotados).
     */
    private function anotarRotado(string $id): void
    {
        if (empty($this->config['borrar_rotados'])) {
            return;
        }
        $lista = is_array($this->datos[self::IDS_ROTADOS] ?? null) ? $this->datos[self::IDS_ROTADOS] : [];
        $lista[] = $id;
        $this->datos[self::IDS_ROTADOS] = array_slice(array_values(array_unique($lista)), -60);
    }

    /** Al cerrar o iniciar sesión (regenerar con $destruir) borra los archivos de los ids rotados anotados. */
    private function borrarRotados(): void
    {
        $lista = $this->datos[self::IDS_ROTADOS] ?? null;
        unset($this->datos[self::IDS_ROTADOS]);
        if (empty($this->config['borrar_rotados']) || ! is_array($lista)) {
            return;
        }
        foreach ($lista as $id) {
            if (is_string($id) && preg_match('/\A'.$this->config['patron_id'].'\z/', $id) && $id !== $this->id) {
                @unlink($this->rutaArchivo($id));
            }
        }
    }

    private function rutaArchivo(string $id): string
    {
        return $this->config['ruta'].DIRECTORY_SEPARATOR.$this->config['cookie'].$id;
    }

    private function abrir(string $id): void
    {
        $ruta = $this->rutaArchivo($id);
        $archivo = fopen($ruta, 'c+b');
        if ($archivo === false || ! flock($archivo, LOCK_EX)) {
            throw new RuntimeException('No se pudo abrir la sesión.');
        }
        $contenido = stream_get_contents($archivo);
        $this->archivo = $archivo;
        $this->id = $id;
        $this->original = is_string($contenido) ? $contenido : '';
        $datos = self::decodificar($this->original);
        $this->legible = $datos !== null;
        $this->datos = $datos ?? [];
    }

    /**
     * Crea un archivo nuevo con un id del mismo formato que genera PHP para CodeIgniter.
     */
    private function asegurar(): void
    {
        if ($this->archivo !== null) {
            return;
        }
        if (! $this->iniciada) {
            throw new RuntimeException('La sesión de CodeIgniter no se inició en esta petición.');
        }
        do {
            $id = $this->nuevoId();
        } while (is_file($this->rutaArchivo($id)));
        $previos = $this->datos; // regenerar() conserva los datos en memoria
        $this->abrir($id);
        $this->datos = $previos;
        @chmod($this->rutaArchivo($id), 0600);
        $this->original = "\0"; // fuerza la primera escritura aunque no haya datos
        $this->enviarCookie = true;
        if (! isset($this->datos['__ci_last_regenerate'])) {
            $this->datos['__ci_last_regenerate'] = time();
        }
    }

    private function nuevoId(): string
    {
        $alfabeto = match ($this->config['bits_por_caracter']) {
            4 => '0123456789abcdef',
            6 => '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ-,',
            default => '0123456789abcdefghijklmnopqrstuv',
        };
        $id = '';
        for ($i = 0; $i < $this->config['largo_id']; $i++) {
            $id .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }

        return $id;
    }

    /**
     * _ci_init_vars(): lo marcado 'new' pasa a 'old'; lo 'old' (o tempdata vencida) se borra. Una consulta en segundo
     * plano no gasta los avisos nuevos: son para la siguiente pantalla (WCD-FIX-016, igual que MY_Session en CodeIgniter).
     */
    private function envejecerFlash(bool $ajax): void
    {
        if (empty($this->datos['__ci_vars']) || ! is_array($this->datos['__ci_vars'])) {
            return;
        }
        $ahora = time();
        foreach ($this->datos['__ci_vars'] as $clave => $marca) {
            if ($marca === 'new') {
                $this->datos['__ci_vars'][$clave] = $ajax ? 'new' : 'old';
            } elseif ($marca === 'old' || $marca < $ahora) {
                unset($this->datos[$clave], $this->datos['__ci_vars'][$clave]);
            }
        }
        if ($this->datos['__ci_vars'] === []) {
            unset($this->datos['__ci_vars']);
        }
    }

    private function soltar(): void
    {
        if ($this->archivo !== null) {
            flock($this->archivo, LOCK_UN);
            fclose($this->archivo);
            $this->archivo = null;
        }
    }

    private function cookie(string $id, int $vence): Cookie
    {
        return Cookie::create(
            $this->config['cookie'], $id, $vence, '/', null,
            Vista::cookieSegura(), true, true, strtolower($this->config['samesite'])
        );
    }
}
