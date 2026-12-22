<?php

namespace App\Http\Controllers\Planos;

use App\Http\Controllers\Controller;
use App\Services\Planos\PlanCuentasService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Planos\Planos;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opciones › Plan de Cuentas (permiso 90, lo exige el middleware), migrado de archivos_planos/C_PlanCuentas
 * (Proyectodiamantes 3.9.0): catálogo de cuentas contables (PUC) de los archivos planos; crear, modificar,
 * activar/inactivar, eliminar si no está en uso, ver dónde se usa, revisar parámetros y cuadrar los planos de un
 * rango. Las acciones son AJAX (si no, 404) y responden JSON {ok, mensaje, avisos[], ...}.
 */
class PlanCuentasController extends Controller
{
    public function __construct(private SesionCi $sesion, private PlanCuentasService $cuentas) {}

    /** GET plan_cuentas: catálogo, revisión de parámetros y formulario de cuadre. */
    public function index(): Response
    {
        Planos::cargar();
        $cuentas = $this->cuentas->listar();
        $nombres = [];
        foreach ($cuentas as $c) {
            $nombres[$c->cuenta_codigo] = $c->cuenta_nombre;
        }

        return response()->view('planos.plan_cuentas', [
            'cuentas' => $cuentas,
            'nombres' => $nombres,
            'fijas' => planos_cuentas_fijas(),
            'hallazgos' => $this->cuentas->revisar($this->sesion->get('negocioId')),
            'tittle' => 'Plan de Cuentas',
            'linkActivo' => 90,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /**
     * POST plan_cuentas_guardar: crea (sin id) o modifica (con id) una cuenta. Campos: id, codigo, nombre,
     * naturaleza (D/C), observacion, confirmar (1 = acepta los avisos). Con avisos sin confirmar no guarda.
     */
    public function guardar(Request $request): Response
    {
        $this->soloAjax($request);
        $id = (int) $request->post('id');
        $actual = $id ? $this->cuentas->obtener($id) : null;
        if ($id && ! $actual) {
            return $this->responder(false, 'La cuenta no existe.');
        }
        $datos = [
            'cuenta_codigo' => (string) preg_replace('/\s+/', '', (string) $request->post('codigo')),
            'cuenta_nombre' => mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $request->post('nombre')))),
            'cuenta_naturaleza' => strtoupper(trim((string) $request->post('naturaleza'))),
            'cuenta_observacion' => trim((string) $request->post('observacion')),
        ];
        $v = $this->cuentas->validar($datos, $actual);
        if ($v['errores']) {
            return $this->responder(false, implode(' ', $v['errores']));
        }
        if ($v['avisos'] && $request->post('confirmar') !== '1') {
            return $this->responder(false, 'Revise antes de guardar.', ['confirmar' => true, 'avisos' => $v['avisos']]);
        }
        $datos['cuenta_observacion'] = $datos['cuenta_observacion'] === '' ? null : $datos['cuenta_observacion'];
        if ($actual) {
            $this->cuentas->actualizar($id, $datos);

            return $this->responder(true, 'Cuenta '.$datos['cuenta_codigo'].' modificada.', ['avisos' => $v['avisos']]);
        }
        $nuevo = $this->cuentas->crear($datos);

        return $this->responder(true, 'Cuenta '.$datos['cuenta_codigo'].' creada.', ['id' => $nuevo, 'avisos' => $v['avisos']]);
    }

    /**
     * POST plan_cuentas_estado: activa o inactiva una cuenta. Campos: id, activa (1/0). Inactivar una cuenta en
     * uso se permite (los planos la siguen usando) y se avisa.
     */
    public function estado(Request $request): Response
    {
        $this->soloAjax($request);
        $cuenta = $this->cuentas->obtener($request->post('id'));
        if (! $cuenta) {
            return $this->responder(false, 'La cuenta no existe.');
        }
        $activa = $request->post('activa') === '1';
        $this->cuentas->actualizar($cuenta->cuenta_contable_id, ['cuenta_estado' => $activa]);
        $usos = count($this->cuentas->usos($cuenta->cuenta_contable_id));
        $avisos = (! $activa && $usos) ? ['Sigue en '.$usos.' parámetro(s): los planos la siguen usando, pero ya no se puede elegir en parámetros nuevos. Cámbiela en Parámetros Planos.'] : [];

        return $this->responder(true, 'Cuenta '.$cuenta->cuenta_codigo.($activa ? ' activada.' : ' inactivada.'), ['avisos' => $avisos]);
    }

