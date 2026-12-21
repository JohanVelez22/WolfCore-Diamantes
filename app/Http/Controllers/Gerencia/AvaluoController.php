<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\PreciosOroService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Avalúo de Joyas: gerencia/C_Avaluo (Proyectodiamantes 3.9.0).
 *   avaluo_joyas (GET, 111)          precios por pureza, dólar, calculadora, referencia histórica, historial y subgrupos;
 *                                    los campos se pueden editar con el 112.
 *   precios_oro_vigentes (GET JSON)  precios para la cinta de la barra superior, la ayuda de compras y Precios Almacén.
 *                                    Primero exige AJAX (404) y luego 111, 112, 91 o 3-7 (403 JSON), como el original.
 *   precios_oro_guardar (POST AJAX, 112)   guarda precios por gramo y dólar con historial.
 *   precios_oro_subgrupo (POST AJAX, 112)  pureza de un subgrupo de joyería.
 */
class AvaluoController extends Controller
{
    /** Permisos que pueden leer los precios vigentes (JSON) */
    public const PERMISOS_LECTURA = [111, 112, 91, 3, 4, 5, 6, 7];

    public function __construct(private PreciosOroService $precios, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET avaluo_joyas */
    public function index(): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');

        return response()->view('gerencia.avaluo', [
            'precios' => $this->precios->vigentes($negocio),
            'dolar' => $this->precios->dolar($negocio),
            'referencias' => $this->precios->referencias($negocio, $this->gerencia->fechaTrabajo()),
            'historial' => $this->precios->historial($negocio),
            'subgrupos' => $this->precios->subgruposJoyeria(),
            'puedeEditar' => $this->permisos->tiene(112),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Avalúo de Joyas',
            'linkActivo' => 111,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET precios_oro_vigentes (JSON); valor 0 = sin precio registrado. */
    public function vigentes(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! array_filter(self::PERMISOS_LECTURA, fn (int $p): bool => $this->permisos->tiene($p))) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $purezas = [];
        $ultimo = '';
        foreach ($this->precios->vigentes($negocio) as $p) {
            $purezas[] = ['id' => (int) $p->pureza_id, 'codigo' => $p->pureza_codigo, 'nombre' => $p->pureza_nombre,
                'clase' => $p->pureza_clase, 'contrato' => (float) $p->valor_contrato, 'compra' => (float) $p->valor_compra];
            $ultimo = max($ultimo, (string) $p->actualizado);
        }
        $d = $this->precios->dolar($negocio);
        $respuesta = Gerencia::json(['ok' => true, 'actualizado' => max($ultimo, (string) $d?->actualizado),
            'dolar' => ['valor' => (float) $d?->valor, 'actualizado' => $d?->actualizado],
            'purezas' => $purezas, 'subgrupos' => (object) $this->precios->mapaSubgrupos(),
            'editar' => $this->permisos->tiene(112)]);
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }

    /** POST precios_oro_guardar (AJAX, 112): contrato[pureza], compra[pureza], dolar, observacion. */
    public function guardar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(112)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $precios = [];
        $entrada = $request->request->all();
        foreach (['contrato', 'compra'] as $campo) {
            $valores = $entrada[$campo] ?? null;
            if (! is_array($valores)) {
                continue;
            }
            foreach ($valores as $id => $texto) {
                $v = $this->numero($texto);
                if ($v === null || $v < 0 || $v > 10000000 || (int) $id <= 0) {
                    return Gerencia::json(['ok' => false, 'mensaje' => 'Revise los valores por gramo: deben ser números entre $0 y $10.000.000.']);
                }
                $precios[(int) $id][$campo] = $v;
            }
        }
        $dolar = null;
        if (self::texto($request->post('dolar')) !== '') {
            $dolar = $this->numero($request->post('dolar'), true);
            if ($dolar === null || $dolar < 0 || $dolar > 100000) {
                return Gerencia::json(['ok' => false, 'mensaje' => 'El dólar debe ser un número entre $0 y $100.000.']);
            }
        }
        $obs = mb_substr(trim(self::texto($request->post('observacion'))), 0, 200);

        return Gerencia::json($this->precios->guardar((int) $this->sesion->get('negocioId'), (int) $this->sesion->get('usuarioId'), $precios, $dolar,
            $obs !== '' ? $obs : null));
    }

    /** POST precios_oro_subgrupo (AJAX, 112): subgrupo, pureza (0 = sin pureza). */
    public function subgrupo(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(112)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($this->precios->asignarSubgrupo((int) self::texto($request->post('subgrupo')), (int) self::texto($request->post('pureza'))));
    }

    /** Número escrito por el usuario ($ y espacios fuera; puntos de miles; con $decimales, coma decimal) o null. */
    private function numero(mixed $texto, bool $decimales = false): ?float
    {
        $t = str_replace([' ', '$'], '', self::texto($texto));
        if ($t === '') {
            return 0.0;
        }
        if ($decimales) {
            if (str_contains($t, ',')) {
                $t = str_replace(['.', ','], ['', '.'], $t);
            } elseif (substr_count($t, '.') > 1 || preg_match('/\.\d{3}$/', $t)) {
                $t = str_replace('.', '', $t);
            }
        } else {
            $t = str_replace(['.', ','], '', $t);
        }

        return is_numeric($t) ? round((float) $t, 2) : null;
    }

    /** (string) de PHP sobre lo recibido: un arreglo queda como 'Array', igual que en CodeIgniter. */
    private static function texto(mixed $valor): string
    {
        return is_array($valor) ? 'Array' : (string) $valor;
    }
}
