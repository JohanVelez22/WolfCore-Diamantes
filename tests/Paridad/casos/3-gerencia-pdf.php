<?php

/**
 * Ola 3 · PDF de Gerencia: resumen ejecutivo de Herramientas Gerenciales (gerencia_pdf, permiso 113) y etiquetas de
 * Vitrina (vitrina_etiquetas, permiso 117) en Code128 y QR. FPDF escribe la fecha de creación; el nombre de las
 * etiquetas lleva la hora (YmdHis) y el resumen el minuto en que se generó: se igualan esos valores.
 */
$pdf = ['#/CreationDate \\(D:[0-9]+\\)#' => '/CreationDate (D:FECHA)'];
$etiquetas = fn (array $datos, string $usuario): array => ['metodo' => 'POST', 'ruta' => 'vitrina_etiquetas', 'datos' => $datos, 'usuario' => $usuario,
    'normalizar' => $pdf, 'normalizar_cabeceras' => ['#etiquetas_[0-9]{14}\\.pdf#' => 'etiquetas_HORA.pdf']];
$ids = [665435, 665060, 99999999];

return [
    'resumen' => ['ruta' => 'gerencia_pdf', 'datos' => ['desde' => '2026-09-01', 'hasta' => '2026-11-30'], 'normalizar' => $pdf],
    'resumen_por_defecto' => ['ruta' => 'gerencia_pdf', 'normalizar' => $pdf],
    'resumen_fechas_invertidas' => ['ruta' => 'gerencia_pdf', 'datos' => ['desde' => '2026-11-30', 'hasta' => '2026-02-31'], 'normalizar' => $pdf],
    'resumen_cajero_negado' => ['ruta' => 'gerencia_pdf', 'usuario' => 'cajero_pdf_gerencia'],
    'resumen_por_post' => ['metodo' => 'POST', 'ruta' => 'gerencia_pdf'],
    'etiquetas_code128' => $etiquetas(['ids' => $ids], 'etq_code128'),
    // D-24: el QR de Laravel lleva la dirección del artículo y el PDF no puede ser igual. Se lee en tests/Interfaz/conteo_qr.cjs
    // 'etiquetas_qr_chica' => $etiquetas(['ids' => $ids, 'formato' => 'qr', 'plantilla' => 'carta_4x13', 'saltar' => '5'], 'etq_qr'),
    'etiquetas_chica_barras' => $etiquetas(['ids' => $ids, 'plantilla' => 'carta_4x13', 'saltar' => '999'], 'etq_chica'),
    'etiquetas_plantilla_rara' => $etiquetas(['ids' => $ids, 'plantilla' => 'otra', 'saltar' => '-3', 'formato' => 'QR'], 'etq_rara'),
    'etiquetas_saltar_arreglo' => $etiquetas(['ids' => $ids, 'saltar' => ['2']], 'etq_saltar'),
    'etiquetas_sin_ids' => ['metodo' => 'POST', 'ruta' => 'vitrina_etiquetas', 'datos' => [], 'usuario' => 'etq_sin_ids', 'avisos' => true],
    'etiquetas_ids_ajenos' => ['metodo' => 'POST', 'ruta' => 'vitrina_etiquetas', 'datos' => ['ids' => [398421, 0, 'x']], 'usuario' => 'etq_ajenos', 'avisos' => true],
    'etiquetas_por_get' => ['ruta' => 'vitrina_etiquetas'],
    'etiquetas_cajero_negado' => ['metodo' => 'POST', 'ruta' => 'vitrina_etiquetas', 'datos' => ['ids' => $ids], 'usuario' => 'cajero_etq'],
];
