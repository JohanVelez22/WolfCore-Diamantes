# Ola 4 · Compras › Renovaciones

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (cobra intereses, factura el sobrecosto y mueve el vencimiento) |
| Permisos | 9 contratos, 10 mayores, 11 vehículos; botón Renovar de Consultas y guardar: el del tipo guardado del contrato (WCD-SEC-018) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `renovacion_compras`, `renovacion_compras_mayores`, `renovacion_compras_vehiculos`, `renovar_compras` (POST desde Consultas), `guardar_renovacion` → `compras/C_RenovacionCompras`.
* **Modelos:** `compras/M_Renovaciones` (número, resolución de sobrecostos, `fn_prorroga_nueva`), `compras/M_Facturas::consultaNumeroFactura`; `helpers/pagos_helper` (medio de pago); `facte/M_FacturasFE::sendFactura` (Mekano).
* **Vistas:** `compras/renovaciones/V_Renovacion_Compras_Vigentes`, `compras/V_Medio_Pago`, `compras/V_Script_Compras` (usa `reglas_vencimiento_js()`).
* **Base:** `dipei.fn_prorroga_nueva` (bloquea el contrato, valida meses y valor contra `fn_compra_liquidacion`, escribe histórico, prórroga, factura de sobrecosto con su detalle y caja, mueve el vencimiento con `fn_vencimiento_mover`); disparador `tr_caja_medio_pago`. Fórmulas en `docs/enterprise/FINANCIAL-FORMULAS.md` §3.

## 2. Especificación

* Guardar, en una transacción: medio de pago (efectivo, banco o mixto con valor por banco); negocio del selector solo si está en la lista de la sesión; renovación de contratos (ruta `renovacion_compras`) solo si el negocio que factura tiene resolución de sobrecostos activa; fecha dentro del rango de trabajo y al menos un contrato. Una llamada a `fn_prorroga_nueva` por contrato; la factura de la primera se suma con las demás. Si en un pago mixto el banco supera lo cobrado, se deshace todo con el aviso.
* Respuesta: vuelve a la pantalla con `limpiarSessionStorage=ok` y la factura (`clase=factura&idFactura=...&tipo=PRORROGA`) o el comprobante (`clase=comprobante&tipo=Renovación`).
* Error de la base: vuelve con el motivo `DL: ...` o "No se pudo guardar la renovación. No se registró ningún cambio; intente de nuevo."

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-renovaciones.php`.
* **Controlador:** `app/Http/Controllers/Compras/RenovacionesController.php`.
* **Servicio:** `app/Services/Compras/RenovacionesService.php`; medio de pago `app/Support/Pagos/MedioPago.php` (para retroventas, separados y abonos también); `app/Support/Facturacion/EnvioMekano.php`; helper `reglas_vencimiento_js()` en `app/helpers/compras.php`.
* **Vistas:** `resources/views/compras/renovaciones/vigentes.blade.php`, `resources/views/compras/medio_pago.blade.php`.

## 4. Diferencias con el original

* **Mekano (decisión del dueño: al final):** CodeIgniter informa la factura a Mekano después de confirmar. WolfCore nunca la envía: hace las mismas revisiones y la deja por enviar, igual que CodeIgniter con `INTEGRACIONES_EXTERNAS=0` (mismo texto en la respuesta). Con el envío encendido el texto dice que se activa en la etapa de facturación electrónica. Estas rutas no se activan en producción hasta migrar el envío, o se activan sabiendo que las facturas quedan por enviar desde el panel de facturación de CodeIgniter.
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/RenovacionesTest.php` (3): motivo de la base, pago mixto mayor que lo cobrado (no confirma), factura compartida y nunca enviada.
* Paridad `tests/Paridad/casos/4-renovaciones.php`: pantallas, botón de Consultas con y sin permiso, y 13 escrituras con verificación de lo escrito (un mes en efectivo, dos por banco, mixto, mixto mayor, sin banco, medio inválido, dos contratos con una factura, mayores, fecha fuera de rango, sin contratos, negocio no permitido, ruta externa, cajero). Tres contratos sintéticos 990500+ creados con `fn_compra_nueva` antes de cada aplicación y borrados después con todo lo que escribió la renovación.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 52/52 iguales (26 casos); regresión completa 1304/1304, PHPUnit 205/205.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx (ver §4 Mekano). Reversión: quitarlas.

