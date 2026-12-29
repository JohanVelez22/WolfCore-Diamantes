<?php

namespace App\Services\Imagenes;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * imagenes/M_Imagenes y subida_helper de Proyectodiamantes 3.9.0: fotos de las compras en
 * public/imagen/<negocio>/compras/<compra>/ de la carpeta pública de CodeIgniter (la misma de hoy, configurada en
 * CI_RUTA_PUBLICA), con los nombres fijos <id>_.jpg, <id>_2.jpg...
 */
class ImagenesService
{
    /** IMAGEN_MAX_BYTES de subida_helper: 15 MB. */
    public const MAXIMO_BYTES = 15 * 1024 * 1024;

    /** Negocio al que pertenece una compra (o null). */
    public function negocioCompra(int $idCompra): ?string
    {
        return ConsultaCi::fila('SELECT fk_negocio FROM dipei.compra WHERE compra_id = ?', [$idCompra])?->fk_negocio;
    }

    /** Cantidad de fotos .jpg de la compra (null sin compra). */
    public function contar(mixed $idNegocio, mixed $idCompra): ?int
    {
        if ($idCompra == '') {
            return null;
        }

        return count(glob($this->carpeta($idNegocio, $idCompra).'/{*.jpg}', GLOB_BRACE) ?: []);
    }

    /** Carpeta de fotos de la compra: FCPATH.'public/imagen/<negocio>/compras/<compra>'. */
    public function carpeta(mixed $idNegocio, mixed $idCompra): string
    {
        return rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\').'/public/imagen/'.$idNegocio.'/compras/'.$idCompra;
    }

    /**
     * Mayor número de foto que ya tiene la compra (<id>_.jpg cuenta como 0; <id>_n.jpg como n).
     */
    public function ultimoNumero(string $carpeta, int $idCompra): int
    {
        $maximo = -1; // Sin fotos la primera es la 0 (<id>_.jpg), como al crear el contrato
        foreach (glob($carpeta."/{$idCompra}_*.jpg") ?: [] as $archivo) {
            if (preg_match("/{$idCompra}_(\\d*)\\.jpg$/", $archivo, $m)) {
                $maximo = max($maximo, isset($m[1]) ? intval($m[1]) : 0);
            }
        }

        return $maximo;
    }

    /**
     * Aparta el siguiente nombre libre después de $maximo creando el archivo vacío: si otra persona sube una foto de la
     * misma compra a la vez, cada una queda con su número y ninguna tapa a la otra (WCD-FIX-033).
     *
     * @return array{int, string} número y nombre del archivo
     */
    public function apartarNombre(string $carpeta, int $idCompra, int $maximo): array
    {
        do {
            $maximo++;
            $nombre = $maximo === 0 ? "{$idCompra}_.jpg" : "{$idCompra}_{$maximo}.jpg";
            $apartado = @fopen($carpeta.'/'.$nombre, 'x');
        } while ($apartado === false && file_exists($carpeta.'/'.$nombre));
        if ($apartado !== false) {
            fclose($apartado);
        }

        return [$maximo, $nombre];
    }

    /**
     * imagen_subida_valida(): archivo subido sin error, de 1 byte a 15 MB, imagen real JPG/PNG/GIF/WEBP por su
     * contenido y su tipo MIME, y sin código PHP incrustado. $motivo queda con la causa del rechazo.
     */
    public static function imagenValida(mixed $tmp, mixed $error, ?string &$motivo = null, bool $exigirSubida = true): bool
    {
        $motivo = '';
        if ((int) $error !== UPLOAD_ERR_OK) {
            $motivo = 'error de subida '.(int) $error;

            return false;
        }
        if (! is_string($tmp) || $tmp === '' || ($exigirSubida && ! is_uploaded_file($tmp))) {
            $motivo = 'no es un archivo subido';

            return false;
        }
        $tamano = filesize($tmp);
        if ($tamano === false || $tamano === 0 || $tamano > self::MAXIMO_BYTES) {
            $motivo = 'tamaño no permitido ('.(int) $tamano.' bytes)';

            return false;
        }
        $info = @getimagesize($tmp);
        $tipos = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        if ($info === false || ! in_array($info[2], $tipos, true) || $info[0] < 1 || $info[1] < 1) {
            $motivo = 'el contenido no es una imagen JPG/PNG/GIF/WEBP';

            return false;
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (! in_array($mime, ['image/jpeg', 'image/pjpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            $motivo = 'tipo MIME no permitido ('.$mime.')';

            return false;
        }
        $contenido = file_get_contents($tmp);
        if ($contenido === false || stripos($contenido, '<?php') !== false) {
            $motivo = 'contiene código PHP';

            return false;
        }

        return true;
    }

    /**
     * Id del contrato del que viene una compra vencida, o 0. fk_compra_origen y el formulario traen el NÚMERO del contrato, y las fotos se guardan
     * por id (WCD-FIX-042). Un número se puede repetir entre tipos: almacén (2) viene de normales; mayores (5), de mayores o vehículos y, si no hay,
     * de normales. Si aun así quedan varios, no se elige ninguno: es mejor quedar sin foto que con la de otro cliente.
     */
    public function contratoDeOrigen(int $negocio, int $numero, int $tipoNueva): int
    {
        $grupos = $tipoNueva === 5 ? [[3, 4], [1]] : [[1]];
        foreach ($grupos as $tipos) {
            $ids = DB::table('dipei.compra')->where('fk_negocio', $negocio)->where('compra_compra', $numero)
                ->whereIn('fk_tipo_compra', $tipos)->where('compra_estado', true)->limit(2)->pluck('compra_id');
            if ($ids->isNotEmpty()) {
                return $ids->count() === 1 ? (int) $ids[0] : 0;
            }
        }

        return 0;
    }

    /** fotos_heredar() de subida_helper: copia las fotos del contrato de origen si la compra nueva no tiene. */
    public function heredarFotos(int $negocio, int $origen, int $nueva): int
    {
        if ($negocio < 1 || $origen < 1 || $nueva < 1 || $origen === $nueva) {
            return 0;
        }
        $destino = $this->carpeta($negocio, $nueva);
        if (glob($destino.'/'.$nueva.'_*.jpg')) {
            return 0;
        }
        $copiadas = 0;
        foreach (glob($this->carpeta($negocio, $origen).'/'.$origen.'_*.jpg') ?: [] as $archivo) {
            if (! preg_match('/_(\d*)\.jpg$/', $archivo, $m)) {
                continue;
            }
            if (! is_dir($destino) && ! @mkdir($destino, 0777, true)) {
                Log::error("fotos_heredar: no se pudo crear {$destino}");

                return $copiadas;
            }
            if (@copy($archivo, $destino.'/'.$nueva.'_'.$m[1].'.jpg')) {
                $copiadas++;
            }
        }

        return $copiadas;
    }
}
