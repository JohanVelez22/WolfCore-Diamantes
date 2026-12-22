# Fórmulas financieras (E2, auditoría sin cambios)

Fórmulas que hoy aplica la base `dipei` (Proyectodiamantes 3.9.0 con las migraciones `sql/` de WolfCore, las que el
dueño decidió llevar a producción). Cada fórmula se escribe tal como está en la función, con un ejemplo hecho a mano y
una verificación independiente: la misma cuenta escrita en Python, sin la base, comparada contra la función sobre la
copia anonimizada `diamond_app_prueba`.

Este documento **no cambia ninguna regla**. Lo que parezca raro queda como observación para el dueño; Laravel llamará
a estas mismas funciones `dipei.fn_*` (ADR-002) y no las reescribe.

Estado (2026-12-21):

* §1 y §2 verificadas contra la base.
* §3 y §4 documentadas con ejemplo a mano.
* §5 y §6 documentadas, con revisión de datos.
* §7 y §8 documentadas, con revisión de datos.
* §9 y §10 documentadas, con revisión de datos. Con esto la auditoría E2 cubre todas las operaciones de dinero de hoy.

## 1. Liquidación de un contrato a una fecha (`fn_compra_liquidacion`)

Base de la renovación (prórroga) y de la retroventa.

```
meses     = 0                                  si la fecha es anterior a la del contrato
          = máx(1, años·12 + meses + (1 si sobran días))   con age(fecha, compra_fechaco) de PostgreSQL
valor_mes = compra_valactual × compra_sobre    (capital × porcentaje mensual)
pagado    = compra_valpro                      (lo pagado en renovaciones)
debe      = máx(0, meses × valor_mes − pagado)
```

* Todo mes empezado se cobra completo: un día después de cumplir el mes ya cuenta el siguiente.
* El mínimo es un mes, aunque el retiro sea el mismo día del contrato.

**Ejemplo a mano.** Contrato del 2026-09-10 por $ 180.000 al 10 %, con una renovación pagada de $ 18.000. Al 2026-12-21:
`age = 3 meses 11 días`, así que se cobran 4 meses. `valor_mes = 180.000 × 0,10 = 18.000`.
`debe = 4 × 18.000 − 18.000 = 54.000`.

**Fin de mes.** Contrato del 2026-01-31:

| Fecha | `age` | Meses |
|---|---|---|
| 2026-02-28 | 28 días | 1 |
| 2026-03-01 | 1 mes 1 día | 2 |

**Verificación independiente:** 39.300 combinaciones iguales, sin ninguna diferencia. Son los 6.550 contratos vigentes o en remate (tipos 1, 3 y 4) por seis fechas: 2025-12-31, 2026-01-31, 2026-02-28, 2026-03-31, 2026-06-30 y 2026-12-21. Las fechas incluyen fines de mes y febrero.

**Observación para el dueño (no se cambia).** Un contrato hecho el 31 de enero ya debe dos meses el 1 de marzo, solo 29 días después. La regla es "todo mes empezado se cobra", con meses de calendario.

## 2. Fecha de vencimiento (`fn_vencimiento`, `fn_vencimiento_mover`, `fn_dia_habil`)

```
fn_vencimiento(fecha_contrato, n)  = día_hábil(fecha_contrato + n meses de calendario)
fn_vencimiento_mover(fecha, vence, k) = fn_vencimiento(fecha, redondeo((vence − fecha) en días / 30,436875) + k)
día_hábil(d) = d si la configuración vencimiento_dia_habil ≠ '1'; si no, el siguiente día que no sea domingo ni festivo activo
```

* Sumar meses de calendario recorta al último día del mes: 31 de enero + 1 mes da 28 de febrero.
* `30,436875` es la duración media de un mes (365,2425 / 12). Sirve para saber cuántos meses lleva ya el vencimiento y moverlo `k` meses más. La renovación usa `k` = meses renovados.
* Hoy la configuración está en `'1'` y hay 124 festivos activos.

**Ejemplos.**

| Contrato | Meses | Fecha calculada | Resultado |
|---|---|---|---|
| 2026-01-31 | 1 | 2026-02-28 | 2026-02-28 |
| 2026-01-31 | 4 | 2026-05-31, domingo | 2026-06-01 |
| 2026-11-07 | 1 | 2026-12-07 | 2026-12-07 (el festivo es el 8) |

