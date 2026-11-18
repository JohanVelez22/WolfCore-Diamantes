# Plan de migración: WolfCore Diamantes + WolfCore Dollar → una aplicación Laravel 13

> Decisiones vigentes: [`DECISIONES.md`](DECISIONES.md) (ADR-001 reescritura limpia por módulos, ADR-002 se conserva la base, ADR-003 interfaz igual al principio).
> Estado (17-11-2026): **aprobado** por el usuario, con el destino 100 % Laravel (§7.1). Repositorio `JohanVelez22/WolfCore-Diamantes` (privado). Primera etapa terminada: ola 0 y piloto verificados en las dos instancias (ver `PARIDAD.md`).
> Inventario detallado: [`INVENTARIO.md`](INVENTARIO.md). Diferencias entre los dos repos: [`DIFERENCIAS_D_L.md`](DIFERENCIAS_D_L.md).

## 1. Qué se hace y qué no

| Sí | No |
|---|---|
| Una sola base de código Laravel 13 para las dos empresas; marca, logos, colores y negocios como configuración por instancia | No se toca la base real ni los repos `Proyectodiamantes` / `eldollar` |
| Laravel usa el esquema `dipei` tal cual, con el rol sin superusuario | No se migra ni se rediseña la base (no hay `php artisan migrate` sobre `dipei`) |
| Las 61 funciones PL/pgSQL y los ~200 disparadores se **llaman** (`select dipei.fn_…`) | No se reescriben en PHP las operaciones de dinero, los consecutivos ni la auditoría |
| Migración por módulos (strangler): CodeIgniter sigue sirviendo todo lo que aún no migra | No hay "gran salto": nunca hay un día en que todo cambie a la vez (pero el destino sí es 100 % Laravel, ver §7.1) |
| Cada módulo se compara contra CodeIgniter con las pruebas que ya existen | No se da un módulo por migrado sin evidencia de paridad |

## 2. Arquitectura de convivencia (strangler)

```
navegador ──► Nginx (un solo sitio por instancia, mismo dominio y cookie)
                ├─ rutas migradas (lista explícita) ──► Laravel  public/index.php   (PHP 8.3, fcgi 9083)
                └─ todo lo demás ────────────────────► CodeIgniter index.php      (PHP 8.3, fcgi 9083)
                         ambos leen y escriben la MISMA sesión (archivo ci_session_*)
                         ambos usan la MISMA base local (wolfcore_diamantes / wolfcore_dollar)
```

* **Un solo sitio de FlyEnv por instancia.** No se gasta un cupo nuevo: el sitio de Diamantes agrega un bloque `location` con la lista de rutas migradas que van a Laravel. Volver atrás un módulo = quitar su línea del bloque y recargar Nginx (segundos, sin tocar datos).
* **Mismo PHP 8.3.** Laravel 13 exige PHP ≥ 8.3; se usa el mismo FastCGI de CodeIgniter. En `composer.json` se fija `config.platform.php = 8.3` para no subir dependencias que pidan 8.4.
* **Dos instancias, un código.** Variable `WOLFCORE_INSTANCIA=diamantes|dollar` (por `fastcgi_param` en Nginx y en consola). `bootstrap/app.php` carga `.env.diamantes` o `.env.dollar`. Cada `.env` apunta a su base, su rol, su carpeta de sesiones, su marca.

## 3. Sesión compartida con CodeIgniter (pieza más delicada de la ola 0)

CodeIgniter 3 guarda la sesión en archivos (`sess_driver=files`): un archivo `ci_session_diamond<id>` (o el de Dollar) en `sess_save_path`, serializado con el formato nativo de PHP, con la cookie `ci_session_diamond`, `HttpOnly`, `SameSite=Lax`, 4 horas.

Propuesta: **la sesión de CodeIgniter es la única fuente de verdad** mientras convivan.

