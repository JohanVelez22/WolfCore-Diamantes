<?php

namespace App\Http\Controllers\Movimientos;

use App\Http\Controllers\Controller;
use App\Services\Movimientos\ModificarMovimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Modificar > Movimientos (permiso 105; autorizar periodo exportado o mes anterior: 109). WCD-FEAT-039,
 * movimientos/C_ModificarMovimientos de Proyectodiamantes 3.9.0. Ficha: docs/modulos/4-modificar-movimientos.md.
 */
class ModificarMovimientosController extends Controller
{
    private const PERMISO_AUTORIZAR = 109;

    public function __construct(private ModificarMovimientosService $servicio, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET modificar_movimientos: filtros, resultados y ventana de corrección (todo por AJAX). */
    public function index(): Response
    {
        return response()->view('movimientos.modificar', [
            'tittle' => 'Modificar Movimientos',
            'linkActivo' => 105,
            'conceptos' => $this->servicio->todosConceptos(),
            'autoriza' => $this->permisos->tiene(self::PERMISO_AUTORIZAR),
            'fechaUsuario' => $this->sesion->get('fechaUsuario'),
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** POST AJAX modificar_movimientos_buscar: filas con si se pueden editar y por qué no. */
    public function buscar(Request $request): Response
    {
        $this->soloAjax($request);
        $negocio = (int) $this->sesion->get('negocioId');
        $texto = fn (string $campo): string => is_scalar($v = $request->request->get($campo)) ? (string) $v : '';
        $filas = $this->servicio->buscar($negocio, [
            'numero' => trim($texto('numero')), 'clase' => $texto('clase'), 'tipoCompra' => $texto('tipoCompra'),
            'desde' => $texto('desde'), 'hasta' => $texto('hasta'), 'concepto' => $texto('concepto'),
            'tercero' => $texto('tercero'), 'texto' => $texto('texto'), 'estado' => $texto('estado'),
        ]);
        [$fechaMin, $fechaMax] = $this->rango();
        $cierres = [];
        $salida = [];
        foreach ($filas as $m) {
            if (! array_key_exists($m->movimiento_fecha, $cierres)) {
                $cierres[$m->movimiento_fecha] = $this->servicio->cierreDesde($negocio, $m->movimiento_fecha);
            }
            $salida[] = [
                'id' => (int) $m->movimiento_id,
                'numero' => (int) $m->movimiento_numero,
                'clase' => (int) $m->movimiento_tipo === 1 ? 'Ingreso' : 'Egreso',
                'mayor' => (int) $m->fk_tipo_compra === 3,
                'fecha' => $m->movimiento_fecha,
                'concepto' => $m->concepto,
                'tercero' => $m->tercero,
                'cedula' => $m->persona_cedula,
                'valor' => (float) $m->movimiento_valor,
                'obs' => $m->movimiento_descripcion,
                'usuario' => $m->usuario,
                'activo' => ModificarMovimientosService::verdadero($m->movimiento_activo),
                'modificaciones' => (int) $m->modificaciones,
                'bloqueo' => $this->servicio->bloqueo($m, $fechaMin, $fechaMax, $cierres[$m->movimiento_fecha]),
            ];
        }

        return Respuestas::json(['ok' => true, 'filas' => $salida, 'limite' => count($salida) >= ModificarMovimientosService::MAX_RESULTADOS]);
    }

    /** POST AJAX modificar_movimientos_detalle (id): movimiento, conceptos posibles, bloqueo e historial. */
    public function detalle(Request $request): Response
    {
        $this->soloAjax($request);
        $negocio = (int) $this->sesion->get('negocioId');
        $m = $this->servicio->obtener($negocio, (int) $request->request->get('id'));
        if (! $m) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'El movimiento no existe en este punto.']);
        }
        [$fechaMin, $fechaMax] = $this->rango();

        return Respuestas::json([
            'ok' => true,
            'movimiento' => [
                'id' => (int) $m->movimiento_id,
                'numero' => (int) $m->movimiento_numero,
                'clase' => (int) $m->movimiento_tipo === 1 ? 'Ingreso' : 'Egreso',
                'mayor' => (int) $m->fk_tipo_compra === 3,
                'fecha' => $m->movimiento_fecha,
                'valor' => (float) $m->movimiento_valor,
                'concepto' => (int) $m->fk_movimiento_tipo,
                'conceptoNombre' => $m->concepto,
                'personaId' => (int) $m->fk_persona,
                'cedula' => $m->persona_cedula,
                'tercero' => $m->tercero,
                'obs' => $m->movimiento_descripcion,
                'usuario' => $m->usuario,
                'activo' => ModificarMovimientosService::verdadero($m->movimiento_activo),
                'caja' => ['id' => (int) $m->caja_id, 'ingreso' => (float) $m->caja_ingreso, 'egreso' => (float) $m->caja_egreso, 'fecha' => $m->caja_fecha],
                'entreNegocios' => in_array((int) $m->fk_movimiento_tipo, ModificarMovimientosService::CONCEPTOS_ENTRE_NEGOCIOS, true),
            ],
            'conceptos' => $this->servicio->conceptos((int) $m->movimiento_tipo),
            'bloqueo' => $this->servicio->bloqueo($m, $fechaMin, $fechaMax, $this->servicio->cierreDesde($negocio, $m->movimiento_fecha)),
            'fechaMin' => $fechaMin,
            'fechaMax' => $fechaMax,
            'historial' => $this->servicio->historial((int) $m->movimiento_id),
            'imprimir' => Vista::url('imprimir_movimientos?idMovimiento='.(int) $m->movimiento_id),
        ]);
    }

    /** POST AJAX modificar_movimientos_tercero (cedula): busca el tercero; no lo crea. */
    public function tercero(Request $request): Response
    {
        $this->soloAjax($request);
        $cedula = trim(is_scalar($c = $request->request->get('cedula')) ? (string) $c : '');
        if ($cedula === '' || ! preg_match('/^[0-9A-Za-z\-]{3,20}$/', $cedula)) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Escriba un documento válido.']);
        }
        $t = $this->servicio->terceroPorCedula($cedula);
        if (! $t) {
            return Respuestas::json(['ok' => false, 'mensaje' => 'No hay un tercero con ese documento. Regístrelo primero (Ingresos, Egresos o Compras).']);
        }

        return Respuestas::json(['ok' => true, 'personaId' => (int) $t->persona_id, 'cedula' => $t->persona_cedula, 'nombre' => $t->nombre]);
    }

