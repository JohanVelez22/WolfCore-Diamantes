# Movimientos de Caja › Dinero entre sucursales (WCD-FIN-008, 009, 011 y 012)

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
| Se paga en D04 | Pendiente de entregar | +100.000 (prórroga y factura) y −100.000 (egreso 130): no cambia | +100.000 (ingreso 128, en efectivo) |
| D04 lo entrega al mensajero | En tránsito | No cambia | −100.000 (egreso 127) |
| D01 lo cuenta y confirma | Conciliado | +100.000 (ingreso 129) | No cambia |
| D01 cuenta $80.000 | Diferencia reportada | +80.000 (ingreso 129) | No cambia; faltan $20.000 por aclarar |

El contrato se actualiza una sola vez, cuando se paga. Entregar o recibir no lo toca.

**Pagos por banco (WCD-FIN-011, respuesta R-003).** La cuenta del banco es una sola para todas las sedes, así que lo pagado por banco no se debe ni se entrega:

| Cómo pagó en D04 los $100.000 | Caja D01 | Caja D04 | Queda por entregar |
|---|---|---|---|
| Todo por banco | +100.000 por banco (su efectivo no cambia) | No cambia | $0. Estado `BANCO`, sin movimientos ni avisos |
| Mixto: $30.000 por banco y $70.000 en efectivo | +100.000 (30.000 por banco) y −70.000 (egreso 130) | +70.000 en efectivo (ingreso 128) | $70.000 |

La sede donde se pagó y la del contrato quedan en `dipei.prorroga_sede` y se ven en: la pestaña **Pagadas por banco**, el reporte de todas las sucursales, el historial del contrato y el detalle de los informes de caja de la sede del contrato («… - PAGADA EN D04», también cuando fue en efectivo).

**Diferencias (WCD-FIN-012, respuesta R-002).** Si falta dinero, un administrador decide caso por caso: cierra la diferencia con quién responde y el motivo. Queda en el historial, deja de avisar, no mueve plata y no le cobra a nadie. Si el dinero aparece después, "Llegó el dinero que faltaba" lo recibe igual.

## 2. Uso

* **Cobrar:** Renovaciones, elegir el negocio del contrato. Antes de Terminar avisa que la plata no será de esta sucursal.
* **Entregar** (sede que cobró): marcar las prórrogas, escribir quién lleva el dinero y registrar. Sale un comprobante con número único y espacio para firmas.
* **Recibir** (sede del contrato): contar y pulsar "Confirmar recepción". Si llegó menos, "Llegó menos dinero" con el valor contado y la explicación.
* **Completar:** cuando aparece lo que faltaba, "Llegó el dinero que faltaba".
* **Cerrar la diferencia** (solo administradores): en Diferencias pendientes, con quién responde y qué se decidió.
* **Corregir un error:** la sede que entregó, mientras va en tránsito; la que recibió, después. Siempre con motivo.
* **Anular la prórroga** (Anular): antes de entregarse, la devuelve la sede que la cobró; ya conciliada, la del contrato. En tránsito o con diferencia se rechaza: primero se cierra el traslado.
* **Avisos** en Panel, Renovaciones y Cierre de Caja de las dos sedes. Se mantienen los días siguientes hasta conciliar.
* **Ventana al iniciar sesión** (WCD-NOT-002): si la sede debe, le deben, le viene dinero en camino o hay una diferencia, el Panel abre una ventana con cada caso y su botón. A los administradores les muestra además lo demorado en las otras sucursales. Sale al entrar y una vez cada día; si la sede tiene dinero atrasado, sale cada vez que se abre el Panel. No aparece si solo falta que la otra sede confirme, y no obliga a nada ("Lo veré después").
* **Campana** (WCD-NOT-002): grupo "Dinero pendiente entre sucursales", con el permiso 150, hasta que se resuelva.
* **Cierre de Caja:** separa dinero propio y de otras sucursales; aparte, lo que está en tránsito, lo que falta recibir y las diferencias.

