<?php

namespace App\Http\Controllers\Remates;

use App\Http\Controllers\Controller;
use App\Services\Imagenes\ImagenesService;
use App\Services\Remates\ActasRemateService;
use App\Services\Remates\CentroRematesService;
use App\Services\Remates\DocumentosRemateService;
use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Permisos;
use App\Support\Respuestas;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-REQ-011 · Lo demás del menú Remates: aplazamientos (161), promesas (162), artículos rematados (164), historial (165),
 * informes y actas (166) y configuración (167). Ficha: docs/modulos/4-centro-remates.md.
 */
class SeguimientoRematesController extends Controller
{
    use DatosDeRemates;

    /** Permiso para ver los informes de todas las sedes juntas: el de Gerencia. */
    private const PERMISO_SEDES = 110;

    /** Compran los artículos rematados: quien usa Compras Vencidas Almacén (35) y quien tiene el permiso propio (170, WCD-REQ-015). */
    private const PERMISO_ALMACEN = 35;

    private const PERMISO_COMPRAR = 170;

    public function __construct(private ActasRemateService $actas, private SesionCi $sesion, private Permisos $permisos, private CentroRematesService $remates) {}

    public function aplazamientos(): Response
    {
        return $this->seguimiento('Aplazamientos', 161, false);
    }

    public function promesas(): Response
    {
        return $this->seguimiento('Promesas de Pago', 162, true);
    }

    public function articulos(Request $request): Response
    {
        [$desde, $hasta] = $this->rango($request, '-6 months');
        $acta = $this->entero($request->query('acta')) ?: null;

        return $this->vista('articulos', 'Artículos Rematados', 164, fn (): array => ['articulos' => $this->actas->articulos($this->negocio(), $desde, $hasta, $acta), 'desde' => $desde, 'hasta' => $hasta, 'acta' => $acta, 'puedeComprar' => $this->permisos->tiene(self::PERMISO_ALMACEN) || $this->permisos->tiene(self::PERMISO_COMPRAR)]);
    }

    public function historial(): Response
    {
        return $this->vista('historial', 'Historial de Remates', 165, fn (): array => ['lotes' => $this->actas->historial($this->negocio())]);
    }

    /** GET remates_acta?id=&formato=: solo lee; se puede imprimir las veces que haga falta. */
    public function acta(Request $request, DocumentosRemateService $documentos): Response
    {
        if (! $this->remates->disponible()) {
            return $this->sinActualizar();
        }
        $acta = $this->actas->acta($this->entero($request->query('id')), $this->negocio());
        if ($acta === null) {
            $this->sesion->flash('error', 'No se encontró esa acta en esta sucursal.');

            return Respuestas::redirigir('remates_historial');
        }

        return match ($request->query('formato')) {
            'pdf' => $documentos->actaPdf($acta, (string) $this->sesion->get('usuario')),
            'excel' => $documentos->actaExcel($acta),
            default => $this->vista('acta', 'Acta de Remate', 165, fn (): array => ['acta' => $acta]),
        };
    }

    /** POST: articulo[] marcados, precio[<articulo>], juntos=1|0 y acta (para volver). Compra aparte del remate; exige el permiso 35 o el 170. */
    public function comprar(Request $request, ImagenesService $imagenes): Response
    {
        $acta = $this->entero($request->post('acta'));
        $todos = (array) ($request->request->all()['precio'] ?? []);
        $precios = [];
        foreach ($this->enteros($request, 'articulo') as $articulo) {
            $precio = $todos[$articulo] ?? null;
            $precios[$articulo] = is_scalar($precio) ? (int) substr((string) preg_replace('/\D/', '', (string) $precio), 0, 12) : 0;
        }

        return $this->operar('remates_articulos'.($acta > 0 ? '?acta='.$acta : ''), function () use ($request, $precios, $imagenes): string {
            $negocio = $this->negocio();
            $compras = $this->actas->comprar($negocio, $this->usuario(), $this->hoy(), $precios, $this->texto($request, 'juntos') === '1');
            foreach ($compras as $c) { // las fotos del contrato pasan a la compra, como en la pantalla de siempre
                $imagenes->heredarFotos($negocio, (int) $c->origen, (int) $c->compra_id);
            }

            return count($precios).(count($precios) === 1 ? ' artículo comprado' : ' artículos comprados').' en '.count($compras).(count($compras) === 1 ? ' compra.' : ' compras.');
        });
    }

    public function informes(Request $request, DocumentosRemateService $documentos): Response
    {
        [$desde, $hasta] = $this->rango($request, 'first day of january');
        $todas = $request->query('sedes') === 'todas' && $this->permisos->tiene(self::PERMISO_SEDES);
        $titulo = ($todas ? 'Todas las sucursales' : (string) ConsultaCi::fila('SELECT dipei.fn_sede_nombre(?) AS sede', [$this->negocio()])?->sede).', del '.date('d/m/Y', (int) strtotime($desde)).' al '.date('d/m/Y', (int) strtotime($hasta));
        $informe = fn (): array => $this->actas->informe($todas ? null : $this->negocio(), $desde, $hasta);

        return match ($request->query('formato')) {
            'pdf' => $documentos->informePdf($informe(), $this->negocio(), $titulo, (string) $this->sesion->get('usuario')),
            'excel' => $documentos->informeExcel($informe(), $titulo),
            default => $this->vista('informes', 'Informes de Remates', 166, fn (): array => ['informe' => $informe(), 'desde' => $desde, 'hasta' => $hasta, 'todas' => $todas, 'titulo' => $titulo, 'puedeSedes' => $this->permisos->tiene(self::PERMISO_SEDES),
                'actas' => array_values(array_filter($this->actas->historial($this->negocio()), fn (object $l): bool => $l->acta_id !== null))]),
        };
    }

