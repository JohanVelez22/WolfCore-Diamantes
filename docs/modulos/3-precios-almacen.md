# Ola 3 · Herramientas › Precios Almacén

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (cambia precios de venta y mínimos de venta en lote; tiene historial y reversa) |
| Permisos | 91 (todas las rutas) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `precios_almacen` (GET), `precios_almacen_vista`, `precios_almacen_aplicar`, `precios_almacen_reversar` (POST AJAX, JSON) → `almacen/C_PreciosAlmacen`.
* **Modelo:** `almacen/M_PreciosAlmacen` (lee compra, deco, subgrupo, grupo; escribe compra, deco, `ajuste_precio`, `ajuste_precio_detalle`, de `sql/2026-11_precios_almacen.sql`).
* **Vistas:** `almacen/V_PreciosAlmacen`, `V_Script_PreciosAlmacen` (sin la ventana de negocio).

## 2. Especificación (sin cambios de regla: misma fórmula del original)

* Alcance: compras directas (tipos 2 y 5, incluido lo rematado) del negocio, activas y en estado 3 PARA VENTA. Nunca contratos.
* Criterio: PORCENTAJE (−50 a 100, distinto de 0; nuevo = actual × (1 + valor/100)) o GRAMO ($1 a $10.000.000; nuevo = peso × valor; sin peso no cambia). Redondeo a 1, 100, 500 o 1.000 (otro valor = 1.000).
* Mínimos: en la misma proporción (sin superar el precio nuevo; un mínimo vacío o en 0 se deja) o se mantienen, y entonces no se baja ningún precio por debajo del mínimo.
* Filtros: tipo, origen (directa / rematados), grupo, subgrupo, kilataje (del nombre del subgrupo), fechas de compra.
* Aplicar: en una transacción, bloquea las compras (`FOR UPDATE`), recalcula y exige la misma firma de la vista previa; si hay precios bajo el costo exige confirmación expresa. Guarda el ajuste y el detalle (antes y después) para el historial.
* Reversar: solo el último ajuste aplicado; cada compra vuelve al precio anterior solo si sigue PARA VENTA y con el precio que dejó el ajuste (si no, se omite y se informa).
* Las acciones sin AJAX dan la página 404; sin permiso 91, el acceso negado de siempre.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-precios-almacen.php`.
* **Controlador:** `app/Http/Controllers/Almacen/PreciosAlmacenController.php`.
* **Servicio:** `app/Services/Almacen/PreciosAlmacenService.php` (mismo SQL y cálculo; inserts con `RETURNING`).
* **Vista:** `resources/views/almacen/precios.blade.php`.

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).
* Si una escritura falla a mitad, Laravel reversa la transacción y responde el mensaje de error del original ("no se cambió ningún precio"); en el laboratorio CodeIgniter corre con `db_debug` y mostraría la página de error.

## 5. Pruebas

* PHPUnit `tests/Feature/Almacen/PreciosAlmacenTest.php` (4): porcentaje con mínimos proporcionales, mínimo que se mantiene / bajo costo / sin peso, validación del criterio, solo AJAX y permiso 91.
* Paridad `tests/Paridad/casos/3-precios-almacen.php` (26 casos, 10 con verificación de lo escrito: precio, mínimos, ajuste, detalle y evento). Las escrituras usan la única compra del subgrupo 68 y se restauran desde el detalle del ajuste.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 36/36 iguales (26 respuestas + 10 efectos en la base).
