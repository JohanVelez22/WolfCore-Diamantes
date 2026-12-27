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
 * WCD-FIN-019 · Pedir desde Renovaciones el descuento por días de gracia y saber en qué va; un administrador lo da ahí mismo.
 * No existe en CodeIgniter. Ficha: docs/modulos/4-renovaciones.md.
 */
class DescuentoGraciaController extends Controller
{
    public function __construct(private DescuentoGraciaService $gracia, private DescuentoRetiroService $retiros, private PeticionesService $peticiones, private SesionCi $sesion) {}

    /** GET renovacion_gracia?compra=&fecha= (AJAX). «puede» es falso si el contrato no tiene días de gracia. */
    public function estado(Request $request): Response
    {
        $negocio = (int) $this->sesion->get('negocioId');
        $compra = AbonoCapitalService::pesosEnteros($request->query('compra'));
        $fecha = $this->fecha($request->query('fecha'));
        $contrato = $compra > 0 && $compra <= 2147483647 && $fecha !== null ? $this->gracia->contrato($compra, $negocio, $fecha) : null;
        if ($contrato === null) {
            return Respuestas::json(['ok' => true, 'puede' => false]);
        }
        $ultima = $this->peticiones->ultimaDeGracia($compra, $negocio);

        return Respuestas::json([
            'ok' => true,
            'puede' => true,
            'administrador' => $this->retiros->esAdministrador((int) $this->sesion->get('usuarioId')),
            'id' => $compra,
            'debe' => (float) $contrato->debe,
            'corte' => $contrato->corte,
            'dias' => (int) $contrato->dias,
            'aprobado' => $this->gracia->aprobado($compra, (float) $contrato->debe, (string) $fecha),
            'peticion' => $ultima === null ? null : ['id' => (int) $ultima->peticion_id, 'estado' => $ultima->peticion_estado,
                'valor' => (int) (json_decode((string) $ultima->peticion_datos, true)['valor'] ?? 0), 'respuesta' => $ultima->peticion_respuesta],
        ]);
    }

    /**
     * POST renovacion_gracia_pedir (AJAX): compra, valor, fecha y motivo. Un cajero crea la petición; un administrador escribe
     * los días y queda aprobado a su nombre. No guarda ninguna renovación.
     */
    public function pedir(Request $request): Response
    {
        $texto = fn (string $campo): string => is_scalar($request->request->get($campo)) ? trim((string) $request->request->get($campo)) : '';
        $fecha = $this->fecha($texto('fecha'));
        if ($fecha === null) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Revise la fecha de pago.']);
        }
        $negocio = (int) $this->sesion->get('negocioId');
        $usuario = (int) $this->sesion->get('usuarioId');
        $entrada = ['compra' => $texto('compra'), 'valor' => $texto('valor'), 'fecha' => $fecha];
        try {
            if ($this->retiros->esAdministrador($usuario)) {
                $datos = $this->peticiones->preparar(TipoPeticion::DescuentoGracia, $entrada, $negocio)['datos'];
                $contrato = $this->gracia->contrato($datos['compra_id'], $negocio, $fecha);
                $this->gracia->autorizar($contrato, $datos['valor'], DescuentoGraciaService::dias($texto('dias'), (int) $contrato->dias), $usuario, null);

                return Respuestas::json(['ok' => true]);
            }
            $id = $this->peticiones->crear(TipoPeticion::DescuentoGracia, $entrada, rtrim('Días de gracia. '.$texto('motivo')), $usuario,
                (string) $this->sesion->get('usuario'), $negocio, 'renovacion');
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
