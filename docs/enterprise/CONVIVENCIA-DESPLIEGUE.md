# Convivencia con CodeIgniter y preparación para producción (E10)

Guía para el día en que el dueño autorice activar módulos de Laravel en un servidor. **Nada de esto se ha hecho en producción.** Todo lo que dice "probado" se probó en el laboratorio de la nube (2026-12-22). La arquitectura está en `docs/PLAN_MIGRACION.md` §2: un solo sitio de Nginx por instancia, las rutas migradas van a Laravel y el resto sigue en CodeIgniter, con la misma sesión y la misma base.

## 1. Bloque de Nginx con las rutas migradas (WCD-OPS-001)

* Se genera, no se escribe a mano: `WOLFCORE_INSTANCIA=diamantes php artisan wolfcore:nginx --publica=C:/Proyectos/WolfCore-Diamantes/public --php=127.0.0.1:9083 > wolfcore_laravel.conf`. Solo imprime; no toca Nginx.
* La lista sale de las rutas del grupo `ci` de Laravel (`routes/ci/*.php`), así que siempre coincide con lo que Laravel sabe atender. Una ruta sin parámetros va exacta (`/ruta` o `/ruta/`); `/ruta/otra-cosa` sigue en CodeIgniter. Una ruta con parámetros manda su prefijo fijo.
* Nginx no acepta parámetros de más de 4096 caracteres: la lista se reparte en varios `location` de hasta 3000 caracteres (hoy 4 bloques para 273 rutas exactas, 1 con parámetros y la raíz `/`).
* Dónde va: `include` del archivo dentro del `server` de la instancia, **antes** del `location /` de CodeIgniter.
* Probado con nginx 1.24 en el laboratorio: `nginx -t` correcto, y con respuestas fijas en lugar de FastCGI, 13 URLs fueron a donde debían (`/`, `/inicio`, `/inicio/`, `/inicio?a=1`, `/respaldos_crear`, `/zeta`, `/abonar_compras` y la ruta con parámetro a Laravel; `/respaldos/x`, `/no_migrada`, `/index.php`, otra ruta del mismo controlador CI y `/public/js/app.js` a CodeIgniter). Las vistas de Laravel usan los archivos estáticos de CodeIgniter (`public/...`), que siguen en CodeIgniter.
* El proxy del laboratorio (`lab/scripts/proxy.js`) usa la misma lista: `php artisan wolfcore:nginx --regex > lab/rutas_migradas.txt`.
* **Activar por partes:** el comando da todas las rutas migradas. Para activar solo algunos módulos, se deja en el archivo solo las rutas de esos módulos (cada ficha `docs/modulos/*.md` dice cuáles) y se recarga Nginx. Volver atrás = quitar las rutas y recargar (segundos, sin tocar datos).

## 2. Laravel en el servidor

1. Dependencias sin las de desarrollo: `composer install --no-dev --optimize-autoloader`. En el laboratorio, los paquetes de desarrollo (`laravel/boost`, `laravel/mcp`, `laravel/pail`, `nunomaduro/collision`) sumaban ≈52 ms por petición.
2. `.env.<instancia>` con los mismos valores que el `.env` de CodeIgniter de esa instancia. Plantilla: `.env.instancia.example`. Deben coincidir: base y rol (`DB_*`), carpeta y cookie de sesión (`CI_SESION_*`), CSRF (`CI_CSRF_*`), `APP_ENCRYPTION_KEY` (QR), `CI_RUTA_PUBLICA` (fotos y planos), `CI_BASE_URL`, `BACKUP_*`, `PG_DUMP_PATH` y `PG_RESTORE_PATH`, límites de login. `APP_ENV=production`, `APP_DEBUG=false`, `INTEGRACIONES_EXTERNAS=0` mientras Mekano y la facturación electrónica estén reservadas.
3. Cachés por instancia: `WOLFCORE_INSTANCIA=diamantes php artisan optimize` (y lo mismo con `dollar`). La caché de configuración es un archivo por instancia (`bootstrap/cache/config.<instancia>.php`): la de una no sirve a la otra.
4. OPcache activo en el PHP 8.3 de FastCGI (`opcache.enable=1`, `opcache.memory_consumption=192`, `opcache.max_accelerated_files=20000`). Con `opcache.validate_timestamps=0` hay que recargar PHP en cada despliegue.
5. `storage/` y `bootstrap/cache/` con escritura para el usuario de PHP. La carpeta de sesiones y `BACKUP_DIR` son las de CodeIgniter.
6. Medido en el laboratorio (305 pantallas GET, `docs/enterprise/RENDIMIENTO.md`): sin paquetes de desarrollo, con autoload optimizado y OPcache, Laravel 14,2 s contra 13,0 s de CodeIgniter (antes 31,8 s); ninguna pantalla 1,5 veces más lenta. Un respaldo real de la copia (≈184 MB) tardó 27 s en Laravel y 33 s en CodeIgniter.

## 3. Tareas programadas

* Siguen siendo las de CodeIgniter (`php index.php tareas respaldo`, `estado`, `fotos_heredadas`, `remate_semanal`).
* Desde WCD-FEAT-065, `php artisan wolfcore:tareas respaldo|verificar|retencion|restaurar_prueba --ejecutar` hace lo mismo que CodeIgniter (mismos textos y código de salida). Cambiar el Programador de tareas o cron a Laravel es decisión del dueño; sin `--ejecutar` todo es en seco. Desde WCD-FEAT-066 también `remate_semanal` y `fotos_heredadas` con `--ejecutar`, comparadas con CodeIgniter en el laboratorio. Hay que programar una sola de las dos aplicaciones para cada tarea, nunca las dos (el remate correría dos veces).
* «Probar restauración» necesita que el rol de la base tenga CREATEDB (igual en las dos aplicaciones).

## 4. Antes de activar en producción (requiere autorización del dueño)

* Migraciones SQL de Proyectodiamantes desplegadas junto con su código (`DEPLOY_CHECKLIST.md` de ese repositorio) y el índice `dipei.retiro(fk_movimiento)` (PR 3 de Proyectodiamantes).
* Respaldo completo y probado de la base antes del cambio (pantalla de Copias de Seguridad o `tareas respaldo`, y «Probar restauración»).
* Paridad completa en verde contra una copia `_prueba` reciente de producción, y PHPUnit completo.
* Decisiones que cambian el comportamiento: A-1 (opción 3, WCD-FIN-005) y política de sesión (opción 2, WCD-SEC-009) ya decididas el 2026-12-22 y programadas en las dos aplicaciones: deben desplegarse juntas en CodeIgniter y Laravel. Sigue abierta: quién tiene el permiso 102 (descargar la base completa).
* Activar primero los módulos de solo lectura, luego los de escritura, con el bloque de Nginx parcial (§1).
