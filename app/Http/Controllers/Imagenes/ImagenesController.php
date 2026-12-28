<?php

namespace App\Http\Controllers\Imagenes;

use App\Http\Controllers\Controller;
use App\Services\Imagenes\ImagenesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Pdf\Qr;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fotos de las compras, migrado de imagenes/C_Imagenes (Proyectodiamantes 3.9.0). Las fotos quedan en la carpeta
 * pública de CodeIgniter (public/imagen/<negocio>/compras/<compra>/), que no se sirve por URL: se ven por
 * foto_compra, con sesión. Subir y el QR exigen un permiso operativo (middleware ci.operativo).
 */
class ImagenesController extends Controller
{
    public function __construct(private SesionCi $sesion, private ImagenesService $imagenes, private Permisos $permisos) {}

    /** GET subir_imagenes?idCompra=: pantalla para subir fotos (sin parámetros: a la página 404 de CodeIgniter). */
    public function index(Request $request): Response
    {
        if ($request->query->all() === []) {
            return Respuestas::redirigir('C_Error/error404');
        }
        $idCompra = $request->query->all()['idCompra'] ?? null;

        return response()->view('imagenes.subir', [
            'tittle' => 'Imágenes',
            'consultasClientes' => true,
            'linkActivo' => -999,
            'tipo_busqueda' => 1,
            'sinMasScripts' => false,
            'idCompra' => (int) $idCompra,
            'idCompraTexto' => is_array($idCompra) ? 'Array' : (string) $idCompra,
            'avisoMostrado' => true,
            'sinModalNegocio' => true,
        ]);
    }

    /**
     * POST imagenes/C_Imagenes/subirImagen: guarda las fotos imagen[] de la compra idCompra con el siguiente número
     * libre y vuelve a subir_imagenes?idCompra= con el resultado.
     */
    public function subir(Request $request): Response
    {
        if ($request->post('idCompra')) {
            $idCompra = (int) $request->post('idCompra');
            $idNegocio = $this->imagenes->negocioCompra($idCompra);
            $volver = Vista::url("subir_imagenes?idCompra={$idCompra}");
            if (empty($idNegocio) || ! $this->permisos->negocioPermitido($idNegocio)) {
                $this->sesion->flash('alerta', 'La compra no existe.');

                return Respuestas::redirigir($volver);
            }
            $archivos = $request->file('imagen');
            $archivos = is_array($archivos) ? array_values($archivos) : [];
            if (! ($archivos[0] ?? null) instanceof UploadedFile || $archivos[0]->getClientOriginalName() === '') {
                $this->sesion->flash('alerta', 'Seleccione al menos una imagen para subir.');

                return Respuestas::redirigir($volver);
            }
            $carpeta = $this->imagenes->carpeta($idNegocio, $idCompra);
            if (! file_exists($carpeta)) {
                mkdir($carpeta, 0755, true);
            }
            $maximo = $this->imagenes->ultimoNumero($carpeta, $idCompra);
            foreach ($archivos as $archivo) {
                if (! $archivo instanceof UploadedFile || $archivo->getClientOriginalName() === '') {
                    continue;
                }
                $motivo = '';
                if (! ImagenesService::imagenValida($archivo->getPathname(), $archivo->getError(), $motivo, ! $archivo->isValid())) {
                    Log::error("Imagen rechazada para la compra {$idCompra}: {$motivo}.");
                    $this->sesion->flash('alerta', 'El archivo no es una imagen válida (jpg, png).');

                    continue;
                }
                [$maximo, $nombre] = $this->imagenes->apartarNombre($carpeta, $idCompra, $maximo);
                try {
                    $archivo->move($carpeta, $nombre);
                    $this->sesion->flash('ok', 'Imagen almacenada correctamente.');
                } catch (FileException) {
                    if (@filesize($carpeta.'/'.$nombre) === 0) {
                        @unlink($carpeta.'/'.$nombre); // el nombre apartado quedó vacío
                    }
                    Log::error("Error al mover {$nombre} con move_uploaded_file().");
                    $this->sesion->flash('alerta', 'Error al subir la imagen.');
                }
            }

            return Respuestas::redirigir($volver);
        }
        // POST sin compra (p. ej. archivos mayores que post_max_size vacían el POST)
        $this->sesion->flash('alerta', 'No se recibieron las imágenes (pueden superar el tamaño permitido).');

        return Respuestas::redirigir('dashboard');
    }

    /** GET imagenes/C_Imagenes/qrImagen?idCompra=: QR que abre subir_imagenes de la compra, dentro de un <img>. */
    public function qr(Request $request): Response
    {
        $idCompra = (int) $request->query('idCompra'); // como (int) de CI: un arreglo no vacío vale 1
        $idNegocio = $this->imagenes->negocioCompra($idCompra);
        if (empty($idNegocio) || ! $this->permisos->negocioPermitido($idNegocio)) {
            abort(404);
        }
        $carpeta = $this->imagenes->carpeta((int) $idNegocio, $idCompra);
        if (! file_exists($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        $ruta = $carpeta.'/qrcode.png';
        Qr::guardar(Vista::url('subir_imagenes?idCompra='.$idCompra), 'H', 5, $ruta);
        $png = @file_get_contents($ruta);

        return response($png === false ? '' : '<img src="data:image/png;base64,'.base64_encode($png).'" alt="QR para subir imágenes" />', 200,
            ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** GET imagenes/C_Imagenes/contar?idCompra=: cuántas fotos tiene la compra (texto). */
    public function contar(Request $request): Response
    {
        $num = $this->imagenes->contar($this->sesion->get('negocioId'), (int) $request->query('idCompra'));

        return response((string) $num, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * GET foto_compra?idCompra=&n=: la foto n de la compra (vacío o 0 = <id>_.jpg) desde la carpeta del negocio de
     * la sesión, solo si el contenido es una imagen. Sin foto: 404.
     */
    public function foto(Request $request): Response
    {
        $idCompra = $this->texto($request->query('idCompra'));
        $n = $this->texto($request->query('n'));
        if (! ctype_digit($idCompra) || ($n !== '' && ! ctype_digit($n))) {
            abort(404);
        }
        $archivo = $this->imagenes->carpeta((int) $this->sesion->get('negocioId'), (int) $idCompra).'/'.(int) $idCompra.'_'.((int) $n === 0 ? '' : (int) $n).'.jpg';
        $tipo = is_file($archivo) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($archivo) : '';
        if (! str_starts_with($tipo, 'image/')) {
            abort(404);
        }

        return response((string) file_get_contents($archivo), 200, [
            'Content-Type' => $tipo.'; charset=UTF-8', // set_content_type() de CI agrega el charset
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** (string) de PHP sobre lo recibido: un arreglo queda como 'Array'. */
    private function texto(mixed $valor): string
    {
        return is_array($valor) ? 'Array' : (string) $valor;
    }
}
