# Ola 4 · Compras › Venta de compra directa

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (ingreso a caja, factura de venta en almacén, medios de pago) |
| Permisos | 17 almacén, 18 mayores; botón Vender de Consultas: el de la venta del tipo o 9 + consulta del tipo (55, 56); guardar 9, 17 o 18 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `venta_compras_almacen`, `venta_compras_almacen_mayores`, `vender_compras` (POST desde Consultas), `guardar_venta` → `compras/C_VentaCompras`.
* **Modelos:** `compras/M_VentaCompras` (`numeroVenta`, `guardarNuevaVenta`, `guardarRelMultiPago`), `compras/M_Facturas::consultaNumeroFactura`, `M_GlobalMisc` (cliente, estados, ciudades, tipos de pago), `helpers/pagos_helper::medio_pago_fijar`, `facte/M_FacturasFE::sendFactura` (Mekano).
* **Vistas:** `compras/ventas/V_Venta_Compras_Almacen`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_venta_nueva` (histórico; en almacén con facturación, la factura con IVA; retiro V con su detalle; caja tipo 24 o 25; compra a estado 4; detalle de factura). La fecha la valida antes el gancho `Fecha_operacion` (`fechaVenta`).

## 2. Especificación

* En una transacción: crea o actualiza el cliente (NIT, documento tipo 2, si la cédula lleva guion); tipo de pago 1 a 6 o 7 (multipago; cualquier otro es 1). En multipago, los medios 1 a 6 con valor positivo deben sumar el total: si no, se confirma lo hecho hasta ahí (el cliente) y vuelve con el aviso, como el original. El medio de pago en caja: efectivo, banco o mixto según lo que no es efectivo.
* Revisión contra la base (WCD-SEC-013, en las dos aplicaciones), con los artículos bloqueados hasta terminar: cada uno está PARA VENTA en la sucursal, no se repite y la suma da el total. Si no, no se guarda nada (tampoco el cliente) y vuelve con el aviso.
* Valor mínimo de cada artículo: `deco_valor_min_admin` y, si no tiene, su precio de venta (`compra_valsal`). Si el total es menor que la suma de los mínimos no se vende y vuelve con `?estado=null`. No se comprueba artículo por artículo: esa regla está por confirmar con el dueño.
* El IVA sale del grupo del artículo (`subgrupo_iva`), no del formulario.
* Una llamada a `fn_venta_nueva` por compra; la primera crea el retiro y la factura que usan las siguientes. Medios de pago en `dipei.facturas_medios_pago`: en multipago cada medio con la primera compra; si no, cada compra con su valor.
* Respuesta: `?limpiarSessionStorage=ok` y la factura (`tipo=VENTA`) o el comprobante (`tipo=Salida de Almacén`). La factura queda por enviar a Mekano.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-ventas.php`.
* **Controlador:** `app/Http/Controllers/Compras/VentasController.php`.
* **Servicio:** `app/Services/Compras/VentasService.php`; el cliente con `ComprasService`; `MedioPago::fijar`.
* **Vista:** `resources/views/compras/ventas/venta.blade.php`.

## 4. Diferencias con el original

* **Mekano:** la factura queda por enviar (ver `4-renovaciones.md` §4).
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.
* Observación (sin cambiar): con multipago descuadrado el cliente queda actualizado aunque no se vende; así lo hace hoy CodeIgniter.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/VentasTest.php` (6): suma distinta del total, artículo que no está en la sucursal, motivo de la base, dos compras con una factura que nunca se envía a Mekano y medio de pago banco, multipago mixto, valor bajo el mínimo.
* Paridad `tests/Paridad/casos/4-ventas.php`: 6 pantallas, 4 del botón de Consultas y 22 ventas con verificación de lo escrito (compra, retiro, detalle, factura y su detalle, caja, medios de pago, cliente): efectivo, buscando cliente, NIT, tarjeta, tipo de pago inválido, dos compras, multipago, multipago descuadrado, bajo el mínimo y bajo el mínimo configurado, mayores, fecha fuera de rango, ruta externa, cajero, sin formulario. Tres compras sintéticas fijas 990350–990352 que vuelven a PARA VENTA antes de cada aplicación.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 58/58 iguales (25 casos); PHPUnit 4/4 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
