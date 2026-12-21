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
 * Gerencia › Avalúo de Joyas: partes de lectura de gerencia/C_Avaluo (Proyectodiamantes 3.9.0).
 *   avaluo_joyas (GET, 111)          precios por pureza, dólar, calculadora, referencia histórica, historial y subgrupos;
 *                                    los campos se pueden editar con el 112 (el guardado va a CodeIgniter).
 *   precios_oro_vigentes (GET JSON)  precios para la cinta de la barra superior, la ayuda de compras y Precios Almacén.
 *                                    Primero exige AJAX (404) y luego 111, 112, 91 o 3-7 (403 JSON), como el original.
 * Siguen en CodeIgniter: precios_oro_guardar y precios_oro_subgrupo (escriben precios, historial y purezas).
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
}
