# Herramientas › Copias de Seguridad y Estado del Sistema

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio) · sin activar en Nginx |
| Riesgo | Medio desde WCD-FEAT-064: crea y borra archivos de respaldo y bases `_verif_` (Estado del Sistema sigue en solo lectura) |
| Permisos | 100 (Copias de Seguridad), 101 (Estado del Sistema); 102 para eliminar, retención, restaurar y borrar la base de verificación; descargar es un permiso por persona (`7-reglas-caja-bajas-permisos.md`) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas migradas:** `respaldos` → `sistema/C_Respaldos::index`, `respaldos_lista` → `::lista` (solo AJAX), `estado_sistema` → `sistema/C_EstadoSistema::index`.
* **En Laravel desde WCD-FEAT-063:** `respaldos_conservar` y `respaldos_descargar` (§8).
* **En Laravel desde WCD-FEAT-064:** `respaldos_crear`, `respaldos_verificar`, `respaldos_eliminar`, `respaldos_retencion`, `respaldos_restaurar` y `respaldos_borrar_base` (§9).
* **Siguen en CodeIgniter:** las tareas de consola `tareas/*` (el respaldo automático programado es `php index.php tareas respaldo`).
* **Origen de la lógica:** `libraries/Respaldos.php` (parte de lectura), `models/sistema/M_Respaldos.php` (consultas), `models/sistema/M_EstadoSistema.php`, `config/respaldos.php`, `config/sistema.php`. **Vistas:** `sistema/V_Respaldos`, `V_Script_Respaldos`, `V_EstadoSistema`.

## 2. Especificación

* Copias de Seguridad: problemas de configuración, alerta del respaldo automático (sin automático correcto, más viejo que `BACKUP_ALERTA_HORAS` o último intento con error), KPI de último automático, espacio usado, espacio libre y retención; lista (AJAX) con tamaño, integridad, restauración probada, plan de retención (último, conservar, manuales recientes, uno por día, semana y mes) y comandos para restaurar a mano en una base nueva; ayuda con el comando de la tarea programada de CodeIgniter.
* Estado del Sistema: resumen por nivel y secciones PHP, Base de datos, Migraciones, Servidor y Seguridad.

## 3. Implementación (Laravel)

* `App\Support\Sistema\Respaldos` (lectura de la librería), `App\Services\Sistema\RespaldosService` (consultas), `App\Services\Sistema\EstadoSistemaService` (usa `EstadoSistema` del panel de configuración para PHP y migraciones).
* `Sistema/RespaldosController`, `Sistema/EstadoSistemaController`, rutas `routes/ci/4-sistema.php`, vistas `resources/views/sistema/{respaldos,respaldos_script,estado}.blade.php`.
* Configuración `wolfcore.respaldos`: las mismas variables `BACKUP_*`, `PG_DUMP_PATH` y `PG_RESTORE_PATH` del `.env` de CodeIgniter (deben ser iguales en los dos `.env`). La carpeta del sitio que muestra la ayuda es `CI_RUTA_PUBLICA`.

## 4. Diferencias con el original

* `problemas()` no crea `BACKUP_DIR` ni escribe el `.htaccess` de bloqueo: si la carpeta no existe, lo dice (CodeIgniter la crea al abrir su pantalla o al respaldar).
* Estado del Sistema revisa la instalación que sirve la pantalla. En **Servidor**: carpetas escribibles de Laravel (`storage/logs`, `storage/framework`, `bootstrap/cache`) además de las de fotos y planos de CodeIgniter, y los errores de `storage/logs` en vez de `application/logs`. En **Seguridad**: `APP_ENV`/`APP_DEBUG` en vez de `CI_ENV`, la cookie y la CSP de Laravel, `APP_KEY` y `APP_ENCRYPTION_KEY`, y la carpeta pública de Laravel en vez de la prueba por HTTP de archivos internos (que sigue en el Estado del Sistema de CodeIgniter). PHP, Base de datos y Migraciones son iguales.

