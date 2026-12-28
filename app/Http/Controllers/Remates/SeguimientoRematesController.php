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

    private const PERMISO_ALMACEN = 35;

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

        return $this->vista('articulos', 'Artículos Rematados', 164, fn (): array => ['articulos' => $this->actas->articulos($this->negocio(), $desde, $hasta), 'desde' => $desde, 'hasta' => $hasta]);
    }

    public function historial(): Response
    {
        return $this->vista('historial', 'Historial de Remates', 165, fn (): array => ['lotes' => $this->actas->historial($this->negocio())]);
    }

    /** GET remates_acta?id=&formato=: solo lee; se puede imprimir las veces que haga falta. */
    public function acta(Request $request, DocumentosRemateService $documentos, Configuracion $configuracion): Response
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
            default => $this->vista('acta', 'Acta de Remate', 165, fn (): array => ['acta' => $acta, 'puedeIngresar' => $this->permisos->tiene(self::PERMISO_ALMACEN) && $configuracion->valor('remate_ingreso_lote', false)]),
        };
    }

    /** POST: acta y precio[<contrato>]. Ingresa al almacén los que traen precio. */
    public function ingresar(Request $request, ImagenesService $imagenes): Response
    {
        $acta = $this->entero($request->post('acta'));
        $precios = [];
        foreach ((array) ($request->request->all()['precio'] ?? []) as $compra => $precio) {
            $precio = is_scalar($precio) ? (int) preg_replace('/\D/', '', (string) $precio) : 0;
            if (is_int($compra) && $compra > 0 && $precio > 0) {
                $precios[$compra] = $precio;
            }
        }

        return $this->operar('remates_acta?id='.$acta, function () use ($acta, $precios, $imagenes): string {
            $negocio = $this->negocio();
            $hechos = $this->actas->ingresar($acta, $negocio, $this->usuario(), $this->hoy(), $precios);
            foreach ($this->actas->acta($acta, $negocio)->detalle ?? [] as $d) { // las fotos del contrato pasan al artículo, como en la pantalla de siempre
                if (isset($precios[(int) $d->fk_compra]) && $d->ingreso !== null) {
                    $imagenes->heredarFotos($negocio, (int) $d->fk_compra, (int) $d->ingreso);
                }
            }

            return $hechos.($hechos === 1 ? ' contrato ingresado' : ' contratos ingresados').' al almacén.';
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

    public function configuracion(): Response
    {
        return $this->vista('configuracion', 'Configuración de Remates', 167, fn (): array => $this->actas->configuracion() + ['plantillas' => $this->remates->plantillas(true), 'esAdmin' => $this->sesion->get('admin') === 't']);
    }

    public function motivo(Request $request): Response
    {
        return $this->operar('remates_configuracion', function () use ($request): string {
            $this->actas->guardarMotivo($this->texto($request, 'codigo', 8), $this->usuario(), $this->texto($request, 'nombre'), $this->texto($request, 'texto', 400), $this->texto($request, 'activo') === '1', $this->texto($request, 'bloquea') === '1', $this->texto($request, 'pide_fecha') === '1');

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
        return $this->vista('seguimiento', $titulo, $permiso, fn (): array => ['filas' => $this->remates->seguimiento($this->negocio(), $this->hoy(), $promesas), 'promesas' => $promesas, 'plantillas' => []]);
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
