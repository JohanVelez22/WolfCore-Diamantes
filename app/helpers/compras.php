<?php

use App\Support\CodeIgniter\ConsultaCi;

if (! function_exists('reglas_vencimiento_js')) {
    /**
     * reglas_vencimiento_js() de vista_helper (CodeIgniter): reglas del vencimiento para el JavaScript de compras
     * (día hábil y festivos activos) como JSON. Sin la tabla de festivos: sin día hábil ni festivos.
     */
    function reglas_vencimiento_js(): string
    {
        $fila = ConsultaCi::fila("SELECT to_regclass('dipei.festivo') IS NOT NULL AS hay");
        if (! $fila || $fila->hay !== 't') {
            return '{"habil":false,"festivos":[],"adelanto":0}';
        }
        $r = ConsultaCi::fila("SELECT COALESCE((SELECT valor FROM dipei.configuracion WHERE clave = 'vencimiento_dia_habil'), '1') = '1' AS habil,
            COALESCE((SELECT valor FROM dipei.configuracion WHERE clave = 'renovacion_meses_adelanto'), '0') AS adelanto,
            COALESCE((SELECT json_agg(to_char(fecha, 'YYYY-MM-DD') ORDER BY fecha) FROM dipei.festivo WHERE activo), '[]') AS festivos");

        return (string) json_encode(['habil' => $r->habil === 't', 'festivos' => json_decode((string) $r->festivos), 'adelanto' => (int) $r->adelanto], JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
