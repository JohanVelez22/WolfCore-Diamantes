# Ola 4 · Compras › Anular

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (revierte dinero: cajas, facturas y estado de la compra) |
| Permisos | 49 en las tres rutas |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `anular` (pantalla), `consultar_operacion` (AJAX), `anular_operacion` (POST) → `compras/C_AnularCompras`.
* **Modelos:** `anular/M_Anular` (una función `dipei.fn_*_inactivar` por operación), `imprimibles/M_Imprimibles` (búsquedas por número), `M_GlobalMisc::getFactura`, `M_Negocio::getResoluciones`.
* **Vistas:** `compras/anular/V_Anular`, `compras/anular/V_Script_Anular`.
* **Base:** `fn_compra_inactivar`, `fn_retiro_inactivar`, `fn_retiro_factura_inactivar`, `fn_prorroga_inactivar`, `fn_prorroga_factura_inactivar`, `fn_venta_inactivar` (mayores), `fn_venta_factura_inactivar` (almacén con factura), `fn_separado_inactivar`, `fn_abono_inactivar`, `fn_movimiento_inactivar`. Todas responden -998 si la operación ya estaba anulada (doble envío) y dejan un evento con el motivo.

## 2. Especificación

* La consulta valida que la operación exista, esté activa y su fecha esté en el rango de trabajo; en compras, además, sin estado posterior (retirada, en remate, vendida, separada, de baja), sin renovaciones ni abonos. Lo validado queda en la sesión compartida (`dl_anulable`) 15 minutos, como máximo 20.
* La anulación exige esa validación (mismo tipo, id, clase y negocio) y un motivo. El resultado vuelve a la pantalla: "Operación anulada correctamente.", "Esta operación ya estaba anulada. No se hizo ningún cambio." (-998), "Operación fállida." (otro negativo) o el motivo de la base.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-anular.php`.
* **Controlador:** `app/Http/Controllers/Compras/AnularController.php`.
* **Servicio:** `app/Services/Anular/AnularService.php`; búsquedas con `DuplicadosService` (mismas consultas de `M_Imprimibles`).
* **Vista:** `resources/views/compras/anular/anular.blade.php`.

## 4. Diferencias con el original

* Ninguna en lo comparado. Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción (PHPUnit).
* **Retiro de vehículo:** la caja del retiro queda inactiva al anular solo con `sql/2026-12_anular_retiro_vehiculo.sql` de Proyectodiamantes (rama local, sin publicar; aplicada en la copia del laboratorio). Sin ella la base deja la caja activa (lo detectó el hilo de conciliación).
* **A-1 (decidida, WCD-FIN-005):** `fn_separado_inactivar` deja activas las cajas de los abonos. Por decisión del dueño (opción 3, 2026-12-22), Laravel y Proyectodiamantes (rama `claude/anular-separado-abonos`) ya no anulan un separado con abonos activos: la consulta responde `separado_con_abonos()` (aviso en `assets/js/diamond.js`) y la anulación lo revisa otra vez antes de llamar la base, por si entró un abono después de consultar (`AnularService::AVISO_SEPARADO_CON_ABONOS`). El primer pago también es un abono. Salidas: cancelar el separado en Separados o anular primero sus abonos. La base no cambia y no se toca nada histórico.

* **Renovación y retroventa no se confunden (WCD-FIX-019, pedido de Johan del 2026-12-24):** ver abajo. Igual en las dos aplicaciones.

### Renovación y retroventa (WCD-FIX-019)

En un negocio con facturación, las dos se buscan por el número de factura del contrato menor, y nadie miraba de cuál era. Reproducido en la copia:

| Se pidió anular | La factura era de | Antes | Resultado en la base |
|---|---|---|---|
| Renovación | una retroventa | «Operación anulada correctamente.» | Factura anulada; retiro, caja y contrato retirado seguían igual |
| Retroventa | una renovación | «Operación fállida.» | Factura anulada; renovación, caja y vencimiento seguían igual |

* `consultar_operacion` mira de cuál es la factura (`AnularService::contratosDe`, `M_Anular::contratosDe`). Si es de la otra, dice cuál es, de qué contrato y qué opción escoger; no abre la ventana de anular.
* En mayores y vehículos se busca por el número de la operación. Si no existe como la elegida y sí como la otra, da el mismo aviso. Si el número existe en las dos, se consulta la elegida y la ventana dice contrato y cliente.
* La ventana dice «Va a anular una RENOVACIÓN: contrato N por 1 mes de CLIENTE» y qué pasa con el contrato; el botón dice «Anular renovación» o «Anular retroventa».
* `anular_operacion` y la aprobación de peticiones lo revisan otra vez antes de llamar la base.
* Una factura que no es ni renovación ni retroventa tampoco se anula por estas dos opciones.
* Las funciones de la base no cambian. En la copia hay facturas anuladas con su operación activa: 56 de renovaciones (2010 a 2019) y 192 de retroventas (2010 a 2025, 12 de 2025). Puede ser por esta causa, sin confirmar. No se tocó nada histórico.

### Compra ya anulada o que cambió (WCD-FIX-021)

`fn_compra_inactivar` no responde como las demás funciones: -999 si la compra ya no está vigente ni para venta (también si ya estaba anulada) y -998 si tiene renovaciones, aunque estén anuladas. La pantalla decía «Operación fállida» en el primer caso y «ya estaba anulada», sin serlo, en el segundo; en los dos quedaba una copia de más en el histórico.

| Qué pasó entre consultar y anular | Aviso |
|---|---|
| Ya estaba anulada (otra pestaña, otro usuario) | «Esta operación ya estaba anulada. No se hizo ningún cambio.» |
| Se retiró, se vendió o se separó | «Esta compra cambió después de consultarla…» |
| Tiene renovaciones, aunque estén anuladas | «Este contrato tiene renovaciones registradas y no se puede anular…» |
| Se busca una compra ya anulada | «La compra N ya fue anulada: su salida de caja quedó sin efecto…» (antes, «Contrato no encontrado») |

La función de la base no cambia. Los artículos de una compra anulada conservan su marca activa en `dipei.deco`; los informes de inventario la dejan por fuera por el estado de la compra.

## 5. Pruebas

* WCD-FIX-021: `tests/Interfaz/cierre_orden.cjs` (dos pestañas), 3 casos nuevos en `4-anular.php` y `AnularTest`.

* WCD-FIX-019: `tests/Interfaz/anular_distingue.cjs` (los dos diseños, CodeIgniter y celular), 9 casos nuevos en `4-anular.php`, `AnularTest` y `PeticionesTest`.

* PHPUnit `tests/Feature/Compras/AnularTest.php` (7): consulta vencida, consulta de otro negocio, anulación con la función de la operación, doble envío (-998), motivo de la base, separado con abonos activos que no llama la base y separado sin abonos que sí se anula.
* Paridad `tests/Paridad/casos/4-anular.php`: pantalla (con cajero), 8 consultas que no validan y 1 anulación sin consultar, y con su consulta previa: compra (y sin motivo, otra clase), retroventa con factura, **retroventa de vehículo y su doble envío**, venta de almacén con factura y su doble envío, venta de mayores, separado (bloqueado con abonos activos, bloqueado si el abono vuelve a estar activo al anular, y anulado tras anular su abono), abono y egreso, con verificación de compras, retiros, facturas, cajas, separados, abonos, movimiento y eventos.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 64/64 iguales (32 casos); PHPUnit 5/5 del módulo.
* **2026-12-22, con A-1 (WCD-FIN-005):** 72/72 iguales (36 casos) contra Proyectodiamantes con `claude/anular-separado-abonos`; PHPUnit 7/7 del módulo. Activar las dos aplicaciones a la vez (si solo una bloquea, la otra seguiría anulando).
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx **junto con** la migración del vehículo en la base. Reversión: quitarlas.
