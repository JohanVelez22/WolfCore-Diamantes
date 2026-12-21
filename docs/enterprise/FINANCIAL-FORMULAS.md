# Fórmulas financieras (E2, auditoría sin cambios)

Fórmulas que hoy aplica la base `dipei` (Proyectodiamantes 3.9.0 con las migraciones `sql/` de WolfCore, las que el
dueño decidió llevar a producción). Cada fórmula se escribe tal como está en la función, con un ejemplo hecho a mano y
una verificación independiente: la misma cuenta escrita en Python, sin la base, comparada contra la función sobre la
copia anonimizada `diamond_app_prueba`.

Este documento **no cambia ninguna regla**. Lo que parezca raro queda como observación para el dueño; Laravel llamará
a estas mismas funciones `dipei.fn_*` (ADR-002) y no las reescribe.

Estado: §1 a §4 verificadas (2026-12-21). Pendientes: abonos (`fn_abono_nuevo`), separados, ventas, movimientos de
caja, cierre de caja, vencidos y remates, anulaciones.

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

## 5. Cómo se repite la verificación

`tests/Financiero/verificar_formulas.py` (solo lectura; se niega a correr si la base no termina en `_prueba`). Rehace en Python, con `Decimal`, las §1 y §2. Luego las compara contra `fn_compra_liquidacion` y `fn_vencimiento_mover` para todos los contratos vigentes o en remate. Sale con código 1 si hay diferencias.
