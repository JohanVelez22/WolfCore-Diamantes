# Rendimiento: medición antes y después (WCD-PERF-001)

Medición del 22 de diciembre de 2026 en el laboratorio de la nube: copia `diamond_app_prueba` (3,5 GB), PostgreSQL 16 local, servidor embebido de PHP 8.3 (un proceso, sin Nginx). Son tiempos de laboratorio: sirven para comparar CodeIgniter con Laravel en la misma máquina, no como promesa de tiempos en producción.

## 1. Cómo se mide

`php tests/Rendimiento/tiempos.php <url_codeigniter> <url_laravel>`

* Toma todas las pantallas GET de los casos de paridad que solo leen (305 rutas con sus parámetros: tablero, búsqueda global, clientes, contratos, exportes, PDF, Gerencia, Score, etc.).
* Inicia sesión como administrador de prueba en cada aplicación (`.env.paridad`, no versionado).
* Pide cada pantalla 3 veces en cada aplicación y usa la mediana.
* Informa la suma de medianas, las pantallas en que Laravel tarda más de 1,5 veces lo de CodeIgniter (y más de 150 ms) y las 20 más lentas.

## 2. Resultado

| Configuración de Laravel | Suma de 305 pantallas | CodeIgniter en la misma corrida | Pantallas 1,5× más lentas |
|---|---|---|---|
| Antes: laboratorio de desarrollo (paquetes de desarrollo cargados, sin cachés, autoload normal) | 31,8 s | 12,7 s | 9 |
| Solo `php artisan optimize` + OPcache, todavía con paquetes de desarrollo | 31,5 s | 12,8 s | 2 |
| Después: como producción (`--no-dev`, autoload optimizado, `optimize`, OPcache con `validate_timestamps=0`) | **14,2 s** | 13,0 s | **0** |

Costo fijo por petición (ruta inexistente, mediana de 9): 55 ms antes y 3 ms después. CodeIgniter: 1 ms.

Pantallas puntuales con sesión (mediana de 15, configuración de producción):

| Pantalla | CodeIgniter | Laravel |
|---|---|---|
| `notificaciones` | 12,0 ms | 16,1 ms |
| `dashboard` | 44,3 ms | 61,6 ms |
| `precios_oro_vigentes` | 11,3 ms | 20,5 ms |

Las más pesadas (mismo orden en las dos aplicaciones, la consulta manda): `score_exportar` 1,65 s en CI y 1,70 s en Laravel; `imprimir_contratos_vencidos` 0,51 s y 0,45 s; contrato PDF 0,30 a 0,44 s en ambas; `gerencia_datos` resumen desde 2020 0,44 s y 0,38 s.

## 3. Qué explica la diferencia

* El 95 % del costo extra del laboratorio era arranque del marco: los paquetes de desarrollo (`laravel/boost`, `laravel/mcp`, `laravel/pail`, `nunomaduro/collision`) se registran en cada petición, y sin autoload optimizado ni OPcache cada clase se busca y compila de nuevo.
* Lo que queda (≈4 ms por petición) es el arranque de Laravel más la conexión a PostgreSQL (≈11 ms la primera vez en el laboratorio) y la consulta de `set_config` de auditoría, que CodeIgniter también hace.
* No se tocó ninguna consulta ni regla: las dos aplicaciones ejecutan las mismas consultas sobre `dipei`.

## 4. Qué hace falta en producción

Ya está en `CONVIVENCIA-DESPLIEGUE.md` §2 y en la fase 0 de `PLAN-DESPLIEGUE-REVERSION.md`: `composer install --no-dev --optimize-autoloader`, `WOLFCORE_INSTANCIA=<instancia> php artisan optimize` y OPcache (`opcache.memory_consumption=192`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=0` con recarga de PHP-FPM en cada despliegue). Sin esos tres pasos Laravel tarda más del doble.

## 5. Pendiente

* Medir en el servidor real con Nginx y PHP-FPM durante la fase 0 del despliegue (sin rutas activas), con este mismo script apuntando a cada aplicación.
* `score_exportar` (1,7 s en ambas) es candidata a índice o a resumen precalculado; no se cambia hasta medir en producción, porque toca la base.