**Verificación independiente:** 26.200 cálculos iguales, sin ninguna diferencia. Son los 6.550 contratos vigentes o en remate con k = 0 a 3, usando la misma lista de festivos.

## 3. Renovación o prórroga (`fn_prorroga_nueva`)

Validaciones, en el orden de la función:

1. El contrato debe ser del negocio y estar vigente (1) o en remate (8). Queda bloqueado hasta el final de la transacción.
2. `meses ≥ 1`.
3. `valor = redondeo(valor_mes × meses)`, con tolerancia de $ 1.
4. Si `valor_mes > 0`, los meses que debe son `meses_liquidación − pagado / valor_mes`:
   * deben ser más de 0;
   * no se pueden renovar más que `techo(meses que debe)`.

Efectos:

* **Caja:** ingreso `valor`. El tipo de caja depende del tipo de compra: 15 normal, 16 mayores, 17 vehículos.
* **Contrato:**
  * `compra_valpro += valor`;
  * `compra_feculpago = fecha`;
  * nuevo vencimiento `fn_vencimiento_mover(fechaco, fecvenci, meses)`;
  * si estaba en remate, vuelve a vigente.
* **Consecutivo:** `prorroga_numero` es el máximo más 1, por tipo de compra y negocio. Se toma con el turno del negocio (`fn_consecutivo_esperar`, bloqueo consultivo de hasta 30 s).
* **Factura:** solo para tipo 1 y negocio con `negocio_factura`. Usa la resolución `S` activa de número mayor, con número = máximo de la resolución + 1, o el inicial si es la primera.

**Ejemplo.** Contrato de $ 180.000 al 10 % con 4 meses cumplidos y uno pagado:
`meses que debe = 4 − 18.000 / 18.000 = 3`. Se pueden renovar 1, 2 o 3 meses. Por 2 meses, `valor = 36.000` y entra a caja $ 36.000.

## 4. Retroventa o retiro (`fn_retiro_nuevo`)

Validaciones:

* **Contrato:** del negocio y vigente (1) o en remate (8).
* **Capital:** `valor = compra_valactual`, con tolerancia de $ 1.
* **Sobrecosto:** debe valer `redondeo(debe)` de la §1, con tolerancia de $ 1. Única excepción: si la liquidación da 0 meses (fecha anterior al contrato), puede ir de 0 a `redondeo(valor_mes)`. Un sobrecosto negativo se toma como 0.
* **Descuento:** entre 0 y el sobrecosto.
* **Meses:** entre 0 y `máx(meses de la liquidación, 1)`.

Efectos:

* **Contrato:** pasa a estado 2 (retirado).
* **Caja:** ingreso `capital + sobrecosto`. Valor inicial = capital y vsobre = sobrecosto. El tipo de caja es 19 normal, 20 mayores o 21 vehículos.
* **Detalle por artículo:** sobrecosto `deco_valor × compra_sobre × meses`.
* **Descuento:** si hay, se registra como movimiento de caja tipo 68 («DTO.CTO. <contrato>»), con `fn_movimiento_nuevo`.
* **Factura:** solo tipo 1, sobrecosto > 0 y negocio con `negocio_factura`, por el valor del sobrecosto.
* **Consecutivo:** `retiro_retiro` es el máximo más 1, por negocio y tipo de compra.
* **Causaciones:** se desactivan las del contrato con fecha posterior al retiro.

**Ejemplo.** El contrato del ejemplo de la §1 se retira el 2026-12-21:

* capital $ 180.000;
* sobrecosto $ 54.000;
* entra a caja $ 234.000.

Con un descuento de $ 4.000, además queda un movimiento de caja tipo 68 por $ 4.000.

## 5. Separados y sus abonos (`fn_separado_nuevo`, `fn_abono_nuevo`, `fn_separado_cancelar`)

Un separado aparta un artículo del almacén para pagarlo por cuotas. Estos «abonos» son cuotas del separado, no
abonos a capital de un contrato.

**Separar** (`fn_separado_nuevo`):

* El artículo debe estar PARA VENTA (estado 3), activo y del negocio. Si no, la función no hace nada y devuelve nulo.
* Crea el separado con `separado_valor = valor`, abonado 0 y saldo = valor.
* El artículo pasa a estado 5 (separado).
* Registra la primera cuota con `fn_abono_nuevo`.