* `App\Support\SesionCodeIgniter`: abre el mismo archivo con `flock` (como CodeIgniter), decodifica el formato `php` de sesión (incluido `__ci_vars` para los mensajes flash), expone `get/put/flash/forget` y escribe de vuelta solo si cambió.
* Middleware `sesion.ci`: valida exactamente lo mismo que `Verificar::logueado()` (claves `key`, `usuarioId`, `negocioId`, criptograma `md5(usuarioId.'230916'.negocioId)`, inactividad `sesion_inactividad_min`, `ultimaActividad`) y responde igual: 401/403 JSON en AJAX, redirección con aviso en navegación.
* Middleware `permiso:85`: misma regla que `Verificar::tienePermiso()` sobre la cadena `control` (y `verificarPermisoOperativo`, `verificarAlgunPermiso`).
* **Login en Laravel** (`POST iniciar_sesion`): `select dipei.loguear(...)` (bloqueo por usuario), `login_bloqueo_segundos`, límite por IP (`LOGIN_MAX_FALLOS_IP`, misma consulta `fallosRecientesIp`), regenera el id, escribe el archivo con **las mismas claves** que `C_Login::cargarSesion()` y el menú (`menuNivel0..3`). Así cualquier pantalla de CodeIgniter funciona con una sesión creada por Laravel, y al revés.
* Las contraseñas ya son bcrypt de `pgcrypto` (`$2a$`): `password_verify` las acepta; de todos modos se valida en la base con `dipei.loguear`, como hoy.
* Laravel no usa su propio almacén de sesión para estos usuarios (driver `array`), así no hay dos sesiones que se desincronicen.

## 4. Seguridad (debe quedar igual o mejor)

| Control | CodeIgniter hoy | Laravel |
|---|---|---|
| CSRF | Cookie + campo `csrf_diamond` (doble envío, sin regenerar) | Middleware que valida **el mismo** token y cookie, para que un formulario de CodeIgniter pueda enviar a Laravel y viceversa. Mismas exclusiones (tarea de WhatsApp con API-Key) |
| CSP con nonce | Hook `Csp` + `csp_nonce()` guardado en la sesión (`dl_csp_nonce`), política en `config.php` | Middleware que envía la misma política; `@nonce` en Blade con el mismo nonce de la sesión |
| Bloqueo de login | `dipei.loguear` (usuario) + `LOGIN_MAX_FALLOS_IP` (IP) | Mismas funciones y variables |
| Rol de base | `wolfcore_diamantes` / `wolfcore_dollar` sin superusuario | El mismo rol, la misma `.env`; Laravel nunca conecta como `postgres` |
| Fotos y planos | Servidos por controlador solo con sesión | Ruta Laravel con `sesion.ci` + permiso, `X-Content-Type-Options`, nunca desde `public/` |
| Cabeceras, cookies | `HttpOnly`, `SameSite=Lax`, `Secure` con HTTPS | Iguales |
| SQL | Consultas con parámetros; `tests/auditoria_sql.php` = 0 | Solo `DB::select` con *bindings*; prueba estática equivalente en CI |

## 5. Estructura del proyecto (convenciones de WolfCore System / Rents / Coffe)

```
app/Http/Controllers/<Módulo>/…Controller.php   controladores delgados
app/Services/<Módulo>/…                         consultas (traducción 1:1 de los modelos CI)
app/Support/SesionCodeIgniter.php, Permisos.php, Marca.php
app/Http/Middleware/SesionCi.php, Permiso.php, CsrfCodeIgniter.php, Csp.php
config/marca.php       nombre, razón social, logos, colores, textos legales, por instancia
config/funciones.php   banderas de funciones que hoy difieren entre D y L
resources/views/layouts/app.blade.php (V_Header + V_Menu + V_Footer + V_Alertas + V_Modal_Negocio)
resources/views/<módulo>/…
database/sql/          migraciones SQL unificadas (las mismas de los repos, sin cambios), no Eloquent migrations
tests/Feature, tests/Paridad   PHPUnit 12 (como los otros proyectos) + scripts de paridad contra CodeIgniter
docs/                  este plan, inventario, bitácora de paridad por módulo
```

