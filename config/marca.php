<?php

/*
|--------------------------------------------------------------------------
| Marca por instancia
|--------------------------------------------------------------------------
| Todo lo que hoy cambia entre WolfCore Diamantes (El Diamante) y WolfCore Dollar (Joyerías El Dólar)
| y es solo apariencia o textos (docs/DIFERENCIAS_D_L.md §6). Se elige con WOLFCORE_INSTANCIA; cualquier
| valor se puede sobrescribir desde el .env de la instancia con MARCA_<CLAVE>.
*/

$marcas = [
    'diamantes' => [
        'producto' => 'WolfCore Diamantes',
        'nombre' => 'El Diamante',
        'descripcion' => 'WolfCore Diamantes — software de compraventa y joyería',
        'skin' => 'skin-diamante',
        'skin_version_css' => '20261130',
        'skin_version_js' => '20261120',
        'insignia_login' => 'fa-gem',
        'pdf' => [
            'color_primario' => [0, 45, 83],
            'color_original' => [0, 45, 83],
            'relleno' => [230, 238, 246],
        ],
        'textos' => [
            'peso_total' => 'Peso real',
            'peso_parcial' => 'Peso estimado',
        ],
    ],
    'dollar' => [
        'producto' => 'WolfCore Diamantes',
        'nombre' => 'Joyerías El Dólar',
        'descripcion' => 'WolfCore Diamantes — software de compraventa y joyería',
        'skin' => 'skin-dolar',
        'skin_version_css' => '20261217',
        'skin_version_js' => '20261120',
        'insignia_login' => 'fa-dollar-sign',
        'pdf' => [
            'color_primario' => [13, 71, 53],
            'color_original' => [16, 112, 79],
            'relleno' => [232, 240, 236],
        ],
        'textos' => [
            'peso_total' => 'Peso total',
            'peso_parcial' => 'Peso oro',
        ],
    ],
];

$marca = $marcas[env('WOLFCORE_INSTANCIA', 'diamantes')] ?? $marcas['diamantes'];

return array_merge($marca, array_filter([
    'producto' => env('MARCA_PRODUCTO'),
    'nombre' => env('MARCA_NOMBRE'),
    'descripcion' => env('MARCA_DESCRIPCION'),
]));
