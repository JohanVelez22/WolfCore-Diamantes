# Ola 0 · Sesión, inicio y cierre de sesión, layout y seguridad

| | |
|---|---|
| Estado | Verificado en Diamantes y Dollar · **Activo en Diamantes** (inicio y cierre de sesión) |
| Riesgo | Alto (seguridad) |
| Permisos | Ninguno (`editar_password` = 71 cuando se migre `codificar_password`) |

## 1. Origen (CodeIgniter, solo referencia)

* **Sesión:** `system/libraries/Session` (driver de archivos, cookie `ci_session_diamond`, 4 h, rotación cada 300 s).
* **Seguridad:**
  * `system/core/Security.php` y `application/core/MY_Security.php` (CSRF `csrf_diamond`).
  * `application/hooks/Csp.php` y `csp_nonce()` (CSP con nonce).
  * `application/libraries/Verificar.php` (sesión, inactividad y permisos).
* **Login:** `misc/C_Login` (`index`, `cerrarSesion`) y `misc/M_Login`.
  * Funciones `dipei.loguear` y `dipei.login_bloqueo_segundos`; tabla `dipei.conexion`.
  * Helper `realip`.
* **Layout:** `V_Header`, `V_Menu`, `V_Footer` y `V_Modal_Negocio`, más los parciales de cinta, búsqueda e inactividad.
* **Diamantes / Dollar:**
  * Límite por IP: ventana fija en Diamantes, deslizante en Dollar.
  * Negocios en la sesión: escapados en Diamantes, sin escapar en Dollar.
  * Migas: solo en Dollar.
  * CSP con nonce: solo en Diamantes.

## 2. Especificación

* La sesión es **una sola** para las dos aplicaciones mientras convivan. Es el mismo archivo, con el mismo formato y las mismas 29 claves con sus tipos, así que cualquier pantalla de CodeIgniter funciona con una sesión creada por Laravel, y al revés.
* **Login:**
  * Primero el límite por IP; después `dipei.loguear`, que registra el intento en `dipei.conexion` y aplica el bloqueo por usuario.
  * Un usuario escrito en mayúsculas entra con el perfil "mayores".
  * Al entrar, el id se regenera y se carga el menú por niveles.
  * Mensajes y redirecciones iguales al original.
* **Cierre:** borra los datos, regenera el id y deja el aviso `sesion_terminada()`, o `sesion_inactividad()` si llega con `?motivo=inactividad`.

## 3. Implementación (Laravel)

* **Sesión y respuestas:** `app/Support/CodeIgniter/SesionCi.php`, `app/Support/{Permisos,Configuracion,Respuestas,Vista,IpCliente}.php`.
* **Middleware:** `app/Http/Middleware/{CsrfCodeIgniter,SesionCodeIgniter,PoliticaContenido,RequiereSesion,RequierePermiso,Cabeceras}.php`.
* **Login:** `app/Http/Controllers/Acceso/IngresoController.php` y `app/Services/Acceso/IngresoService.php`.
* **Layout:** `resources/views/ci/*`.
* **Configuración por instancia:** `config/{wolfcore,marca,funciones}.php`.

## 4. Diferencias con el original

* D-01, D-02, D-03 y D-04: implementadas.
* D-06: cerrada el 2026-12-23. El dueño decidió dejarlo como el original: todos consultan todas las sucursales.

## 5. Pruebas

* `tests/Unit/SesionCiTest.php`: formato, flash, regeneración, rotación, ids inventados o vencidos, archivos vacíos o ilegibles.
* `tests/Feature/SeguridadTest.php`.
* Paridad: login correcto e incorrecto, archivo de sesión, sesión compartida en los dos sentidos, cierre de sesión, cabeceras.
* Revisión de seguridad independiente del 2026-11-18 (resultado en `PARIDAD.md`).

## 6. Verificación y activación

* **Verificación:** ver `PARIDAD.md` (17 y 18 de noviembre de 2026; las dos instancias 31/31).
* **2026-12-21, alineación con Proyectodiamantes 3.9.0 (WCD-FIX-001):** cerrar sesión solo por POST con token (por GET vuelve al tablero); marco igual al actual (viewport, `asset_v()` en CSS/JS propios, "Panel" en lugar de "Dashboard", sin i18next ni `moment/es.js`, avisos de texto con `swal`); página 404 igual a `show_404()`.
* **Activación en Diamantes:** 2026-11-18, rutas `iniciar_sesion`, `misc/C_Login`, `cerrar_sesion` y `misc/C_Login/cerrarSesion` en `nginx-diamantes.conf`.
