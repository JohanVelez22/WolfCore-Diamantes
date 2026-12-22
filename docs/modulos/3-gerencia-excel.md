# Ola 3 · Gerencia: exportaciones a Excel

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; los libros llevan datos de clientes, igual que hoy) |
| Permisos | Los de cada pantalla: 115 Score · 118 Flujo de caja · 117 Vitrina · 119 Oro en desuso · 113 Herramientas Gerenciales · 116 Pre-vencimientos |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* `score_exportar`, `flujo_caja_exportar`, `vitrina_exportar`, `oro_desuso_exportar`, `gerencia_exportar`, `prevencimientos_exportar` (todas GET) → `exportar()` de `gerencia/C_Score`, `C_FlujoCaja`, `C_Vitrina`, `C_OroDesuso`, `C_Gerencia` y `C_Prevencimientos`.
* Librería `application/libraries/Xlsx_simple.php`: escribe el .xlsx con la extensión zip de PHP, sin dependencias.

## 2. Especificación (sin cambios de regla)

* Mismos filtros que la pantalla de cada módulo (Score sin paginar; Flujo de caja hasta 92 días; Vitrina por vista; Pre-vencimientos por grupo con fila TOTAL).
* Números con formato de miles (#,##0 o #,##0.00), texto escapado; un texto que empieza por «=» se guarda como texto (no hay inyección de fórmulas).
* Nombre de archivo saneado (`[^A-Za-z0-9_.-]` → `_`), descarga con `Cache-Control: private, no-store`.

## 3. Implementación (Laravel)

* **Librería:** `App\Support\Excel\XlsxSimple` (port literal de Xlsx_simple; `descargar()` devuelve la respuesta en vez de `exit`).
* **Controladores:** `exportar()` en `ScoreController`, `FlujoCajaController`, `VitrinaController`, `OroDesusoController`, `HerramientasGerencialesController` y `PrevencimientosController` (`app/Http/Controllers/Gerencia`). Score y Flujo de caja comparten ahora `filtros()` / `parametros()` con la lista.
* **Servicio:** `OroDesusoService::detalle()` (hoja Detalle).
* **Rutas:** en los archivos `routes/ci/1-*.php` de cada módulo.

## 4. Diferencias con el original

* Ninguna en el contenido del libro ni en los encabezados comparados. Symfony escribe `Cache-Control: no-store, private` (mismo significado, otro orden).
* Las fechas internas del zip cambian en cada descarga en las dos aplicaciones: la paridad compara el contenido de cada parte del libro.

## 5. Pruebas

* PHPUnit `tests/Unit/XlsxSimpleTest.php` (2): tipos y estilos de celda, escape, fórmulas como texto, columnas AA+, nombre de hoja y encabezados de descarga.
* Paridad `tests/Paridad/casos/3-gerencia-excel.php` (26 casos): los seis libros con varios filtros, accesos negados, sin sesión y por POST. El ejecutor admite `'xlsx' => true`.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 26/26 iguales (libros de hasta 1 MB de XML, p. ej. Flujo de caja de todo el año recortado a 92 días).