    /** POST plan_cuentas_eliminar: elimina una cuenta sin uso (en uso o fija del generador: sugiere inactivarla). */
    public function eliminar(Request $request): Response
    {
        $this->soloAjax($request);
        Planos::cargar();
        $cuenta = $this->cuentas->obtener($request->post('id'));
        if (! $cuenta) {
            return $this->responder(false, 'La cuenta no existe.');
        }
        $usos = count($this->cuentas->usos($cuenta->cuenta_contable_id));
        if ($usos > 0) {
            return $this->responder(false, 'La cuenta '.$cuenta->cuenta_codigo.' está en uso en '.$usos.' parámetro(s): no se puede eliminar. Puede inactivarla.', ['inactivar' => true]);
        }
        if (isset(planos_cuentas_fijas()[$cuenta->cuenta_codigo])) {
            return $this->responder(false, 'La cuenta '.$cuenta->cuenta_codigo.' la usa el generador de planos por su código: no se puede eliminar. Puede inactivarla.', ['inactivar' => true]);
        }
        $this->cuentas->eliminar($cuenta->cuenta_contable_id);

        return $this->responder(true, 'Cuenta '.$cuenta->cuenta_codigo.' eliminada.');
    }

    /** POST plan_cuentas_usos: parámetros y usos fijos de una cuenta. Campo: id. */
    public function usos(Request $request): Response
    {
        $this->soloAjax($request);
        Planos::cargar();
        $cuenta = $this->cuentas->obtener($request->post('id'));
        if (! $cuenta) {
            return $this->responder(false, 'La cuenta no existe.');
        }
        $filas = [];
        foreach ($this->cuentas->usos($cuenta->cuenta_contable_id) as $u) {
            $filas[] = [
                'id' => (int) $u->caja_parametros_id,
                'archivo' => PlanCuentasService::$archivos[$u->cuenta_tipo] ?? 'Tipo '.$u->cuenta_tipo,
                'operacion' => $u->caja_operacion.($u->operacion_nombre ? ' · '.$u->operacion_nombre : ''),
                'detalle' => $u->descripcion,
                'lado' => $u->debito === 't' ? 'Débito' : 'Crédito',
                'campo' => PlanCuentasService::$camposCaja[$u->campo_caja] ?? $u->campo_caja,
                'negocio' => $u->negocio_globus ?: 'TODOS',
            ];
        }
        $fijas = planos_cuentas_fijas();

        return $this->responder(true, '', [
            'codigo' => $cuenta->cuenta_codigo,
            'nombre' => $cuenta->cuenta_nombre,
            'usos' => $filas,
            'fijos' => $fijas[$cuenta->cuenta_codigo] ?? [],
        ]);
    }

    /** POST plan_cuentas_cuadre: cuadre débito = crédito por comprobante de los tres planos (hasta 92 días). */
    public function cuadre(Request $request): Response
    {
        $this->soloAjax($request);
        $fi = (string) $request->post('fechaInicial');
        $ff = (string) $request->post('fechaFinal');
        $ti = strtotime($fi);
        $tf = strtotime($ff);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fi) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ff) || ! $ti || ! $tf) {
            return $this->responder(false, 'Indique las dos fechas.');
        }
        if ($tf < $ti || ($tf - $ti) > 92 * 86400) {
            return $this->responder(false, 'El rango debe ser de hasta 92 días y la fecha final no puede ser anterior a la inicial.');
        }

        return $this->responder(true, '', ['archivos' => $this->cuentas->cuadre($fi, $ff, (int) $this->sesion->get('negocioId'))]);
    }

    /** Las acciones de esta pantalla solo se llaman por AJAX (si no, 404). */
    private function soloAjax(Request $request): void
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
    }

    /**
     * Respuesta JSON estándar de la pantalla: {ok, mensaje, avisos, ...extra}.
     *
     * @param  array<string, mixed>  $extra
     */
    private function responder(bool $ok, string $mensaje, array $extra = []): Response
    {
        return Respuestas::json(array_merge(['ok' => $ok, 'mensaje' => $mensaje, 'avisos' => []], $extra));
    }
}
