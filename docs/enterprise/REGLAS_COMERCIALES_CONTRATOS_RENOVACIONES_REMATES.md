# Reglas comerciales: contratos, renovaciones y remates

Actualizado: 28 de diciembre de 2026. Las definió dirección. Están hechas y probadas en el laboratorio, con datos ficticios; producción no está autorizada.

## 1. La regla

**La renovación no reinicia el contrato. El cliente conserva los meses que todavía debe y sale de remate cuando paga al menos un mes.** Reemplaza cualquier interpretación anterior.

* La salida ocurre en la misma operación del pago. Nadie tiene que desbloquear nada.
* No hace falta pagar toda la deuda.
* El capital, la tasa, los artículos y el día del contrato no cambian.
* Los meses que no se pagan se siguen debiendo. No se borran ni vuelven a contar desde cero.
* Si el pago falla, se rechaza o está incompleto, el contrato sigue en remate.

## 2. Palabras y fórmulas

| Palabra | Qué es |
|---|---|
| Meses debidos | Meses que ha corrido el contrato, contando el empezado, menos los ya pagados. Es lo que ve y cobra la cajera |
| Meses pagados | Los que paga en esta renovación. Mínimo uno, siempre completos |
| Meses pendientes | **Debidos menos pagados.** Nunca baja de cero |
| Meses hábiles | **Iguales a los pendientes** en el momento del pago. Son los meses en que no puede volver a remate |
| Meses cumplidos sin pagar | Meses completos de calendario, sin contar el empezado. Con cuatro, el contrato es candidato a remate |

Una renovación corriente, de un contrato que no estaba para remate, no crea meses hábiles.

## 3. Los once casos

Contratos de prueba con dos artículos. Cada uno se simuló, se pagó y se volvió a consultar.

| Debía | Pagó | Queda debiendo | Meses hábiles | Estado | Resultado |
|---|---|---|---|---|---|
| 4 | 0 | 4 | No aplica | 🔴 En remate | Correcto |
| 4 | 1 | 3 | 3 | 🟢 Desbloqueado | Correcto |
| 4 | 2 | 2 | 2 | 🟢 Desbloqueado | Correcto |
| 4 | 3 | 1 | 1 | 🟢 Desbloqueado | Correcto |
| 4 | 4 | 0 | 0 | 🟢 Al día | Correcto |
| 5 | 0 | 5 | No aplica | 🔴 En remate | Correcto |
| 5 | 1 | 4 | 4 | 🟢 Desbloqueado | Correcto |
| 5 | 2 | 3 | 3 | 🟢 Desbloqueado | Correcto |
| 5 | 3 | 2 | 2 | 🟢 Desbloqueado | Correcto |
| 5 | 4 | 1 | 1 | 🟢 Desbloqueado | Correcto |
| 5 | 5 | 0 | 0 | 🟢 Al día | Correcto |

Con más de cinco meses debidos se usa la misma fórmula: quien debe siete y paga uno queda debiendo seis, con seis hábiles.

## 4. Estados

| Estado | Cuándo | Cómo sale |
|---|---|---|
| Vigente | No llega a cuatro meses cumplidos sin pagar | |
| Candidato | Cumplió cuatro meses y no está en un remate preparado | Paga al menos un mes, o la gerencia lo aplaza |
| En remate | La gerencia preparó el remate y el contrato está en la lista | Paga al menos un mes, se aplaza o el remate se cancela |
| Aplazado | La gerencia le dio una fecha. No cambia la deuda | Paga, vence la fecha o la gerencia lo incluye |
| Desbloqueado | Estaba en uno de los tres anteriores y pagó al menos un mes | Se acaban los meses hábiles |
| Al día | No debe meses | |
| Rematado | La gerencia confirmó el remate del contrato completo | **Ya no sale pagando.** Primero hay que anular el retiro |

## 5. Cuándo puede volver a remate

Propuesta 073, opción B, por confirmar (WCD-REQ-014). El programa exige **las dos cosas**:

1. Se acabaron los meses hábiles. Baja uno por mes y el último termina en el **día de referencia del contrato** (propuesta 075, por confirmar, WCD-REQ-016): cumplidos los meses desde el pago, se espera al siguiente corte. Contrato del 28 que paga el 10 de junio y queda con cuatro: 28 de octubre. Contrato del 31 que paga el 30 de junio: 31 de octubre. Son días de más, nunca de menos.
2. Debe otra vez cuatro meses cumplidos.

Así queda un contrato del día 10 que paga el 10 de junio de 2026 y no vuelve a pagar:

| Debía | Pagó | Hábiles | Se acaban los hábiles | Vuelve a consideración |
|---|---|---|---|---|
| 5 | 1 | 4 | 10 de octubre | 10 de octubre |
| 5 | 2 | 3 | 10 de septiembre | 10 de septiembre |
| 5 | 3 | 2 | 10 de agosto | 10 de agosto |
| 5 | 4 | 1 | 10 de julio | 10 de septiembre |
| 5 | 5 | 0 | | 10 de octubre |
| 4 | 1 | 3 | 10 de septiembre | 10 de septiembre |
| 4 | 2 | 2 | 10 de agosto | 10 de agosto |
| 4 | 3 | 1 | 10 de julio | 10 de septiembre |
| 4 | 4 | 0 | | 10 de octubre |

