<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\VitrinaService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Gerencia\Gerencia;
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
}
