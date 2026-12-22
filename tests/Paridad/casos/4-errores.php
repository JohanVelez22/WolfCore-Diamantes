<?php

// Páginas de error y mantenimiento (C_Error; docs/modulos/4-errores.md). Formato: tests/Paridad/paridad.php.
// No exigen sesión: se comparan con y sin usuario; el código HTTP (404, 500, 503) es parte de la comparación.

$casos = [];
foreach (['error404', 'error500', 'mantenimiento'] as $ruta) {
    $casos[$ruta] = ['ruta' => $ruta];
    $casos["{$ruta}_sin_sesion"] = ['ruta' => $ruta, 'usuario' => 'ninguno'];
    $casos["{$ruta}_post"] = ['ruta' => $ruta, 'metodo' => 'POST'];
    $casos["{$ruta}_ajax"] = ['ruta' => $ruta, 'ajax' => true];
}
$casos['ruta_inexistente'] = ['ruta' => 'ruta_que_no_existe'];
$casos['comprobante_zetas_ruta_muerta'] = ['ruta' => 'comprobante_zetas'];

return $casos;