**Abonar** (`fn_abono_nuevo`). Validaciones:

* El separado debe existir, ser del negocio, estar activo y sin cancelar, y corresponder a la compra.
* La compra debe estar en estado 5.
* `0 < valor ≤ separado_saldo`.

Efectos del abono:

* `abono_numero` = cuántos abonos tiene ya el separado, más 1.
* Caja: ingreso `valor`.
* `separado_abono += valor`; `separado_saldo −= valor`.

**Si con este abono `separado_abono ≥ separado_valor`**, el separado se cancela:

* Un movimiento de egreso «CANCELACIÓN SEP» por todo lo abonado, tipo 126. Su número es el siguiente del negocio para movimientos con `movimiento_tipo = −1`.
* En caja, ese egreso queda como tipo 8 si el artículo es de compra directa (tipo 2) y como tipo 9 en los demás casos.
* El artículo vuelve a PARA VENTA y se vende de inmediato con `fn_venta_nueva` (§6) por lo abonado.
* `separado_cancelado = fecha`.

El ingreso de la venta compensa el egreso de la cancelación: en caja queda solo la plata de los abonos.

**Anular un separado** (`fn_separado_cancelar`): devuelve como egreso la suma de los abonos activos y el artículo vuelve a PARA VENTA.

**Ejemplo.** Un artículo de $ 500.000 se separa con $ 100.000.

| Paso | Caja | Saldo del separado |
|---|---|---|
| Separar con $ 100.000 | entra $ 100.000 | $ 400.000 |
| Abono de $ 400.000 | entra $ 400.000 | $ 0 |

El último abono cancela el separado:

* egreso «CANCELACIÓN SEP» de $ 500.000;
* venta por $ 500.000, que entra a caja.

Al final quedan en caja $ 500.000.

**Revisión de datos en la copia (solo lectura, 1.820 separados activos):**

* `separado_saldo = separado_valor − separado_abono` se cumple en los 1.820.
* `separado_abono` = suma de los abonos activos se cumple en 1.792. No se cumple en **28**.
* De los 538 cancelados, **1** tiene saldo distinto de 0.

Son datos para revisar con el dueño junto con las facturas repetidas (pregunta 10: no tocar historial). Pueden venir de la migración desde Globus o de abonos anulados.

## 6. Venta (`fn_venta_nueva`)

* **Estado del artículo:** debe estar PARA VENTA (3). Pasa a vendido (4).
* **Tipo de caja:**
  * 24 si es de compra directa (tipo 2);
  * 25 para los demás tipos;
  * 26 si la compra es migrada.
* **Caja:** ingreso `valor`, con valor inicial = `compra_valactual` (costo) y vsobre = `valor − costo` (utilidad).
* **Retiro de tipo «V»:**
  * se crea con sobre = `valor − costo` y total = `valor`;
  * si ya hay un retiro, se le suman esos valores.
* **Factura** (tipo 2, sin factura y negocio con `negocio_factura`): resolución `V` activa, IVA por defecto 0,19.
  * total = `valor`;
  * subtotal = `redondeo(valor / 1,19)`;
  * IVA = `redondeo(valor / 1,19 × 0,19)`.
* **Venta que se suma a una factura existente:**
  * subtotal += `redondeo(valor / 1,19)`;
  * IVA += `redondeo(valor / 1,19) × 0,19`, que **no se redondea**.

**Ejemplo.** Venta de $ 1.190.000:

* subtotal $ 1.000.000;
* IVA $ 190.000;
* total $ 1.190.000.

La utilidad es el valor menos el costo del artículo.

**Revisión de datos en la copia (facturas de venta de 2026):**

* 646 de 666 siguen la fórmula de factura nueva.
* **20** tienen IVA con centavos y subtotal + IVA ≠ total. Por ejemplo, $ 1.125.000 = 945.379 + 179.621,42.

Esto importa para la facturación electrónica: queda para la etapa final con DIAN y Mekano, como pidió el dueño.

## 7. Movimientos de caja (`fn_movimiento_nuevo`) y medio de pago (`fn_caja_medio_pago`)

* **Signo:** el de `movimiento_tipo.movimiento_tipo_signo`. Con 1 es ingreso; con otro valor, egreso.
* **Tipo de caja:**

