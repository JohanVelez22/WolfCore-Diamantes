<?php

namespace App\Support\Facturacion;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\CodeIgniter\SesionCi;

/**
 * Envío de una factura a Mekano después de una operación (facte/M_FacturasFE::sendFactura de Proyectodiamantes).
 *
 * Decisión del dueño (2026-12-21): Mekano, facturación electrónica y DIAN se activan al final. Por eso WolfCore
 * NUNCA contacta Mekano aquí: hace las mismas revisiones previas que CodeIgniter y deja la factura PENDIENTE
 * (por enviar), igual que CodeIgniter con INTEGRACIONES_EXTERNAS=0. El envío real se migra en la etapa de
 * facturación electrónica; hasta entonces estas rutas no se activan en producción con el envío encendido.
 */
class EnvioMekano
{
    public function __construct(private SesionCi $sesion) {}

    /** Respuesta de sendFactura() sin enviar ('OK' nunca: la factura queda por enviar). */
    public function enviar(mixed $idFactura): string
    {
        $idFactura = (int) $idFactura;
        if ($idFactura <= 0) {
            return 'Factura no válida.';
        }
        $factura = ConsultaCi::fila('SELECT factura_estado, fe_estado FROM dipei.factura f JOIN dipei.negocio n ON f.fk_negocio=n.negocio_id
            JOIN dipei.resolucion r ON f.fk_resolucion=r.resolucion_id JOIN dipei.persona p ON f.fk_persona=p.persona_id
            WHERE n.negocio_id = ? AND f.factura_id = ?', [(int) $this->sesion->get('negocioId'), $idFactura]);
        if (! $factura) {
            return "La fáctura $idFactura no fué encontrada para el negocio.";
        }
        if (in_array($factura->fe_estado, ['ENVIADA', 'ACEPTADA'], true)) {
            return 'La factura ya fue enviada a Mekano.';
        }
        if ($factura->factura_estado !== 't') {
            return 'La factura está anulada: no se envía a Mekano.';
        }
        if ($factura->fe_estado === 'HISTORICA') {
            return 'La factura es anterior a la facturación con Mekano: no se envía.';
        }
        if (! config('wolfcore.integraciones_externas')) {
            return 'Envío a Mekano desactivado en este equipo (INTEGRACIONES_EXTERNAS=0): la factura queda por enviar.';
        }

        return 'El envío a Mekano se activa en la etapa de facturación electrónica: la factura queda por enviar.';
    }
}
