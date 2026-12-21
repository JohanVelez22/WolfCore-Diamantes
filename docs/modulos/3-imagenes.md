# Ola 3 · Imágenes de las compras

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (escribe archivos en la carpeta pública de CodeIgniter; las fotos son de artículos de clientes) |
| Permisos | Sesión; subir fotos y el QR exigen además un permiso operativo (`ci.operativo`) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* `subir_imagenes` → `imagenes/C_Imagenes::index` (vista `imagenes/V_Imagenes`).
* `imagenes/C_Imagenes/subirImagen` (POST multipart `imagen[]`, `idCompra`) → `subirImagen` + `subida_helper::imagen_subida_valida`.
* `imagenes/C_Imagenes/qrImagen` → QR con `ciqrcode` guardado en la carpeta de la compra y devuelto en un `<img>` data:.
* `imagenes/C_Imagenes/contar` → `M_Imagenes::contarImagenesCompra`.
* `foto_compra` (GET) → `foto`: la foto con sesión (la carpeta `public/imagen` no se sirve por URL, V-03).

## 2. Especificación (sin cambios de regla)

* Las fotos van a `public/imagen/<negocio>/compras/<compra>/` de la carpeta de CodeIgniter (`CI_RUTA_PUBLICA`), con nombres fijos `<id>_.jpg`, `<id>_2.jpg`... siguiendo el mayor número que ya exista.
* La compra debe existir y ser de un negocio permitido; si no, «La compra no existe.» y no se crea la carpeta.
* Solo imágenes reales (JPG, PNG, GIF, WEBP por contenido y tipo MIME, hasta 15 MB y sin código PHP); un archivo rechazado no corta la subida de los demás.
* Sin `idCompra` en el POST (p. ej. archivos que superan `post_max_size`): aviso y vuelta al panel.
* `foto_compra` solo con ids enteros y del negocio de la sesión; si el archivo no es imagen, 404.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-imagenes.php`.
* **Controlador:** `App\Http\Controllers\Imagenes\ImagenesController` (index, subir, qr, contar, foto).
* **Servicio:** `App\Services\Imagenes\ImagenesService` (negocio de la compra, carpeta, siguiente número, validación de la imagen).
* **Vista:** `resources/views/imagenes/subir.blade.php`. Nuevo ayudante `form_open_multipart()` en `app/helpers.php`; `Qr::guardar()` para el QR en archivo.

## 4. Diferencias con el original

* Ninguna en las respuestas, los avisos ni los archivos escritos.

## 5. Pruebas

* PHPUnit `tests/Feature/Imagenes/ImagenesTest.php` (4): numeración y rechazo, compra ajena o sin archivos, entrega de fotos, pantalla sin parámetros.
* Paridad `tests/Paridad/casos/3-imagenes.php` (32 casos): subidas multipart con archivos sintéticos (`tests/Paridad/archivos/`), fotos y QR comparados por md5, avisos de la sesión. El ejecutor admite ahora `subidas` y listas en `archivo`.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 47/47 iguales (32 respuestas + 7 archivos + 8 avisos).
