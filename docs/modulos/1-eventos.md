# Ola 1 · Administración › Eventos (visor de la auditoría)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura de `dipei.evento` y de las tablas de operación) |
| Permisos | 84 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Ruta:** `eventos` → `admin/C_Admin::ListarEventos`.
* **Modelo:** `admin/M_Admin` (operaciones, detalle, contratos por número, historia del contrato, catálogos).
* **Librería:** `libraries/Eventos_negocio.php` (frases de negocio, agrupación por petición, línea de tiempo).
* **Vistas:** `admin/V_Eventos` y `V_Script_Eventos` (con modal de negocio).

## 2. Especificación

* Vistas `operaciones` (100 operaciones por página, cursor `antes`), `detalle` (500 eventos por página) y `linea` (línea de tiempo de un contrato; sin contrato vuelve a operaciones).
* Filtros por GET saneados: fechas válidas, usuario numérico (0 = SISTEMA), tabla `[a-z_]{1,40}`, operación de una lista fija, contrato de hasta 9 dígitos, cursor con formato de marca de tiempo.
* También se ven los eventos sin negocio (SISTEMA).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-eventos.php`.
* **Controlador:** `app/Http/Controllers/Admin/EventosController.php`.
* **Servicio:** `app/Services/Admin/EventosService.php` (mismo SQL; las listas `IN ?` de CodeIgniter se expanden a un marcador por elemento, todo enlazado).
* **Librería:** `app/Support/Eventos/EventosNegocio.php`, port literal de `Eventos_negocio` (solo cambió el formato con Pint). Un cambio de redacción de las frases se hace en los dos lados mientras convivan.
* **Vista:** `resources/views/admin/eventos.blade.php` (convertida).

## 4. Diferencias con el original

* Ninguna.

## 5. Pruebas

* PHPUnit `tests/Feature/Admin/EventosTest.php` (3): permiso 84, filtros inválidos descartados, línea sin contrato, cursor y página del detalle.
* Paridad `tests/Paridad/casos/1-eventos.php` (17): operaciones (por omisión, anteriores, filtros, SISTEMA, aplicación, contrato), detalle (páginas 1, 3 y 5, usuario y tabla), línea (dos contratos, inexistente, sin contrato), valores inválidos, negado y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 17/17 iguales. Captura `capturas/2026-12-21/29-laravel-eventos.png` (datos anonimizados).

## 7. Página del sistema de diseño (WCD-FEAT-019)

* **Origen:** `sistema_diseno` → `admin/C_SistemaDiseno` (vista `admin/V_Sistema_Diseno`, con su propio script y cierre). Mismo permiso que Eventos (84); no está en el menú.
* **Laravel:** `SistemaDisenoController` (invocable), ruta en `routes/ci/1-eventos.php`, vista `resources/views/admin/sistema_diseno.blade.php` (convertida).
* **Pruebas:** PHPUnit `EventosTest::test_sistema_de_diseno_exige_el_permiso_84`; paridad `sistema_diseno` y `sistema_diseno_negado` (2/2 iguales, 2026-12-21).
