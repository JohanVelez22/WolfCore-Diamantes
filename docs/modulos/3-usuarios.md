# Ola 3 · Administración › Usuarios

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (crea usuarios, cambia claves, roles, negocio, rango de fechas y estado) |
| Permisos | 71 (todas las rutas); el permiso 5 amplía los perfiles que se pueden asignar |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `usuarios` → `usuarios/C_Usuarios`; `editar_usuario`, `editar_password` → `C_EditarUsuarios`; `crear_usuarios` → `C_GuardarUsuarios`; `actualizar_usuario`, `actualizar_password`, `habilitar_usuario`, `deshabilitar_usuario`, `desbloquear_usuario` → `C_ActualizarUsuarios`.
* **Modelo:** `usuarios/M_Usuarios` (lista, perfiles, perfiles asignables, permisos por perfil, hash y verificación de clave con pgcrypto, regla de contraseña, rango de fechas, insertar y actualizar) sobre `dipei.usuario` y `dipei.perfil`.
* **Librería:** `Limite_intentos` (5 claves anteriores erradas bloquean 15 minutos; contador en la sesión).
* **Vistas:** `usuarios/V_Usuarios`, `V_Modal_Usuario`, `V_Editar_Usuarios`, `V_Editar_Password`, `V_Script_Usuarios`.
* **Auditoría:** `tr_auditoria_*` de `dipei.usuario` con `ocultar` (la clave no queda en Eventos).

## 2. Especificación

* Lista con punto, perfil, estado, fallos y bloqueo; permisos de cada perfil en solo lectura.
* Crear: todos los campos obligatorios; login en minúsculas de 3 a 15 caracteres `[a-z0-9._-]` y sin repetir; rol entre los asignables (con permiso 5 todos, si no 2, 4 y 6); solo un administrador (`usuario_admin = 't'`) crea perfiles 1 y 2; negocio numérico y, si no es administrador, uno de sus negocios; rango de fechas de 0 a 36500 y, si no es administrador, no mayor que el suyo; contraseña de 6 a 72 caracteres con mayúscula, minúscula y número, sin espacios, y repetida igual. Clave con bcrypt costo 12 en la base. Siempre `usuario_admin = false`.
* Editar: quien no es administrador solo edita usuarios no administradores de sus negocios; el rol solo lo cambia un administrador y nunca el propio.
* Cambiar clave: exige la anterior; tras 5 intentos errados seguidos, 15 minutos de bloqueo. Al cambiarla se quitan fallos y bloqueo.
* Habilitar (también desbloquea), deshabilitar (no el propio) y desbloquear: solo POST con id numérico.
* Avisos: `alerta` (script), `error` (texto) u `ok`, y vuelta a `usuarios` con `Refresh`.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-usuarios.php`.
* **Controlador:** `app/Http/Controllers/Parametrizacion/UsuariosController.php` (los `redirect` + `exit` a mitad de camino se hacen con `HttpResponseException`).
* **Servicio:** `app/Services/Parametrizacion/UsuariosService.php` (mismo SQL).
* **Apoyo:** `app/Support/LimiteIntentos.php` (mismo contador en la sesión compartida) y `Permisos::negocioPermitido()`.
* **Vistas:** `resources/views/usuarios/{listado,editar,password,script}.blade.php` (convertidas).

## 4. Diferencias con el original

* Ninguna en las respuestas, en lo escrito (incluido Eventos) ni en los avisos.

## 5. Pruebas

* PHPUnit `tests/Feature/Parametrizacion/UsuariosTest.php` (5): límites de quien no es administrador, lo que se guarda al crear, el rol propio, el bloqueo tras 5 claves erradas y la regla de contraseña.
* Paridad `tests/Paridad/casos/3-usuarios.php`: 47 casos (10 de pantallas y 37 de escritura); en los de escritura se compara la respuesta, lo que quedó en la base (claves por verificación, nunca el hash) y los avisos de la sesión. Usuarios sintéticos 990201 y 990202, y `prueba.jefe` (990200) para los casos de quien no es administrador.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 121/121 iguales.
