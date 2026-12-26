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

## 3.1 Varias sedes, rango de peso y artículos por fuera (WCD-REQ-010, solo en Laravel)

Pedido del dueño del 2026-12-26: los precios casi siempre se cambian para todas las sedes a la vez.

* **Sedes:** vienen marcadas todas las de la sesión que están activas y no están en solo consulta (D14 no sale). Hay un botón para dejar solo la sede donde está. Las puede cambiar quien tiene el permiso 91, el mismo de siempre (perfiles 1 y 2).
* **Todo o nada:** se aplica en una transacción. Si una sede no admite el cambio, no cambia ninguna. Queda un ajuste por sede en `ajuste_precio`, unidos por `ajuste_filtros ->> 'lote'` (no cambia la estructura de la base), y cada cambio sale en Eventos con la sede del artículo.
* **Rango de peso:** gramos de toda la compra, el mismo peso que se multiplica por el valor del gramo. Con un rango, lo que no tiene peso registrado queda por fuera.
* **Artículos por fuera:** en la vista previa se quita la marca de lo que no debe cambiar. Los totales, las sedes y el aviso de bajo costo cuentan solo lo marcado. El criterio guarda cuántos se dejaron por fuera.
* **Compras con artículos de otra categoría:** el precio de venta es uno solo por compra. Si se filtra por grupo, subgrupo o kilataje y la compra trae además otra cosa, sale avisada y **sin marcar**: la persona decide si la cambia completa.
* **Historial y reversa:** el ajuste de varias sedes sale en una sola fila. Reversar lo deshace en todas; la sede que ya tiene un ajuste posterior se deja como está y se dice cuál es.

Campos nuevos: `sedes` y `excluir` (ids separados por coma), `pesoMin` y `pesoMax`. Sin `sedes`, solo la sede de la sesión, como el original.

## 4. Diferencias con el original

* D-23: lo de la sección 3.1. Sin esos campos, lo escrito es igual (incluido el registro en `dipei.evento`) y la vista previa solo agrega `negocio` y `mixta` en cada fila.
* Si una escritura falla a mitad, Laravel reversa la transacción y responde el mensaje de error del original ("no se cambió ningún precio"); en el laboratorio CodeIgniter corre con `db_debug` y mostraría la página de error.

## 5. Pruebas

* PHPUnit `tests/Feature/Almacen/PreciosAlmacenTest.php` (4): porcentaje con mínimos proporcionales, mínimo que se mantiene / bajo costo / sin peso, validación del criterio, solo AJAX y permiso 91.
* Paridad `tests/Paridad/casos/3-precios-almacen.php` (26 casos, 10 con verificación de lo escrito: precio, mínimos, ajuste, detalle y evento). Las escrituras usan la única compra del subgrupo 68 y se restauran desde el detalle del ajuste.

* PHPUnit `tests/Feature/Almacen/PreciosVariasSedesTest.php` (9, base sintética): sedes que se ofrecen, varias sedes con artículos por fuera, nada cambia si una sede no lo admite, firma vencida, bajo costo, rango de peso, compras mixtas y reversa.
* Navegador: `tests/Interfaz/precios_sedes.cjs` (WCD-QA-009; `ACTUAL=1`, `MOVIL=1`).

## 6. Verificación y activación

* **2026-12-26, laboratorio, WCD-REQ-010:** paridad del módulo igual sin los campos nuevos (la pantalla ya no se compara). Con 5.000 artículos de prueba en 5 sedes: vista previa en menos de 1 segundo, aplicar en 2 y reversar en 7. No necesita SQL nuevo.

* **2026-12-21, Diamantes, laboratorio:** 36/36 iguales (26 respuestas + 10 efectos en la base).
