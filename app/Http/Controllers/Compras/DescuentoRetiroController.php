<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FechaOperacion;
use App\Services\Compras\AbonoCapitalService;
use App\Services\Compras\DescuentoGraciaService;
use App\Services\Compras\DescuentoRetiroService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WCD-FIN-014 · Pedir desde Retroventa el descuento que debe aprobar un administrador, y saber en qué va. No existe en
 * CodeIgniter. Ficha: docs/modulos/4-retroventas.md.
 */
class DescuentoRetiroController extends Controller
{
    public function __construct(private DescuentoRetiroService $descuentos, private PeticionesService $peticiones, private SesionCi $sesion, private DescuentoGraciaService $gracia) {}

    /** GET retiro_descuento?compra=&fecha= (AJAX): si el usuario puede descontar en este contrato y cuánto. */
    public function estado(Request $request): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $compra = AbonoCapitalService::pesosEnteros($request->query('compra'));
        $fecha = $this->fecha($request->query('fecha'));
        $contrato = $compra > 0 && $compra <= 2147483647 && $fecha !== null ? $this->descuentos->contrato($compra, $negocio, $fecha) : null;
        if ($contrato === null) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Revise el contrato y la fecha del retiro.']);
        }
        $debe = (float) $contrato->debe;
        $ultima = $this->peticiones->ultimaDeDescuento($compra, $negocio);

        return Respuestas::json([
            'ok' => true,
            'administrador' => $this->descuentos->esAdministrador((int) $this->sesion->get('usuarioId')),
            'numero' => (int) $contrato->numero,
            'debe' => $debe,
            // Días que lleva después del corte, para ofrecer el motivo «días de gracia» (R-019)
            'gracia' => $this->gracia->contrato($compra, $negocio, (string) $fecha)?->dias,
            'aprobado' => $this->descuentos->aprobado($compra, $debe, (string) $fecha),
            'peticion' => $ultima === null ? null : ['id' => (int) $ultima->peticion_id, 'estado' => $ultima->peticion_estado,
                'valor' => (int) (json_decode((string) $ultima->peticion_datos, true)['valor'] ?? 0), 'respuesta' => $ultima->peticion_respuesta],
        ]);
    }

    /** POST retiro_descuento_pedir (AJAX): compra, valor, fecha, motivo y gracia=1 si es por días de gracia. Crea la petición; no guarda ningún retiro. */
    public function pedir(Request $request): Response
    {
        $texto = fn (string $campo): string => is_scalar($request->request->get($campo)) ? trim((string) $request->request->get($campo)) : '';
        $fecha = $this->fecha($texto('fecha'));
        if ($fecha === null) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Revise la fecha del retiro.']);
        }
        try {
            $id = $this->peticiones->crear(TipoPeticion::DescuentoRetiro, ['compra' => $texto('compra'), 'valor' => $texto('valor'), 'fecha' => $fecha, 'gracia' => $texto('gracia')],
                $texto('gracia') === '1' ? rtrim('Días de gracia. '.$texto('motivo')) : $texto('motivo'), (int) $this->sesion->get('usuarioId'), (string) $this->sesion->get('usuario'), (int) $this->sesion->get('negocioId'), 'retroventa');
        } catch (PeticionInvalida $error) {
            return Respuestas::json(['ok' => false, 'mensaje' => $error->getMessage()]);
        }

        return Respuestas::json(['ok' => true, 'id' => $id]);
    }

    private function fecha(mixed $valor): ?string
    {
        return FechaOperacion::validar($valor, $this->sesion->get('fechaMin'), $this->sesion->get('fechaMax'));
    }
}