## Contratos de otra sede (WCD-FIN-008, 009 y 011)

Si el negocio elegido no es el de la sesión, el efectivo entra a la caja de la sesión y queda por entregar; lo pagado por banco queda en la sede del contrato y no se entrega. Ver [`4-cuentas-entre-sedes.md`](4-cuentas-entre-sedes.md).

## Renovar con el diseño nuevo (WCD-REN-001)

Con la vista previa activa (`/interfaz_nueva`), las tres pantallas de Renovaciones empiezan con un buscador. Sin ella siguen igual que en CodeIgniter.

* **Buscar:** por número de contrato, cédula o nombre, en la sucursal elegida. Solo contratos vigentes o en remate.
* **Liquidar:** capital, interés de un mes, fecha, vencimiento, lo que debe a la fecha de pago y un botón por cada número de meses con su valor y su vencimiento nuevo. Si el vencimiento cae en domingo o festivo, dice las dos fechas.
* **Varios contratos:** muestra los demás contratos del cliente con meses por pagar y se agregan a la misma renovación. Con contratos en la lista no se cambia de sucursal: una operación es de una sola.
* **Abono a capital:** abre Retroventa con el contrato y la casilla Abono marcada. Si el contrato debe meses, avisa que primero se pagan. Solo en la sucursal del contrato, con permiso 13 o 14.
* **Comprobante (WCD-REN-002):** dice cuánto se pagó en efectivo y cuánto por banco, y hasta cuándo queda cada contrato. Antes la factura decía "No hay medios de pago registrados", porque ese dato solo existía para ventas.
* **Historial:** renovaciones y abonos, con la sucursal donde se pagó cada uno. Los anulados salen tachados.

| Ruta (GET, JSON, solo lectura) | Responde |
|---|---|
| `renovacion_buscar?q=&tipo=&negocio_id=&fecha=` | Hasta 20 contratos |
| `renovacion_liquidar?numero=&tipo=&negocio_id=&fecha=` | Contrato, opciones de meses, otros contratos del cliente e historial |

Permiso 9, 10 u 11 según el tipo y sucursal de la lista del usuario; si no, 403. La fecha fuera del rango de trabajo se cambia por la de la sesión.

La ficha de siempre queda plegada en «Ver la ficha completa del contrato». El resumen y la confirmación son de WCD-UX-008 (`rediseno_contratos.blade.php`).

La pantalla no calcula dinero ni fechas: salen de `fn_compra_liquidacion` y `fn_vencimiento_mover`, las mismas con las que `fn_prorroga_nueva` cobra. Al guardar, la base vuelve a validar meses y valor.

**Archivos:** `LiquidacionRenovacionService`, `RenovacionesController::buscar` y `liquidar`, `resources/views/compras/renovaciones/asistente.blade.php`.

### Día original del contrato

| Contrato del | Cortes siguientes (año no bisiesto) | Febrero bisiesto |
|---|---|---|
| 31 de enero | 28 feb, 31 mar, 30 abr, 31 may | 29 feb |
| 30 de enero | 28 feb, 30 mar, 30 abr, 30 may | 29 feb |
| 29 de enero | 28 feb, 29 mar, 29 abr, 29 may | 29 feb |

Es igual después de un abono a capital. El festivo corre el vencimiento, no el corte.

### Verificación (2026-12-23, laboratorio, datos sintéticos)

* `php tests/Financiero/renovaciones.php`: 33/33. Diez contratos de los días 28 a 31 renovados 14 meses seguidos, varios meses juntos, abono intermedio, mayores, vehículos, otra sucursal, anulación y rechazos.
* Cortes de todas las fechas de contrato de 2023 a 2028 durante 24 meses (52.608 combinaciones): ningún día ni mes equivocado.
* PHPUnit 361/361. Paridad de los módulos que toca, sin diferencias.

