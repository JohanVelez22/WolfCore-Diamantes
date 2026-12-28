<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Compras\ComprasService;
use App\Services\Imprimibles\TiquetesService;
use App\Services\Informes\RematesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Pdf\Documentos;
use App\Support\Respuestas;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decisión de remate desde Retirar Vencidos (reemplaza la hoja de papel): contratos con su decisión, conceptos, marcar
 * SÍ / NO / APLAZAR, retiro final, historial del contrato y listado de decisión en PDF. Migrado de informes/C_Remates
 * (Proyectodiamantes 3.9.0). Permisos 29 o 38 (historial 29, 37 o 38) en los middleware de la ruta. Responde JSON.
 */
class RematesController extends Controller
{
    private const DECISIONES = ['SI', 'NO', 'APLAZAR'];

    private const MAX_CONTRATOS = 5000;

    public function __construct(private SesionCi $sesion, private RematesService $remates) {}

    /** POST remate_contratos: contratos en remate con su decisión vigente y los aplazamientos anteriores (crea el lote si falta). */
    public function contratos(Request $request): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return Respuestas::json(['ok' => false, 'mensaje' => 'Use POST'], 405);
        }
        $negocio = $this->sesion->get('negocioId');
        $lote = $this->remates->loteActual($negocio, 1, $this->sesion->get('usuarioId'));
        $contratos = $this->remates->comprasVencidas(1, $negocio);
        $decisiones = $lote ? $this->remates->decisionesLote($lote) : [];
        $previos = $this->remates->aplazamientosPrevios(array_unique(array_column($contratos, 'compra_id')), $lote);
        foreach ($contratos as $fila) {
            $d = $decisiones[$fila->compra_id] ?? null;
            $p = $previos[$fila->compra_id] ?? null;
            $fila->decision = $d?->decision;
            $fila->decision_motivo = $d?->decision_motivo;
            $fila->decision_aplazada = $d?->decision_fecha_aplazamiento;
            $fila->decision_usuario = $d?->usuario_nombre;
            $fila->decision_fecha = $d?->decision_fecha;
            $fila->aplazado_antes = $p?->decision_dia;
            $fila->aplazado_motivo = $p?->decision_motivo;
            $fila->aplazado_hasta = $p?->decision_fecha_aplazamiento;
        }

        return Respuestas::json(['ok' => true, 'lote' => $lote, 'contratos' => $contratos]);
    }

    /** GET remate_conceptos: conceptos activos para el diálogo de decisión. */
    public function conceptos(): Response
    {
        return Respuestas::json(['ok' => true, 'conceptos' => array_map(fn ($c) => ['id' => (int) $c->concepto_id, 'nombre' => $c->nombre], $this->remates->conceptos())]);
    }

    /** POST remate_decidir: decisión SÍ / NO / APLAZAR de los contratos seleccionados (motivo obligatorio al aplazar). */
    public function decidir(Request $request): Response
    {
        try {
            $post = $request->request;
            $compras = $this->compras($request);
            $decision = strtoupper(trim((string) $post->get('decision')));
            $motivo = trim((string) $post->get('motivo'));
            $fecha = trim((string) $post->get('fechaAplazamiento'));
            $lotePost = (int) $post->get('lote');
            if (! in_array($decision, self::DECISIONES, true)) {
                return self::error('Decisión no válida');
            }
            $conceptoId = (int) $post->get('concepto');
            if ($conceptoId > 0) {
                $concepto = $this->remates->conceptoActivo($conceptoId);
                if (! $concepto) {
                    return self::error('El concepto elegido no existe o está inactivo');
                }
                $motivo = $concepto->nombre.($motivo !== '' ? ' — '.$motivo : '');
            } else {
                $conceptoId = null;
            }
            if (! $compras) {
                return self::error('Seleccione al menos un contrato');
            }
            if ($decision === 'APLAZAR' && mb_strlen($motivo) < 3) {
                return self::error('Para aplazar el remate el motivo es obligatorio');
            }
            if (mb_strlen($motivo) > 300) {
                return self::error('El motivo admite máximo 300 caracteres');
            }
            if ($fecha !== '') {
                if ($decision !== 'APLAZAR') {
                    return self::error('La fecha solo aplica al aplazar');
                }
                try {
                    // Con ceros y guiones: sin esto 2026/12/20 pasaba por posterior al 2026-12-21 (WCD-FIX-032)
                    $fecha = date('Y-m-d', (int) strtotime(ComprasService::fecha($fecha)));
                } catch (InvalidArgumentException) {
                    return self::error('Fecha de aplazamiento no válida');
                }
                if ($fecha < date('Y-m-d', (int) strtotime((string) $this->sesion->get('fechaUsuario')))) {
                    return self::error('La fecha de aplazamiento no puede ser anterior a hoy');
                }
            } else {
                $fecha = null;
            }
            $lote = $this->loteVigente($lotePost);
            $cantidad = $this->remates->decidir($lote, $compras, $decision, $motivo === '' ? null : $motivo, $fecha,
                $this->sesion->get('usuarioId'), $this->sesion->get('negocioId'), 'MANUAL', $conceptoId);
            if (! is_int($cantidad)) {
                return self::error($cantidad);
            }
            $nombres = ['SI' => 'SÍ se rematan', 'NO' => 'NO se rematan', 'APLAZAR' => 'aplazados'];

            return Respuestas::json(['ok' => true, 'cantidad' => $cantidad, 'mensaje' => $cantidad.' contrato(s) marcados: '.$nombres[$decision]]);
        } catch (HttpResponseException $respuesta) {
            return $respuesta->getResponse();
        }
    }

    /** POST remate_retirar: retiro final de los seleccionados; los demás del lote vuelven a vigentes. */
    public function retirar(Request $request): Response
    {
        try {
            $compras = $this->compras($request);
            if (! $compras) {
                return self::error('Seleccione al menos un contrato para retirar. Para devolver todos a vigentes use Cancelar');
            }
            $lote = $this->loteVigente((int) $request->request->get('lote'));
            $negocio = $this->sesion->get('negocioId');
            $cantidad = $this->remates->retirar($lote, $compras, $this->sesion->get('usuarioId'), $negocio, $this->sesion->get('fechaUsuario'));
            if (! is_int($cantidad)) {
                return self::error($cantidad);
            }
            $datos = $this->remates->lote($lote, $negocio);

            return Respuestas::json(['ok' => true, 'cantidad' => $cantidad, 'lote' => $lote,
                'mensaje' => $cantidad.' contrato(s) retirados'.($datos && $datos->lote_devueltos ? ', '.$datos->lote_devueltos.' devuelto(s) a vigentes' : '')]);
        } catch (HttpResponseException $respuesta) {
            return $respuesta->getResponse();
        }
    }

    /** remate_historial (POST o GET compra): decisiones de remate y cambios de estado del contrato del negocio. */
    public function historial(Request $request): Response
    {
        $compraId = (int) ($request->request->get('compra') ?? $request->query('compra'));
        $compra = $compraId > 0 ? $this->remates->compraNegocio($compraId, $this->sesion->get('negocioId')) : null;
        if (! $compra) {
            return self::error('Contrato no encontrado');
        }

        return Respuestas::json(['ok' => true, 'compra' => $compra->compra_compra, 'historial' => $this->remates->historial($compraId)]);
    }

    /** remate_imprimir_decision (?lote=, si no el abierto o el último): PDF del listado de decisión para firma. */
    public function imprimirDecision(Request $request, TiquetesService $negocios): Response
    {
        $negocio = $this->sesion->get('negocioId');
        $loteId = (int) $request->query('lote');
        if ($loteId <= 0) {
            $loteId = $this->remates->loteActual($negocio, 1, $this->sesion->get('usuarioId')) ?: $this->remates->ultimoLote($negocio);
        }
        $lote = $loteId ? $this->remates->lote($loteId, $negocio) : null;
        if (! $lote) {
            return Respuestas::redirigir('retirar_vencidos?respuesta=0');
        }
        $filas = $this->remates->listadoDecision((int) $lote->lote_id, $negocio, $lote->fk_tipo_compra, $lote->lote_estado === 'A');
        Documentos::cargarRemates();
        $pdf = new \FPDF('P', 'mm', 'letter');
        $pdf->AddPage();
        listadoDecisionRemate($pdf, $negocios->negocio((int) $negocio), $lote, $filas, $this->sesion->get('usuario'));

        return Documentos::enLinea($pdf, 'DecisionRemate_'.$lote->lote_id.'-'.date('ymdHis').'.pdf');
    }

    /**
     * Ids del POST compras ("1,2,3" o compras[]): enteros positivos sin repetir, máximo MAX_CONTRATOS.
     *
     * @return list<int>
     */
    private function compras(Request $request): array
    {
        $compras = $request->request->all()['compras'] ?? null;
        if (is_string($compras)) {
            $compras = $compras === '' ? [] : explode(',', $compras);
        }
        if (! is_array($compras)) {
            return [];
        }
        $ids = [];
        foreach ($compras as $id) {
            $id = is_scalar($id) ? trim((string) $id) : '';
            if (ctype_digit($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if (count($ids) > self::MAX_CONTRATOS) {
            throw new HttpResponseException(self::error('Demasiados contratos en una sola operación'));
        }

        return array_values($ids);
    }

    /** El lote con que se cargó la pantalla debe seguir abierto; si no, responde el error. */
    private function loteVigente(int $lotePost): int
    {
        $lote = $this->remates->loteActual($this->sesion->get('negocioId'), 1, $this->sesion->get('usuarioId'));
        if (! $lote) {
            throw new HttpResponseException(self::error('No hay contratos en proceso de remate'));
        }
        if ($lotePost > 0 && $lotePost !== $lote) {
            throw new HttpResponseException(self::error('El remate cambió mientras trabajaba (otro usuario lo retiró o lo rehízo). Recargue la pantalla'));
        }

        return $lote;
    }

    private static function error(string $mensaje): Response
    {
        return Respuestas::json(['ok' => false, 'mensaje' => $mensaje]);
    }
}
