# Movimientos de Caja › Cuentas entre sedes (WCD-FIN-008)

| | |
|---|---|
| Estado | Probado en laboratorio (copia anonimizada `diamond_app_prueba`). Pantalla nueva: no existe en CodeIgniter |
| Riesgo | Crítico (mueve plata entre las cajas de dos sedes) |
| Permisos | 150 ver; 151 confirmar y deshacer. Los reciben los perfiles que hoy renuevan (9) |
| Base | `database/sql/2026-12_prorrogas_entre_sedes.sql` (tabla `dipei.prorroga_sede`; solo agrega objetos; se puede repetir) |
| Interruptor | Configuración › `prorroga_entre_sedes`. Apagado, o sin la migración, todo queda como en CodeIgniter |

## 1. Regla

Respuesta Q-03 B del dueño: la plata queda en la sede donde se pagó y se cuadra con un ingreso y un egreso entre las cajas. Ejemplo: contrato de D01, el cliente paga $100.000 en D04.

| Momento | Caja D01 | Caja D04 | Qué se ve |
|---|---|---|---|
| Se paga en D04 | +100.000 (prórroga y factura) y −100.000 (egreso 130): no cambia | +100.000 (ingreso 128, con el medio de pago real) | D04: "Tiene $100.000 que NO son de esta sede". D01: "D04 le tiene $100.000" |
| Llega el mensajero y D01 confirma | +100.000 (ingreso 129) | −100.000 (egreso 127) | Desaparecen los dos avisos |

El contrato queda al día desde que se paga, no desde que se confirma.

## 2. Uso

* **Cobrar:** Renovaciones, elegir el negocio del contrato. Antes de Terminar avisa que la plata no será de esta sede.
* **Avisos:** Panel, Renovaciones, Cierre de Caja y la pantalla Cuentas entre sedes, en las dos sedes.
* **Confirmar:** solo la sede del contrato (la de la sesión). Una o varias a la vez, con la fecha en que llegó.
* **Deshacer:** solo la sede del contrato, con motivo; vuelve a quedar pendiente.
* **Anular la prórroga** (Anular, como siempre): si no se ha entregado, la devuelve la sede que la recibió y la cuenta queda anulada; si ya se entregó, la devuelve la sede del contrato.

## 3. Protecciones

* Los cuatro movimientos no se pueden anular ni modificar sueltos, tampoco desde CodeIgniter.
* Confirmar dos veces, desde otra sede o antes de la fecha de pago se rechaza. Si alguna de las dos cajas ya cerró ese día, también: se confirma con la fecha de un día abierto en ambas.
* Los turnos de consecutivos se toman siempre en el mismo orden (`fn_sedes_esperar`): dos cobros cruzados al mismo tiempo se esperan, no se bloquean.

## 4. Límites

* Solo prórrogas. Retroventas, abonos y separados siguen en su propia sede.
* La entrega se registra en efectivo, aunque el cliente haya pagado por banco en la sede que recibió.
* Las prórrogas de otra sede cobradas antes de la migración no aparecen.

## 5. Pruebas

`tests/Financiero/abono_y_sedes.php` y `tests/Feature/Movimientos/CuentasSedesTest.php`.
