<?php

/*
|--------------------------------------------------------------------------
| Rutas migradas desde CodeIgniter
|--------------------------------------------------------------------------
| Un archivo por módulo en routes/ci/ (mismo nombre que su ficha en docs/modulos/). Mismas URL que
| application/config/routes.php de CodeIgniter. Se aceptan GET, HEAD y POST (D-03): los únicos con los que
| CodeIgniter recibe datos de formulario; así un PUT con cuerpo no puede llegar sin la verificación CSRF,
| que solo aplica al POST real. Una ruta solo pasa a Laravel en Nginx cuando su paridad está verificada
| (docs/PARIDAD.md).
*/

$archivos = glob(__DIR__.'/ci/*.php') ?: [];
sort($archivos);
foreach ($archivos as $archivo) {
    require $archivo;
}
