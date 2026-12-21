<?php

namespace App\Http\Controllers\Imprimibles;

use App\Http\Controllers\Controller;
use App\Services\Imprimibles\DocumentosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Pdf\Documentos;
use App\Support\Pdf\Qr;
use App\Support\Qr\Metodos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentos en PDF con la misma FPDF de CodeIgniter (decisión del dueño, 2026-12-21): comprobante de movimiento,
 * contrato (con su QR), contrato de vehículo, etiqueta y contratos vencidos de una fecha. Migrado de
 * imprimibles/C_Imprimibles e informes/C_ImprimirContratosVencidos (Proyectodiamantes 3.9.0). Los dibujos son las
 * mismas funciones de documentos_helper (app/Support/Pdf/Terceros/documentos.php).
 */
class DocumentosController extends Controller
{
    public function __construct(private SesionCi $sesion, private DocumentosService $documentos) {}

    /** GET movimiento | imprimir_movimientos ?idMovimiento=: comprobante de ingreso o egreso. */
    public function movimiento(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        Documentos::cargar();
        $idMovimiento = $request->query('idMovimiento');
        $movimiento = $this->documentos->movimiento($idMovimiento, $this->negociosPermitidos());
        if (! $movimiento) {
            return Respuestas::errorGeneral('No se encontraron los datos del movimiento para imprimir.', 404);
        }
        $fecha = date('ymdHis');
        $pdf = new \FPDF('P', 'mm', 'letter');
        $pdf->AddPage();
        movimiento($pdf, ['grupo' => $this->sesion->get('negocioPropietario'), 'movimiento' => $movimiento]);

        return Documentos::enLinea($pdf, 'Movimiento_'.$idMovimiento.'-'.$fecha.'.pdf');
    }

    /**
     * GET contrato?idCompra=&duplicado=: ORIGINAL y COPIA en la misma hoja con el QR (formato 1) o el formato
     * anterior (contratoOld) según el negocio. Incluye el contrato de origen si nació de un abono a capital.
     */
    public function contrato(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        Documentos::cargar();
        $idCompra = $request->query('idCompra');
        $negocio = (int) $this->sesion->get('negocioId');
        $contrato = $this->documentos->contrato($idCompra, $this->negociosPermitidos());
        if (! $contrato) {
            return Respuestas::errorGeneral('No se encontraron los datos del contrato para imprimir.', 404);
        }
        $tipoImpresion = $this->documentos->tipoImprimible($negocio);
        $contrato->retiro_compra = $this->documentos->retiroCompraOrigen($idCompra, $negocio);
        $fecha = date('ymdHis');
        $duplicado = $request->query('duplicado');
        if ($tipoImpresion?->tipo_impresion == '1') {
            $ruta = Qr::generar(base_url().'consulta_vista_cliente?'.Metodos::encriptar('CompraId='.$idCompra), 'H', 5);
            $pdf = new \FPDF('P', 'mm', 'letter2');
            $pdf->AddPage();
            $pdf->SetMargins(0.7, 0.3, 0.7);
            $posY = contrato($pdf, $ruta, $contrato, 1.5, $negocio, 'ORIGINAL', $duplicado);
            // La copia va en la misma hoja; si no cabe (muchos artículos), en una hoja nueva
            if ($posY + 12.8 + ($posY - 1.5) > $pdf->GetPageHeight() - 1) {
                $pdf->AddPage();
                $posY = 1.5 - 12.8;
            }
            contrato($pdf, $ruta, $contrato, $posY + 12.8, $negocio, 'COPIA', $duplicado);
            @unlink($ruta);
        } else {
            $pdf = new \FPDF('P', 'mm', 'letter');
            $pdf->AddPage();
            contratoOld($pdf, $contrato);
        }

        return Documentos::enLinea($pdf, 'Contrato_'.$idCompra.'-'.$fecha.'.pdf');
    }