| Movimiento | Compra tipo 1 | Otros tipos |
|---|---|---|
| Ingreso | 10 | 11 |
| Egreso | 8 | 9 |

  El descuento de un retiro (movimiento tipo 68) siempre queda con tipo de caja 9.
* **Número:** el máximo más 1, por negocio, signo y tipo de compra, con el turno del negocio.
* **Caja:** `caja_ingreso` = valor si es ingreso y `caja_egreso` = valor si es egreso. La descripción es la observación de caja o, si no hay, el nombre del tipo de movimiento.
* **Entre sedes** (respuesta 3B del dueño): `negocio_contraparte` y `movimiento_grupo_id` enlazan el egreso de una sede con el ingreso de la otra.
* **Medio de pago** (disparador sobre `caja`, solo en ingresos). Lo fija `set_config('dipei.medio_pago')`:

| Medio | `caja_valor_banco` |
|---|---|
| EFECTIVO | 0 |
| BANCO | todo el ingreso |
| MIXTO | lo que quede de `dipei.pago_banco_restante`, repartido entre los ingresos de la transacción |

  En MIXTO, si a un ingreso le toca todo por banco o nada, queda marcado como BANCO o EFECTIVO.

**Revisión de datos en la copia (movimientos activos de 2026):** de 7.874 movimientos, los 7.874 tienen el signo de su tipo y una fila de caja activa con el mismo valor en el lado correcto.

## 8. Cierre de caja (`M_CierreCaja`, CodeIgniter; disparador `fn_caja_dia_cerrado`)

Respuesta 5 del dueño: la caja se calcula como hoy. Esta es la cuenta de hoy:

```
saldo inicial     = Σ (ingreso − egreso) de la caja activa del negocio antes del día
ingresos, egresos = Σ de la caja activa del día
saldo del sistema = saldo inicial + ingresos − egresos
no efectivo       = Σ caja_valor_banco del día
                  + medios de pago distintos de efectivo de las ventas del día cuya caja no trae valor de banco
                    (ventas anteriores a la columna)
efectivo esperado = saldo del sistema − no efectivo
diferencia        = efectivo contado (arqueo por billetes y monedas) − efectivo esperado
```

* Al guardar, toma la cola del negocio (`pg_advisory_xact_lock(20261105, negocio)`, la misma de `fn_movimiento_modificar`). Si ese día ya tiene un cierre activo, no guarda otro.
* Con un cierre activo en una fecha, el disparador `fn_caja_dia_cerrado` rechaza todo insert, update o delete de caja de ese día o anterior. Solo se puede si un usuario autorizado reabre el cierre (permiso 108).

**Ejemplo.**

| Concepto | Valor |
|---|---|
| Saldo inicial | $ 2.000.000 |
| Ingresos | $ 1.500.000 |
| Egresos | $ 700.000 |
| Saldo del sistema | $ 2.800.000 |
| Entró por banco | $ 300.000 |
| Efectivo esperado | $ 2.500.000 |
| Contado | $ 2.480.000 |
| Diferencia | −$ 20.000 (faltante) |

**Revisión de datos:** la copia no tiene cierres guardados, porque la tabla es nueva (`sql/2026-11_modificar_movimientos.sql`). Al migrar la pantalla, la paridad debe crear cierres sintéticos y comparar las cifras.

## 9. Vencidos y remates (`fn_compras_vencidas`, `fn_remate_*`, `fn_compras_vencidas_retiro_automatico`, `fn_retiro_vencidos_tico1`, `fn_compra_vencida_retiro_manual`)

**Quién está vencido** (`fn_compras_vencidas`, pantalla de Vencidos). Para cada contrato vigente (estado 1) del tipo:

```
pagos         = redondeo( compra_valpro / (compra_valorico × compra_sobre) )   (meses pagados)
transcurridos = meses completos entre compra_fechaco y la fecha de consulta
vencido si:  transcurridos − pagos ≥ meses del parámetro
             y desde ≤ pagos ≤ hasta  (rango del parámetro de `parametros_vencidos`)
             y compra_fecvenci < fecha de corte
```

