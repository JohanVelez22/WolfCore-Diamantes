<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Anular\AnularService;
use App\Services\Imprimibles\DuplicadosService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\ErrorOperacion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\Revision;
use App\Support\Peticiones\TipoPeticion;
use App\Support\Respuestas;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ola 4 · Anular (WCD-FEAT-048): compras/C_AnularCompras de Proyectodiamantes 3.9.0. Revierte una compra, renovación,
 * retroventa, venta, separado, abono o movimiento con la función dipei.fn_*_inactivar de cada una (AnularService).
 * Solo se anula una operación que consultar_operacion validó en la misma sesión compartida (dl_anulable, 15 minutos):
 * negocio, rango de fechas, estado y, en compras, sin renovaciones ni abonos. Ficha: docs/modulos/4-anular.md.
 */
class AnularController extends Controller
{
    /** Vigencia de una consulta de Anular: 15 minutos. */
    private const ANULABLE_SEGUNDOS = 900;

    /** @var array<int, string> */
    private const CLASES_RETIRO = [1 => 'RETROVENTA', 2 => 'VENTA', 3 => 'RETROVENTA MAYOR', 4 => 'RETROVENTA VEHICULO', 5 => 'VENTA MAYOR',
        -1 => 'RETROVENTA VENCIDA', -3 => 'RETROVENTA MAYOR VENCIDA', -4 => 'RETROVENTA VEHICULO VENCIDA'];

    /** @var array<int, string> */
    private const CLASES_PRORROGA = [1 => 'PRORROGA', 3 => 'PRORROGA MAYOR', 4 => 'PRORROGA VEHICULO'];

    /** @var array<int, string> */
    private const CLASES_SEPARADO = [2 => 'SEPARADO COMPRA DIRECTA', 5 => 'SEPARADO COMPRA DIRECTA MAYOR'];

    /** @var array<int, string> */
    private const CLASES_ABONO = [2 => 'ABONO COMPRA DIRECTA', 5 => 'ABONO COMPRA DIRECTA MAYOR'];

    /** @var array<int, string> */
    private const CLASES_MOVIMIENTO = [1 => 'INGRESO', 2 => 'EGRESO', 3 => 'EGRESO MAYOR', 4 => 'INGRESO MAYOR'];

    /** Estado de la compra que impide anularla => alerta del navegador (script de la pantalla). */
    private const ALERTAS_ESTADO = [2 => 'contrato_retirado', 8 => 'compra_proceso_remate', 4 => 'compra_vendida', 5 => 'compra_separado', 6 => 'compra_baja'];

    public function __construct(private AnularService $anular, private DuplicadosService $consultas, private SesionCi $sesion) {}

    /** Pantalla Anular con las resoluciones de facturación del negocio (permiso 49 en la ruta). */
    public function pantalla(): Response
    {
        return response()->view('compras.anular.anular', [
            'tittle' => 'Anular',
            'linkActivo' => 49,
            'sinMasScripts' => false,
            'resoluciones' => $this->consultas->resoluciones((int) $this->sesion->get('negocioId')),
        ]);
    }

