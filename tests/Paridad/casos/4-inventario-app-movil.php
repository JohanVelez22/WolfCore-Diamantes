<?php

// Informes › Inventario con la app móvil (permiso 87; docs/modulos/4-inventario-app-movil.md). Formato: tests/Paridad/paridad.php.
// Solo lectura. La copia de laboratorio tiene en el negocio 13 el inventario 2 (cerrado) y el 9 (abierto), y en el
// negocio 16 los inventarios 5 y 6 (cerrados) y 8 (abierto). El negocio 16 se prueba con una sesión propia que
// cambia de negocio en CodeIgniter.

$app = fn (array $datos, string $usuario = 'informe') => ['ruta' => 'informe_inventarios_app', 'metodo' => 'POST', 'datos' => $datos, 'usuario' => $usuario];

$sesiones['app16'] = ingresar($urlCi, $usuarioInforme, $clave)[0];
pedir('POST', $urlCi.'cambiar_negocio', $sesiones['app16'], ['negocio' => '16', $cookieCsrf => $sesiones['app16'][$cookieCsrf]], ['X-Requested-With: XMLHttpRequest']);

return [
    'formulario' => ['ruta' => 'inventarios_app_movil'],
    'formulario_negocio_16' => ['ruta' => 'inventarios_app_movil', 'usuario' => 'app16'],
    'formulario_sin_sesion' => ['ruta' => 'inventarios_app_movil', 'usuario' => 'ninguno'],
    'inventario_cerrado' => $app(['inventariosCerrados' => '2']),
    'inventario_abierto' => $app(['inventariosCerrados' => '9']),
    'inventario_de_otro_negocio' => $app(['inventariosCerrados' => '5']),
    'inventario_negocio_16' => $app(['inventariosCerrados' => '5'], 'app16'),
    'inventario_inexistente' => $app(['inventariosCerrados' => '999999']),
    'sin_inventario' => $app(['inventariosCerrados' => '']),
    'sin_datos' => $app([]),
    'por_get' => ['ruta' => 'informe_inventarios_app'],
    'informe_sin_sesion' => $app(['inventariosCerrados' => '2'], 'ninguno'),
    // Con aviso en la sesión (al final, sesión aparte)
    'formulario_cajero' => ['ruta' => 'inventarios_app_movil', 'usuario' => 'cajero_app'],
    'informe_cajero' => $app(['inventariosCerrados' => '2'], 'cajero_app2'),
];