* La columna "vencidos" que se muestra usa la fecha de consulta + 1 día y suma 1 si hay días sueltos (todo mes empezado se cuenta, como en §1).
* Con "Proceso de Remate" los contratos pasan a estado 8. Si el negocio no tenía ninguno en 8, se guarda `fecha_retiro` = fecha de consulta + 1 día; esa fecha es la que luego cuenta los meses del retiro.
* **Lote de remate** (`fn_remate_lote_actual`, `fn_remate_decidir`): cada contrato en 8 tiene una decisión SI, NO o APLAZAR con motivo; la decisión anterior queda en el historial (inactiva), no se borra.
* **Retirar el lote** (`fn_remate_retirar`): los contratos que no se eligieron vuelven a vigentes (estado 1) con decisión NO; los elegidos quedan con SI y se retiran con `fn_compras_vencidas_retiro_automatico`; el lote queda cerrado ('R') con cuántos se retiraron y cuántos se devolvieron. Un lote cerrado no se puede volver a retirar.

**Retiro automático** (`fn_compras_vencidas_retiro_automatico`, solo tipo de compra 1):

```
meses      = meses entre compra_fechaco y fecha_retiro − pagos + (1 si hay días sueltos)
sobrecosto = meses × compra_valorico × compra_sobre
total      = compra_valorico + sobrecosto
```

* Retiro tipo 'R' a nombre del propio negocio (su `fk_persona`), con la fecha de la operación. Caja tipo 22, ingreso = total, valor inicial = `compra_valorico`, vsobre = sobrecosto. El contrato pasa a estado 2.
* Número de retiro: el máximo + 1 por negocio y tipo, con el turno del negocio.

**Factura de los retirados** (`fn_retiro_vencidos_tico1`, pantalla Imprimir vencidos): el retiro pasa de 'R' a 'D' y, si el negocio factura, se crea la factura con `total = sobrecosto`, `subtotal = sobrecosto / (1 + iva)`, `iva = subtotal × iva`. CodeIgniter manda iva = 0. La caja cambia de tipo 22 a 19 y toma el número de la factura.

**Retiro manual** (`fn_compra_vencida_retiro_manual`): los valores (valor, meses, sobrecosto) llegan del formulario; la función solo los guarda (retiro 'R', caja 22, total = valor + sobrecosto).

**Ejemplo.** Contrato del 10-ene-2026 por $ 1.000.000 al 5 %, con 2 meses pagados (valpro $ 100.000). Fecha de retiro 15-jun-2026: pasaron 5 meses y 5 días.

| Concepto | Valor |
|---|---|
| Meses vencidos | 5 − 2 + 1 = 4 |
| Sobrecosto | 4 × $ 50.000 = $ 200.000 |
| Total del retiro (ingreso a caja) | $ 1.200.000 |

**Revisión de datos en la copia (retiros activos desde 2024):**

* 3.328 retiros 'R' y 2.320 'D': en el 100 % el sobrecosto es meses × valorico × porcentaje, y el total es la suma de sus detalles. Los 'R' tienen caja 22 y los 'D' caja 19.
* 2.306 de los 'D' tienen factura: total = sobrecosto, IVA 0, sin descuadres. Los 14 restantes son de negocios que no facturan.
* En los 51.326 retiros activos desde 2024, el total coincide con la suma de sus detalles.
* Hoy no hay contratos en estado 8.

**Observaciones para el dueño:**

* **V-1.** Vencidos y remates cuentan los meses pagados y el sobrecosto con `compra_valorico` (valor inicial). La liquidación (§1) usa `compra_valactual`. Hoy el abono a capital retira el contrato y crea uno nuevo (`compra_rel_abono`), así que los 6.554 contratos vigentes tienen los dos valores iguales y no cambia nada. Si algún día un abono bajara el valor actual del mismo contrato, el remate cobraría sobre el valor inicial. Queda anotado para no cambiarlo sin confirmar.
* **V-2.** Los meses del retiro automático se cuentan hasta `fecha_retiro` (la fecha de consulta + 1 del proceso de remate), no hasta el día en que se retira. Si no hay `fecha_retiro` para ese negocio y tipo, el sobrecosto queda vacío.
* **V-3.** `fn_compras_vencidas_retiro_nuevo` no la llama ninguna pantalla. Si se usara con tipo 1 fallaría (usa una variable `importado` que no existe). No se toca; queda anotada para limpiar más adelante.

## 10. Anulaciones (`fn_*_inactivar`) y corrección de movimientos (`fn_movimiento_modificar`)

