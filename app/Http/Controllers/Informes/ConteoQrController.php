<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\ConteoQrService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Qr\CodigoArticulo;
use App\Support\Respuestas;
use App\Support\UbicacionArticulo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-017 · Inventario › Contar con QR (171; reemplaza la aplicación del celular): abrir el conteo de la sede, leer las
 * etiquetas y cerrarlo. qr_articulo la usan Venta y Separar para llenar el número. Ficha: docs/modulos/9-conteo-qr.md.
 */
class ConteoQrController extends Controller
{
    public function __construct(private ConteoQrService $conteos, private SesionCi $sesion) {}

    /** GET conteo_qr: el conteo abierto de la sede o el formulario para abrir uno. */
    public function pantalla(): Response
    {
        if (! $this->conteos->disponible()) {
            $this->sesion->flash('error', 'Falta actualizar la base: aplique database/sql/2026-12_conteo_qr.sql.');

            return Respuestas::redirigir('dashboard');
        }
        $negocio = $this->negocio();
        $conteo = $this->conteos->abierto($negocio);

        return response()->view('informes.conteo_qr.pantalla', [
            'tittle' => 'Contar con QR',
            'linkActivo' => ConteoQrService::PERMISO,
            'sinMasScripts' => false,
            'sede' => (string) $this->sesion->get('negocio'),
            'conteo' => $conteo,
            'avance' => $conteo ? $this->conteos->avance((int) $conteo->id) : null,
            'porContar' => $conteo ? null : $this->conteos->porContar($negocio),
        ]);
    }

    /** POST conteo_qr_abrir: alcance ALMACEN o TODO. */
    public function abrir(Request $request): Response
    {
        return $this->operar(function () use ($request): string {
            $this->conteos->abrir((int) $this->sesion->get('usuarioId'), $this->negocio(), (string) $request->string('alcance'));

            return 'El conteo quedó abierto. Ya puede leer las etiquetas.';
        });
    }

    /** POST conteo_qr_leer (AJAX): conteo y codigo (lo leído) o compra (la elegida); quitar=1 deshace la lectura. */
    public function leer(Request $request): Response
    {
        $negocio = $this->negocio();
        $abierto = $this->conteos->abierto($negocio);
        $conteo = $request->integer('conteo');
        if ($abierto === null || (int) $abierto->id !== $conteo) {
            return Respuestas::json(['resultado' => 'CERRADO', 'mensaje' => 'Este conteo ya no está abierto. Actualice la pantalla.']);
        }
        $codigo = $request->filled('compra') ? ['compra' => $request->integer('compra')] : CodigoArticulo::leer((string) $request->string('codigo'));
        if ($codigo === null) {
            return Respuestas::json(['resultado' => 'NO_EXISTE', 'mensaje' => 'Ese código no es de una etiqueta del programa.']);
        }
        if (isset($codigo['numero'])) {
            $opciones = $this->conteos->porNumero($negocio, $codigo['numero'], $abierto->alcance === 'ALMACEN');
            if (count($opciones) !== 1) {
                return Respuestas::json($opciones === []
                    ? ['resultado' => 'NO_EXISTE', 'mensaje' => "El N.º {$codigo['numero']} no está en el inventario de esta sede. Aparte el artículo y avise."]
                    : ['resultado' => 'ELEGIR', 'mensaje' => "Hay varios con el N.º {$codigo['numero']}. Elija el que tiene en la mano.", 'opciones' => $opciones]);
            }
            $codigo['compra'] = (int) $opciones[0]->id;
        }
        try {
            $resultado = $this->conteos->leer($conteo, $negocio, $codigo['compra'], $request->boolean('quitar'));
        } catch (QueryException $e) {
            report($e);

            return Respuestas::json(['resultado' => 'ERROR', 'mensaje' => ErrorOperacion::mensaje($e, 'No se pudo guardar la lectura. Intente de nuevo.')]);
        }
        $articulo = $resultado === 'NO_EXISTE' ? null : $this->conteos->articulo($codigo['compra'], $negocio);

        return Respuestas::json(['resultado' => $resultado, 'mensaje' => $this->conteos->mensaje($resultado, $articulo), 'avance' => $this->conteos->avance($conteo),
            'articulo' => $articulo ? ['id' => (int) $articulo->id, 'numero' => $articulo->numero, 'tipo' => $articulo->tipo, 'descripcion' => $articulo->descripcion] : null]);
    }

