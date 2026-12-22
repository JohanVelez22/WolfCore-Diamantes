<?php

namespace App\Services\Informes;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Vencidos › Proceso de remate: parámetros de vencimiento del tipo de compra. Traducción 1:1 de
 * informes/M_Vencidos::getParametros (Proyectodiamantes 3.9.0). Solo lectura.
 */
class VencidosService
{
    /**
     * Parámetros activos de dipei.parametros_vencidos (los desactivados en el Centro de Configuración no cuentan).
     *
     * @return list<stdClass> parametro_id, parametro_desde, parametro_hasta, parametro_meses
     */
    public function parametros(int $tipoCompra): array
    {
        return ConsultaCi::filas('SELECT parametro_id, parametro_desde, parametro_hasta, parametro_meses
			FROM dipei.parametros_vencidos WHERE tipo_compra = ? AND parametro_activo = ? ORDER BY parametro_id', [$tipoCompra, 't']);
    }
}