    /** GET libro_remate_mayores?desde=&hasta=&numero=&formato=pdf: solo lee (WCD-REQ-019). Con número sale solo esa compra. */
    public function libro(Request $request, DocumentosRemateService $documentos): Response
    {
        [$desde, $hasta] = $this->rango($request, 'today');
        $numero = $this->entero($request->query('numero')) ?: null;
        $filas = $this->actas->libroMayores($this->negocio(), $desde, $hasta, $numero);
        $titulo = $numero !== null ? 'Compra N.º '.$numero : 'Del '.date('d/m/Y', (int) strtotime($desde)).' al '.date('d/m/Y', (int) strtotime($hasta));
        if ($request->query('formato') === 'pdf') {
            return $documentos->libroPdf($filas, $this->negocio(), $titulo, (string) $this->sesion->get('usuario'));
        }

        return response()->view('remates.libro', ['tittle' => 'Libro de Remate Mayores', 'linkActivo' => 36, 'sinMasScripts' => false, 'filas' => $filas, 'desde' => $desde, 'hasta' => $hasta, 'numero' => $numero, 'titulo' => $titulo]);
    }

    public function configuracion(Configuracion $configuracion): Response
    {
        return $this->vista('configuracion', 'Configuración de Remates', 167, fn (): array => $this->actas->configuracion() + ['plantillas' => $this->remates->plantillas(true), 'meses' => $configuracion->valor('remate_meses', 4), 'referencia' => $configuracion->valor('remate_meses_referencia', 5), 'esAdmin' => $this->sesion->get('admin') === 't']);
    }

    public function motivo(Request $request): Response
    {
        return $this->operar('remates_configuracion', function () use ($request): string {
            $this->actas->guardarMotivo($this->texto($request, 'codigo', 8), $this->usuario(), Str::squish($this->texto($request, 'nombre')), $this->texto($request, 'texto', 400), $this->texto($request, 'activo') === '1', $this->texto($request, 'bloquea') === '1', $this->texto($request, 'pide_fecha') === '1');

            return 'Motivo guardado.';
        });
    }

    public function calendario(Request $request): Response
    {
        $fecha = $this->texto($request, 'fecha');

        return $this->operar('remates_configuracion', function () use ($request, $fecha): string {
            $this->actas->guardarCalendario($this->entero($request->post('sede')), $this->usuario(), $this->fechaValida($fecha) ? $fecha : null, $this->entero($request->post('cada')) ?: null, $this->texto($request, 'nota'));

            return 'Fecha de remate guardada.';
        });
    }

    public function regla(Request $request): Response
    {
        return $this->operar('remates_configuracion', function () use ($request): string {
            $this->actas->guardarRegla($this->entero($request->post('sede')) ?: null, $this->entero($request->post('categoria')) ?: null, $this->usuario(), $this->entero($request->post('meses')), $this->texto($request, 'activa') === '1', $this->texto($request, 'motivo'));

            return 'Regla guardada.';
        });
    }

    private function seguimiento(string $titulo, int $permiso, bool $promesas): Response
    {
        return $this->vista('seguimiento', $titulo, $permiso, fn (): array => ['filas' => $this->remates->seguimiento($this->negocio(), $this->hoy(), $promesas), 'promesas' => $promesas, 'gerencia' => $this->permisos->tiene(CentroRematesService::PERMISO_CONFIRMAR)]);
    }

    /** @param Closure(): array<string, mixed> $datos */
    private function vista(string $nombre, string $titulo, int $permiso, Closure $datos): Response
    {
        if (! $this->remates->disponible()) {
            return $this->sinActualizar();
        }

        return response()->view('remates.'.$nombre, ['tittle' => $titulo, 'linkActivo' => $permiso, 'sinMasScripts' => false] + $datos());
    }

    /** @param Closure(): string $operacion */
    private function operar(string $volver, Closure $operacion): Response
    {
        try {
            $this->sesion->flash('ok', $operacion());
        } catch (QueryException $e) {
            $this->sesion->flash('error', $this->rechazo($e) ?? 'No se pudo guardar. No se registró ningún cambio.');
        }

        return Respuestas::redirigir($volver);
    }

    /** @return array{0: string, 1: string} */
    private function rango(Request $request, string $defecto): array
    {
        $desde = (string) $request->query('desde');
        $hasta = (string) $request->query('hasta');
        $hasta = $this->fechaValida($hasta) ? $hasta : $this->hoy();
        $desde = $this->fechaValida($desde) ? $desde : date('Y-m-d', (int) strtotime($defecto, (int) strtotime($hasta)));

        return $desde <= $hasta ? [$desde, $hasta] : [$hasta, $desde];
    }
}
