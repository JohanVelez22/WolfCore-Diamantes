<?php

// Ola 1 · Consultas › Ficha del Cliente (docs/modulos/1-ficha-cliente.md). Formato: tests/Paridad/paridad.php.
// Los dos usuarios de prueba tienen 107; el administrador además 52–54 (enlaces a la Consulta) y el cajero solo 52.

return [
    'buscador' => ['ruta' => 'ficha_cliente'],
    'cliente_con_todo' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '16364296']],
    'cliente_muchos_movimientos' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '17001325']],
    'cliente_cajero_enlaces' => ['ruta' => 'ficha_cliente', 'usuario' => 'cajero', 'datos' => ['cedula' => '16894136']],
    'cliente_otro_negocio' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '16366738']],
    'no_existe' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '000999']],
    'formato_invalido' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => "' or 1=1 --"]],
    'cedula_con_espacios' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '  16894136  ']],
    'cedula_html' => ['ruta' => 'ficha_cliente', 'datos' => ['cedula' => '"><b>x']],
    'post' => ['ruta' => 'ficha_cliente', 'metodo' => 'POST'],
    'sin_sesion' => ['ruta' => 'ficha_cliente', 'usuario' => 'ninguno'],
];
