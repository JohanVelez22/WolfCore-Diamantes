<?php

namespace App\Http\Controllers\Planos;

use App\Http\Controllers\Controller;
use App\Services\Planos\PlanCuentasService;
use App\Services\Planos\PlanosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Archivos planos contables, migrado de archivos_planos/C_Planos (Proyectodiamantes 3.9.0):
 *  - Herramientas › Exportar a Plano (permiso 73): genera el CSV para contabilidad (Menor, Mayor, NIIF) en
 *    public/planos/<negocio>.csv de la carpeta pública de CodeIgniter (la misma de hoy: las dos aplicaciones
 *    entregan el mismo archivo) y lo descarga por descargar_plano.
 *  - Opciones › Parámetros Planos (permiso 81): qué cuenta usa cada operación de caja en cada archivo.
 * Los permisos los exige el middleware de cada ruta.
 */
class PlanosController extends Controller
{
    public function __construct(private SesionCi $sesion, private PlanosService $planos, private PlanCuentasService $cuentas, private Permisos $permisos) {}

    /** GET exportar_plano: formulario de generación. */
    public function exportar(): Response
    {
        return response()->view('planos.exportar', [
            'tittle' => 'Archivos Planos',
            'linkActivo' => 73,
            'sinMasScripts' => false,
        ]);
    }

    /** POST getPrefijoContable (AJAX): prefijo contable del negocio. Como el original, JSON con echo (text/html). */
    public function prefijoContable(Request $request): Response
    {
        $negocioId = $request->post('negocio_id');
        if (! $negocioId) {
            return $this->eco(['success' => false, 'message' => 'ID no válido']);
        }
        $prefijo = $this->planos->prefijoContable($negocioId);

        return $this->eco($prefijo !== null ? ['success' => true, 'prefijo_contable' => $prefijo] : ['success' => false, 'message' => 'No encontrado']);
    }

    /**
     * POST contables: genera el archivo plano del rango y redirige a exportar_plano?generados=1, que abre
     * descargar_plano. Campos: fechaInicial, fechaFinal, tipo (1 Menor, 2 Mayor, 3 NIIF, 4 NIIF todos), prefijo,
     * consecutivoInicial, negocioId (vacío = el de la sesión; otro debe estar en su lista).
     */
    public function contables(Request $request): Response
    {
        if ($request->post() === []) {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        $fechaInicial = $request->post('fechaInicial');
        $fechaFinal = $request->post('fechaFinal');
        $tipo = $request->post('tipo');
        $prefijo = strtoupper((string) $request->post('prefijo'));
        $consecutivoInicial = $request->post('consecutivoInicial');
        $solicitado = $request->post('negocioId') ?: null;
        if ($solicitado !== null && ! $this->permisos->negocioPermitido($solicitado)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $negocioId = $solicitado === null ? (int) $this->sesion->get('negocioId') : (int) $solicitado;

        if (empty(trim($prefijo))) {
            $this->sesion->flash('alerta', 'No ha ingresado un prefijo.');

            return Respuestas::redirigir('exportar_plano?generados');
        }

        if ($this->planos->generar($tipo, $fechaInicial, $fechaFinal, $negocioId, $prefijo, $consecutivoInicial, $this->rutaArchivo($negocioId)) > 0) {
            // Se registra el periodo exportado: Modificar Movimientos advierte si una corrección cae en él
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fechaInicial) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fechaFinal)) {
                $this->planos->registrarExportacion($negocioId, (int) $tipo, $fechaInicial, $fechaFinal, (int) $this->sesion->get('usuarioId'));
            }
            $this->sesion->flash('ok', 'Archivos generados.');
        } else {
            $this->sesion->flash('alerta', 'No se encuentran registros.');
        }

