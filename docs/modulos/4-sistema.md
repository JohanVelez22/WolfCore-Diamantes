# Herramientas › Copias de Seguridad y Estado del Sistema (solo lectura)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura: no escribe en la base ni en disco) |
| Permisos | 100 (Copias de Seguridad), 101 (Estado del Sistema); 102 solo muestra el botón de descarga |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas migradas:** `respaldos` → `sistema/C_Respaldos::index`, `respaldos_lista` → `::lista` (solo AJAX), `estado_sistema` → `sistema/C_EstadoSistema::index`.
* **En Laravel desde WCD-FEAT-063:** `respaldos_conservar` y `respaldos_descargar` (§8).
* **Siguen en CodeIgniter (ejecutan pg_dump/pg_restore o borran archivos):** `respaldos_crear`, `respaldos_verificar` (guarda el resultado), `respaldos_eliminar`, `respaldos_retencion`, `respaldos_restaurar`, `respaldos_borrar_base` y las tareas de consola `tareas/*`. Los botones de la pantalla de Laravel siguen llamando a esas rutas (el proxy las manda a CodeIgniter).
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

* `php artisan wolfcore:tareas {tarea} [argumentos]` (`app/Console/Commands/TareasProgramadas.php`) repite las tareas de `sistema/C_Tareas` **sin escribir**: dice lo que haría cada una. Las tareas de verdad siguen en CodeIgniter (`php index.php tareas ...`), que es lo que se programa.
* `estado`: completa (solo lee); mismo texto y código de salida que CodeIgniter (comparado a mano en el laboratorio: igual salvo la hora).
* `respaldo [con_archivos|sin_archivos]`: problemas de configuración (código 1) o qué base, esquema y carpeta respaldaría, si incluiría fotos y planos (regla `BACKUP_INCLUIR_ARCHIVOS`, semanal = si no hay un respaldo con fotos en 7 días) y qué eliminaría la retención.
* `verificar [id]`, `restaurar_prueba [id] [conservar]`: qué respaldo verificaría o restauraría y en qué base nueva; no corre pg_restore ni crea bases.
* `retencion`: qué respaldos se eliminarían (#ids) y cuánto espacio se liberaría.
* `fotos_heredadas [negocio]`: cuántas compras recibirían fotos de su contrato de origen y cuántas fotos (sin copiar).
* `remate_semanal [AAAA-MM-DD]`: por negocio que opera, cuántos contratos con restricción irían a proceso de remate (con `fn_compras_vencidas` sin modificar `fecha_retiro`; no pasa nada a estado 8 ni abre lotes). Diferencia conocida: el proceso real primero devuelve a vigentes las compras del negocio que estén en estado 8; el conteo en seco no las cuenta si la función solo lista vigentes.
* PHPUnit `tests/Feature/Sistema/TareasProgramadasTest.php` (2).

## 8. Conservar y descargar (WCD-FEAT-063)

* `respaldos_conservar` (POST AJAX, permiso 100): marca o desmarca `respaldo_conservar` solo en respaldos con estado OK; responde `{ok, mensaje}` como CI.
* `respaldos_descargar` (POST, permisos 100 y 102): envía el `.dump` (o el `.zip` con `parte=archivos`) solo si el respaldo está OK, el nombre es válido y el archivo está dentro de `BACKUP_DIR`; suma `descargas`, fija `descargado_fecha` y `descargado_por` (el disparador de auditoría lo deja en Eventos). Mismas cabeceras que CI (`Content-Disposition`, `Content-Length`, `Cache-Control: no-store, private`, `X-Respaldo-SHA256`), comprobadas a mano con curl en las dos aplicaciones: archivo con el mismo md5.
* Pruebas: PHPUnit `tests/Feature/Sistema/RespaldosAccionesTest.php` (2); paridad en `4-sistema.php` (+18: conservar en cada estado, id inexistente y con texto, sin AJAX, cajero; descargar bd, archivos, parte rara, archivo ausente, sin zip, con error, eliminado, por GET, cajero y jefe), con el efecto en `dipei.respaldo`. Todos iguales el 2026-12-22.
* Observación para el dueño: en el laboratorio el usuario jefe de prueba (perfil 2, sin administrador) tiene el permiso 102 y puede descargar la copia completa de la base. Conviene revisar quién tiene 102 en producción.