Ninguna anulación borra filas: marca la operación y su caja como inactivas y deja un `evento` con el motivo en mayúsculas. Como desactivan filas de caja, un día con cierre activo (§8) no deja anular hasta que se reabra.

| Función | Qué deshace | Estado en que queda el contrato |
|---|---|---|
| `fn_prorroga_inactivar` | Renovación: caja inactiva; `valpro − valor`; vencimiento con `fn_vencimiento_mover(−meses)`; última prórroga − meses; último pago = la prórroga activa más reciente o la fecha del contrato. Tipo 1 en negocio que factura: no, se anula la factura. | igual |
| `fn_prorroga_factura_inactivar` | Lo mismo para cada renovación de la factura, y la factura inactiva. Solo tipo 1. | igual |
| `fn_retiro_inactivar` | Retiro y su caja; descuento (movimiento 68) anulado. Se niega si el retiro generó un contrato por abono a capital todavía vigente, o si es de otro negocio. | el anterior en el histórico (1 u 8), o 1 |
| `fn_retiro_factura_inactivar` | Cada retiro de la factura, su caja y su descuento; la factura inactiva. Solo tipo 1. | 1 |
| `fn_venta_inactivar` / `fn_venta_factura_inactivar` | Venta (tipo 5) o venta facturada (tipo 2) y sus cajas. | 3 (para la venta) |
| `fn_abono_inactivar` | Abono y su caja; separado: abonado − valor, saldo + valor. | igual |
| `fn_separado_inactivar` | Separado y sus abonos. **Las cajas de los abonos quedan activas** (el evento lo dice: "caja sin modificación"). | 3 |
| `fn_compra_inactivar` | Contrato sin renovaciones (ni siquiera anuladas), en estado 1 o 3: todas sus cajas inactivas y copia en el histórico. | 7 |
| `fn_movimiento_inactivar` | Movimiento y su caja. | n/a |

`fn_movimiento_modificar` corrige un movimiento manual (no los automáticos 68 y 126, ni los de una compra, factura o retiro) con motivo de 10 caracteres o más, el mismo signo, fechas dentro del rango permitido y día sin cierre. Los movimientos entre sedes (127 a 130) solo admiten cambiar observación y tercero.

**Revisión de datos en la copia:**

| Revisión | Resultado |
|---|---|
| Retiros, renovaciones, abonos o movimientos anulados con su caja todavía activa | 0 |
| Retiros anulados con varios detalles | 21, todas sus cajas inactivas |
| Abonos de separados anulados con caja activa | 55 abonos, $ 20.385.000 (2020 a 2026) |
| Contratos anulados (estado 7) con caja activa | 72 contratos de 2007 a 2020, sin evento de anulación (sistemas anteriores) |
| Copias de anulación en el histórico de contratos que no quedaron anulados | 6 |

**Observaciones para el dueño:**

* **A-1.** Al anular un separado, la plata de sus abonos sigue en caja (55 abonos, $ 20.385.000 en la copia). Puede ser a propósito, si el cliente pierde lo abonado o se le devuelve con un egreso aparte. Hay que confirmar cuál es la regla. **Decidido el 2026-12-22 (opción 3, WCD-FIN-005):** un separado con abonos activos ya no se anula; se cancela (egreso de devolución) o se anulan antes sus abonos. Los 55 abonos históricos no se tocan.
* **A-2.** Al anular un retiro suelto, el contrato vuelve al estado que tenía (1 u 8). Al anular la factura de retiros, vuelve siempre a 1.
* **A-3.** `fn_compra_inactivar` guarda la copia en el histórico antes de validar. Si después rechaza la anulación y quien la llamó no deshace la transacción, queda una copia sin anulación (hay 6). Tampoco revisa que el contrato sea del negocio de la sesión: Laravel lo validará antes de llamarla.
* **A-4.** Los 72 contratos anulados con caja activa son de 2007 a 2020, sin evento. Son historia de los sistemas anteriores: no se tocan (respuesta 10).

## 11. Cómo se repite la verificación

`tests/Financiero/verificar_formulas.py` (solo lectura; se niega a correr si la base no termina en `_prueba`). Rehace en Python, con `Decimal`, las §1 y §2. Luego las compara contra `fn_compra_liquidacion` y `fn_vencimiento_mover` para todos los contratos vigentes o en remate. Sale con código 1 si hay diferencias.