### Recorrido completo con un mismo contrato (2026-12-23, navegador, cliente de prueba)

1. Contrato de $3.500.000 en la sucursal 13, con fotos, egreso de caja e impresión.
2. Renovación mixta de $350.000 ($100.000 por banco) desde la consulta: nuevo vencimiento un mes después.
3. Abono de $500.000: mismo número y fecha, capital de $3.000.000 y mes de $300.000.
4. Un mes por pagar cobrado en la sucursal 16. Neto de las cajas: 0 en la 13 y 300.000 en la 16; al entregar al mensajero, 0 y 0; al confirmar la recepción, 300.000 en la 13 y 0 en la 16.
5. La historia muestra las dos renovaciones, el abono, la sucursal donde se pagó cada una y el valor inicial.

Para tener un mes por pagar después del abono, el contrato sintético se atrasó dos meses en la copia `_prueba`.

## Lista de contratos y botón Quitar (WCD-UX-014, 2026-12-24)

* Si la lista no cabe, cada contrato es una tarjeta con sus valores completos y el botón Quitar. Al quitar uno del medio quedan los demás y el total se recalcula. Prueba: `tests/Interfaz/boton_quitar.cjs`.
* Reconteo (WCD-UX-016): al pie, los contratos de la lista y el total por pagar. Quitar se puede deshacer. La lista usa todo el ancho de la pantalla.
* WCD-FIX-016: el servidor rechaza una lista con contratos de más, de menos o repetidos, o con otro total (`RenovacionesService::listaDistinta`). Después de un rechazo o de recargar, la lista vuelve con su cliente y su sucursal y se puede terminar. Prueba: `tests/Interfaz/renovar_varios.cjs`.

## Porcentajes con decimales (WCD-FIX-018, 2026-12-24)

Desde el 2026-12-26 los contratos solo llevan tasas enteras del 4 al 10 % (WCD-FIX-022). La lectura correcta del punto y la coma se conserva porque también protege los valores en pesos.

`renovacionInfo.js` quitaba el punto del porcentaje y solo el primer punto del valor. La base rechazaba el cobro, así que no se guardó ningún valor errado, pero la renovación no se podía hacer.

| Caso | Antes | Ahora | `fn_compra_liquidacion` |
|---|---|---|---|
| $1.000.000 al 7,5 %, un mes | $750.000 | $75.000 | $75.000 |
| $1.000.000 al 7,5 %, dos meses, escrito «1.000.000» y «7,5» | $1.500 | $150.000 | $150.000 |

* Las opciones de meses de los otros contratos del cliente salen redondeadas del servidor (`valores`), una sola vez como en `fn_prorroga_nueva`.
* El total suma los valores exactos y redondea al final.
* Pruebas: `tests/Financiero/renovaciones.php` (todas las tasas del 4 al 10 % y un contrato antiguo al 3 %, que se renueva y se retira con la suya) y `tests/Interfaz/tasas_renovacion.cjs` en los dos diseños (lista, total, caja, factura, vencimiento y comprobante).

## La misma renovación en dos pestañas o equipos (WCD-FIX-017, 2026-12-24)

Con dos o más meses de deuda, repetir la renovación desde una pantalla abierta antes cobraba otro mes, y el vencimiento que quedaba no era el que se mostró. El diseño nuevo envía en `vencia_N` el vencimiento que tenía cada contrato al agregarlo. `RenovacionesService::contratoCambiado` pide el turno del negocio (el mismo orden de `fn_prorroga_nueva`), bloquea las filas y, si alguno ya vence otro día, no guarda nada y dice por qué. Sin `vencia_N` (CodeIgniter y diseño de siempre) todo sigue igual.

La ventana de confirmar muestra el cliente de los contratos de la lista, aunque después se haya consultado a otro. Al cambiar de sucursal se descartan las respuestas que venían en camino.

Pruebas: `tests/Interfaz/fallas_reales.cjs`, `tests/Financiero/renovaciones.php` y `RenovacionesTest`.

