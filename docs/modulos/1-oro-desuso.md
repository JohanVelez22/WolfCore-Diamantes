# Ola 1 · Gerencia › Oro en Desuso

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; retirar sigue en CodeIgniter) |
| Permisos | 119; Dar de Baja 40 (directa) y 41 (directa mayor) solo cambian el aviso de la pantalla |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `oro_desuso` → `gerencia/C_OroDesuso::index`; `oro_desuso_datos` (GET JSON) → `datos`; `oro_desuso_retirar` (POST); `oro_desuso_exportar` (Excel).
* **Modelo:** `gerencia/M_OroDesuso` (`candidatos`, `lotes`). **Vistas:** `gerencia/V_OroDesuso` y `V_Script_OroDesuso` (sin modal de negocio).

## 2. Especificación

* Candidatos: compras directas (2 y 5) PARA VENTA cuya pureza principal es de clase ORO; búsqueda (2 caracteres o más) por código exacto o descripción; hasta 2.000, ordenados por días en vitrina.
* Historial: últimos 200 lotes del negocio con usuario, observación, totales y códigos.
* `oro_desuso_datos` solo responde a AJAX o `Accept: application/json`.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-oro-desuso.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/OroDesusoController.php`.
* **Servicio:** `app/Services/Gerencia/OroDesusoService.php` (mismo SQL; escape del LIKE de `VitrinaService`).
* **Vista:** `resources/views/gerencia/oro_desuso.blade.php` (convertida).
* **Siguen en CodeIgniter:** `oro_desuso_retirar` (da de baja con `dipei.fn_compra_baja` en una transacción) . Se migra con las escrituras (E4/E6). `oro_desuso_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* Ninguna. `ms` se normaliza en la paridad.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/OroDesusoTest.php` (3): permiso 119, historial escapado y aviso según permisos de baja, búsqueda recortada y solo AJAX.
* Paridad `tests/Paridad/casos/1-oro-desuso.php` (9): pantalla (con un lote sintético en la copia), negada, sin sesión; candidatos, texto, una letra, comodines, sin AJAX, negado.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 9/9 iguales; suite completa 253/253. Captura `capturas/2026-12-21/24-laravel-oro-desuso.png`.
* En la copia `diamond_app_prueba` se agregó un lote sintético (negocio 13) para probar el historial.
* **Activación:** agregar `oro_desuso` y `oro_desuso_datos` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
