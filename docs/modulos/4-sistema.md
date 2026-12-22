# Herramientas › Copias de Seguridad y Estado del Sistema (solo lectura)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura: no escribe en la base ni en disco) |
| Permisos | 100 (Copias de Seguridad), 101 (Estado del Sistema); 102 solo muestra el botón de descarga |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas migradas:** `respaldos` → `sistema/C_Respaldos::index`, `respaldos_lista` → `::lista` (solo AJAX), `estado_sistema` → `sistema/C_EstadoSistema::index`.
* **Siguen en CodeIgniter (escriben):** `respaldos_crear`, `respaldos_verificar` (guarda el resultado), `respaldos_descargar` (registra la descarga), `respaldos_eliminar`, `respaldos_conservar`, `respaldos_retencion`, `respaldos_restaurar`, `respaldos_borrar_base` y las tareas de consola `tareas/*`. Los botones de la pantalla de Laravel siguen llamando a esas rutas (el proxy las manda a CodeIgniter).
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
