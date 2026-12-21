<?php

/**
 * Ola 3 · Imágenes de las compras (imagenes/C_Imagenes), con el administrador de prueba (negocio 13) y la compra
 * 666390 del laboratorio. Las fotos quedan en public/imagen/13/compras/666390/ de la carpeta de CodeIgniter, que
 * comparten las dos aplicaciones: 'archivo' borra las fotos y el QR antes de cada una y compara presencia y md5.
 * Archivos de prueba sintéticos en tests/Paridad/archivos/ (foto1.jpg, foto2.png y falsa.jpg, que es texto con PHP).
 */
$compra = 666390;
$carpeta = rtrim((string) (getenv('CI_RUTA_PUBLICA') ?: '/home/user/proyectodiamantes/'), '/')."/public/imagen/13/compras/{$compra}/";
$fotos = [$carpeta."{$compra}_.jpg", $carpeta."{$compra}_2.jpg", $carpeta."{$compra}_3.jpg"];
$archivos = __DIR__.'/../archivos/';
$subir = 'imagenes/C_Imagenes/subirImagen';

return [
    'pantalla_sin_parametros' => ['ruta' => 'subir_imagenes'],
    'pantalla' => ['ruta' => 'subir_imagenes', 'datos' => ['idCompra' => $compra]],
    'pantalla_compra_texto' => ['ruta' => 'subir_imagenes', 'datos' => ['idCompra' => 'abc<b>']],
    'pantalla_controlador' => ['ruta' => 'imagenes/C_Imagenes/index', 'datos' => ['idCompra' => $compra]],
    'pantalla_cajero' => ['ruta' => 'subir_imagenes', 'datos' => ['idCompra' => $compra], 'usuario' => 'cajero'],
    'pantalla_sin_sesion' => ['ruta' => 'subir_imagenes', 'datos' => ['idCompra' => $compra], 'usuario' => 'ninguno'],
    'subir_sin_compra' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => [], 'usuario' => 'img_sin_compra', 'avisos' => true],
    'subir_por_get' => ['ruta' => $subir, 'usuario' => 'img_get', 'avisos' => true],
    'subir_compra_inexistente' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => 99999999],
        'subidas' => ['imagen' => [$archivos.'foto1.jpg']], 'usuario' => 'img_inexistente', 'avisos' => true,
        'archivo' => [rtrim((string) (getenv('CI_RUTA_PUBLICA') ?: '/home/user/proyectodiamantes/'), '/').'/public/imagen/13/compras/99999999/99999999_.jpg'], 'sin_archivo' => true],
    'subir_sin_imagenes' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra], 'usuario' => 'img_vacia', 'avisos' => true,
        'archivo' => $fotos, 'sin_archivo' => true],
    'subir_imagen_falsa' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra],
        'subidas' => ['imagen' => [$archivos.'falsa.jpg']], 'usuario' => 'img_falsa', 'avisos' => true, 'archivo' => $fotos],
    'subir_una_foto' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra],
        'subidas' => ['imagen' => [$archivos.'foto1.jpg']], 'usuario' => 'img_una', 'avisos' => true, 'archivo' => $fotos],
    'subir_tres_con_una_falsa' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra],
        'subidas' => ['imagen' => [$archivos.'foto1.jpg', $archivos.'falsa.jpg', $archivos.'foto2.png']], 'usuario' => 'img_tres', 'avisos' => true,
        'archivo' => $fotos],
    'subir_dos_fotos' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra],
        'subidas' => ['imagen' => [$archivos.'foto2.png', $archivos.'foto1.jpg']], 'usuario' => 'img_dos', 'avisos' => true, 'archivo' => $fotos],
    'subir_sin_sesion' => ['metodo' => 'POST', 'ruta' => $subir, 'datos' => ['idCompra' => $compra], 'usuario' => 'ninguno'],
    'contar' => ['ruta' => 'imagenes/C_Imagenes/contar', 'datos' => ['idCompra' => $compra]],
    'contar_sin_compra' => ['ruta' => 'imagenes/C_Imagenes/contar'],
    'contar_compra_sin_fotos' => ['ruta' => 'imagenes/C_Imagenes/contar', 'datos' => ['idCompra' => 666389]],
    'foto' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra]],
    'foto_cero' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra, 'n' => 0]],
    'foto_2' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra, 'n' => 2]],
    'foto_inexistente' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra, 'n' => 9]],
    'foto_n_texto' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra, 'n' => '../x']],
    'foto_compra_texto' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => '1 OR 1=1']],
    'foto_sin_parametros' => ['ruta' => 'foto_compra'],
    'foto_controlador' => ['ruta' => 'imagenes/C_Imagenes/foto', 'datos' => ['idCompra' => $compra, 'n' => 2]],
    'foto_por_post' => ['metodo' => 'POST', 'ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra]],
    'foto_sin_sesion' => ['ruta' => 'foto_compra', 'datos' => ['idCompra' => $compra], 'usuario' => 'ninguno'],
    'qr' => ['ruta' => 'imagenes/C_Imagenes/qrImagen', 'datos' => ['idCompra' => $compra], 'archivo' => $carpeta.'qrcode.png'],
    'qr_compra_inexistente' => ['ruta' => 'imagenes/C_Imagenes/qrImagen', 'datos' => ['idCompra' => 99999999]],
    'qr_sin_compra' => ['ruta' => 'imagenes/C_Imagenes/qrImagen'],
    'qr_sin_sesion' => ['ruta' => 'imagenes/C_Imagenes/qrImagen', 'datos' => ['idCompra' => $compra], 'usuario' => 'ninguno'],
];