Vencimientos de fin de mes y pago en otra sucursal (WCD-QA-005, 2026-12-26): `tests/Interfaz/cierre_orden.cjs` renueva mes a mes un contrato del día 31 (31/01/2026, 28/02/2026, 31/03/2026; en el bisiesto, 29/02/2024 y, como el 31 de marzo fue domingo, 01/04/2024) y sigue una prórroga de $100.000 cobrada en otra sucursal hasta el cierre de caja de las dos.

## Meses adelantados (WCD-FIN-013, 2026-12-26)

Regla R-001 del dueño: el cliente puede pagar hasta 3 meses por adelantado y ese dinero no se devuelve. Necesita `database/sql/2026-12_renovacion_adelantada.sql`; el tope está en `renovacion_meses_adelanto` (0 = no se reciben, como antes).

* **Tope:** los meses que debe más 3. Los que ya tenga pagados por adelantado cuentan dentro de los 3. Lo comprueba `fn_prorroga_nueva`; la pantalla solo lo muestra.
* **Aviso:** cada opción dice cuántos meses son adelantados. Al agregar hay que aceptar que no se devuelven, y se repite en la lista, en la confirmación y en el recibo, con los meses y el valor.
* **Constancia:** `dipei.prorroga_adelanto` guarda por prórroga cuántos meses fueron adelantados y cuánto valieron.
* **Retiro con meses adelantados:** paga el capital completo y sobrecosto 0. No se descuenta ni se devuelve lo adelantado.
* **Abono a capital:** conserva en pesos lo ya pagado (ver `4-retroventas.md`).

Pruebas: `tests/Financiero/adelantos_y_descuentos.php` y `tests/Interfaz/adelantos_y_descuentos.cjs` (los dos diseños y celular).

## Descuento por días de gracia (WCD-FIN-019, 2026-12-26)

Regla R-019 del dueño. Un contrato que pasa su corte, aunque sea un día, debe completo el mes que empieza. El descuento por esos días lo aprueba un administrador, caso por caso. Necesita `2026-12_descuento_retiro.sql` (volver a aplicar) y después `2026-12_descuento_dias_gracia.sql`. Se apaga con `descuento_dias_gracia` en 0. Solo en el diseño nuevo.

| Paso | Qué pasa |
|---|---|
| Pedir | Si el contrato ya pasó un corte y debe, Renovaciones dice cuándo empezó el último mes y cuántos días lleva. El cajero escribe el descuento y ve cuánto pagaría el cliente. |
| Aprobar | En Peticiones, el administrador escribe cuántos días de gracia da y ve hasta qué día sirve. No puede dar menos de los que ya lleva. Un administrador también lo da directamente en Renovaciones. |
| Usar | El cajero lo ve aprobado sin recargar. Al elegir los meses que debe se descuenta solo, y sale en la lista, la confirmación, el recibo y el historial. |

* Los días se cuentan desde el corte en que empezó el último mes que se debe. La aprobación es de un contrato, sirve una vez, vence al terminar los días y deja de servir si cambia lo que debe.
* Solo para la renovación que deja el contrato al día, y solo en la sede del contrato.
* La renovación y la factura quedan por el valor completo. El descuento es un egreso tipo 68, igual que en los retiros.
* Anular la renovación anula el descuento. Ese egreso no se anula solo.
* En Retroventa el motivo «días de gracia» funciona igual: el administrador da los días y la aprobación vence.
* La base es la que manda: `fn_prorroga_descontar` y `fn_retiro_descuento_usar`.

**Corrección WCD-FIX-027.** Con un pago por banco, un descuento dejaba el valor completo en banco y se restaba del efectivo: la caja quedaba corta por ese valor. Ahora al banco entra lo que pagó el cliente. Aplica a retiros y renovaciones nuevos; no cambia los cierres guardados.

| Ruta | Para qué |
|---|---|
| `GET renovacion_gracia` | Días, deuda y estado del descuento de un contrato |
| `POST renovacion_gracia_pedir` | Crear la petición, o darlo si es administrador |

