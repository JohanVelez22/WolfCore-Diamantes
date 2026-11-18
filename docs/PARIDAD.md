# Bitácora de paridad CodeIgniter ↔ Laravel

Un módulo solo pasa a Laravel en Nginx cuando aparece aquí con resultado **igual** en las dos instancias.

## Cómo se verifica

1. **Bases desechables**, clonadas de las copias locales, nunca de la base real:
   ```sql
   CREATE DATABASE wolfcore_diamantes_prueba TEMPLATE wolfcore_diamantes;
   REVOKE CONNECT ON DATABASE wolfcore_diamantes_prueba FROM PUBLIC;
   GRANT CONNECT, TEMP ON DATABASE wolfcore_diamantes_prueba TO wolfcore_diamantes;
   -- igual para wolfcore_dollar_prueba
   ```
   * En esas copias, y **solo en ellas**, se puso una clave de prueba generada a dos usuarios por instancia: un administrador y un cajero sin permiso 85.
   * Usuarios y clave están en `.env.paridad`, que no se versiona.
2. **Cuatro servidores locales.** CodeIgniter se levanta desde su repositorio original sin modificarlo: las variables de entorno ganan sobre su `.env`.
   ```sh
   # CodeIgniter Diamantes y Dollar (repos originales, contra la base _prueba)
   cd "C:/Proyectos/WolfCore Diamantes" && DB_NAME=wolfcore_diamantes_prueba APP_BASE_URL=http://127.0.0.1:8201/ INTEGRACIONES_EXTERNAS=0 php -d extension=gd -S 127.0.0.1:8201 -t . tests/dev_router.php
   cd "C:/Proyectos/WolfCore Dollar"    && DB_NAME=wolfcore_dollar_prueba    APP_BASE_URL=http://127.0.0.1:8211/ INTEGRACIONES_EXTERNAS=0 php -d extension=gd -S 127.0.0.1:8211 -t . tests/dev_router.php
   # Laravel, una instancia por servidor (desde public/)
   cd public && WOLFCORE_INSTANCIA=diamantes DB_DATABASE=wolfcore_diamantes_prueba CI_BASE_URL=http://127.0.0.1:8202/ php -S 127.0.0.1:8202 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
   cd public && WOLFCORE_INSTANCIA=dollar    DB_DATABASE=wolfcore_dollar_prueba    CI_BASE_URL=http://127.0.0.1:8212/ php -S 127.0.0.1:8212 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
   ```
3. **Comparación:**
   ```sh
   php tests/Paridad/paridad.php diamantes http://127.0.0.1:8201/ http://127.0.0.1:8202/ --detalle
   php tests/Paridad/paridad.php dollar    http://127.0.0.1:8211/ http://127.0.0.1:8212/ --detalle
   ```
   * Cada caso hace la misma petición, **con la misma cookie de sesión**, a CodeIgniter y a Laravel.
   * Compara el código HTTP, las cabeceras `Location`, `Refresh` y `Content-Type`, y el cuerpo normalizado.
   * La normalización solo quita lo que cambia en cada petición: nonce, token CSRF, URL base, `?v=`, comentarios HTML, espacios y la hora del pie de impresión.
   * Además compara el archivo de sesión que deja cada login: claves, valores y tipos.
   * El reporte queda en `tests/Paridad/salida/<instancia>/reporte.md`, que no se versiona porque contiene datos de la copia.
4. **Pruebas de Laravel sin base** (sesión, CSRF, CSP, permisos, escapado): `php vendor/bin/phpunit`.

## Diferencias aceptadas (se documentan, no se ocultan)

| Diferencia | Dónde | Motivo |
|---|---|---|
| Laravel pone `nonce` en los `<script>` en línea; Dollar (CodeIgniter) no | Solo Dollar | Es la corrección V-15 de Diamantes (CSP sin `unsafe-inline`) aplicada a las dos instancias. El script de paridad iguala esa marca y no ignora nada más. |
| Aviso "No tiene permiso" en `dl_aviso_pendiente` (sesión) en lugar de `flashdata('error')` | Solo Diamantes | Corrección de Dollar (ronda 13): el aviso ya no se pierde con consultas AJAX intermedias. El pie de las dos instancias muestra ese aviso, y la pantalla resultante es la misma. |

## Resultados

| Fecha | Módulo / rutas | Instancia | Casos | Resultado | Commit |
|---|---|---|---:|---|---|
| 2026-11-17 | Ola 0: `iniciar_sesion`, `misc/C_Login`, `cerrar_sesion`, `misc/C_Login/cerrarSesion` + sesión compartida | Diamantes | 31 | **Igual** | `aab1786` |
| 2026-11-17 | Piloto: `acumulado_usuario`, `informe_usuarios` (permiso 85) | Diamantes | (en los 31) | **Igual**: HTML completo, informes de 0 a 39 filas | `aab1786` |
| 2026-11-17 | Ola 0 + piloto | Dollar | 31 | **Igual**: HTML completo con migas; informes con 0 filas por el hallazgo H-01 | `aab1786` |
| 2026-11-18 | Ola 0 + piloto, tras las correcciones de seguridad | Diamantes | 31 | **Igual** | `c6fe355` |
| 2026-11-18 | Ola 0 + piloto, tras las correcciones de seguridad | Dollar | 31 | **Igual** | `c6fe355` |

Los 31 casos cubren:

