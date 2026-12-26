<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\BajaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Peticiones\ReglasAprobacion;
use App\Support\Respuestas;
use App\Support\UbicacionArticulo;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Dar de baja (WCD-FEAT-049): compras/C_BajaCompras de Proyectodiamantes 3.9.0. Saca del inventario un
 * artículo propio PARA VENTA (compra directa 2 o 5) con motivo obligatorio, sin mover caja (dipei.fn_compra_baja), y
 * muestra la constancia imprimible. Ficha: docs/modulos/4-baja.md.
 */
class BajaController extends Controller
{
    /** @var array<int, string> estado de la compra => motivo por el que no se puede dar de baja */
    private const ESTADOS = [
        1 => 'La compra está vigente: un contrato no se puede dar de baja',
        2 => 'La compra ha sido retirada',
        4 => 'La compra ha sido vendida',
        5 => 'La compra está separada: cancele el separado antes de darla de baja',
        6 => 'La compra ya fue dada de baja',
        7 => 'La compra está anulada',
        8 => 'La compra está en proceso de remate',
    ];

    public function __construct(private BajaService $bajas, private SesionCi $sesion, private ReglasAprobacion $reglas) {}

    /** GET baja_compras_almacen (40) y baja_compras_almacen_mayores (41); el permiso lo revisa la ruta. */
    public function pantalla(string $ruta): Response
    {
        [$tipo, $titulo, $color, $menu] = $ruta === 'baja_compras_almacen_mayores'
            ? [5, 'Dar de Baja de Compras Almacén Mayores', 'info', 41] : [2, 'Dar de Baja de Compras Almacén', 'primary', 40];

        return response()->view('compras.baja.baja', ['tittle' => $titulo, 'tipo_compra' => $tipo, 'cardColor' => $color,
            'consultasCompras' => true, 'bajaCompras' => true, 'bajaConAprobacion' => $this->reglas->bajas(), 'linkActivo' => $menu, 'sinMasScripts' => false]);
    }

    /** POST dar_baja_compra (AJAX; permiso 40 o 41 según el tipo): JSON con 'exito' y compra_id (o 'solicitud', R-009), o 'error'. */
    public function darBaja(Request $request, Permisos $permisos, UbicacionArticulo $ubicacion): Response
    {
        $tipo = (int) $request->post('tipo');
        if (! $permisos->tiene($tipo == 5 ? 41 : 40)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $numero = trim(is_scalar($request->post('compra')) ? (string) $request->post('compra') : '');
        // En mayúsculas desde PHP: UPPER() de la base (locale C) no cambia la ñ ni las tildes
        $observacion = mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', is_scalar($request->post('observacion')) ? (string) $request->post('observacion') : '')));
        $negocio = $this->sesion->get('negocioId');
        if (! in_array($tipo, [2, 5], true) || ! ctype_digit($numero)) {
            $respuesta = ['error' => 'Digite un número de compra válido'];
        } elseif (mb_strlen($observacion) < 10) {
            $respuesta = ['error' => 'Escriba el motivo de la baja (mínimo 10 caracteres)'];
        } else {
            $compra = $this->bajas->compra($numero, $negocio, $tipo);
            if (! $compra) {
                $respuesta = ['error' => 'La compra no existe'];
            } elseif ($compra->compra_estado !== 't') {
                $respuesta = ['error' => 'La compra está anulada'];
            } elseif ($compra->estado_compra_id != 3) {
                $respuesta = ['error' => self::ESTADOS[$compra->estado_compra_id] ?? 'La compra no está para venta'];
            } elseif (($fuera = $ubicacion->aviso($compra->compra_id)) !== null) {
                $respuesta = ['error' => $fuera];
            } elseif ($this->reglas->bajas()) {
                $solicitud = $this->bajas->solicitar($compra->compra_id, $negocio, $this->sesion->get('usuarioId'), mb_substr($observacion, 0, 200));
                $respuesta = $solicitud > 0
                    ? ['solicitud' => $solicitud, 'exito' => 'La baja de la compra '.$compra->compra_compra.' quedó pendiente con la petición N.º '.$solicitud.'. El artículo sigue en el inventario hasta que un administrador la apruebe.']
                    : ['error' => BajaService::CODIGOS[$solicitud] ?? 'No se pudo solicitar la baja'];
            } else {
                $resultado = $this->bajas->darBaja($compra->compra_id, $negocio, $this->sesion->get('usuarioId'), mb_substr($observacion, 0, 200));
                $respuesta = $resultado > 0
                    ? ['exito' => 'La compra '.$compra->compra_compra.' fue dada de baja', 'compra_id' => (int) $compra->compra_id]
                    : ['error' => BajaService::CODIGOS[$resultado] ?? 'No se pudo dar de baja la compra'];
            }
        }

        return response((string) json_encode($respuesta), 200, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** GET constancia_baja?compra=<compra_id> (permiso 40 o 41 según el tipo; sin baja del negocio, 404). */
    public function constancia(Request $request, Permisos $permisos): Response
    {
        $compra = $request->query('compra');
        $baja = ctype_digit(is_scalar($compra) ? (string) $compra : '') ? $this->bajas->baja((int) $compra, $this->sesion->get('negocioId')) : null;
        $mayor = $baja && $baja->fk_tipo_compra == 5;
        if (! $permisos->tiene($mayor ? 41 : 40)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        if (! $baja) {
            abort(404);
        }

        return response()->view('compras.baja.constancia', ['tittle' => 'Constancia de Baja', 'baja' => $baja, 'articulos' => $this->bajas->articulos($baja->compra_id),
            'solicitud' => $this->reglas->bandeja() ? $this->bajas->solicitud((int) $baja->compra_id) : null,
            'cardColor' => $mayor ? 'info' : 'primary', 'linkActivo' => $mayor ? 41 : 40, 'sinMasScripts' => false, 'sinModalNegocio' => true]);
    }
}
