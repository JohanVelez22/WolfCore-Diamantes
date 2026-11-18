<?php

namespace App\Support;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;

/**
 * Equivalentes de los helpers de vista de CodeIgniter (url_helper, vista_helper) que usan las vistas
 * migradas. En Blade se usan con las funciones globales de app/helpers.php (base_url, csp_nonce...).
 */
class Vista
{
    private static ?string $nonceSinSesion = null;

    /**
     * base_url() / site_url() de CodeIgniter (index_page vacío, sin sufijo).
     */
    public static function url(string $ruta = ''): string
    {
        if (preg_match('#^(\w+:)?//#i', $ruta)) {
            return $ruta;
        }

        return config('wolfcore.url_base').ltrim($ruta, '/');
    }

    /**
     * csp_nonce(): un nonce por sesión (dl_csp_nonce), el mismo que usa CodeIgniter; sin sesión, uno por
     * petición.
     */
    public static function nonce(): string
    {
        $sesion = app(SesionCi::class);
        if ($sesion->existe()) {
            $nonce = $sesion->get('dl_csp_nonce');
            if (! is_string($nonce) || ! preg_match('/^[0-9a-f]{32}$/', $nonce)) {
                $nonce = bin2hex(random_bytes(16));
                $sesion->put('dl_csp_nonce', $nonce);
            }

            return $nonce;
        }

        return self::$nonceSinSesion ??= bin2hex(random_bytes(16));
    }

    /**
     * cookie_secure de CodeIgniter: solo por HTTPS, directo (HTTPS) o detrás de un proxy (X-Forwarded-Proto).
     */
    public static function cookieSegura(): bool
    {
        $https = (string) request()->server('HTTPS', '');

        return ($https !== '' && strtolower($https) !== 'off')
            || request()->server('HTTP_X_FORWARDED_PROTO') === 'https';
    }

    /**
     * is_ajax_request() de CodeIgniter (sin distinguir mayúsculas).
     */
    public static function esAjax(\Illuminate\Http\Request $request): bool
    {
        return strtolower((string) $request->headers->get('X-Requested-With', '')) === 'xmlhttprequest';
    }

    /** @var array<int, string|null> */
    private static array $soloConsulta = [];

    /**
     * negocio_solo_consulta(): nombre del negocio de la sesión si está cerrado (solo consulta), o null.
     * Si la base no tiene la columna (instancias sin esa migración) siempre es null.
     */
    public static function negocioSoloConsulta(): ?string
    {
        $id = (int) app(SesionCi::class)->get('negocioId');
        if ($id < 1 || ! config('funciones.funciones.negocio_solo_consulta')) {
            return null;
        }
        if (! array_key_exists($id, self::$soloConsulta)) {
            self::$soloConsulta[$id] = null;
            $hay = ConsultaCi::fila("SELECT CASE WHEN to_regclass('dipei.negocio') IS NOT NULL AND EXISTS (SELECT 1 FROM information_schema.columns
					WHERE table_schema = 'dipei' AND table_name = 'negocio' AND column_name = 'negocio_solo_consulta') THEN 1 ELSE 0 END AS hay");
            if ($hay && (int) $hay->hay === 1) {
                $n = ConsultaCi::fila("SELECT COALESCE(NULLIF(trim(negocio_nombre_alias), ''), negocio_globus) AS nombre FROM dipei.negocio
					WHERE negocio_id = ? AND negocio_solo_consulta", [$id]);
                self::$soloConsulta[$id] = $n?->nombre;
            }
        }

        return self::$soloConsulta[$id];
    }

    /**
     * js_texto(): texto para poner entre comillas dentro de un <script>.
     */
    public static function jsTexto(mixed $valor): string
    {
        $json = json_encode((string) $valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);

        return substr((string) $json, 1, -1);
    }

    /**
     * html_escape() de CodeIgniter (htmlspecialchars, ENT_QUOTES, UTF-8, doble codificación).
     */
    public static function e(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8', true);
    }
}
