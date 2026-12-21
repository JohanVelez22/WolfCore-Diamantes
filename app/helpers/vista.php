<?php

// Equivalentes de application/helpers/vista_helper.php de CodeIgniter que usan las pantallas migradas.

if (! function_exists('pesos')) {
    /**
     * Valor en formato colombiano para mostrar: punto de miles y coma decimal (1.234.567 / 1.234,50).
     * Conserva el signo y nunca muestra "-0". NULL o vacío se muestra como 0; un texto no numérico sale
     * tal cual (escapado). Copia exacta de pesos() de CodeIgniter.
     */
    function pesos(mixed $valor, int $decimales = 0): string
    {
        $decimales = max(0, $decimales);
        if ($valor === null || $valor === '') {
            $valor = 0;
        } elseif (! is_numeric($valor)) {
            return html_escape((string) $valor);
        }
        $numero = round((float) $valor, $decimales);
        if ($numero == 0) {
            $numero = 0.0;
        }

        return number_format($numero, $decimales, ',', '.');
    }
}

if (! function_exists('asset_v')) {
    /**
     * URL de un archivo propio (JS/CSS) con su versión para la caché del navegador: la fecha de modificación
     * del archivo en la carpeta pública de CodeIgniter (config wolfcore.ruta_publica_ci), igual que asset_v()
     * de CodeIgniter. Sin esa carpeta configurada la URL sale sin versión. Ya escapada para HTML.
     */
    function asset_v(string $ruta): string
    {
        $ruta = ltrim($ruta, '/');
        $carpeta = (string) config('wolfcore.ruta_publica_ci', '');
        $archivo = $carpeta !== '' ? rtrim($carpeta, '/\\').DIRECTORY_SEPARATOR.$ruta : '';
        $version = $archivo !== '' && is_file($archivo) ? @filemtime($archivo) : false;

        return html_escape(base_url($ruta).($version ? '?v='.$version : ''));
    }
}
