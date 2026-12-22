# Ola 1 · Informes › Inventario

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | Formularios: 60 (con restricción), 61 (mayores), 62 (vehículos), 63 (compra directa), 64 (compra directa mayor). Resultados: cualquiera de 60–64 y además el del tipo pedido |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `inventario_con_restriccion(_mayor|_vehiculos)`, `inventario_directa(_mayor)` → `C_Informes::informeInventario*`; `inventario_detallado`, `inventario_acumulado` → `C_InformeInventario`.
* **Modelos:** `informes/M_Inventario` (detallado, vehículos, negocios del global) y `M_GlobalMisc::getGrupos`.
* **Vistas:** `informes/inventario/*` (formularios, resultado y sus tablas, script).
* **Inventario con la app móvil** (permiso 87): migrado aparte, ver [4-inventario-app-movil.md](4-inventario-app-movil.md). Sigue en CodeIgniter el AJAX de subgrupos del formulario.

## 2. Especificación

* **Detallado:** obligatorios `tipoInventario`, `tipoCompras`, `opcionInventario` (si falta alguno, vuelve a `operaciones_diarias`). Tipo de compra 1–5 con su permiso (otro valor: aviso "Elija un tipo de inventario válido." y al tablero). Categorías oro, joye, tecno, electro, tools, bici, otros, vehículos, todo y grupo (subgrupo elegido). Filtros: por artículo o por contrato, fecha límite o rango (sin opción, hoy), plazo, estado (separados), sobrecosto, global y rangos de precio de compra, de venta y de gramos.
* **Rangos:** con los dos extremos deja el aviso "El precio menor no es válido." (o de gramaje) aunque el rango sea válido, como el original; si está invertido vuelve a `inventario_directa`.
* **Fechas inválidas:** aviso "Las fechas del informe no son válidas." y al tablero.
* **Acumulado:** obligatorios `tipoInventario` y `tipoAcumulado` (si no, vuelve a `inventario_con_restriccion`); suma por subgrupo, el por cobrar negativo cuenta 0.
* **Global:** todos los negocios activos con `estado_informe_global`; vehículos siempre del negocio de la sesión.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-inventario.php`.
* **Controlador:** `app/Http/Controllers/Informes/InventarioController.php` (mismas tablas de títulos, categorías y subgrupos).
* **Servicio:** `app/Services/Informes/InventarioService.php`: el mismo SQL que armaba CodeIgniter. Fechas validadas y enteros van escritos (como en el original); precios, gramos y subgrupo elegido van como parámetros.
* **Vistas:** `resources/views/informes/inventario/*` (convertidas de las originales; JS sin cambios, con nonce).

## 4. Diferencias con el original

* Ninguna en lo que se ve en producción. **H-06:** compra directa por contrato lee columnas que no existen; producción oculta el aviso y Laravel hace lo mismo.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/InventarioTest.php` (8): aviso del formulario de almacén, datos obligatorios, tipo inválido o sin permiso, rangos (aviso y vuelta), fecha inválida, parámetros de oro por artículo, global y vehículos, acumulado por subgrupo.
* Paridad `tests/Paridad/casos/1-inventario.php` (38): 5 formularios, cajero y negado, las 10 categorías con sus filtros, compra directa (todo, separados, para venta), global, acumulados y errores.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 38/38 iguales; suite completa 152/152. Capturas `capturas/2026-12-21/15-laravel-inventario-formulario.png` y `16-laravel-inventario-oro.png`.
* **Activación:** agregar las 7 rutas al `location` de Laravel en Nginx. **Revertir:** quitarlas.
