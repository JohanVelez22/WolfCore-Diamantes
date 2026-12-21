<?php

/**
 * Ola 3 · Exportaciones a Excel de Gerencia (Score, Flujo de caja, Vitrina, Oro en desuso, Herramientas Gerenciales y
 * Pre-vencimientos) con Xlsx_simple. 'xlsx' compara el contenido de cada parte del libro (hojas, estilos, libro),
 * no las fechas internas del zip. Los cajeros sin permiso van en sesiones aparte (el aviso no contamina otros casos).
 */
$x = fn (string $ruta, array $q = []): array => ['ruta' => $ruta, 'datos' => $q, 'xlsx' => true];

return [
    'score' => $x('score_exportar'),
    'score_filtrado' => $x('score_exportar', ['segmento' => 'a', 'min_contratos' => '3', 'orden' => 'capital', 'pagina' => '4']),
    'score_buscar' => $x('score_exportar', ['q' => 'maria']),
    'score_cajero_negado' => ['ruta' => 'score_exportar', 'usuario' => 'cajero_xls_score'],
    'score_sin_sesion' => ['ruta' => 'score_exportar', 'usuario' => 'ninguno'],
    'score_por_post' => ['metodo' => 'POST', 'ruta' => 'score_exportar'],
    'flujo' => $x('flujo_caja_exportar', ['desde' => '2026-11-01', 'hasta' => '2026-11-15']),
    'flujo_rango_largo' => $x('flujo_caja_exportar', ['desde' => '2026-01-01', 'hasta' => '2026-12-19']),
    'flujo_por_defecto' => $x('flujo_caja_exportar'),
    'flujo_un_usuario' => $x('flujo_caja_exportar', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'usuario' => '101']),
    'flujo_cajero_negado' => ['ruta' => 'flujo_caja_exportar', 'usuario' => 'cajero_xls_flujo'],
    'vitrina' => $x('vitrina_exportar'),
    'vitrina_separado' => $x('vitrina_exportar', ['vista' => 'separado']),
    'vitrina_vendido' => $x('vitrina_exportar', ['vista' => 'vendido', 'desde' => '2026-06-01', 'hasta' => '2026-12-19']),
    'vitrina_buscar' => $x('vitrina_exportar', ['q' => 'anillo', 'tipo' => '2']),
    'vitrina_cajero_negado' => ['ruta' => 'vitrina_exportar', 'usuario' => 'cajero_xls_vitrina'],
    'oro_desuso' => $x('oro_desuso_exportar'),
    'oro_desuso_cajero_negado' => ['ruta' => 'oro_desuso_exportar', 'usuario' => 'cajero_xls_oro'],
    'gerencia' => $x('gerencia_exportar', ['desde' => '2026-09-01', 'hasta' => '2026-11-30']),
    'gerencia_por_defecto' => $x('gerencia_exportar'),
    'gerencia_cajero_negado' => ['ruta' => 'gerencia_exportar', 'usuario' => 'cajero_xls_gerencia'],
    'prevencimientos' => $x('prevencimientos_exportar'),
    'prevencimientos_urgentes' => $x('prevencimientos_exportar', ['grupo' => 'urgente']),
    'prevencimientos_vencidos_un_anio' => $x('prevencimientos_exportar', ['grupo' => 'vencido', 'vencidos' => '365']),
    'prevencimientos_grupo_raro' => $x('prevencimientos_exportar', ['grupo' => 'x-Y_z9']),
    'prevencimientos_cajero_negado' => ['ruta' => 'prevencimientos_exportar', 'usuario' => 'cajero_xls_prev'],
];