    /** GET contrato_vehiculo?idCompra=: contrato de compraventa de vehículo con su QR. */
    public function contratoVehiculo(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        Documentos::cargarHtml();
        $idCompra = $request->query('idCompra');
        $contrato = $this->documentos->contratoVehiculo($idCompra, $this->negociosPermitidos());
        if (! $contrato) {
            return Respuestas::errorGeneral('No se encontraron los datos del contrato para imprimir.', 404);
        }
        $ruta = Qr::generar(base_url().'consulta_vista_cliente?'.Metodos::encriptar('CompraId='.$idCompra), 'H', 5);
        $fecha = date('ymdHis');
        $pdf = new \PDF_HTML('P', 'mm', 'letter');
        $pdf->AddPage();
        contratoVehiculo($pdf, $contrato, $ruta);
        @unlink($ruta);

        return Documentos::enLinea($pdf, 'Contrato_'.$idCompra.'-'.$fecha.'.pdf');
    }

    /** GET estiquer?idCompra=&tipoCompra=: etiqueta con el QR de la ruta i?c= (1, 3 restricción; 4 vehículo; 2, 5 directa). */
    public function etiqueta(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('No hay datos');
        }
        Documentos::cargar();
        $idCompra = $request->query('idCompra');
        $tipoCompra = (string) $request->query('tipoCompra');
        $contrato = null;
        if (in_array($tipoCompra, ['1', '2', '3', '5'], true)) {
            $contrato = $this->documentos->contrato($idCompra, $this->negociosPermitidos());
        } elseif ($tipoCompra === '4') {
            $contrato = $this->documentos->contratoVehiculo($idCompra, $this->negociosPermitidos());
        }
        if (! $contrato) {
            return Respuestas::errorGeneral('No se encontraron los datos del contrato para imprimir.', 404);
        }
        $ruta = Qr::generar(base_url('i?c=').$idCompra, 'L', 10);
        $fecha = date('ymdHis');
        $pdf = new \FPDF('P', 'mm', 'estiquer');
        $pdf->AddPage();
        estiquerContrato1($tipoCompra, $pdf, $ruta, $contrato, 20, 7);
        @unlink($ruta);

        return Documentos::enLinea($pdf, 'estiquer_'.$idCompra.'-'.$fecha.'.pdf');
    }

    /** GET imprimir_contratos_vencidos?fecha=: los contratos que pasaron a vencidos (retiro D) en esa fecha, dos por hoja. */
    public function contratosVencidos(Request $request): Response
    {
        if ($request->query->all() === []) {
            return response('');
        }
        Documentos::cargar();
        $negocio = (int) $this->sesion->get('negocioId');
        $compras = $this->documentos->contratosVencidos($negocio, $request->query('fecha'));
        $fecha = date('ymdHis');
        $pdf = new \FPDF('P', 'mm', 'contrato');
        $i = 0;
        $posY = 0;
        $tipoImpresion = $this->documentos->tipoImprimible($negocio);
        foreach ($compras as $fila) {
            if ($i % 2 == 0) {
                $pdf->AddPage();
                $posY = 1;
            } else {
                $posY += 15;
            }
            $contrato = $this->documentos->contrato($fila->fk_compra);
            if ($tipoImpresion?->tipo_impresion == '1') {
                // Archivo único por contrato: FPDF guarda las imágenes por nombre
                $ruta = Qr::generar(base_url().'consulta_vista_cliente?'.Metodos::encriptar('CompraId='.$fila->fk_compra), 'H', 5);
                if ($contrato) {
                    $posY = contrato($pdf, $ruta, $contrato, $posY + 8, $negocio, 'ORIGINAL');
                    $i++;
                }
                @unlink($ruta);
            } elseif ($contrato) {
                $posY = contratoOld($pdf, $contrato, $posY + 8);
                $i++;
            }
        }

        return Documentos::enLinea($pdf, 'Contrato_'.$fecha.'.pdf');
    }

    /**
     * negociosPermitidos(): el de la sesión y los de su lista 'negocios'.
     *
     * @return list<int>
     */
    private function negociosPermitidos(): array
    {
        $ids = [(int) $this->sesion->get('negocioId')];
        foreach (array_keys((array) $this->sesion->get('negocios', [])) as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
