<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Services\Compras\ComprasVencidasService;
use App\Services\Imprimibles\TiquetesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Pdf\Documentos;
use App\Support\Respuestas;
use App\Support\Vista;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Botones de Vencidos › Proceso de remate: listar (PDF), poner en remate, retiro automático y cancelar remate. Migrado de
 * compras/C_ComprasVencidas (Proyectodiamantes 3.9.0). Los permisos (29; 29 o 38; 29, 38 o 60) los exigen los middleware
 * de la ruta. Las respuestas AJAX son el JSON con la alerta, como texto HTML (CodeIgniter hace die(json_encode())).
 */
class ComprasVencidasController extends Controller
{
    /** Valor de gruposVencidos → grupo de dipei.fn_compras_vencidas (otro valor: NULL). */
    private const GRUPOS = ['electro' => 1, 'oro' => 2, 'todos' => 3, 'vehiculos' => 4];

    public function __construct(private SesionCi $sesion, private ComprasVencidasService $vencidas) {}

    /**
     * POST listar_vencidas: PDF (descarga) con los contratos vencidos al día anterior a fechaVencidos, agrupados por
     * parámetro de vencimiento; corte el 17 del mes anterior a ese día. Sin contratos vuelve a la pantalla con respuesta=0.
     */
    public function listar(Request $request, TiquetesService $negocios): Response
    {
        $post = $request->request;
        $fecha2 = date_add(new DateTime((string) $post->get('fechaVencidos')), date_interval_create_from_date_string('-1 days'));
        $fecha = $fecha2->format('Y-m-d');
        $fecha3 = date_add($fecha2, date_interval_create_from_date_string('-1 month'));
        [$ano, $mes] = explode('-', $fecha3->format('Y-m-d'));
        $fechaCorte = $ano.'/'.$mes.'/17';
        $grupos = self::GRUPOS[(string) $post->get('gruposVencidos')] ?? null;
        $tiposCompras = $post->get('tiposVencidos');
        $negocio = $this->sesion->get('negocioId');
        $listado = [];
        $compras = [];
        foreach ((array) $this->vencidas->parametros($tiposCompras) as $parametro) {
            $filas = $this->vencidas->vencidas($fecha, $negocio, $tiposCompras, $parametro->parametro_meses, $parametro->parametro_desde,
                $parametro->parametro_hasta, $grupos, $fechaCorte);
            if ($filas) {
                $listado[] = ['index', $parametro->parametro_meses, $parametro->parametro_desde, $parametro->parametro_hasta];
                foreach ($filas as $fila) {
                    foreach ((array) $fila as $registro) {
                        $columnas = explode(',', str_replace(['(', ')'], '', (string) $registro));
                        $compras[] = $columnas[0];
                        $listado[] = $columnas;
                    }
                }
            }
        }
        if (! $compras) {
            return Respuestas::redirigir('compras_vencidas_restriccion?respuesta=0');
        }
        $detalles = $this->vencidas->detalles($compras, $grupos);
        Documentos::cargar();
        $pdf = new \FPDF('P', 'mm', 'letter');
        $momento = date('ymdHis');
        $pdf->AddPage();
        detalladoVencidos($pdf, $negocios->negocio((int) $negocio), $listado, $detalles, $tiposCompras);

        return Documentos::descarga($pdf, 'ListarVencidos_'.$negocio.'-'.$momento.'.pdf');
    }

    /** POST rematar: proceso de remate del tipo a la fecha de vencidos (estado 8 y lote abierto). */
    public function rematar(Request $request): Response
    {
        $resultado = $this->vencidas->procesoRemate($this->sesion->get('negocioId'), $request->request->get('tiposVencidos'),
            $request->request->get('fechaVencidos'), $this->sesion->get('usuarioId'));

        return self::alerta($resultado > 0 ? 'Contratos puestos en proceso de remate' : 'No hay contratos vencidos');
    }

    /** POST retirar_vencidas: retiro automático de los contratos en remate del tipo con la fecha de trabajo. */
    public function retirar(Request $request): Response
    {
        $resultado = $this->vencidas->retirarVencidas($request->request->get('tiposRetiros'), $this->sesion->get('negocioId'),
            $this->sesion->get('usuarioId'), $this->sesion->get('fechaUsuario'));
        if ($resultado > 0) {
            return self::alerta('Se retiraron '.(int) $resultado.' contratos exitosamente');
        }

        return self::alerta($resultado == -999 ? 'El retiro automático solo está habilitado para compras normales' : 'No hay contratos para retirar');
    }

    /**
     * compras/C_ComprasVencidas/consultarRetirosVencidos (AJAX): retiros por remate del día y tipo en el negocio, con la
     * casilla para imprimirlos. Sin AJAX o sin fecha y tipo no responde nada.
     */
    public function retirosVencidos(Request $request): Response
    {
        $post = $request->request;
        if (! Vista::esAjax($request) || empty($post->get('fechaVencidos')) || empty($post->get('tipoVencidos'))) {
            return response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        $retiros = [];
        $item = 1;
        foreach ($this->vencidas->retirosRemate($post->get('fechaVencidos'), $post->get('tipoVencidos'), $this->sesion->get('negocioId')) as $row) {
            $retiros[] = [
                'imprimir' => '<label class="c-checkbox"><input type="checkbox" name="idRetiro'.$item.'" value="'.$row->retiro_id.'" checked="checked"><span class="fa fa-print"></span></label>',
                'compra' => $row->compra_compra,
                'descripcion' => $row->deco_descrip,
                'valor' => number_format((float) $row->compra_valactual),
                'sobrecosto' => number_format((float) $row->retiro_valor_sobre),
                'total' => number_format((float) $row->retiro_valor_total),
            ];
            $item++;
        }

        return response(json_encode($retiros), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** cancelar_remate: solo por POST; devuelve a vigentes los contratos en remate y cancela el lote abierto. */
    public function cancelar(Request $request): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return response(json_encode(['error' => csp_script(' swal("Informacion!!","No se canceló el remate: actualice la página e intente de nuevo.","warning");')]),
                405, ['Allow' => 'POST', 'Content-Type' => 'text/html; charset=UTF-8']);
        }
        $negocio = $this->sesion->get('negocioId');
        $resultado = $this->vencidas->cancelarRemate($negocio);
        $this->vencidas->cancelarLotes($negocio, $this->sesion->get('usuarioId'));

        return self::alerta($resultado ? 'Remate Cancelado' : 'No hay remate para cancelar');
    }

    private static function alerta(string $mensaje): Response
    {
        return response(json_encode(['error' => csp_script(' swal("Informacion!!","'.$mensaje.'","info");')]), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
