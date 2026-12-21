<?php

// Ola 1 · Búsqueda global (docs/modulos/1-busqueda-global.md). Formato de cada caso: tests/Paridad/paridad.php.
// Números tomados de la copia de prueba: un contrato vigente de cada tipo, una compra directa para venta y un separado.

$casos = [];
$busquedas = [
    'corta' => 'c', 'pantalla_caja' => 'caja', 'pantalla_con_tilde' => 'operación', 'pantalla_dos_palabras' => 'compras vencidas',
    'contrato_normal' => '150922', 'contrato_mayor' => '508427', 'contrato_vehiculo' => '401496', 'compra_para_venta' => '13560',
    'separado_mayor' => '5841', 'documento' => '1003', 'nombre' => 'martha', 'nombre_dos_palabras' => 'eduardo a',
    'comodines_like' => 'a_%!', 'espacios' => "  caja \t diario  ", 'sin_resultados' => 'zzzzqqq',
];
// La copia anonimizada tiene solo 321 nombres distintos para 213 mil personas: con homónimos, el orden
// "nombre, apellido" + LIMIT 6 del original elige cualquiera de ellos (también entre dos llamadas a CodeIgniter).
// En las búsquedas por nombre se comparan nombres, cantidades y acciones, no el documento ni el teléfono (H-04).
$homonimos = ['/(Doc\. |cedula=)\d+/' => '$1N', '/Tel\. \d+/' => 'Tel. N', '/ · \d+ contrato\(s\) vigente\(s\)/' => ''];
foreach ($busquedas as $nombre => $q) {
    $extra = str_starts_with($nombre, 'nombre') ? ['normalizar' => $homonimos] : [];
    $casos["{$nombre}_admin"] = ['ruta' => 'buscar_global', 'datos' => ['q' => $q], 'ajax' => true] + $extra;
    $casos["{$nombre}_cajero"] = ['ruta' => 'buscar_global', 'datos' => ['q' => $q], 'ajax' => true, 'usuario' => 'cajero'] + $extra;
}

return $casos + [
    'sin_q' => ['ruta' => 'buscar_global', 'ajax' => true],
    'sin_ajax_404' => ['ruta' => 'buscar_global', 'datos' => ['q' => 'caja']],
    'post_404' => ['ruta' => 'buscar_global', 'metodo' => 'POST', 'ajax' => true],
    'sin_sesion' => ['ruta' => 'buscar_global', 'datos' => ['q' => 'caja'], 'ajax' => true, 'usuario' => 'ninguno'],
];