    /** GET conteo_qr_lista (AJAX): ver=faltan|leidos y q. Solo del conteo abierto de la sede. */
    public function lista(Request $request): Response
    {
        $abierto = $this->conteos->abierto($this->negocio());

        return Respuestas::json(['filas' => $abierto === null ? [] : $this->conteos->lista((int) $abierto->id, $request->query('ver') === 'leidos', mb_substr(trim((string) $request->string('q')), 0, 60)),
            'avance' => $abierto === null ? null : $this->conteos->avance((int) $abierto->id), 'limite' => ConteoQrService::LIMITE]);
    }

    /** POST conteo_qr_terminar: conteo y accion cerrar, o descartar con motivo. */
    public function terminar(Request $request): Response
    {
        $descarta = $request->string('accion')->value() === 'descartar';

        return $this->operar(function () use ($request, $descarta): string {
            $faltan = $this->conteos->terminar($request->integer('conteo'), $this->negocio(), (int) $this->sesion->get('usuarioId'),
                $descarta ? mb_substr(trim((string) $request->string('motivo')), 0, 200) : null);

            return $descarta ? 'El conteo se descartó. No deja faltantes.' : ($faltan === 0 ? 'El conteo se cerró y no faltó nada.'
                : 'El conteo se cerró. '.($faltan === 1 ? 'Quedó 1 artículo sin leer' : "Quedaron $faltan artículos sin leer").': vea Artículos que Faltan.');
        });
    }

    /** POST qr_articulo (AJAX): codigo y tipo de la pantalla (2 o 5). Número para llenar Venta o Separar, si el artículo está en la sede. */
    public function articulo(Request $request, UbicacionArticulo $ubicacion): Response
    {
        $codigo = CodigoArticulo::leer((string) $request->string('codigo'));
        if (isset($codigo['numero'])) {
            return Respuestas::json(['numero' => $codigo['numero']]); // código de barras: es el mismo número que se digita
        }
        $negocio = $this->negocio();
        $articulo = $codigo === null ? null : $this->conteos->articulo($codigo['compra'], $negocio);
        if ($articulo === null || ! in_array((int) $articulo->tipo_id, [2, 5], true)) {
            return Respuestas::json(['error' => 'Ese código no es de un artículo del almacén.']);
        }
        if ($articulo->aqui !== 't') {
            return Respuestas::json(['error' => $ubicacion->aviso($articulo->id) ?? 'Ese artículo es de otra sede.']);
        }
        if ((int) $articulo->tipo_id !== $request->integer('tipo')) {
            return Respuestas::json(['error' => "La compra N.º {$articulo->numero} es {$articulo->tipo}. Ábrala en la pantalla de ese tipo."]);
        }

        return Respuestas::json(['numero' => (int) $articulo->numero, 'recibido' => (int) $articulo->fk_negocio === $negocio ? 0 : (int) $articulo->id]);
    }

    private function negocio(): int
    {
        return (int) $this->sesion->get('negocioId');
    }

    /** @param callable(): string $operacion devuelve el aviso de que salió bien */
    private function operar(callable $operacion): Response
    {
        try {
            $this->sesion->flash('ok', $operacion());
        } catch (QueryException $e) {
            report($e);
            $this->sesion->flash('error', ErrorOperacion::mensaje($e, 'No se pudo guardar. Intente de nuevo.'));
        }

        return Respuestas::redirigir('conteo_qr');
    }
}
