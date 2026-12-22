<?php

// Pantalla de inicio de sesión (C_Index; docs/modulos/1-inicio.md). Formato: tests/Paridad/paridad.php.
// Sin sesión crea una nueva; con flashdata de C_Login pinta el bloqueo o la alerta y, con alerta, destruye la sesión.

$flash = fn (array $datos): array => $datos + ['__ci_last_regenerate' => time(), '__ci_vars' => array_fill_keys(array_keys($datos), 'new')];

$casos = [];
foreach (['' => 'raiz', 'inicio' => 'inicio'] as $ruta => $nombre) {
    $casos[$nombre] = ['ruta' => $ruta, 'usuario' => 'ninguno', 'cookie_sesion' => true];
    $casos["{$nombre}_con_sesion"] = ['ruta' => $ruta, 'usuario' => 'cajero_inicio'];
    $casos["{$nombre}_post"] = ['ruta' => $ruta, 'metodo' => 'POST', 'usuario' => 'ninguno'];
    $casos["{$nombre}_ajax"] = ['ruta' => $ruta, 'ajax' => true, 'usuario' => 'ninguno'];
}
foreach (['error_usuario()', 'error_datos()', 'error_password()', 'sesion_terminada()', 'sesion_inactividad();'] as $i => $alerta) {
    $casos["alerta_$i"] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'sesion' => $flash(['alerta' => $alerta]), 'cookie_sesion' => true];
}
$casos['alerta_desconocida_no_se_pinta'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'sesion' => $flash(['alerta' => 'alert(1)']), 'cookie_sesion' => true];
$casos['alerta_con_html'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'sesion' => $flash(['alerta' => '<b>x</b>']), 'cookie_sesion' => true];
$casos['alerta_vacia'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'sesion' => $flash(['alerta' => '  ;']), 'cookie_sesion' => true];
$casos['bloqueo'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'cookie_sesion' => true,
    'sesion' => $flash(['bloqueo_segundos' => 125, 'bloqueo_mensaje' => 'Demasiados intentos <fallidos>. Espere'])];
$casos['bloqueo_con_alerta'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'cookie_sesion' => true,
    'sesion' => $flash(['bloqueo_segundos' => '60', 'bloqueo_mensaje' => 'Espere', 'alerta' => 'error_password()'])];
$casos['flash_viejo_no_se_pinta'] = ['ruta' => 'inicio', 'usuario' => 'ninguno', 'cookie_sesion' => true,
    'sesion' => ['alerta' => 'error_usuario()', '__ci_last_regenerate' => time()]];

return $casos;