* Sin Eloquent para escribir dinero: las operaciones van por las funciones `dipei.*`. Para lectura se usa el *query builder* con las mismas consultas (mismo orden, mismos `GROUP BY`) para que los resultados sean idénticos.
* Los assets (Bootstrap 4.6.2, jQuery 3.7.1, DataTables, skin v10) se reutilizan tal cual al principio, para que las pantallas se vean idénticas; modernizar la interfaz es una etapa posterior, no parte de la paridad.

## 6. Verificación de paridad por módulo

1. Base de pruebas desechable: `CREATE DATABASE wolfcore_diamantes_prueba TEMPLATE wolfcore_diamantes` (y la de Dollar). Nunca se escribe en `wolfcore_diamantes` ni `wolfcore_dollar`.
2. `tests/regresion/recorrer.php` y `acciones.php` (los mismos scripts de los repos) contra CodeIgniter y contra la combinación CodeIgniter + Laravel; `comparar.php` debe dar 0 diferencias en las rutas del módulo.
3. Pruebas PHPUnit del módulo: sin sesión → redirección/401; sin permiso → 403; con permiso → mismo HTML normalizado; CSRF y CSP presentes.
4. Impresiones: PDF de contratos comparados por texto extraído + hash de páginas; POS comparadas byte a byte.
5. Mekano solo contra `tests/mocks/mekano_simulador.php`, con `INTEGRACIONES_EXTERNAS=0`.
6. Se registra en `docs/PARIDAD.md`: módulo, rutas, comando, resultado, fecha, commit.

Si un módulo no iguala, no se activa su línea en Nginx.

## 7. Orden de migración (olas)

| Ola | Contenido | Riesgo | Criterio de salida |
|---|---|---|---|
| 0 | Esqueleto, `.env` por instancia, conexión al rol, sesión compartida, login/logout, layout y menú, CSRF/CSP, permisos, errores | Alto (seguridad) | Login con usuarios reales de la copia en Laravel y navegación a pantallas CI sin volver a entrar; validador de seguridad sin regresiones |
| 1 | **Piloto: Acumulado por usuario** (`informe_usuarios`, permiso 85), después el resto de consultas e informes de solo lectura (17 controladores) | Bajo | `recorrer.php` idéntico en esas rutas |
| 2 | Impresiones (PDF/POS) y QR público | Medio | PDF/POS idénticos |
| 3 | Clientes, usuarios, avaluadores, negocio, precios, plan de cuentas, planos, configuración, fotos | Medio–Alto | `acciones.php --escrituras` con mismas filas; planos byte a byte |
| 4 | Contratos, renovación, retroventa, abonos, separados, ventas, anulaciones, caja, cierre, remates | Crítico | E2E 02–07, 16, 19 y `escrituras.php` con el mismo efecto en BD en la copia |
| 5 | Mekano, WhatsApp, SMS, respaldos, tareas de consola | Alto | Simulador Mekano, `INTEGRACIONES_EXTERNAS=0`, E2E 14 y 15 |

**Piloto propuesto:** Informes › Acumulado por usuario = rutas `acumulado_usuario` (formulario, `C_Informes::acumuladoUsuario`) e `informe_usuarios` (resultado, `C_InformesAcumuladoUsuario`, 72 líneas, 3 vistas), idéntico en los dos repos, una sola consulta de lectura (`dipei.caja`), permiso 85, pantalla con el layout completo. Ejercita sesión, permisos, layout, CSRF y DataTables sin riesgo de escribir datos.
Hallazgo a conservar (no corregir durante la migración): en `M_AcumuladoXUsuario::getAcumuladoPropio` la condición `u.fk_negocio_id NOT IN (SELECT u1.usuario_id …)` compara un id de negocio con ids de usuario; parece un error antiguo. Se migra igual para tener paridad y se anota en `docs/HALLAZGOS.md` para decidir aparte.

## 7.1 Destino final: todo en Laravel 13, refactorizado

