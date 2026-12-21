<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\PrevencimientosService;
use App\Services\Remates\ConceptosRemateService;
use App\Services\Sistema\ConfiguracionService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Centro de Configuración, acciones AJAX (permiso 128 por el middleware; las que modifican exigen además el
 * 129): migradas de sistema/C_Configuracion (Proyectodiamantes 3.9.0). Ajustes de dipei.configuracion, vista
 * previa del aviso de vencimiento, reglas de vencidos y conceptos de remate. La pantalla (centro_configuracion)
 * y su panel de estado (configuracion_estado) siguen en CodeIgniter: dependen de Respaldos, Estado del Sistema,
 * facturación y Plan de Cuentas, que aún no están migrados.
 */
class ConfiguracionController extends Controller
{
    public function __construct(private SesionCi $sesion, private Permisos $permisos, private ConfiguracionService $configuracion) {}

    /**
     * POST configuracion_guardar: ajuste[clave] = valor (solo los que se envían) y motivo opcional. Todo o nada:
     * si un valor no es válido no se guarda ninguno.
     */
    public function guardar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }
        $ajustes = $request->post('ajuste');
        if (! is_array($ajustes) || ! $ajustes) {
            return Gerencia::json(['ok' => false, 'mensaje' => 'No llegó ningún ajuste para guardar.']);
        }
        $motivo = trim((string) preg_replace('/\s+/', ' ', (string) $request->post('motivo')));

        return Gerencia::json($this->configuracion->guardar($ajustes, $this->sesion->get('usuarioId'), (string) $request->ip(), $motivo));
    }

    /**
     * POST configuracion_vista_previa: el aviso de vencimiento con la plantilla recibida para dos contratos de
     * ejemplo (por vencer y vencido), con el nombre y el teléfono del punto; valida como al guardar.
     */
    public function vistaPrevia(Request $request, Configuracion $ajustes, Gerencia $gerencia): Response
    {
        Gerencia::soloAjax($request);
        $fila = $ajustes->fila('aviso_texto');
        $plantilla = (string) $request->post('plantilla');
        if ($fila) {
            [$ok, $v] = Configuracion::validar($fila, $plantilla);
            if (! $ok) {
                return Gerencia::json(['ok' => false, 'mensaje' => $v]);
            }
            $plantilla = $v;
        }
        $ejemplos = [];
        foreach ([['Por vencer (en 5 días)', 5], ['Vencido (hace 3 días)', -3]] as $e) {
            $c = (object) ['cliente' => 'MARÍA FERNANDA GÓMEZ', 'numero' => '58110',
                'vence' => date('Y-m-d', (int) strtotime($gerencia->fechaTrabajo().' '.($e[1] >= 0 ? '+' : '').$e[1].' day')),
                'dias' => $e[1], 'valor_prorroga' => 45000];
            $texto = PrevencimientosService::textoAviso($c, $this->sesion->get('negocio'), $this->sesion->get('negocioTelefono'), $plantilla);
            $ejemplos[] = ['titulo' => $e[0], 'texto' => $texto, 'caracteres' => mb_strlen($texto)];
        }

        return Gerencia::json(['ok' => true, 'ejemplos' => $ejemplos]);
    }

    /** POST configuracion_vencidos_guardar: crea (id 0) o cambia una regla de vencidos. */
    public function vencidosGuardar(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($this->configuracion->guardarParametroVencido($request->post('id'), $request->post('tipo'), $request->post('desde'),
            $request->post('hasta'), $request->post('meses'), $this->sesion->get('negocioId')));
    }

    /** POST configuracion_vencidos_activo: activa (1) o desactiva (otro valor) una regla. */
    public function vencidosActivo(Request $request): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($this->configuracion->activarParametroVencido((int) $request->post('id'), $request->post('activo') === '1'));
    }

    /** POST configuracion_conceptos_guardar: crea (id 0) o cambia un concepto de remate. */
    public function conceptosGuardar(Request $request, ConceptosRemateService $conceptos): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($conceptos->guardar((int) $request->post('id'), $request->post('nombre'), $request->post('orden')));
    }

    /** POST configuracion_conceptos_activo: activa (1) o desactiva (otro valor) un concepto de remate. */
    public function conceptosActivo(Request $request, ConceptosRemateService $conceptos): Response
    {
        Gerencia::soloAjax($request);
        if (! $this->permisos->tiene(129)) {
            return Respuestas::denegar($request, 'dashboard');
        }

        return Gerencia::json($conceptos->activar((int) $request->post('id'), $request->post('activo') === '1'));
    }
}
