# Ola 4 · Operaciones › Modificar compras y Corregir datos

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (cambia valor, plazo y artículos de contratos y compras directas; la caja la ajusta la base) |
| Permisos | 43 contratos, 44 mayores, 45 vehículos, 46 almacén, 47 almacén mayores (pantalla, modificar y corregir datos según el tipo) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `modificar_compras`, `modificar_compras_mayores`, `modificar_compras_vehiculos`, `modificar_compras_almacen`, `modificar_compras_almacen_mayores` → `compras/C_ModificarCompras`; `compras/C_ModificarCompras/consultarCompras` (AJAX); `actualizar_compras` → `compras/C_GuardarCompras::modificarCompras`; `modificar_compras_datos` y `corregir_datos_compra` (AJAX, corregir datos sin tocar valores).
* **Modelos:** `compras/M_ConsultaCompras::consultarCompra`, `compras/M_GuardarCompras::modificarCompra`, `estadoDecoValorMinVenta`, `M_ModificarCompras` (corrección).
* **Vistas:** `compras/modificar/V_Modificar_Compras_Vigentes`, `V_Modificar_Compras_Almacen`, `V_Corregir_Datos`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_compra_modificar` (rechaza con `DL: ...` por estado, negocio o renovaciones; ajusta caja e histórico), inserción de artículos nuevos en `dipei.deco` o del vehículo en `dipei.vehiculo`, evento `CORRIGE DATOS COMPRA` en `dipei.evento`.

## 2. Especificación

* La consulta trae la compra del negocio por número y tipo con cliente, artículos y avaluador (JSON servido como texto, igual que CI).
* Modificar: el cliente del contrato se crea o actualiza antes de la transacción (como CI); la función de la base modifica cabecera, inactiva los artículos marcados y la misma transacción agrega los nuevos. Si cambia el valor mínimo de venta del administrador se actualiza `deco` y se escribe su evento. Contratos van al contrato impreso (`contrato` o `contrato_vehiculo`); compras directas vuelven a su pantalla con «Compra modificada.». Rechazo: aviso con el motivo de la base (`ErrorOperacion`).
* Corregir datos: solo compras en estado 1, 3, 5 u 8; cambia avaluador (activo del punto), cliente (teléfono, correo, ciudad), descripción, subgrupo del mismo grupo, pesos y datos del vehículo, con motivo de al menos 10 caracteres y evento con antes/después. Sin AJAX, 404.

## 3. Implementación (Laravel)

* `routes/ci/4-modificar-compras.php`, `app/Http/Controllers/Compras/ModificarComprasController.php`, `app/Services/Compras/ModificarComprasService.php`, vistas `resources/views/compras/modificar/{vigentes,almacen,corregir_datos}.blade.php`.
* `ComprasService::detalle()` y `ComprasService::valorPesos()` (antes privados en `ComprasController`) ahora los usan contratos y modificar; la paridad de `4-contratos` se volvió a correr sin diferencias.

## 4. Diferencias con el original

* Ninguna en lo comparado.
* **Observación (se conserva el comportamiento de CI):** en Corregir datos, si un artículo falla la validación (subgrupo de otro grupo, descripción con facturas) se confirma lo ya cambiado antes de ese artículo (cabecera, cliente) sin escribir el evento de auditoría. Queda para decisión del dueño si se debe deshacer todo.
* En el laboratorio CI tiene `db_debug` activo: un rechazo de la base da 500 en CI y no en producción; esos casos van a PHPUnit. Lo mismo un valor no numérico en `Valor_Compra` (excepción de `sql_numero` en ambos).

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/ModificarComprasTest.php` (4): rechazo de la base con su aviso, compra directa modificada (parámetros de la función), corregir sin AJAX (404) y sin el permiso del tipo (403).
* Paridad `tests/Paridad/casos/4-modificar-compras.php`: 6 pantallas, 5 consultas, 5 modificaciones (contrato con artículo nuevo e inactivado, cliente nuevo, almacén con valor mínimo, vehículo, cajero), 9 de datos para corregir y 14 correcciones con verificación de compras, artículos, vehículo, caja, cliente, histórico y eventos nuevos. Compras sintéticas fijas 990150–990153 en el negocio 13.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 4-modificar-compras sin diferencias (39 casos con sus efectos); 4-contratos sin diferencias tras el cambio en `ComprasService`; PHPUnit 4/4 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.

## 7. Artículos completos (WCD-FIX-015, 2026-12-24)

* Una fila solo se puede escribir si está marcada; ponerla en $0 la quita, con aviso previo, y no se pueden quitar todas.
* `ModificarComprasService` compara el valor de la compra con la suma de sus artículos activos antes de confirmar. Si no coinciden, deshace todo (`ModificacionRechazada`). Una compra antigua ya descuadrada se puede modificar mientras el cambio no toque su valor ni sus artículos.
* Aquí un rechazo del servidor no conserva lo escrito: la compra sigue como estaba y se consulta otra vez.

## Todo o nada (WCD-FIX-038, 2026-12-28)

El cliente se actualiza en la misma transacción que la modificación. Corregir datos deshace todo si un artículo no se puede cambiar. Antes, en los dos casos, quedaban datos cambiados aunque el aviso dijera que no. Pruebas: `tests/Interfaz/modificar_conserva.cjs` y `tests/Financiero/cierre_contratos.php`.
