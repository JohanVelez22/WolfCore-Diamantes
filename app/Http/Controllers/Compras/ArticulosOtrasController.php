<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\ArticulosOtrasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas › Otras Compraventas (permiso 130, lo exige el middleware de las rutas): artículos de los demás
 * negocios del grupo para venta o en contrato. Solo lee. Migrado de compras/C_ArticulosOtras (Proyectodiamantes 3.9.0).
 */
class ArticulosOtrasController extends Controller
{
    public function __construct(private ArticulosOtrasService $articulos, private SesionCi $sesion) {}

    /** GET articulos_otras_compraventas: pantalla con los filtros. */
    public function index(): Response
    {
        return response()->view('compras.consultas.articulos_otras', [
            'tittle' => 'Artículos en otras compraventas',
            'linkActivo' => 130,
            'negocios' => $this->articulos->negocios(),
            'grupos' => $this->articulos->grupos(),
            'negocioSesion' => (int) $this->sesion->get('negocioId'),
            'limite' => ArticulosOtrasService::LIMITE,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET articulos_otras_buscar (AJAX): JSON {ok, filas, mas} con los filtros validados. */
    public function buscar(Request $request): Response
    {
        $numero = function (string $campo) use ($request): float|false|null {
            $v = str_replace(['.', ' ', '$'], '', trim($this->texto($request->query($campo))));
            $v = str_replace(',', '.', $v);

            return $v === '' ? null : (is_numeric($v) && (float) $v >= 0 ? (float) $v : false);
        };
        $negocios = $request->query('negocios');
        $f = [
            'negocios' => array_values(array_filter(array_map('intval', is_array($negocios) ? $negocios : (array) $negocios))),
            'estado' => $request->query('estado') === 'contrato' ? 'contrato' : 'venta',
            'grupo' => (int) $this->texto($request->query('grupo')),
            'texto' => mb_strtoupper(mb_substr(trim($this->texto($request->query('texto'))), 0, 60), 'UTF-8'),
            'peso_min' => $numero('peso_min'),
            'peso_max' => $numero('peso_max'),
            'valor_min' => $numero('valor_min'),
            'valor_max' => $numero('valor_max'),
        ];
        foreach (['peso_min', 'peso_max', 'valor_min', 'valor_max'] as $campo) {
            if ($f[$campo] === false) {
                return Respuestas::json(['ok' => false, 'mensaje' => 'Revise los rangos: solo números (sin letras ni valores negativos).']);
            }
        }
        if (($f['peso_min'] !== null && $f['peso_max'] !== null && $f['peso_min'] > $f['peso_max'])
            || ($f['valor_min'] !== null && $f['valor_max'] !== null && $f['valor_min'] > $f['valor_max'])) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'En los rangos, el "desde" no puede ser mayor que el "hasta".']);
        }
        $r = $this->articulos->buscar($f, (int) $this->sesion->get('negocioId'));

        return Respuestas::json(['ok' => true, 'filas' => $r['filas'], 'mas' => $r['mas']]);
    }

    /** (string) de CodeIgniter: un arreglo en la URL cuenta como vacío en lugar de fallar. */
    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