        return Respuestas::redirigir('exportar_plano?generados=1');
    }

    /** GET descargar_plano: descarga el último archivo plano generado para el punto de la sesión. */
    public function descargar(): Response
    {
        $negocioId = (int) $this->sesion->get('negocioId');
        $archivo = $this->rutaArchivo($negocioId);
        if (! is_file($archivo)) {
            abort(404);
        }
        $datos = (string) file_get_contents($archivo);
        if ($datos === '') {
            // force_download() de CodeIgniter no envía nada si el archivo está vacío
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        // force_download($nombre, $datos, TRUE): MIME de config/mimes.php para csv (PHP y Symfony le agregan el charset)
        return response($datos, 200, [
            'Content-Type' => 'text/x-comma-separated-values',
            'Content-Disposition' => 'attachment; filename="'.$negocioId.'.csv"',
            'Expires' => '0',
            'Content-Transfer-Encoding' => 'binary',
            'Content-Length' => (string) strlen($datos),
            'Cache-Control' => 'private, no-transform, no-store, must-revalidate',
        ]);
    }

    /** GET parametros: parámetros por archivo, formulario y revisión contable. */
    public function parametros(): Response
    {
        return response()->view('planos.parametros', [
            'parametros' => $this->planos->parametros(),
            'operaciones' => $this->planos->operaciones(),
            'cuentas' => $this->cuentas->cuentasMovimiento(),
            'hallazgos' => $this->cuentas->revisar($this->sesion->get('negocioId')),
            'verPlanCuentas' => $this->permisos->tiene(90),
            'tittle' => 'Parámetros Archivos Planos',
            'linkActivo' => 81,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /**
     * POST parametros_guardar (AJAX): crea (sin id) o modifica (con id) un parámetro. Campos: id, operacion,
     * descripcion, cuentaId, tipoCuenta (1-3), debito (1/0), cajaCampo (0-3), negocio ('' todos o el de la sesión).
     * Al modificar no cambian la operación ni el negocio. Respuesta JSON {ok, mensaje}.
     */
    public function guardarParametro(Request $request): Response
    {
        $this->soloAjax($request);
        $id = (int) $request->post('id');
        $actual = $id ? $this->planos->parametro($id) : null;
        if ($id && ! $actual) {
            return $this->responder(false, 'El parámetro no existe.');
        }
        $operaciones = $this->planos->operaciones();
        $operacion = $actual ? (int) $actual->caja_operacion : $request->post('operacion');
        $negocioSesion = (int) $this->sesion->get('negocioId');
        $negocio = $actual ? $actual->fk_negocio : $request->post('negocio');
        $data = [
            'descripcion' => mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $request->post('descripcion')))),
            'fk_cuenta_contable' => (int) $request->post('cuentaId'),
            'cuenta_tipo' => (int) $request->post('tipoCuenta'),
            'debito' => $request->post('debito'),
            'campo_caja' => $request->post('cajaCampo'),
        ];
        $errores = [];
        if (! preg_match('/^\d+$/', (string) $operacion) || ! isset($operaciones[(int) $operacion])) {
            $errores[] = 'Elija la operación de caja.';
        }
        if ($data['descripcion'] === '' || mb_strlen($data['descripcion']) > 50) {
            $errores[] = 'Escriba el detalle (hasta 50 caracteres): es el texto que sale en el plano.';
        }
        if (! isset(PlanCuentasService::$archivos[$data['cuenta_tipo']])) {
            $errores[] = 'Elija el archivo plano (Menores, Mayores o NIIF).';
        }
        if (! in_array($data['debito'], ['1', '0'], true)) {
            $errores[] = 'Indique si va al débito o al crédito.';
        }
        if (! in_array((string) $data['campo_caja'], ['0', '1', '2', '3'], true)) {
            $errores[] = 'Elija la columna de caja de donde sale el valor.';
        }
        if (! $actual && $negocio !== '' && (int) $negocio !== $negocioSesion) {
            $errores[] = 'Negocio no válido.';
        }
        $cuenta = $this->cuentas->obtener($data['fk_cuenta_contable']);
        if (! $cuenta) {
            $errores[] = 'Elija una cuenta del Plan de Cuentas.';
        } else {
            if (strlen($cuenta->cuenta_codigo) < 6) {
                $errores[] = 'La cuenta '.$cuenta->cuenta_codigo.' es de título: elija una subcuenta o auxiliar (6 u 8 dígitos).';
            }
            // Una cuenta inactiva solo se acepta si el parámetro ya la tenía
            if ($cuenta->cuenta_estado !== 't' && (! $actual || (int) $actual->fk_cuenta_contable !== (int) $cuenta->cuenta_contable_id)) {
                $errores[] = 'La cuenta '.$cuenta->cuenta_codigo.' está inactiva.';
            }
        }
        if ($errores) {
            return $this->responder(false, implode(' ', $errores));
        }
        $data['debito'] = $data['debito'] === '1';
        $data['campo_caja'] = (int) $data['campo_caja'];
        $data['caja_operacion'] = (int) $operacion;
        $data['fk_negocio'] = ($negocio === '' || $negocio === null) ? null : (int) $negocio;
        $duplicado = $this->planos->parametroDuplicado($data, $id);
        if ($duplicado) {
            return $this->responder(false, 'Ya existe el parámetro #'.$duplicado.' con la misma operación, archivo, cuenta, lado y columna: el valor saldría dos veces en el plano.');
        }
        if ($actual) {
            unset($data['caja_operacion'], $data['fk_negocio']);
            $this->planos->editarParametro($data, $id);

            return $this->responder(true, 'Parámetro #'.$id.' modificado.');
        }
        $this->planos->crearParametro($data);

        return $this->responder(true, 'Parámetro creado.');
    }

    /** POST parametros_eliminar (AJAX): elimina un parámetro. Campo: id. */
    public function eliminarParametro(Request $request): Response
    {
        $this->soloAjax($request);
        $id = (int) $request->post('id');
        if (! $id || ! $this->planos->parametro($id)) {
            return $this->responder(false, 'El parámetro no existe.');
        }
        $this->planos->eliminarParametro($id);

        return $this->responder(true, 'Parámetro #'.$id.' eliminado.');
    }

    /** Ruta del archivo plano del negocio: FCPATH.'public/planos/<negocio>.csv' de CodeIgniter. */
    private function rutaArchivo(int $negocioId): string
    {
        return rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\').'/public/planos/'.$negocioId.'.csv';
    }

    /** Las acciones de parámetros solo se llaman por AJAX (si no, 404). */
    private function soloAjax(Request $request): void
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
    }

    /** Respuesta JSON {ok, mensaje}. */
    private function responder(bool $ok, string $mensaje): Response
    {
        return Respuestas::json(['ok' => $ok, 'mensaje' => $mensaje]);
    }

    /**
     * echo json_encode() de CodeIgniter: JSON con el Content-Type por defecto (text/html).
     *
     * @param  array<string, mixed>  $datos
     */
    private function eco(array $datos): Response
    {
        return response((string) json_encode($datos), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