    /**
     * AJAX consultar_operacion: busca la operación (codigo, tipo, clase, resolucion) y valida que se pueda anular.
     * Responde JSON con operacionID, fecha, valor y clase, o {error: script con la alerta}. Lo validado queda en la sesión.
     */
    public function consultar(Request $request): Response
    {
        $post = $request->request;
        $respuesta = null;
        if (empty($post->get('codigo')) || empty($post->get('tipo'))) {
            $respuesta = ['error' => csp_script(' error_datos();')];
        } else {
            $codigo = $post->get('codigo');
            $tipo = $post->get('tipo');
            $clase = $post->get('clase');
            $negocio = (int) $this->sesion->get('negocioId');
            $rango = [$this->sesion->get('fechaMin'), $this->sesion->get('fechaMax')];
            // Con una clase desconocida la respuesta queda nula, como en CodeIgniter
            if ($clase == 'compra') {
                $respuesta = $this->validarCompra($codigo, $tipo, $negocio, $rango);
            } elseif ($clase == 'retroventa' || $clase == 'venta') {
                $respuesta = $this->validarOperacion($this->datosRetiro($codigo, $tipo, $negocio, $post->get('resolucion')), self::clase(self::CLASES_RETIRO, $tipo, $clase), $rango);
            } elseif ($clase == 'renovacion') {
                $respuesta = $this->validarOperacion($this->datosProrroga($codigo, $tipo, $negocio, $post->get('resolucion')), self::clase(self::CLASES_PRORROGA, $tipo, $clase), $rango);
            } elseif ($clase == 'separado') {
                $respuesta = $this->validarOperacion($this->consultas->separado($codigo, $negocio, $tipo), self::clase(self::CLASES_SEPARADO, $tipo, $clase), $rango);
                // Regla A-1 (opción 3): con abonos activos primero se cancela el separado o se anulan sus abonos
                if (isset($respuesta['operacionID']) && $this->anular->abonosActivosSeparado($respuesta['operacionID']) > 0) {
                    $respuesta = ['error' => csp_script(' separado_con_abonos();')];
                }
            } elseif ($clase == 'abono') {
                $respuesta = $this->validarOperacion($this->consultas->abono($codigo, $negocio, $tipo), self::clase(self::CLASES_ABONO, $tipo, $clase), $rango);
            } elseif ($clase == 'movimiento') {
                $tipoCompra = ($tipo == 1 || $tipo == 2) ? 1 : 3;
                $tipoMovimiento = ($tipo == 1 || $tipo == 3) ? 1 : -1;
                $respuesta = $this->validarOperacion($this->consultas->movimiento($codigo, $negocio, $tipoMovimiento, $tipoCompra), self::clase(self::CLASES_MOVIMIENTO, $tipo, $clase), $rango);
            }
            if ($clase == 'retroventa' || $clase == 'renovacion') {
                $respuesta = $this->distinguirRenovacionYRetroventa($respuesta, $codigo, $tipo, $clase, $negocio, $post->get('resolucion'));
            }
            if (isset($respuesta['operacionID'])) {
                $this->recordar((string) $clase, $respuesta['operacionID'], $respuesta['operacionClase'], $negocio);
                if (Revision::activa($request)) {
                    // Modo revisión (WCD-REQ-003): número, fecha y valor para el resumen de la petición (clave aparte)
                    $detalle = (array) $this->sesion->get('wc_revision_anular');
                    $detalle[$clase.'|'.$respuesta['operacionID']] = ['codigo' => is_scalar($codigo) ? (string) $codigo : '',
                        'fecha' => (string) $respuesta['operacionFecha'], 'valor' => (float) $respuesta['operacionValor']];
                    $this->sesion->put('wc_revision_anular', array_slice($detalle, -20, null, true));
                }
            }
        }

        return response(json_encode($respuesta), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * POST anular_operacion: anula una operación validada en esta sesión con su motivo y vuelve a la pantalla con el
     * resultado. La validación no se borra al usarla: un segundo envío llega a la base y recibe "ya estaba anulada".
     */
    public function anular(Request $request): Response
    {
        $post = $request->request;
        if ($post->count() === 0) {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        $id = $post->get('operacionID');
        $operacion = $post->get('operacionTipo');
        $claseOperacion = $post->get('operacionClase');
        $usuario = $this->sesion->get('usuarioId');
        $negocio = $this->sesion->get('negocioId');
        $observacion = is_scalar($post->get('observacion')) ? (string) $post->get('observacion') : '';
        $validada = $this->validada($operacion, $id);
        if ($validada === null || $validada['clase'] !== (string) $claseOperacion || (int) $validada['negocio'] !== (int) $negocio) {
            return $this->volver('error', 'Consulte de nuevo la operación antes de anularla (la consulta venció o no corresponde).');
        }
        if (trim($observacion) === '') {
            return $this->volver('error', 'Escriba el motivo de la anulación.');
        }
        $conFactura = $this->sesion->get('factura') == 't';
        $anulacion = match ($operacion) {
            'compra' => 'compra',
            'retroventa' => $conFactura && $claseOperacion == 'RETROVENTA' ? 'retiro_factura' : 'retiro',
            'renovacion' => $claseOperacion == 'PRORROGA' && $conFactura ? 'prorroga_factura' : 'prorroga',
            'venta' => $claseOperacion == 'VENTA MAYOR' ? 'venta' : 'venta_factura',
            'movimiento' => 'movimiento',
            'separado' => 'separado',
            'abono' => 'abono',
            default => null,
        };
        // Regla A-1 (opción 3): se revisa otra vez por si entró un abono después de consultar
        if ($anulacion === 'separado' && $this->anular->abonosActivosSeparado($id) > 0) {
            return $this->volver('error', AnularService::AVISO_SEPARADO_CON_ABONOS);
        }
        // La factura puede ser de la otra operación (WCD-FIX-019): se revisa también aquí, antes de tocar la base
        $distinta = $anulacion === null ? null : $this->anular->operacionDistinta($anulacion, $id);
        if ($distinta !== null) {
            return $this->volver('error', $distinta);
        }
        if (Revision::activa($request) && $anulacion !== null) {
            return $this->enviarARevision($anulacion, (string) $operacion, $id, (string) $claseOperacion, $observacion);
        }
        try {
            $respuesta = $anulacion === null ? 0 : $this->anular->inactivar($anulacion, $id, $usuario, $negocio, $observacion);
        } catch (QueryException $e) {
            report($e);

            return $this->volver('error', ErrorOperacion::mensaje($e, 'No se pudo anular la operación. No se registró ningún cambio.'));
        }
        if ($respuesta === null) {
            return $this->volver('error', 'No se pudo anular la operación. No se registró ningún cambio.');
        }
        if ((string) $respuesta === '-998') {
            return $this->volver('error', 'Esta operación ya estaba anulada. No se hizo ningún cambio.');
        }
        if ($respuesta < 0) {
            return $this->volver('error', 'Operación fállida.');
        }

        return $this->volver('ok', 'Operación anulada correctamente.');
    }

    /**
     * Compra (contrato o compra directa) anulable: sin estado posterior, en el rango de fechas, sin renovaciones ni
     * abonos. Con varias filas decide la última, como en CodeIgniter.
     *
     * @param  array{0: mixed, 1: mixed}  $rango
     * @return array<string, mixed>
     */
    private function validarCompra(mixed $codigo, mixed $tipo, int $negocio, array $rango): array
    {
        $filas = $this->consultas->compras($codigo, $negocio, $tipo);
        if ($filas === []) {
            return ['error' => csp_script($this->anular->compraAnulada($codigo, $negocio, $tipo) // WCD-FIX-021
                ? " swal('Ya está anulado', '".js_texto(AnularService::avisoCompraAnulada($codigo))."', 'info');" : ' contrato_no_encontrado();')];
        }
        $respuesta = [];
        foreach ($filas as $fila) {
            $alerta = null;
            foreach (self::ALERTAS_ESTADO as $estado => $funcion) {
                if ($fila->estado_compra_id == $estado) {
                    $alerta = $funcion;
                    break;
                }
            }
            if ($alerta === null && ($fila->compra_fechaco < $rango[0] || $fila->compra_fechaco > $rango[1])) {
                $alerta = 'fecha_no_permitida';
            } elseif ($alerta === null && intval($fila->compra_valpro) > 0) {
                $alerta = 'contrato_con_renovaciones';
            } elseif ($alerta === null && intval($fila->compra_valabon) > 0) {
                $alerta = 'compra_con_abonos';
            }
            $respuesta = $alerta !== null ? ['error' => csp_script(' '.$alerta.'();')] : [
                'operacionFecha' => $fila->compra_fechaco,
                'operacionValor' => number_format((float) $fila->compra_valactual),
                'operacionClase' => $fila->descripcion_compra,
                'operacionID' => $fila->compra_id,
            ];
        }

        return $respuesta;
    }

    /**
     * Renovación y retroventa (WCD-FIX-019): si el número es de la otra operación se explica y no se deja anular; si es
     * de la elegida, la respuesta lleva el contrato y el cliente para leerlos antes de confirmar.
     *
     * @param  array<string, mixed>  $respuesta
     * @return array<string, mixed>
     */
    private function distinguirRenovacionYRetroventa(array $respuesta, mixed $codigo, mixed $tipo, string $clase, int $negocio, mixed $resolucion): array
    {
        $datos = $clase === 'retroventa' ? $this->datosRetiro($codigo, $tipo, $negocio, $resolucion) : $this->datosProrroga($codigo, $tipo, $negocio, $resolucion);
        if (! empty($datos)) {
            $porFactura = $tipo == 1 && $this->sesion->get('factura') == 't';
            $contratos = $this->anular->contratosDe($clase, $datos->id, $porFactura);
            if ($porFactura && ! in_array($clase, array_column($contratos, 'tipo'), true)) {
                return self::errorOperacionDistinta($clase, $contratos);
            }

            return isset($respuesta['operacionID']) ? $respuesta + ['operacionDetalle' => AnularService::detalleOperacion($clase, $contratos)] : $respuesta;
        }
        // No existe como la elegida: puede ser el número de la otra
        $otra = $clase === 'retroventa' ? 'renovacion' : 'retroventa';
        $tipoContrato = abs((int) $tipo);
        $datos = $otra === 'retroventa' ? $this->datosRetiro($codigo, $tipoContrato, $negocio, $resolucion) : $this->datosProrroga($codigo, $tipoContrato, $negocio, $resolucion);
        if (empty($datos)) {
            return $respuesta;
        }
        $contratos = array_values(array_filter($this->anular->contratosDe($otra, $datos->id, $tipoContrato === 1 && $this->sesion->get('factura') == 't'),
            fn (stdClass $fila) => $fila->tipo === $otra));

        return $contratos === [] ? $respuesta : self::errorOperacionDistinta($clase, $contratos);
    }

    /**
     * @param  list<stdClass>  $contratos
     * @return array{error: string}
     */
    private static function errorOperacionDistinta(string $clase, array $contratos): array
    {
        $titulos = ['renovacion' => 'No es una renovación', 'retroventa' => 'No es una retroventa'];

        return ['error' => csp_script(" swal('".$titulos[$clase]."', '".js_texto(AnularService::avisoOperacionDistinta($clase, $contratos))."', 'error');")];
    }

    /** Retroventa o venta: por la factura (negocio con facturación y tipo 1 o 2) o por el número de retiro (tipo negativo = vencida). */
    private function datosRetiro(mixed $codigo, mixed $tipo, int $negocio, mixed $resolucion): ?stdClass
    {
        if ($this->sesion->get('factura') == 't' && in_array($tipo, [1, 2])) {
            return $this->datosFactura($codigo, $tipo, $negocio, $resolucion);
        }

        return $this->consultas->retiro($codigo, $negocio, $tipo < 0 ? $tipo * -1 : $tipo);
    }

    /** Renovación: por la factura (tipo 1 en un negocio con facturación) o por el número de prórroga. */
    private function datosProrroga(mixed $codigo, mixed $tipo, int $negocio, mixed $resolucion): ?stdClass
    {
        if ($tipo == 1 && $this->sesion->get('factura') == 't') {
            return $this->datosFactura($codigo, $tipo, $negocio, $resolucion);
        }

        return $this->consultas->prorroga($codigo, $negocio, $tipo);
    }

    private function datosFactura(mixed $codigo, mixed $tipo, int $negocio, mixed $resolucion): ?stdClass
    {
        $id = $this->consultas->idFactura($codigo, $tipo, $negocio, $resolucion);

        return $id === null ? null : $this->consultas->factura($id);
    }

    /**
     * Operación existente, activa y dentro del rango de fechas del usuario.
     *
     * @param  array{0: mixed, 1: mixed}  $rango
     * @return array<string, mixed>
     */
    private function validarOperacion(?stdClass $datos, string $clase, array $rango): array
    {
        if (empty($datos)) {
            return ['error' => csp_script(' no_existe_operacion();')];
        }
        if ($datos->estado == 'false') {
            return ['error' => csp_script(' operacion_anulada();')];
        }
        if ($datos->fecha < $rango[0] || $datos->fecha > $rango[1]) {
            return ['error' => csp_script(' fecha_no_permitida();')];
        }

        return ['operacionFecha' => $datos->fecha, 'operacionID' => $datos->id, 'operacionValor' => $datos->valor, 'operacionClase' => $clase];
    }

    /**
     * Nombre de la operación para el tipo (comparación ==); con un tipo fuera de la lista se conserva la clase recibida.
     *
     * @param  array<int, string>  $clases
     */
    private static function clase(array $clases, mixed $tipo, mixed $clase): string
    {
        foreach ($clases as $codigo => $nombre) {
            if ($tipo == $codigo) {
                return $nombre;
            }
        }

        return (string) $clase;
    }

    /** Guarda en la sesión la operación validada (máximo 20; las vencidas se quitan). */
    private function recordar(string $tipo, mixed $id, mixed $clase, int $negocio): void
    {
        $lista = $this->vigentes();
        $lista[$tipo.'|'.$id] = ['clase' => (string) $clase, 'negocio' => $negocio, 'hasta' => time() + self::ANULABLE_SEGUNDOS];
        $this->sesion->put('dl_anulable', array_slice($lista, -20, null, true));
    }

    /** @return array{clase: string, negocio: int, hasta: int}|null */
    private function validada(mixed $tipo, mixed $id): ?array
    {
        $lista = $this->vigentes();
        $this->sesion->put('dl_anulable', $lista);
        $llave = (is_scalar($tipo) ? (string) $tipo : '').'|'.(is_scalar($id) ? (string) $id : '');

        return $lista[$llave] ?? null;
    }

    /** @return array<string, array{clase: string, negocio: int, hasta: int}> */
    private function vigentes(): array
    {
        $lista = $this->sesion->get('dl_anulable');
        $ahora = time();

        return array_filter(is_array($lista) ? $lista : [], fn ($v): bool => is_array($v) && isset($v['hasta']) && $v['hasta'] >= $ahora);
    }

    /** Modo revisión: la anulación validada queda como petición para un administrador; no se anula nada todavía. */
    private function enviarARevision(string $anulacion, string $operacion, mixed $id, string $clase, string $observacion): Response
    {
        $detalle = ((array) $this->sesion->get('wc_revision_anular'))[$operacion.'|'.$id] ?? [];
        try {
            $numero = app(PeticionesService::class)->crear(TipoPeticion::AnularOperacion,
                ['anulacion' => $anulacion, 'id' => $id, 'operacion' => $operacion, 'clase' => $clase] + $detalle, $observacion,
                (int) $this->sesion->get('usuarioId'), (string) $this->sesion->get('usuario'), (int) $this->sesion->get('negocioId'), 'anular');
        } catch (PeticionInvalida $error) {
            return $this->volver('error', $error->getMessage());
        }

        return $this->volver('ok', "Enviado a revisión (petición N.º {$numero}). Un administrador la aprobará o la rechazará y le llegará el aviso en la campana.");
    }

    private function volver(string $tipo, string $mensaje): Response
    {
        $this->sesion->flash($tipo, $mensaje);

        return Respuestas::redirigir('anular');
    }
}