## 5. Pruebas

* PHPUnit `tests/Feature/Sistema/RespaldosTest.php` (4): plan de retención, alertas, problemas de configuración sin crear la carpeta y acceso sin sesión.
* Paridad `tests/Paridad/casos/4-sistema.php` (12): pantalla y lista vacías y con 4 respaldos sintéticos (990001–990004, se borran al terminar), lista sin AJAX, Estado del Sistema con y sin respaldos (comparando PHP, Base de datos y Migraciones), sin sesión y cajero sin permisos. En el laboratorio los dos `.env` tienen `BACKUP_DIR=/tmp/wc_respaldos` (sin él, el CodeIgniter de desarrollo pinta avisos de PHP en la lista con respaldos).

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 12/12 sin diferencias; PHPUnit del módulo 4/4.
* Activación: agregar `respaldos`, `respaldos_lista` y `estado_sistema` al bloque de Laravel en Nginx (las demás rutas de respaldos se quedan en CodeIgniter). Reversión: quitarlas.

## 7. Tareas programadas en seco (WCD-FEAT-060)

* `php artisan wolfcore:tareas {tarea} [argumentos]` (`app/Console/Commands/TareasProgramadas.php`) repite las tareas de `sistema/C_Tareas`. Sin `--ejecutar` no escribe: dice lo que haría cada una. Con `--ejecutar` hace lo mismo que `php index.php tareas ...` (WCD-FEAT-065 y 066). Lo programado en el servidor sigue siendo CodeIgniter hasta que el dueño cambie el Programador de tareas o cron.
* `estado`: completa (solo lee); mismo texto y código de salida que CodeIgniter (comparado a mano en el laboratorio: igual salvo la hora).
* `respaldo [con_archivos|sin_archivos]`: problemas de configuración (código 1) o qué base, esquema y carpeta respaldaría, si incluiría fotos y planos (regla `BACKUP_INCLUIR_ARCHIVOS`, semanal = si no hay un respaldo con fotos en 7 días) y qué eliminaría la retención.
* `verificar [id]`, `restaurar_prueba [id] [conservar]`: qué respaldo verificaría o restauraría y en qué base nueva; no corre pg_restore ni crea bases.
* `retencion`: qué respaldos se eliminarían (#ids) y cuánto espacio se liberaría.
* `fotos_heredadas [negocio]`: cuántas compras recibirían fotos de su contrato de origen y cuántas fotos (sin copiar).
* `remate_semanal [AAAA-MM-DD]`: por negocio que opera, cuántos contratos con restricción irían a proceso de remate (con `fn_compras_vencidas` sin modificar `fecha_retiro`; no pasa nada a estado 8 ni abre lotes). Diferencia conocida: el proceso real primero devuelve a vigentes las compras del negocio que estén en estado 8; el conteo en seco no las cuenta si la función solo lista vigentes.
* PHPUnit `tests/Feature/Sistema/TareasProgramadasTest.php` (2).
* **Desde WCD-FEAT-065:** con `--ejecutar`, `respaldo`, `verificar`, `retencion` y `restaurar_prueba` se ejecutan de verdad con `RespaldosOperaciones` (§9) y escriben lo mismo que `php index.php tareas ...`: respaldo AUTOMATICO y luego la retención, mismos textos con fecha y mismo código de salida. Sin `--ejecutar` todo sigue en seco. `fotos_heredadas` y `remate_semanal` se ejecutan de verdad desde WCD-FEAT-066 (ver abajo). Lo programado en el servidor sigue siendo la tarea de CodeIgniter mientras el dueño no cambie el Programador de tareas o cron. Prueba: `RespaldosOperacionesTest::test_tareas_de_respaldo_con_ejecutar_escriben_y_sin_ella_no`. Comparado con `php index.php tareas` en el laboratorio (respaldo sintético 990005 con un `.dump` real diminuto): `verificar 990005`, `verificar` (último), `verificar 999999`, `restaurar_prueba 990005` (crea y borra la base) y `retencion` dan el mismo texto y el mismo código de salida (5/5, salvo la hora y el nombre con fecha de la base).

* **Desde WCD-FEAT-066:** con `--ejecutar` también corren de verdad:
  * `fotos_heredadas [negocio]`: copia a cada compra que viene de otro contrato (`fk_compra_origen`) y no tiene fotos las fotos numeradas del contrato de origen (`ImagenesService::heredarFotos`, el mismo código de la pantalla de Imágenes). Mismo texto que CodeIgniter: «Compras revisadas: N; con fotos copiadas del contrato: N (N fotos). OK».
  * `remate_semanal [AAAA-MM-DD]`: con el usuario `tarea_auto` y origen `TAREA` en la auditoría, llama `ComprasVencidasService::procesoRemate` (la misma de Vencidos › Remates, WCD-FEAT-051) por cada negocio que opera: devuelve a vigentes lo que estaba en estado 8, pasa a estado 8 los contratos con restricción, abre el lote del negocio y mueve `fecha_retiro`, como `C_Tareas::remate_semanal`. Respeta `remate_lote_semanal` igual que el original.
  * Comparado con `php index.php tareas` sobre la copia de laboratorio el 2026-12-22, restaurando el estado entre corridas (`tests/Paridad/tareas/comparar_remate_semanal.sh` y `comparar_fotos_heredadas.sh`): `remate_semanal 2026-12-22` da la misma salida en los 16 negocios y deja iguales los contratos en estado 8, los lotes abiertos (7) y `fecha_retiro`; `fotos_heredadas 19` copia las mismas 2 fotos (mismo md5) con fotos sintéticas en un contrato de origen, y `fotos_heredadas` sin negocio da la misma salida (13.522 compras, 0 por copiar).
  * PHPUnit `tests/Feature/Sistema/TareasEjecutarTest.php` (base sintética propia): en seco no copia, con `--ejecutar` copia solo a la compra sin fotos y una segunda corrida no copia nada.

## 8. Conservar y descargar (WCD-FEAT-063)

* `respaldos_conservar` (POST AJAX, permiso 100): marca o desmarca `respaldo_conservar` solo en respaldos con estado OK; responde `{ok, mensaje}` como CI.
* `respaldos_descargar` (POST, permiso 100 y autorización del dueño): envía el `.dump` (o el `.zip` con `parte=archivos`) solo si el respaldo está OK, el nombre es válido y el archivo está dentro de `BACKUP_DIR`; suma `descargas`, fija `descargado_fecha` y `descargado_por` (el disparador de auditoría lo deja en Eventos). Mismas cabeceras que CI (`Content-Disposition`, `Content-Length`, `Cache-Control: no-store, private`, `X-Respaldo-SHA256`), comprobadas a mano con curl en las dos aplicaciones: archivo con el mismo md5.
* Pruebas: PHPUnit `tests/Feature/Sistema/RespaldosAccionesTest.php` (2); paridad en `4-sistema.php` (+18: conservar en cada estado, id inexistente y con texto, sin AJAX, cajero; descargar bd, archivos, parte rara, archivo ausente, sin zip, con error, eliminado, por GET, cajero y jefe), con el efecto en `dipei.respaldo`. Todos iguales el 2026-12-22.
* Observación para el dueño: en el laboratorio el usuario jefe de prueba (perfil 2, sin administrador) tiene el permiso 102 y puede descargar la copia completa de la base. Conviene revisar quién tiene 102 en producción.


## 9. Acciones que escriben (WCD-FEAT-064)

* `App\Support\Sistema\RespaldosOperaciones` = parte que escribe de `libraries/Respaldos.php`, línea por línea: `crear` (pg_dump `--format=custom --compress=6` con la instantánea de una transacción `REPEATABLE READ READ ONLY` de la aplicación, conteo de filas por tabla en la misma instantánea, `.parcial` renombrado al terminar, comprimido de `public/imagen` y `public/planos` de CodeIgniter sin `public/imagen/temp`, verificación inmediata), `verificar` (tamaño y SHA-256, `pg_restore --list`, `.zip` con `CHECKCONS`), `eliminar` (no borra uno marcado «Conservar» ni el último correcto; deja la fila como ELIMINADO), `retencion`, `restaurarPrueba` (base nueva `<base>_verif_<AAAAMMDDhhmmss>`, `pg_restore --no-owner --no-privileges`, compara filas por tabla) y `borrarBaseVerificacion`.
* Mismas protecciones que CI: contraseña solo en `PGPASSWORD`; programas sin shell (`proc_open` con arreglo, `bypass_shell`); archivos solo dentro de `BACKUP_DIR` (`Respaldos::ruta`); un respaldo a la vez con el **mismo** bloqueo de archivo `.respaldo.lock` y `pg_try_advisory_lock(20261107, 1)` que CodeIgniter (un respaldo de una aplicación bloquea el de la otra); solo se borra una base registrada en `dipei.respaldo`, con el patrón `^[a-z0-9_]{1,40}_verif_\d{14}$` y distinta de la base en uso.
* Controlador: primero exige AJAX (si no, 404) y después el permiso 102 en eliminar, retención, restaurar y borrar base, en ese orden, como CI. `crear` y `verificar` solo piden 100. Respuesta `{ok, mensaje}` + `id` (crear) o `base` y `detalle` (restaurar).
* `RespaldosService::crear()` (insert con `respaldo_id` devuelto) y `cerrarInterrumpidos()` (los EN_CURSO pasan a ERROR «Interrumpido...», como `M_Respaldos`).
* Pruebas:
  * PHPUnit `tests/Feature/Sistema/RespaldosOperacionesTest.php` (4) contra una base sintética propia (`wolfcore_respaldo_sintetica`, rol `wolfcore_prueba` con CREATEDB): ciclo completo crear con fotos y planos → verificar → restaurar → borrar base → eliminar; archivo alterado (verificar falla y restaurar no sigue); bloqueo y nombres de base que nunca se borran (incluido uno con comillas y `DROP`); retención.
  * Paridad `4-sistema.php` (+35, módulo 63): `crear_real` hace el respaldo de verdad de la copia del laboratorio en cada aplicación (≈184 MB, 1362 objetos; CI 33 s, Laravel 27 s) y compara mensaje y fila; verificar válido (respaldo 990005 con un `.dump` real diminuto de una base sintética de 3 filas), con SHA y lista mal, sin archivo, con error, eliminado, inexistente; eliminar sin confirmar, en minúsculas, válido, conservado, último, ya eliminado, inexistente; retención sin confirmar y sin nada que borrar; restaurar válido (crea y compara la base `_verif_`), que no verifica, con error; borrar base ya borrada, sin restaurar, nombre inválido, que no existe y real (base creada antes y borrada por la app); cada acción sin AJAX y con cajero. Las bases `_verif_`, los archivos y las filas creadas se borran después de cada aplicación. Runner: claves nuevas `preparar` y `terminar` (funciones antes y después de cada aplicación).
* Verificado el 2026-12-22 en Diamantes (laboratorio): módulo completo sin diferencias; PHPUnit del módulo 4/4.
* La retención que de verdad borra se prueba en PHPUnit (en el laboratorio no hay respaldos viejos que el plan no conserve; inventarlos con archivos reales exigiría siete días distintos de respaldos).
* Activación: agregar las seis rutas al bloque de Laravel en Nginx junto con las de §6 y §8. El usuario de la base de producción necesita CREATEDB solo para «Probar restauración» (igual que CI). Reversión: quitarlas; los respaldos creados por cualquiera de las dos aplicaciones se leen igual en la otra (misma tabla, mismos nombres y carpeta).
