# Páginas de error y mantenimiento

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio) · sin activar en Nginx |
| Riesgo | Bajo (sin sesión ni base de datos) |
| Permisos | Ninguno (no exigen sesión) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `error404`, `error500`, `mantenimiento` → `C_Error`. **Vistas:** `index/V_Header_Index` + `errors/V_Error_Pagina`.
* `comprobante_zetas` está comentada en `routes.php` y `C_Facturacion::zetasDiario` no existe: es una ruta muerta (404 en ambos). El comprobante de zetas que sí se usa es `zeta` (`C_Imprimibles::comprobanteZeta`), migrado en la ola 2 (`docs/modulos/2-impresiones.md`).

## 2. Especificación

* 404 y 500: código, ícono, título, texto y enlaces «Ir al panel» e «Iniciar sesión». Mantenimiento: código HTTP 503, ícono girando, sin número ni enlaces. Iguales con o sin sesión, por GET, POST o AJAX.
* Las rutas que no existen siguen con la página genérica `errores.general` (show_404), como en el laboratorio de CI.

## 3. Implementación (Laravel)

* `App\Http\Controllers\Sistema\ErrorController`, vista `resources/views/errores/pagina.blade.php`, rutas `routes/ci/4-errores.php`.

## 4. Diferencias con el original

* Ninguna en lo comparado.

## 5. Pruebas

* PHPUnit `tests/Feature/Sistema/PaginasErrorTest.php` (2).
* Paridad `tests/Paridad/casos/4-errores.php` (14): cada página con y sin sesión, por POST y AJAX, una ruta inexistente y `comprobante_zetas`.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 14/14 sin diferencias (incluido el código HTTP).
* Activación: agregar `error404`, `error500` y `mantenimiento` al bloque de Laravel en Nginx. Reversión: quitarlas.