    /**
     * POST AJAX modificar_movimientos_guardar: id, concepto, personaId, valor, fecha, obs, motivo, autorizar (1 confirma
     * la advertencia; solo con el permiso 109). Respuesta de fn_movimiento_modificar.
     */
    public function guardar(Request $request): Response
    {
        $this->soloAjax($request);
        $post = $request->request;
        $texto = fn (string $campo): string => is_scalar($v = $post->get($campo)) ? (string) $v : '';
        $valor = str_replace(['.', ',', '$', ' '], '', $texto('valor'));
        $fecha = $texto('fecha');
        $motivo = trim((string) preg_replace('/\s+/u', ' ', $texto('motivo')));
        if (! ctype_digit($valor) || (int) $valor <= 0) {
            return Respuestas::json(['ok' => false, 'codigo' => 'valor', 'mensaje' => 'El valor debe ser un número mayor que cero, sin decimales.']);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! strtotime($fecha)) {
            return Respuestas::json(['ok' => false, 'codigo' => 'fecha', 'mensaje' => 'Fecha no válida.']);
        }
        if (mb_strlen($motivo) < 10) {
            return Respuestas::json(['ok' => false, 'codigo' => 'motivo', 'mensaje' => 'Escriba el motivo de la modificación (mínimo 10 caracteres).']);
        }
        [$fechaMin, $fechaMax] = $this->rango();
        $puedeAutorizar = $this->permisos->tiene(self::PERMISO_AUTORIZAR);
        $r = $this->servicio->modificar([
            'movimiento' => (int) $post->get('id'),
            'negocio' => (int) $this->sesion->get('negocioId'),
            'usuario' => (int) $this->sesion->get('usuarioId'),
            'concepto' => (int) $post->get('concepto'),
            'persona' => (int) $post->get('personaId'),
            'valor' => $valor,
            'fecha' => $fecha,
            // Mismo formato que al crear el movimiento (en mayúsculas)
            'descripcion' => mb_strtoupper(trim($texto('obs')), 'UTF-8'),
            'motivo' => mb_strtoupper($motivo, 'UTF-8'),
            'fechaMin' => $fechaMin,
            'fechaMax' => $fechaMax,
            'hoy' => $this->fechaTrabajo(),
            'autorizar' => $puedeAutorizar && $post->get('autorizar') === '1',
        ]);
        if (is_array($r) && isset($r['codigo']) && $r['codigo'] === 'requiere_autorizacion') {
            $r['puedeAutorizar'] = $puedeAutorizar;
            if (! $puedeAutorizar) {
                $r['mensaje'] = 'Este cambio afecta un periodo que puede estar ya en contabilidad. Solo un administrador con el permiso de autorizar puede hacerlo.';
            }
        }
        if (is_array($r) && ! empty($r['ok'])) {
            $r['imprimir'] = Vista::url('imprimir_movimientos?idMovimiento='.(int) $r['movimiento_id']);
        }

        return response((string) json_encode($r), 200, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** @return array{0: string, 1: string} rango de fechas de la sesión */
    private function rango(): array
    {
        $min = (string) $this->sesion->get('fechaMin');
        $max = (string) $this->sesion->get('fechaMax');

        return [$min !== '' ? $min : date('Y-m-d'), $max !== '' ? $max : date('Y-m-d')];
    }

    private function fechaTrabajo(): string
    {
        $f = (string) $this->sesion->get('fechaUsuario');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : date('Y-m-d');
    }

    private function soloAjax(Request $request): void
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
    }
}
