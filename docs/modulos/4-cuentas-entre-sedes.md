# Movimientos de Caja › Dinero entre sucursales (WCD-FIN-008 y WCD-FIN-009)

| | |
|---|---|
| Estado | Probado en laboratorio (copia anonimizada `diamond_app_prueba`). Pantalla nueva: no existe en CodeIgniter |
| Riesgo | Crítico (mueve plata entre las cajas de dos sedes) |
| Permisos | 150 ver; 151 entregar, recibir y corregir (los perfiles que hoy renuevan, 9); 152 reporte de todas las sucursales (perfiles con 118 y 150) |
| Base | `database/sql/2026-12_prorrogas_entre_sedes.sql`: tablas `dipei.prorroga_sede` (qué se cobró) y `dipei.traslado_sede` (cada entrega). Solo agrega objetos; se puede repetir y actualiza la primera versión |
| Interruptor | Configuración › `prorroga_entre_sedes`. Apagado, o sin la migración, todo queda como en CodeIgniter |

## 1. Regla

Respuesta Q-03 B del dueño: la plata queda en la sede donde se pagó y se cuadra con un ingreso y un egreso entre las cajas. Ejemplo: contrato de D01, el cliente paga $100.000 en D04. Son siempre los mismos $100.000.

| Momento | Estado | Caja D01 | Caja D04 |
|---|---|---|---|
| Se paga en D04 | Pendiente de entregar | +100.000 (prórroga y factura) y −100.000 (egreso 130): no cambia | +100.000 (ingreso 128, con el medio de pago real) |
| D04 lo entrega al mensajero | En tránsito | No cambia | −100.000 (egreso 127) |
| D01 lo cuenta y confirma | Conciliado | +100.000 (ingreso 129) | No cambia |
| D01 cuenta $80.000 | Diferencia reportada | +80.000 (ingreso 129) | No cambia; faltan $20.000 por aclarar |

El contrato se actualiza una sola vez, cuando se paga. Entregar o recibir no lo toca.

## 2. Uso

* **Cobrar:** Renovaciones, elegir el negocio del contrato. Antes de Terminar avisa que la plata no será de esta sucursal.
* **Entregar** (sede que cobró): marcar las prórrogas, escribir quién lleva el dinero y registrar. Sale un comprobante con número único y espacio para firmas.
* **Recibir** (sede del contrato): contar y pulsar "Confirmar recepción". Si llegó menos, "Llegó menos dinero" con el valor contado y la explicación.
* **Completar:** cuando aparece lo que faltaba, "Llegó el dinero que faltaba".
* **Corregir un error:** la sede que entregó, mientras va en tránsito; la que recibió, después. Siempre con motivo.
* **Anular la prórroga** (Anular): antes de entregarse, la devuelve la sede que la cobró; ya conciliada, la del contrato. En tránsito o con diferencia se rechaza: primero se cierra el traslado.
* **Avisos** en Panel, Renovaciones y Cierre de Caja de las dos sedes. Se mantienen los días siguientes hasta conciliar.
* **Ventana al iniciar sesión** (WCD-NOT-002): si la sede debe, le deben, le viene dinero en camino o hay una diferencia, el Panel abre una ventana con cada caso y su botón. Con el 152 muestra además las deudas entre las otras sucursales. Sale una vez por sede en cada sesión, no aparece si solo falta que la otra sede confirme, y no obliga a nada ("Lo veré después").
* **Campana** (WCD-NOT-002): grupo "Dinero pendiente entre sucursales", con el permiso 150, hasta que se resuelva.
* **Cierre de Caja:** separa dinero propio y de otras sucursales; aparte, lo que está en tránsito, lo que falta recibir y las diferencias.

Pestañas (`cuentas_sedes?ver=`): `entregar`, `recibir`, `transito`, `diferencias`, `conciliadas`, `historial`, `reporte` (por sucursal y por empleado).

## 3. Protecciones

* Solo confirma la sede del contrato, y solo después de que la otra registró la entrega.
* El doble clic no duplica: el traslado se bloquea y el segundo intento se rechaza.
* No se recibe más de lo enviado. Con caja cerrada, o con fecha anterior al pago o a la entrega, se rechaza.
* Los movimientos del grupo no se pueden crear, anular ni modificar a mano, tampoco desde CodeIgniter.
* Cada paso queda en Eventos con usuario y fecha.
* Los turnos de consecutivos se toman siempre en el mismo orden (`fn_sedes_esperar`): dos cobros cruzados al mismo tiempo se esperan, no se bloquean.

## 4. Implementación

* Rutas: `routes/ci/4-cuentas-sedes.php` (`cuentas_sedes`, `traslado_comprobante`, `traslado_entregar`, `traslado_recibir`, `traslado_completar`, `traslado_deshacer`).
* `App\Http\Controllers\Movimientos\CuentasSedesController`, `App\Services\Movimientos\CuentasSedesService`; dinero en `dipei.fn_traslado_sede_*`.
* Las confirmaciones hechas con la primera versión (un solo paso) quedan como traslados conciliados, con mensajero "NO SE REGISTRÓ".

## 5. Límites

* Solo prórrogas. Retroventas, abonos y separados siguen en su propia sede.
* La entrega se registra en efectivo, aunque el cliente haya pagado por banco en la sede que recibió.
* Las prórrogas de otra sede cobradas antes de la migración no aparecen.

## 6. Decisiones contables pendientes del dueño

Nada de esto está aplicado:

1. **Quién asume una diferencia** que no aparece. Hoy queda como diferencia por revisar, sin gasto ni cobro a nadie.
2. **Entregar una prórroga por partes.** Hoy una entrega puede llevar algunas prórrogas y dejar otras, pero cada una va completa.
3. **Compensar deudas cruzadas** (D01 le debe a D04 y D04 a D01). Hoy cada valor se entrega por separado.
4. **Prórrogas pagadas por banco:** si se entregan en efectivo o por transferencia entre cuentas.

## 7. Pruebas

`tests/Financiero/abono_y_sedes.php` (92 comprobaciones contra PostgreSQL, junto con los abonos) y `tests/Feature/Movimientos/CuentasSedesTest.php`. Recorrido en navegador el 2026-12-23, en escritorio y celular, con doble clic en entregar y en confirmar.