Pestañas (`cuentas_sedes?ver=`): `entregar`, `recibir`, `transito`, `diferencias`, `banco`, `conciliadas`, `historial`, `reporte` (por sucursal y por empleado).

### Plazo para entregar (WCD-NOT-003, 2026-12-26)

| Ajuste (Configuración › Operaciones) | Qué hace |
|---|---|
| Aviso a los administradores (`traslado_sede_dias_aviso`, 2) | A esos días sin entregar, o sin que la otra sede confirme, sale en la ventana, la campana y el reporte de los administradores. Sin días fijos, es también el plazo. |
| Días fijos de entrega (`traslado_sede_dias_entrega`, vacío) | Días del mes en que pasa el mensajero, por ejemplo 15 o 15,30. El plazo es el siguiente día fijo después del cobro. Si el mes no tiene ese día, vale el último. |

* La sede ve cuántos días lleva el dinero y hasta cuándo tiene plazo. Pasado el día dice ATRASADO, en rojo.
* Con día fijo, los administradores siguen recibiendo el aviso a los 2 días; hasta ese día no aparece como atrasado.
* Con varios cobros para la misma sede cuenta el más antiguo.
* Solo avisa dentro del programa. No bloquea la caja ni envía mensajes.

## 3. Protecciones

* Solo confirma la sede del contrato, y solo después de que la otra registró la entrega.
* Solo un administrador cierra una diferencia: lo revisan el controlador y la base.
* Una prórroga pagada por banco no se puede entregar.
* El doble clic no duplica: el traslado se bloquea y el segundo intento se rechaza.
* No se recibe más de lo enviado. Con caja cerrada, o con fecha anterior al pago o a la entrega, se rechaza.
* Los movimientos del grupo no se pueden crear, anular ni modificar a mano, tampoco desde CodeIgniter.
* Cada paso queda en Eventos con usuario y fecha.
* Los turnos de consecutivos se toman siempre en el mismo orden (`fn_sedes_esperar`): dos cobros cruzados al mismo tiempo se esperan, no se bloquean.

## 4. Implementación

* Rutas: `routes/ci/4-cuentas-sedes.php` (`cuentas_sedes`, `traslado_comprobante`, `traslado_entregar`, `traslado_recibir`, `traslado_completar`, `traslado_resolver`, `traslado_deshacer`).
* `App\Http\Controllers\Movimientos\CuentasSedesController`, `App\Services\Movimientos\CuentasSedesService`; dinero en `dipei.fn_traslado_sede_*`.
* Las confirmaciones hechas con la primera versión (un solo paso) quedan como traslados conciliados, con mensajero "NO SE REGISTRÓ".

## 5. Límites

* Solo prórrogas. Retroventas, abonos y separados siguen en su propia sede.
* La parte por banco se toma de la caja de la prórroga (`caja_valor_banco`): el archivo SQL y la aplicación se actualizan juntos.
* Lo cobrado por banco antes de esta versión, solo en laboratorio, sigue como deuda.
* Las prórrogas de otra sede cobradas antes de la migración no aparecen.

## 6. Decisiones del dueño

Respondidas el 2026-12-26; no queda ninguna pendiente en esta pantalla:

* Quién asume una diferencia (R-002) y las prórrogas pagadas por banco (R-003): ver §1.
* En otra sede solo se pagan prórrogas (R-023).
* Plazo y avisos (R-024): ver «Plazo para entregar».
* Si llega más dinero se recibe lo exacto y se devuelve el resto (R-025).
* Una prórroga no se entrega por partes (R-026) y no se compensan deudas cruzadas (R-027).

## 7. Pruebas

`tests/Financiero/abono_y_sedes.php` (115 comprobaciones contra PostgreSQL, junto con los abonos) y `tests/Feature/Movimientos/CuentasSedesTest.php`. Plazos y avisos en pantalla: `tests/Interfaz/plazo_entrega.cjs`. Recorrido en navegador el 2026-12-23, en escritorio y celular, con doble clic en entregar y en confirmar.
