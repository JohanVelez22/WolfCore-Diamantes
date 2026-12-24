# Pantalla de inicio de sesión

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio) · sin activar en Nginx |
| Riesgo | Medio (toca la sesión compartida con CodeIgniter) |
| Permisos | Ninguno (no exige sesión) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** raíz (`default_controller`) e `inicio` → `C_Index::index`. **Vistas:** `index/V_Header_Index`, `index/V_Index`, `index/V_Script_Index`.
* Lee de la sesión el flashdata que deja `C_Login`: `bloqueo_segundos` y `bloqueo_mensaje` (cuenta regresiva por intentos fallidos) y `alerta`. La alerta solo se imprime si es una de cinco llamadas fijas (`error_usuario()`, `error_datos()`, `error_password()`, `sesion_terminada()`, `sesion_inactividad()`); con cualquier alerta, aunque no se imprima, la vista llama `sess_destroy()`.
* El ingreso (`iniciar_sesion`) y la salida ya estaban migrados (ola 0); esta ficha cubre la pantalla y `sesion_actividad` (`misc/C_Sesion::actividad`, POST AJAX que llama `assets/js/inactividad.js` una vez por minuto: renueva `ultimaActividad` y responde `{ok, minutos}` con el ajuste `sesion_inactividad_min`; no toca la base).

## 2. Especificación

* Sin cookie de sesión: crea una sesión nueva (con `__ci_last_regenerate`) y envía su cookie, como `session_start()`.
* Con alerta: borra el archivo de la sesión y envía la cookie vencida (`sess_destroy()`).
* Con sesión válida y sin alerta: no reenvía la cookie (ver §4).

## 3. Implementación (Laravel)

* `App\Http\Controllers\Acceso\InicioController`, vista `resources/views/inicio/index.blade.php`, rutas `routes/ci/1-inicio.php`.
* `SesionCi::crear()` (sesión nueva) y `SesionCi::destruir()` (`sess_destroy()`).
* `App\Http\Controllers\Acceso\ActividadController` (`sesion_actividad`, middleware `ci.sesion`, WCD-FEAT-062).

## 4. Diferencias con el original

* Ninguna en lo comparado.
* Al compararlo apareció una diferencia general del puente de sesión, ya corregida: `CI_Session` solo reenvía la cookie de una sesión existente en peticiones AJAX (o al regenerar el id); `SesionCi` la reenviaba en toda petición. Ahora sigue la misma regla. El vencimiento real no cambia: la navegación normal regenera el id cada 5 minutos y envía la cookie nueva.

## 5. Pruebas

* PHPUnit `tests/Feature/Acceso/InicioTest.php` (5, incluida `sesion_actividad`) y `tests/Unit/SesionCiTest.php` (+2: reenvío de la cookie, `destruir`).
* Paridad `tests/Paridad/casos/1-inicio.php` (30): raíz e `inicio` sin sesión, con sesión, por POST y AJAX; las cinco alertas, una desconocida, una con HTML, una vacía, el bloqueo, bloqueo con alerta y flash viejo. Con `cookie_sesion` se compara además si cada respuesta crea, borra o no toca la cookie y el archivo de la sesión.
* Paridad `tests/Paridad/casos/1-sesion-actividad.php` (6): con sesión, sin AJAX, cajero, GET, sin sesión con y sin AJAX.
* El runner de paridad admite `'sesion' => [...]` (archivo de sesión preparado por aplicación) y `'cookie_sesion' => true`.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 30/30 sin diferencias; `sesion_actividad` 6/6.
* Activación: agregar `/`, `inicio` y `sesion_actividad` al bloque de Laravel en Nginx. Reversión: quitarlas.

## Diseño nuevo (vista previa, WCD-UI-004)

Con la cookie `wc_interfaz=nueva` (se pone en `/interfaz_nueva` con la sesión abierta y sigue al cerrar sesión) el formulario sigue centrado sobre el degradado de siempre y detrás suben despacio diamantes dorados; un brillo recorre la tarjeta cada pocos segundos. Con «reducir movimiento» activado en el sistema, los diamantes quedan quietos (a pedido del dueño el 22-dic se quitó el panel de marca lateral de la primera versión). Los campos, ids, el bloqueo por intentos y los scripts no cambian. Sin la cookie, o con `WOLFCORE_INTERFAZ_NUEVA=0`, el HTML es idéntico a CodeIgniter. Plantilla: `resources/views/inicio/interfaz_nueva.blade.php`.

axe marca 2 avisos de contraste en el pie (`.dl-login-producto`, `.dl-login-derechos`) en modo claro, iguales en el diseño actual y en CodeIgniter: axe compara contra el color de fondo del `body` y no ve el degradado oscuro que pinta `body.dl-login::before`. Se dejan documentados.

## Ruta nueva `operacion_lista` (WCD-FIX-017)

`GET operacion_lista` no existe en CodeIgniter. Exige sesión (401 en JSON si terminó) y devuelve `{ok, negocio, usuario}`. La usa el diseño nuevo antes de confirmar un contrato, una renovación o un abono. `php artisan wolfcore:nginx` ya la incluye en la lista de rutas.