> **Actualizado el 2026-11-18 por [ADR-001](DECISIONES.md):** cada módulo se **reescribe limpio** usando el original como referencia, en lugar de "migrar igual y luego refactorizar". Los errores del original no se copian: se corrigen con un registro en [`DIFERENCIAS_APROBADAS.md`](DIFERENCIAS_APROBADAS.md), y la verificación exige "idéntico salvo lo aprobado". Cada módulo tiene su ficha de trazabilidad en [`modulos/`](modulos/README.md). Lo que sigue de esta sección vale para el destino y para lo que no se refactoriza (la base); el método de dos pasos queda reemplazado.

La convivencia con CodeIgniter es temporal. **Al terminar la ola 5 no queda ninguna ruta en CodeIgniter**: se quita su bloque de Nginx, se archivan `application/` y `system/` y la aplicación es 100 % Laravel 13.

Tamaño de lo que se migra (Diamantes, líneas de PHP):

| Capa | Líneas |
|---|---:|
| Controladores | 13 714 |
| Modelos | 11 748 |
| Vistas | 29 812 |
| Helpers | 7 091 |
| Librerías | 11 992 |

En las librerías hay terceros (FPDF, QR) que se sustituyen por paquetes de Composer, no se migran.

**Cada módulo pasa por dos pasos, en commits separados:**

1. **Migrar igual (paridad).**
   * Las mismas consultas, en el mismo orden, y el mismo HTML.
   * Se verifica con `recorrer.php`, `acciones.php`, los E2E, y los PDF y las POS idénticos.
   * Ese resultado queda guardado como **línea base** del módulo.
2. **Refactorizar sobre esa red de seguridad**, con las convenciones de WolfCore System, Rents y Coffe:

   | Hoy (CodeIgniter) | Después (Laravel) |
   |---|---|
   | Validación a mano con `form_validation` | Form Requests |
   | `Verificar` y bits de la cadena `control` | Policies/Gates con permisos con nombre (`permisos.acumulado_usuario`). Un mapa traduce al bit de cada instancia mientras la base siga con `perfil_control` |
   | Modelos CI con SQL armado | Servicios por módulo. Eloquent o *query builder* para leer; las escrituras de dinero siempre por `dipei.fn_*` |
   | Vistas con lógica y `V_Script_*` | Componentes Blade y JS por módulo (Vite), con nonce |
   | Helpers globales | Clases en `app/Support`, inyectadas |
   | Bootstrap 4 / jQuery (skin v10) | Interfaz modernizada **después** de la paridad de la ola, pantalla por pantalla, con E2E de diseño |

   * Cada refactorización se compara contra la línea base del paso 1. Si cambia un resultado, la diferencia tiene que estar justificada y anotada en `docs/PARIDAD.md`.
   * Los errores antiguos anotados en `docs/HALLAZGOS.md` (p. ej. el filtro del Acumulado propio) se corrigen aquí, uno por commit, con tu aprobación, porque cambian cifras que hoy ven los usuarios.

**Lo que no se refactoriza.** Las 61 funciones PL/pgSQL y los ~200 disparadores se quedan en PostgreSQL:

* son las operaciones de dinero atómicas, los consecutivos con bloqueo y la auditoría de 42 tablas;
* Laravel las llama desde servicios (`ContratoService::renovar()` → `select dipei.fn_prorroga_nueva(...)`).

Pasarlas a PHP sería, si algún día se decide, un proyecto aparte, función por función, en copias de la base.

**Cuándo se apaga CodeIgniter:**

* las 6 olas están en paridad en Diamantes y en Dollar;
* los E2E completos pasan contra Laravel solo;
* hubo un periodo de uso en la copia sin diferencias.

## 8. Primera etapa: definición de "listo"

1. Inventario y plan aprobados (este documento).
2. Repositorio nuevo creado (privado), Laravel 13 conectado a `wolfcore_diamantes` (copia local) con el rol sin superusuario; login con usuarios reales de la copia; sesión compartida con CodeIgniter.
3. Piloto migrado y verificado contra CodeIgniter en Diamantes y en Dollar.

Commits pequeños: (1) docs, (2) esqueleto Laravel, (3) configuración por instancia, (4) sesión CI, (5) login, (6) layout y menú, (7) CSRF/CSP/permisos, (8) piloto, (9) pruebas de paridad.