**Efecto que dirección debe conocer:** con hábiles iguales a pendientes, quien debe cinco y paga uno queda protegido hasta octubre, y quien paga tres, solo hasta agosto. Pagar más da menos plazo.

## 6. Pagos en otra sucursal

Contrato de una sucursal que debe cinco meses y paga uno en otra:

* Sale de remate en su sucursal de inmediato, con cuatro pendientes y cuatro hábiles.
* El efectivo entra a la caja donde pagó y queda pendiente de entregar.
* El beneficio del cliente no espera a que llegue el dinero.

## 7. Mientras se prepara un remate

* La pantalla de la gerencia pregunta cada 30 segundos si alguien pagó. Avisa y quita el contrato de la selección.
* Si el pago entra después de abrir el resumen, la confirmación se detiene y pide revisar otra vez.
* Al actualizar la lista, el contrato no vuelve a entrar.
* Las pantallas anteriores tampoco lo ponen en remate ni lo retiran por vencido.

## 8. Anular una renovación

| Situación | Qué pasa |
|---|---|
| El remate de donde salió sigue abierto | Vuelve a ese remate, con los meses que debía, su vencimiento y la caja revertida |
| Ese remate ya se cerró | No entra solo a otro. Queda como candidato para la siguiente lista |
| Hay otra renovación más nueva | Se rechaza. Se anula primero la más nueva |
| El contrato ya se retiró o se remató | Se rechaza. Se anula primero el retiro |

Para anular un remate:

| Situación | Qué pasa |
|---|---|
| Ningún artículo se ha comprado | Se anula. Sale de la caja el ingreso y el contrato recupera su capital y sus artículos |
| Ya se compró alguno para el almacén | Se rechaza. Se anula primero esa compra y después el remate |

El historial conserva la entrada, la salida, la renovación y su anulación.

## 9. Otras reglas vigentes

* Tasas enteras del 4 % al 10 %.
* El abono a capital conserva el día original: del 31 de enero sigue el 28 de febrero (29 en bisiesto), 31 de marzo y 30 de abril.
* El remate no tiene fecha obligatoria y nada se remata solo. Decide la gerencia o un administrador.
* El contrato se remata completo. Los artículos se compran después, sueltos o juntos.
* Aplazar no cambia la deuda.

## 10. Qué cambió frente a lo anterior

| Antes | Ahora |
|---|---|
| Pagar un mes sacaba el contrato del remate, pero quien debía cinco y pagaba uno seguía debiendo cuatro y **volvía a entrar** al actualizar la lista o preparar otra | No vuelve a entrar mientras tenga meses hábiles |
| La ficha no decía cuántos meses quedaban ni hasta cuándo había plazo | Muestra lo que debe, los hábiles y la fecha |
| No quedaba un historial de entradas y salidas de remate a la vista | Se ve en la ficha, con el pago que lo sacó |
| Al anular el pago, el contrato no volvía al remate abierto | Vuelve si ese remate sigue abierto |
| Se podía anular una renovación de un contrato ya retirado | Se rechaza |

## 11. Decisiones

| Pregunta | Fecha | Decisión |
|---|---|---|
| Candidato a remate | 28-dic-2026 | A los cuatro meses de calendario. Cinco es referencia, no límite |
| 072 | 28-dic-2026 | Renovar no reinicia los meses. Un mes pagado saca de remate |
| 073 | Por confirmar | Opción B: los hábiles bajan uno por mes. Debía cinco, paga uno el 10 de junio: candidato otra vez el 10 de octubre |
| 074 | Por confirmar | Opción A: el administrador compra los artículos rematados, con su permiso y su registro |
| 075 | Por confirmar | El plazo termina en el día de referencia del contrato |

## 12. Pruebas

| Prueba | Qué comprueba | Resultado |
|---|---|---|
| `php tests/Financiero/salida_remate.php` | Los once casos, renovaciones seguidas, otra sucursal, remate en preparación, anulación, pago incompleto e interrumpido, día 31, bisiesto, varios artículos y ningún número negativo | 42 de 42 |
| `php tests/Financiero/remates.php` | Reglas del Centro de Remates | 68 de 68 |
| `node tests/Interfaz/pago_durante_remate.cjs` | Alguien paga mientras la gerencia prepara el remate | 9 de 9 |
| `node tests/Interfaz/recorrido_remate.cjs` | Entra, paga un mes, sale, vuelve a los cuatro meses, se aplaza, se remata y se compra | 31 de 31 |
| Pantallas de Contratos y Renovaciones | Simulación, avisos, comprobante, banco, mixto y doble clic | Ver `docs/modulos/4-renovaciones.md` |

La fórmula vive en un solo lugar, `dipei.fn_contrato_meses` (`database/sql/2026-12_centro_remates.sql`). Las pantallas de los tres módulos solo la leen.