* **Login.** Login correcto: redirección 303 y sesión idéntica, con 29 claves y sus tipos. Clave incorrecta: mismo aviso `error_usuario()`. Cierre de sesión: 307, el id anterior queda invalidado y CodeIgniter vuelve a pedir el ingreso.
* **Sesión compartida.** Una sesión creada por Laravel abre el Dashboard de CodeIgniter, y una creada por CodeIgniter abre la pantalla de Laravel.
* **Formulario y resultados.** El formulario y 7 combinaciones de informe (propio/ajeno, menor/mayor, con y sin fecha final, histórico completo). Sin fecha o por GET: vuelve al formulario.
* **Seguridad:**
  * CSRF: 403 en página y en JSON.
  * Sin sesión: `Refresh` en navegación y 401 JSON en AJAX.
  * Id de sesión inventado.
  * Cajero sin permiso 85: al Dashboard y 403 JSON en AJAX.
  * CSP con el nonce de la página, cookie `HttpOnly` y `SameSite=Lax`, `X-Frame-Options` y `nosniff`.

## Revisión de seguridad independiente (2026-11-18)

Una revisión adversarial de solo lectura comparó el puente con el código de CodeIgniter (`Session`, `Security`, `Verificar`, `C_Login`). Lo que encontró ya está corregido y tiene pruebas en `tests/Feature/SeguridadTest.php` y `tests/Unit/SesionCiTest.php`:

| Gravedad | Hallazgo | Corrección |
|---|---|---|
| Alta | El CSRF se podía saltar con `_method=PUT` o `X-HTTP-Method-Override`: Laravel aceptaba el método cambiado y CodeIgniter mira el método real | El CSRF y las decisiones por método usan `getRealMethod()`. Las rutas migradas solo aceptan GET, HEAD y POST, así que un PUT recibe 405 |
| Alta (despliegue) | `config:cache` de una instancia la servía también a la otra (base, sesión y marca de la otra empresa) | Caché por instancia: `bootstrap/cache/config.<instancia>.php`. Sin instancia, la caché va a un archivo que nadie lee |
| Media | Token CSRF hecho con `md5(uniqid(mt_rand()))` | `bin2hex(random_bytes(16))`, como CodeIgniter |
| Media | Laravel no rotaba el id de sesión cada 5 minutos (`sess_time_to_update`) | Rota en las peticiones que no son AJAX, sin borrar el archivo anterior (`sess_regenerate_destroy = FALSE`) |
| Media | `TrimStrings` y `ConvertEmptyStringsToNull` cambiaban los campos | Se quitaron del grupo global: los campos llegan como en CodeIgniter |
| Baja | Un POST rechazado por CSRF ya había abierto y envejecido la sesión | El CSRF va antes que la sesión, como en CodeIgniter |
| Baja | La detección de AJAX distinguía mayúsculas | `is_ajax_request()` sin distinguir mayúsculas |
| Baja | Carrera: un archivo de sesión borrado por CodeIgniter podía recrearse vacío con el id viejo | Un archivo vacío no se adopta y se borra; `touch()` solo si el archivo existe |
| Baja | Cookies `Secure` detrás de un proxy TLS | Misma regla que `cookie_secure` de CodeIgniter (`HTTPS` o `X-Forwarded-Proto`) |
| Baja | `LOGIN_*_IP` vacío dejaba el límite por IP en 0 (desactivado) | Vacío = 30 (más estricto que Diamantes, donde vacío desactivaba). `0` explícito sigue desactivándolo |
| Baja | `APP_DEBUG=true` en los `.env` locales | `false` |

Pendiente aceptado: si PHP muere por un error fatal o por tiempo, Laravel no guarda la sesión; CodeIgniter sí, al cerrar. Solo se pierde lo de esa petición.

## Activación en el sitio local (FlyEnv)

Desde el 2026-11-18, en `http://wolfcore-diamantes.test` las rutas de la ola 0 y del piloto las atiende Laravel. El resto sigue en CodeIgniter, con la misma sesión.

* **Reglas:** `C:\Proyectos\_herramientas\nginx-diamantes.conf` incluye `nginx-codeigniter.conf` y agrega un `location` con la lista de rutas migradas. Esas rutas van al mismo PHP 8.3 (FastCGI 9083), con `SCRIPT_FILENAME` en `public/index.php` de Laravel y `WOLFCORE_INSTANCIA=diamantes`.
* **Aplicación:** `wolfcore.ps1 activar diamantes -En <cupo>` ahora usa `nginx-<proyecto>.conf` si existe, y si no, el de su tipo. Al cambiar `APP_BASE_URL` de CodeIgniter (activar o demo), también actualiza `APP_URL` y `CI_BASE_URL` de `.env.diamantes`. Hay un respaldo del script anterior en `wolfcore.ps1.respaldo-2026-11-18`.
* **Verificación en el sitio:**
  * `PUT /acumulado_usuario` responde 405, así que la atiende Laravel.
  * Sin sesión, la ruta redirige con `Refresh` como CodeIgniter.
  * `/`, `/dashboard` y `assets/` siguen en CodeIgniter.
  * Un ingreso fallido en Laravel deja `error_usuario()`, y la pantalla de inicio de CodeIgniter lo muestra.
* **Base:** la copia de trabajo `wolfcore_diamantes`, la misma que usa CodeIgniter en ese sitio.
* **Volver atrás:** quitar las rutas (o el bloque `location`) de `nginx-diamantes.conf` y volver a activar el sitio, o editar la regla del sitio en FlyEnv y reiniciar Nginx. No hay datos que deshacer: las dos aplicaciones usan la misma base y la misma sesión.
* **Agregar un módulo:** cuando su paridad esté en la tabla de arriba, se suma su ruta a la lista del `location`.
