<?php

// Ola 1 · Gerencia › Indicadores y Metas (docs/modulos/1-indicadores.md). Formato: tests/Paridad/paridad.php.
// El administrador de prueba tiene 114 y fecha de trabajo 2026-12-21 (mes en curso); el cajero no (sesión aparte).
// Metas sintéticas del laboratorio: octubre (las cinco) y diciembre (contratos y cartera vencida). "ms" cambia en cada petición.

$datos = fn (array $q): array => ['ruta' => 'indicadores_datos', 'ajax' => true, 'datos' => $q, 'normalizar' => ['#"ms":[0-9.eE+-]+#' => '"ms":0']];

return [
    'pantalla' => ['ruta' => 'indicadores'],
    'pantalla_octubre' => ['ruta' => 'indicadores', 'datos' => ['mes' => '2026-10']],
    'pantalla_mes_invalido' => ['ruta' => 'indicadores', 'datos' => ['mes' => '2026-13']],
    'pantalla_cajero_negado' => ['ruta' => 'indicadores', 'usuario' => 'cajero_indicadores'],
    'pantalla_sin_sesion' => ['ruta' => 'indicadores', 'usuario' => 'ninguno'],
    'datos_mes_en_curso' => $datos([]),
    'datos_octubre' => $datos(['mes' => '2026-10']),
    'datos_noviembre_meta_heredada' => $datos(['mes' => '2026-11']),
    'datos_marzo_sin_serie' => $datos(['mes' => '2026-03', 'serie' => '0']),
    'datos_futuro' => $datos(['mes' => '2027-02']),
    'datos_mes_invalido' => $datos(['mes' => '1999-05']),
    'datos_sin_ajax' => ['ruta' => 'indicadores_datos'],
    'datos_cajero_negado' => ['ruta' => 'indicadores_datos', 'ajax' => true, 'usuario' => 'cajero_indicadores'],
];
