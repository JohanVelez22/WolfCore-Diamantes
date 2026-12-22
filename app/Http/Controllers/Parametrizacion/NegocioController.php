<?php

namespace App\Http\Controllers\Parametrizacion;

use App\Http\Controllers\Controller;
use App\Services\Parametrizacion\NegocioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Información del Punto (permiso 76, lo exige el middleware): migrado de negocio/C_Negocios y C_GuardarNegocio
 * (Proyectodiamantes 3.9.0). Datos generales, impresión y reglas del negocio; los datos de facturación se
 * versionan en dipei.info_factura. El guardado de resoluciones (actualizar_resoluciones) sigue en CodeIgniter:
 * va con la facturación electrónica, que el dueño dejó para el final.
 */
class NegocioController extends Controller
{
    public function __construct(private SesionCi $sesion, private NegocioService $negocio) {}

    /** GET negocio: datos, impresión, reglas y resoluciones del negocio de la sesión. */
    public function index(): Response
    {
        $id = (int) $this->sesion->get('negocioId');
        $negocio = $this->negocio->datos($id);
        if ($negocio->factura == 't') {
            // En CodeIgniter las de facturación electrónica se piden con un tercer parámetro que el modelo no
            // recibe: salen iguales a las normales.
            $ventas = $this->negocio->resolucion($this->sesion->get('negocioId'), 'V');
            $sobre = $this->negocio->resolucion($this->sesion->get('negocioId'), 'S');
            $ventasFe = $ventas;
            $sobreFe = $sobre;
        } else {
            $ventas = ['fecha' => '', 'fechaFin' => '', 'codigo' => '', 'prefijo' => '', 'inicioFactura' => '', 'finFactura' => '', 'autorizaHabilita' => ''];
            $sobre = $ventas;
            $ventasFe = null;
            $sobreFe = null;
        }

        return response()->view('negocio.index', [
            'tittle' => 'Información del Punto',
            'negocio' => $negocio,
            'ventas' => $ventas,
            'sobre' => $sobre,
            'ventasFe' => $ventasFe,
            'sobreFe' => $sobreFe,
            'estados' => $this->negocio->estados(),
            'ciudades' => $this->negocio->ciudadesOpciones(),
            'linkActivo' => 76,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST actualizar_negocio: código, correo y ciudad en dipei.negocio; nombre, NIT, dirección, teléfono,
     * propietario y punto en una versión nueva de info_factura. Todo en una transacción.
     */
    public function guardarInfo(Request $request): Response
    {
        $alerta = 'error_datos();';
        if ($this->validos($request, ['Codigo_Negocio', 'NIT_Negocio', 'Nombre_Negocio', 'Punto_Negocio', 'Propietario_Negocio',
            'Telefono_Negocio', 'Direccion_Negocio', 'Municipio_Negocio'])) {
            $alerta = 'negocio_sin_actualizar();';
            DB::beginTransaction();
            try {
                $idNuevo = 0;
                $inactivadas = null;
                $vigente = $this->negocio->siCambiaInfoFactura([
                    'fk_negocio' => $this->sesion->get('negocioId'),
                    'negocio_nombre' => $request->post('Nombre_Negocio'),
                    'negocio_nit' => $request->post('NIT_Negocio'),
                    'negocio_direccion' => $request->post('Direccion_Negocio'),
                    'negocio_telefono' => $request->post('Telefono_Negocio'),
                    'negocio_propietario' => $request->post('Propietario_Negocio'),
                    'negocio_sucursal' => $request->post('Punto_Negocio'),
                    'info_estado' => true,
                ]);
                $filasNegocio = $this->negocio->actualizarNegocio([
                    'negocio_id' => $this->sesion->get('negocioId'),
                    'negocio_globus' => $request->post('Codigo_Negocio'),
                    'negocio_email' => $request->post('Email_Negocio'),
                    'fk_ciudad' => $request->post('Municipio_Negocio'),
                ]);
                if ($vigente) {
                    $inactivadas = $this->negocio->inactivarInfoFactura($vigente->info_id);
                    if ($inactivadas > 0) {
                        $idNuevo = $this->negocio->crearInfoFactura($this->version($vigente, [
                            'negocio_direccion' => $request->post('Direccion_Negocio'),
                            'negocio_nit' => $request->post('NIT_Negocio'),
                            'negocio_nombre' => $request->post('Nombre_Negocio'),
                            'negocio_propietario' => $request->post('Propietario_Negocio'),
                            'negocio_sucursal' => $request->post('Punto_Negocio'),
                            'negocio_telefono' => $request->post('Telefono_Negocio'),
                        ]));
                    }
                }
                if ($inactivadas > 0 && $idNuevo <= 0) {
                    throw new \RuntimeException('Versión anterior inactivada sin la nueva');
                }
                DB::commit();
                if ($idNuevo > 0 || $filasNegocio > 0) {
                    $alerta = 'negocio_actualizado();';
                }
            } catch (Throwable) {
                DB::rollBack();
                logger()->error('guardarInfoNegocio: no se guardaron los datos del negocio '.(int) $this->sesion->get('negocioId').'.');
                $this->sesion->flash('error', 'No se pudieron guardar los datos del negocio.');
                $alerta = 'error_datos();';
            }
        }

        return $this->volver($alerta);
    }

    /** POST actualizar_impresion: pies legales y comercial (versión nueva de info_factura) e impresora POS. */
    public function guardarImpresion(Request $request): Response
    {
        $alerta = 'error_datos();';
        if ($this->validos($request, ['No_Gravados_Negocio', 'Gravados_Negocio', 'Comercial_Negocio', 'Impresora_Negocio'])) {
            $alerta = 'negocio_sin_actualizar();';
            $vigente = $this->negocio->siCambiaInfoFactura([
                'fk_negocio' => $this->sesion->get('negocioId'),
                'pie_legal_no_gravados' => $request->post('No_Gravados_Negocio'),
                'pie_legal_gravados' => $request->post('Gravados_Negocio'),
                'pie_comercial' => $request->post('Comercial_Negocio'),
                'info_estado' => true,
            ]);
            $filasNegocio = $this->negocio->actualizarNegocio([
                'negocio_id' => $this->sesion->get('negocioId'),
                'impresora_pos' => $request->post('Impresora_Negocio'),
            ]);
            $idNuevo = $vigente ? $this->nuevaVersion($vigente, [
                'pie_comercial' => $request->post('Comercial_Negocio'),
                'pie_legal_gravados' => $request->post('Gravados_Negocio'),
                'pie_legal_no_gravados' => $request->post('No_Gravados_Negocio'),
            ]) : 0;
            if ($idNuevo > 0 || $filasNegocio > 0) {
                $alerta = 'negocio_actualizado();';
            }
        }

        return $this->volver($alerta);
    }

    /** POST actualizar_reglas: plazo, sobrecosto, consecutivo manual e IVA (dipei.negocio) y régimen (info_factura). */
    public function guardarReglas(Request $request): Response
    {
        $alerta = 'error_datos();';
        if ($this->validos($request, ['Meses_Plazo', 'Porcentaje_Compra', 'Consecutivo_Negocio', 'Regimen_Negocio'])) {
            $alerta = 'negocio_sin_actualizar();';
            $vigente = $this->negocio->siCambiaInfoFactura([
                'fk_negocio' => $this->sesion->get('negocioId'),
                'negocio_regimen' => $request->post('Regimen_Negocio'),
            ]);
            $filasNegocio = $this->negocio->actualizarNegocio([
                'negocio_id' => $this->sesion->get('negocioId'),
                'negocio_plazo' => $request->post('Meses_Plazo'),
                'negocio_sobre' => $request->post('Porcentaje_Compra'),
                'negocio_manual' => $request->post('Consecutivo_Negocio'),
                'estado_iva' => $request->post('iva_Negocio_Activo'),
            ]);
            $idNuevo = $vigente ? $this->nuevaVersion($vigente, ['negocio_regimen' => $request->post('Regimen_Negocio')]) : 0;
            if ($idNuevo > 0 || $filasNegocio > 0) {
                $alerta = 'negocio_actualizado();';
            }
        }

        return $this->volver($alerta);
    }

    /**
     * Inactiva la versión vigente de info_factura y crea la nueva con los cambios. Devuelve el id nuevo o 0.
     *
     * @param  array<string, mixed>  $cambios
     */
    private function nuevaVersion(stdClass $vigente, array $cambios): int
    {
        if ($this->negocio->inactivarInfoFactura($vigente->info_id) <= 0) {
            return 0;
        }

        return $this->negocio->crearInfoFactura($this->version($vigente, $cambios));
    }

    /**
     * Columnas de la versión nueva de info_factura: las vigentes con los cambios, en el orden de CodeIgniter.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function version(stdClass $vigente, array $cambios): array
    {
        return array_merge([
            'fk_negocio' => $this->sesion->get('negocioId'),
            'negocio_direccion' => $vigente->direccion,
            'negocio_nit' => $vigente->nit,
            'negocio_nombre' => $vigente->nombre,
            'negocio_propietario' => $vigente->propietario,
            'negocio_regimen' => $vigente->regimen,
            'negocio_sucursal' => $vigente->sucursal,
            'negocio_telefono' => $vigente->telefono,
            'pie_comercial' => $vigente->pie_comercial,
            'pie_legal_gravados' => $vigente->pie_legal_gravados,
            'pie_legal_no_gravados' => $vigente->pie_legal_no_gravados,
        ], $cambios);
    }

    /**
     * form_validation de CodeIgniter con la regla required.
     *
     * @param  list<string>  $campos
     */
    private function validos(Request $request, array $campos): bool
    {
        if ($request->post() === []) {
            return false;
        }
        foreach ($campos as $campo) {
            $valor = $request->post($campo);
            if (is_array($valor) ? $valor === [] : trim((string) $valor) === '') {
                return false;
            }
        }

        return true;
    }

    private function volver(string $alerta): Response
    {
        $this->sesion->flash('alerta', csp_script($alerta));

        return Respuestas::refrescar(base_url('negocio'));
    }
}
