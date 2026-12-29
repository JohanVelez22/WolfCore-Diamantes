<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\VitrinaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Excel\XlsxSimple;
use App\Support\Gerencia\Gerencia;
use App\Support\Pdf\Documentos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Vitrina y Etiquetas (permiso 117, lo exige el middleware de las rutas): pestañas Disponible / Separados /
 * Vendidos con búsqueda y totales. Solo lee. Migrado de gerencia/C_Vitrina (Proyectodiamantes 3.9.0).
 * Siguen en CodeIgniter: vitrina_exportar (Excel) y vitrina_etiquetas (PDF con FPDF y QR).
 */
class VitrinaController extends Controller
{
    /**
     * etiquetas_plantillas() de helpers/etiquetas_helper.php (solo el nombre y las medidas; el PDF lo arma CodeIgniter).
     *
     * @var array<string, array{nombre: string, w: float|int, h: float|int, cols: int, filas: int, izq: float|int, arr: float|int, sepx: float|int, sepy: float|int}>
     */
    public const PLANTILLAS = [
        'carta_3x10' => ['nombre' => '66 × 25 mm · 3 × 10 por hoja carta', 'w' => 66.7, 'h' => 25.4, 'cols' => 3, 'filas' => 10,
            'izq' => 4.8, 'arr' => 12.7, 'sepx' => 3.2, 'sepy' => 0],
        'carta_4x13' => ['nombre' => '48 × 20 mm · 4 × 13 por hoja carta (joyería)', 'w' => 48, 'h' => 20, 'cols' => 4, 'filas' => 13,
            'izq' => 7.8, 'arr' => 9, 'sepx' => 2, 'sepy' => 0.5],
    ];

    public function __construct(private VitrinaService $vitrina, private Gerencia $gerencia, private SesionCi $sesion, private Configuracion $configuracion) {}

    /** GET vitrina */
    public function index(): Response
    {
        $totales = [];
        foreach ($this->vitrina->totales((int) $this->sesion->get('negocioId')) as $t) {
            $totales[(int) $t->estado] = $t;
        }

        return response()->view('gerencia.vitrina', [
            'totales' => $totales,
            'plantillas' => self::PLANTILLAS,
            'etiquetaPlantilla' => $this->configuracion->valor('etiqueta_plantilla', 'carta_3x10'),
            'etiquetaFormato' => $this->configuracion->valor('etiqueta_formato', 'code128'),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Vitrina y Etiquetas',
            'linkActivo' => 117,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET vitrina_datos (JSON): {ok, vista, filas, ms} */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $t = microtime(true);
        $vista = $this->vista($request);
        $filas = $this->vitrina->lista((int) $this->sesion->get('negocioId'), $vista, $this->filtros($request), $this->gerencia->fechaTrabajo());

        return Gerencia::json(['ok' => true, 'vista' => $vista, 'filas' => $filas, 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /** POST vitrina_etiquetas: PDF de etiquetas (Code128 o QR) de hasta 300 artículos ids[]; sin artículos, aviso y vuelta a la vitrina. */
    public function etiquetas(Request $request): Response
    {
        $ids = $request->post('ids');
        $ids = is_array($ids) ? array_slice($ids, 0, 300) : [];
        $articulos = [];
        foreach ($this->vitrina->paraEtiquetas((int) $this->sesion->get('negocioId'), $ids) as $a) {
            $articulos[] = ['codigo' => (string) $a->codigo, 'descripcion' => (string) $a->descripcion, 'peso' => (float) $a->peso,
                'kilataje' => (string) $a->kilataje, 'precio' => (float) $a->precio,
                'qr' => base_url('i?c=').$a->compra_id]; // WCD-REQ-017: la misma dirección de la etiqueta individual; el número se repite entre sedes
        }
        if (! $articulos) {
            $this->sesion->flash('error', 'Elija al menos un artículo para imprimir etiquetas.');

            return Respuestas::redirigir('vitrina');
        }
        $formato = $request->post('formato') === 'qr' ? 'qr' : 'code128';
        Documentos::cargarEtiquetas();
        $pdf = etiquetas_pdf($articulos, $this->texto($request->post('plantilla')), $formato, (int) $request->post('saltar'),
            (string) $this->sesion->get('negocio'));

        return Documentos::enLinea($pdf, 'etiquetas_'.date('YmdHis').'.pdf');
    }

    /**
     * Filtros de la lista. Vendidos: por defecto los últimos 90 días hasta la fecha de trabajo.
     *
     * @return array{q: string, tipo: int, desde: string, hasta: string}
     */
    private function filtros(Request $request): array
    {
        $f = $this->gerencia->fechaTrabajo();
        $desde = Gerencia::fechaValida($request->query('desde')) ?: date('Y-m-d', (int) strtotime($f.' -90 day'));
        $hasta = Gerencia::fechaValida($request->query('hasta')) ?: $f;

        return ['q' => mb_substr(trim($this->texto($request->query('q'))), 0, 60), 'tipo' => (int) $this->texto($request->query('tipo')),
            'desde' => min($desde, $hasta), 'hasta' => max($desde, $hasta)];
    }

    /** Vista pedida (disponible por defecto). */
    private function vista(Request $request): string
    {
        $v = $this->texto($request->query('vista'));

        return isset(VitrinaService::VISTAS[$v]) ? $v : 'disponible';
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }

    /** GET vitrina_exportar: Excel de la vista pedida con los mismos filtros de la pantalla. */
    public function exportar(Request $request): Response
    {
        $vista = $this->vista($request);
        $fecha = $this->gerencia->fechaTrabajo();
        $filas = [];
        foreach ($this->vitrina->lista((int) $this->sesion->get('negocioId'), $vista, $this->filtros($request), $fecha) as $f) {
            $fila = [(int) $f->codigo, (int) $f->tipo === 5 ? 'Directa M' : 'Directa', $f->descripcion, (string) $f->kilataje, (float) $f->peso,
                (float) $f->precio, (float) $f->minimo, (float) $f->costo, (string) $f->ingreso, (int) $f->dias, $f->rematado === 't' ? 'Rematado' : 'Compra directa'];
            if ($vista === 'separado') {
                array_push($fila, (string) $f->cliente, (float) $f->saldo, (string) $f->fecha_max);
            } elseif ($vista === 'vendido') {
                array_push($fila, (string) $f->fecha_venta, (float) $f->valor_venta);
            }
            $filas[] = $fila;
        }
        $enc = ['Código', 'Tipo', 'Artículo', 'Kilataje / subgrupo', 'Peso (g)', 'Precio', 'Mínimo', 'Costo', 'Ingresó', 'Días', 'Origen'];
        if ($vista === 'separado') {
            $enc = array_merge($enc, ['Cliente', 'Saldo', 'Fecha máxima']);
        } elseif ($vista === 'vendido') {
            $enc = array_merge($enc, ['Fecha de venta', 'Valor de venta']);
        }

        return (new XlsxSimple)->hoja('Vitrina', 'Vitrina · '.$vista.' · '.$fecha.' · WolfCore Diamantes', $enc, $filas)
            ->descargar('vitrina_'.$vista.'_'.$fecha.'.xlsx');
    }
}
