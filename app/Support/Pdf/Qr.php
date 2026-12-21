<?php

namespace App\Support\Pdf;

/**
 * Librería Ciqrcode de CodeIgniter: phpqrcode (app/Support/Pdf/Terceros/phpqrcode) con la misma configuración
 * (caché de máscaras, mejor máscara, PNG de hasta 1024 px). generar() escribe el PNG en un archivo temporal único y
 * devuelve su ruta; quien lo usa lo borra cuando FPDF ya lo leyó, como hacía CodeIgniter.
 */
class Qr
{
    private static bool $cargada = false;

    /**
     * Ciqrcode::generate() con savename: nivel L/M/Q/H y tamaño 1–10 (margen 2).
     */
    public static function generar(string $datos, string $nivel, int $tamano): string
    {
        self::cargar();
        $ruta = self::carpetaTemporal().'contratoQR_'.bin2hex(random_bytes(8)).'.png';
        $nivel = in_array($nivel, ['L', 'M', 'Q', 'H'], true) ? $nivel : 'L';
        \QRcode::png($datos, $ruta, $nivel, min(max($tamano, 1), 10), 2);

        return $ruta;
    }

    /**
     * Ciqrcode::generate() con savename propio: escribe el PNG en $ruta (lo usa el QR de Imágenes).
     */
    public static function guardar(string $datos, string $nivel, int $tamano, string $ruta): void
    {
        self::cargar();
        \QRcode::png($datos, $ruta, in_array($nivel, ['L', 'M', 'Q', 'H'], true) ? $nivel : 'L', min(max($tamano, 1), 10), 2);
    }

    /** $this->load->library('ciqrcode'): deja cargada la clase QRcode (la usa etiqueta_qr()). */
    public static function cargarLibreria(): void
    {
        self::cargar();
    }

    private static function cargar(): void
    {
        if (self::$cargada) {
            return;
        }
        $cache = storage_path('framework/cache/qrcode').DIRECTORY_SEPARATOR;
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }
        foreach ([
            'QR_CACHEABLE' => true, 'QR_CACHE_DIR' => $cache, 'QR_LOG_DIR' => storage_path('logs').DIRECTORY_SEPARATOR,
            'QR_FIND_BEST_MASK' => true, 'QR_FIND_FROM_RANDOM' => false, 'QR_PNG_MAXIMUM_SIZE' => 1024,
        ] as $constante => $valor) {
            if (! defined($constante)) {
                define($constante, $valor);
            }
        }
        foreach (['qrconst', 'qrtools', 'qrspec', 'qrimage', 'qrinput', 'qrbitstream', 'qrsplit', 'qrrscode', 'qrmask', 'qrencode'] as $archivo) {
            require_once __DIR__.'/Terceros/phpqrcode/'.$archivo.'.php';
        }
        self::$cargada = true;
    }

    private static function carpetaTemporal(): string
    {
        $carpeta = storage_path('app/qr_temp');
        if (! is_dir($carpeta)) {
            @mkdir($carpeta, 0775, true);
        }

        return $carpeta.DIRECTORY_SEPARATOR;
    }
}
