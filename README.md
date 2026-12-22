# WolfCore Diamantes (Laravel 13)

Sistema de compraventa y joyería de **El Diamante** y **Joyerías El Dólar** en una sola aplicación Laravel 13. Incluye contratos de retroventa, renovaciones, abonos, almacén, separados, caja, remates, facturación electrónica con Mekano, WhatsApp y SMS.

Reemplaza, **módulo por módulo**, a las dos aplicaciones CodeIgniter 3 (`Proyectodiamantes` y `eldollar`). Las dos conviven con este proyecto hasta que todo esté migrado.

* **[Documentación empresarial (estado, plan, requisitos)](docs/enterprise/README.md)**
* [Plan de migración](docs/PLAN_MIGRACION.md)
* [Inventario de controladores, modelos y vistas](docs/INVENTARIO.md)
* [Diferencias Diamantes/Dollar](docs/DIFERENCIAS_D_L.md)
* [Bitácora de paridad](docs/PARIDAD.md)
* [Hallazgos](docs/HALLAZGOS.md)
* [Decisiones (ADR)](docs/DECISIONES.md) · [Diferencias aprobadas](docs/DIFERENCIAS_APROBADAS.md) · [Fichas por módulo](docs/modulos/README.md)

## Principios

* **La base no se migra ni se rediseña.** Se usa el esquema `dipei` tal cual, con el mismo rol sin superusuario que CodeIgniter. Las funciones PL/pgSQL y los disparadores (dinero, consecutivos, auditoría) se llaman; no se reescriben. No hay migraciones de Laravel sobre `dipei`.
* **Una base de código, dos instancias.** `WOLFCORE_INSTANCIA=diamantes|dollar` elige el archivo `.env.diamantes` o `.env.dollar`. Marca, banderas y permisos están en `config/marca.php` y `config/funciones.php`.
* **Sesión compartida.** Laravel lee y escribe la misma sesión de CodeIgniter (`app/Support/CodeIgniter/SesionCi.php`), con el mismo CSRF y el mismo nonce de la CSP. El usuario no nota en qué aplicación está cada pantalla.
* **Reescritura limpia por módulos.** Cada módulo se escribe desde cero usando el original como referencia; todo lo que cambia respecto al original queda registrado y aprobado (trazabilidad desde el inicio, ADR-001).
* **Paridad antes de activar.** Cada módulo se compara contra CodeIgniter con `tests/Paridad` (ver `docs/PARIDAD.md`). Solo cuando da igual se activa su ruta en Nginx.

## Estado

| Ola | Contenido | Estado |
|---|---|---|
| 0 | Sesión compartida, inicio y cierre de sesión, layout, CSRF, CSP, permisos | Migrado y verificado (Diamantes y Dollar) |
| 1 | **Piloto: Informes › Acumulado por usuario**; luego el resto de consultas e informes | Piloto verificado y activo en wolfcore-diamantes.test; resto pendiente |
| 2–5 | Impresiones, clientes y catálogos, caja y contratos, integraciones | Pendiente |

## Puesta en marcha local

Requisitos: PHP 8.3 (el mismo FastCGI de CodeIgniter en FlyEnv), Composer, PostgreSQL 15 con las copias locales `wolfcore_diamantes` / `wolfcore_dollar`.

```sh
composer install
cp .env.instancia.example .env.diamantes   # completar la clave del rol wolfcore_diamantes y APP_KEY
cp .env.instancia.example .env.dollar      # idem, WOLFCORE_INSTANCIA=dollar, LOGIN_IP_MODO=deslizante
php artisan key:generate --env=diamantes   # o poner APP_KEY a mano
WOLFCORE_INSTANCIA=diamantes php artisan route:list
php vendor/bin/phpunit
```

Pruebas destructivas y de paridad: **siempre** contra copias `_prueba` (ver `docs/PARIDAD.md`). Nunca contra la base real.

## Seguridad

* CSRF de doble envío compatible con CodeIgniter.
* CSP sin `unsafe-inline`, con nonce por sesión.
* Límite de intentos de login por usuario (`dipei.loguear`) y por IP.
* Cookies `HttpOnly` y `SameSite=Lax`.
* Rol de base sin superusuario.
* Sin servir archivos de `storage/`; fotos y planos solo con sesión (cuando se migren).

Los `.env.*` y `.env.paridad` no se versionan. Las bases contienen datos reales de clientes y nunca se suben.