Pruebas: `tests/Financiero/dias_gracia.php` y `tests/Interfaz/dias_gracia.cjs`.

## Vencimiento comprobado en todos (WCD-FIX-029, 2026-12-28)

La pantalla del diseño nuevo envía `verificar_vencimientos`. Si falta el `vencia_N` de un contrato (por ejemplo, el navegador perdió lo que tenía guardado), no se cobra nada y se pide buscarlo de nuevo; antes ese contrato pasaba sin revisar. El diseño de siempre no lo envía y sigue igual.

## Orden de las migraciones (WCD-FIX-030, 2026-12-28)

`peticiones`, `reglas_caja_bajas_permisos`, `dias_atras`, `renovacion_adelantada`, `abono_capital_mismo_contrato`, `contrato_alto_y_precontratos`, `contrato_valor_sugerido`, `descuento_retiro`, `descuento_dias_gracia`, `prorrogas_entre_sedes`, `inventario_traslados_faltantes`, `controles_contratos`. Se pueden repetir. Una base cuyas funciones se crearon desde Windows trae otro fin de línea y cinco de ellas se detenían con «no es la versión esperada»; ya no.

## Meses que quedan y salida de remate (WCD-UX-026, 2026-12-28)

Regla 072 de Alejandra: un contrato en remate que paga al menos un mes sale en la misma operación. Los meses pendientes son los que debe menos los que paga; el capital no cambia, el contador no empieza de nuevo y la historia se conserva.

| Dónde | Qué muestra |
|---|---|
| Renovación, antes de cobrar | Meses que debía, que paga y que quedan, meses hábiles, valor y si sale de remate |
| Aviso al guardar | Lo que quedó de verdad en la base. Si no salió de remate, no lo dice |
| Comprobante | «Salió de remate», con la cuenta del día del pago, igual en un duplicado |
| Consulta del contrato | Estado, meses, última renovación, desde cuándo puede ir a remate y las entradas y salidas |

La cuenta es de la base: `fn_contrato_meses` y `fn_contrato_remates`, en `2026-12_centro_remates.sql`. `MesesContratoService` solo las lee. Sin esas funciones o con `renovacion_resultado` en 0, las pantallas quedan como antes.

`GET renovacion_resultado?contratos=id:meses,...` da el resultado de la lista. Es una ruta nueva: en una instalación hay que regenerar la lista de Nginx (`php artisan wolfcore:nginx --regex`).

Pruebas: `tests/Interfaz/renovar_en_remate.cjs` (los dos diseños) y `tests/Feature/Compras/RenovacionesTest.php`.

## La cuenta es siempre la del momento (WCD-FIX-041, 2026-12-29)

* El resultado que sale antes de cobrar se quita al cambiar sucursal, fecha, meses o contratos. Vuelve cuando la base responde por toda la lista, en el mismo orden y con los mismos meses; si no, dice que no se pudo verificar.
* En el asistente, al cambiar la fecha de pago se quitan los botones de meses hasta tener la cuenta nueva. Si la consulta falla, no queda nada para pulsar.
* Las fechas en que un contrato puede volver a remate se presentan como estimadas: cambian si el cliente vuelve a pagar, y la decisión es de la gerencia.
* Pruebas: `tests/Interfaz/resumen_renovacion.cjs`, `renovacion_fecha.cjs` y, para el contrato del día 31 con abono, `cinco_articulos_y_dia31.cjs`.

## Pruebas de secuencias y de simultaneidad (2026-12-29)

* `tests/Financiero/secuencias_renovacion.php [semilla] [pasos]`: renovaciones, abonos y anulaciones al azar sobre doce contratos, incluidos los de los días 28 a 31. Cada paso se compara con un cálculo aparte. Todo se deshace al terminar (WCD-QA-020).
* `tests/Financiero/sedes_concurrencia.php`: pagos en otra sucursal, entregas, recepciones y conciliaciones al mismo tiempo (WCD-QA-021). Solo en una copia desechable: no borra lo que crea.