## 9. Unificación de Diamantes (D) y Dollar (L)

El detalle por archivo está en [`DIFERENCIAS_D_L.md`](DIFERENCIAS_D_L.md). Esto es lo esencial:

* **Base del código: D + las correcciones de L.** D es la rama más avanzada: versión 3.8.0, CSP con nonce, escapado en vistas, QR firmado. L adoptó casi todo lo de D hasta la ronda 13 y tiene 19 correcciones propias que se incorporan:
  * permisos por pantalla en `C_Movimientos`, `C_Imagenes` y `C_ModificarCompras`;
  * D escapa dos veces los desplegables;
  * `procesoRemate` devuelve -1 cuando falla;
  * el error del pago mixto;
  * el aviso cuando la base corre como superusuario.
* **Marca (26 archivos):** nombre, skin y colores (`#002d53` frente a esmeralda), colores de los PDF, logos y textos como "Peso estimado/real" frente a "Peso oro/total". Todo pasa a `config/marca.php`. Cuidado: la etiqueta de peso que arma `M_GlobalMisc` y la que busca el PDF tienen que salir del mismo valor de configuración.
* **Funciones exclusivas:**
  * de D: Otras Compraventas, negocio "solo consulta", remate semanal automático y fotos en Compras Almacén;
  * de L: cola de notas crédito y la fila "Autorizado sin fotos" en el cierre.
  * Cada una queda como bandera en `config/funciones.php`, con su valor por instancia.
* **Reglas distintas (8 diferencias):**
  * límite de ingreso por IP: ventana fija en D, deslizante en L;
  * documento soporte de Mekano: todas las compras en D, solo contratos tipos 1 y 3 en L;
  * reglas de Mekano fijas para los negocios 14, 19, 20 y 23, que pasan a configuración.
  * Cada una queda como configuración por instancia, **con el comportamiento actual de cada empresa como valor por defecto**: la migración no le cambia ninguna regla a nadie.
* **La base no se toca en esta etapa.** Laravel detecta qué migraciones SQL tiene cada copia (con las consultas de detección que ya trae `config/sistema.php`) y se adapta. Unificar las migraciones (orden de 15 pasos en `DIFERENCIAS_D_L.md` §3.6) es una etapa aparte que se prueba en copias desechables y requiere tu aprobación.
* **Choque de permisos:** en D el bit 130 es Otras Compraventas y el 131 Pendientes en Mekano; en L el 130 es Pendientes en Mekano. Como los permisos son posiciones en la cadena `control`, en esta etapa Laravel usa un **mapa de permisos por instancia** (`pendientes_mekano` = 131 en D, 130 en L) en lugar de números fijos. No hace falta renumerar datos.
* **Cookies:** las dos usan `ci_session_diamond` y `csrf_diamond`. En la aplicación unificada el nombre depende de la instancia, para que no se pisen si comparten dominio. CodeIgniter de cada empresa conserva el suyo y Laravel usa ese mismo nombre.
* **Rol de base:** se recomienda el modelo de L (permisos mínimos, sin ser dueño del esquema). Hoy D tiene un rol dueño del esquema. Cambiarlo es un paso de despliegue y se decide aparte.

## 10. Decisiones que necesito del usuario

1. **Nombre del repositorio nuevo** (privado, en `JohanVelez22`) y de la carpeta en `C:\Proyectos`. Propuesta: `wolfcore-joyeria`, en la carpeta `C:\Proyectos\WolfCore Joyeria`.
2. **Aprobar el piloto:** Informes › Acumulado por usuario.
3. **Login en Laravel desde la ola 0** (recomendado: Laravel escribe la sesión de CodeIgniter) o, más conservador, dejar el login en CodeIgniter y que Laravel solo lea la sesión hasta terminar la ola 1.
4. **Reglas distintas:** confirmar que cada empresa conserva su comportamiento actual, en especial el documento soporte de Mekano (todas las compras en D, solo contratos en L), que conviene confirmar con El Diamante.
