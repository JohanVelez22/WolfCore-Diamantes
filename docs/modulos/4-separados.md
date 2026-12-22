# Ola 4 · Compras › Separados y abonos

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (recibe abonos en caja; el abono que salda genera la venta, su factura y el egreso de cancelación) |
| Permisos | Separar 20 (almacén) y 21 (mayores); abonar 23 y 24; botones Separar y Abonar de Consultas: el de la operación del tipo o 9 + consulta del tipo (55, 56); guardar separado 9, 20 o 21; guardar abono 9, 23 o 24; cancelar (AJAX) 55 o 56 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `separar_compras_almacen`, `separar_compras_almacen_mayores`, `abonar_compras_almacen` (y su alias `abono_compras_almacen`), `abonar_compras_almacen_mayores`, `separar_compras` y `abonar_compras` (POST desde Consultas), `guardar_separado`, `guardar_abono`, `compras/C_SepararCompras/cancelarSeparados` (AJAX) → `compras/C_SepararCompras`.
* **Modelos:** `compras/M_SeparadoCompras`, `M_GlobalMisc` (cliente, estados y ciudades), `libraries/Configuracion` (`separado_dias_tope`), `helpers/pagos_helper`, `facte/M_FacturasFE::sendFactura` (Mekano, solo en el abono que salda).
* **Vistas:** `compras/separados/V_Separar_Compras_Almacen`, `compras/separados/V_Abono_Compras_Almacen`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_separado_nuevo` (histórico, separado, compra a estado 5 y primer abono), `dipei.fn_abono_nuevo` (valida separado, negocio, compra y saldo; abono y su caja; si salda: egreso "CANCELACIÓN SEP", compra a PARA VENTA y `fn_venta_nueva` con retiro V, caja y factura en tipo 2), `dipei.fn_separado_cancelar` (egreso por lo abonado con `fn_movimiento_nuevo`, separado inactivo, compra a PARA VENTA). Fechas validadas antes por el gancho `Fecha_operacion` (`fechaSeparado`, `fechaAbono`).

## 2. Especificación

* Guardar separado, en una transacción: medio de pago; tope de días entre la fecha del separado y la de retiro (si está configurado); solo una compra directa (2 o 5) del negocio, activa y PARA VENTA; crea o actualiza el cliente (nombres en mayúsculas); `fn_separado_nuevo`. Si en un pago mixto el banco supera lo cobrado, se deshace todo.
* Guardar abono: `fn_abono_nuevo` en una transacción; si genera factura, queda por enviar a Mekano.
* Respuesta: vuelve a la pantalla con `idTipo` (abono), `retiro` y `factura` si los hubo, para abrir los comprobantes. El separado usa `tipo=Comprobante de Abono` y el abono `tipo="Comprobante de Abono"` (con comillas), como el original.
* Cancelar (AJAX): último separado activo y sin cancelar de la compra en el negocio; responde el egreso como texto JSON (`"271310"`) o `"Error"`; sin AJAX no responde nada.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-separados.php`.
* **Controlador:** `app/Http/Controllers/Compras/SeparadosController.php`.
* **Servicio:** `app/Services/Compras/SeparadosService.php`; el cliente con `ComprasService` (`idCliente`, `crearCliente`, `actualizarCliente`).
* **Vistas:** `resources/views/compras/separados/separar.blade.php`, `resources/views/compras/separados/abonar.blade.php`.

## 4. Diferencias con el original

* **Mekano:** la factura del abono que salda queda por enviar (ver `4-renovaciones.md` §4).
* Se conserva el defecto de la vista de separar: el enlace de la factura usa el número de `retiro` (no el de `factura`). Se corrige junto con el rediseño, con prueba, cuando el dueño lo apruebe.
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.

## 5. Observación A-1 (decidida el 2026-12-22: opción 3, WCD-FIN-005)

Al **anular** un separado (módulo Anulaciones, `M_Anular`), las cajas de sus abonos siguen activas: en la copia hay 55 abonos por $ 20.385.000 en ese caso. Distinto es **cancelar** el separado (este módulo), que sí hace el egreso por lo abonado. Se mantiene la regla vigente hasta que el dueño decida. Opciones, todas solo hacia adelante. Ninguna toca saldos, abonos ni cajas ya registrados; si hubiera que ajustar algo histórico, sería con un movimiento nuevo autorizado.

1. **Dejarlo como está (vigente).** Anular no mueve plata: lo abonado queda en caja y, si se devuelve, se registra aparte con un egreso. Requiere que la cajera lo haga a mano.
2. **Anular también inactiva las cajas de los abonos**, como ya hace la anulación de una venta. Úsese si anular significa "la operación nunca existió". No sirve si el dinero ya se entregó.
3. **No permitir anular un separado con abonos activos**: primero se cancela (egreso de devolución, que ya existe) y después se anula. Deja todo trazable en caja sin borrar nada.

Recomendación técnica: la 3, porque usa una función que ya existe y no cambia registros pasados.

**Decisión del dueño (2026-12-22): opción 3.** Implementada en Anular (ver `4-anular.md` §4). Como el primer pago de un separado también es un abono, en la práctica un separado con plata recibida no se anula: se cancela aquí (egreso de devolución) o se anulan primero sus abonos. Un separado cancelado ya queda cerrado.

## 6. Pruebas

* PHPUnit `tests/Feature/Compras/SeparadosTest.php` (4): motivo de la base, pago mixto mayor que lo cobrado, abono que salda con factura sin enviar a Mekano, tope de días.
* Paridad `tests/Paridad/casos/4-separados.php`: 10 pantallas (con comprobantes, cajero y jefe), 6 de botones de Consultas, 11 de guardar separado (efectivo, buscando cliente, pagado completo con venta y factura, mayores, banco, mixto mayor, compra no disponible, fecha fuera de rango, ruta externa, sin formulario, cajero), 5 de abono (parcial, que salda con venta y factura, fecha fuera de rango, sin formulario, cajero) y 6 de cancelación, con verificación de lo escrito en compra, separado, abonos, retiros y factura, caja, movimientos y cliente. Tres compras sintéticas fijas 990300–990302: cambiar su estado deja una fila en `historial_estado_compra` (disparador; la aplicación no la puede borrar), así que se crean una vez y vuelven a PARA VENTA antes de cada aplicación.

## 7. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 76/76 iguales (38 casos); PHPUnit 4/4 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
