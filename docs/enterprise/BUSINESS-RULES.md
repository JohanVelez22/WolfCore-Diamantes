# Reglas de negocio

Solo se registran reglas con evidencia. Lo que no está confirmado aparece en la sección de preguntas abiertas y **no** se implementa hasta que el dueño lo confirme (plan v3 §5: no inventar fórmulas ni reglas).

## Confirmadas

| Id | Regla | Fuente | Dónde vive |
|---|---|---|---|
| BR-01 | Las operaciones de dinero, los consecutivos y la auditoría se ejecutan en PostgreSQL (`dipei.fn_*` y disparadores); las aplicaciones solo las llaman | ADR-002 | 61 funciones, ~200 disparadores |
| BR-02 | Cálculo de intereses y sobrecosto: igual en Diamantes y Dollar | `DIFERENCIAS_D_L.md` §1 | Funciones de renovación y retroventa |
| BR-03 | Abono en remate: si el cliente paga, el contrato se aplaza del remate | `DIFERENCIAS_D_L.md` §1 | Disparador `tr_remate_aplazar_si_paga` |
| BR-04 | Conceptos de remate obligatorios; concepto + detalle hasta 300 caracteres | `DIFERENCIAS_D_L.md` §1 (P-5) | `C_Remates` |
| BR-05 | Fotos mínimas por contrato: 1 | `DIFERENCIAS_D_L.md` §1 (P-3) | `configuracion.fotos_minimas` |
| BR-06 | Medio de pago: efectivo, banco o mixto | `DIFERENCIAS_D_L.md` §0 y §1 | Migración de medio de pago |
| BR-07 | Documento soporte de Mekano: todas las compras activas en Diamantes; solo contratos tipos 1 y 3 en Dollar ("confirmado por el negocio el 16-nov-2026") | `DIFERENCIAS_D_L.md` §1 | `M_PendientesMekano` |
| BR-08 | Bloqueo de login por usuario (`dipei.loguear`) y por IP: ventana fija en Diamantes, deslizante en Dollar | H-02 | `IngresoService`, `config/wolfcore.php` |
| BR-09 | Remate semanal automático solo en Diamantes (`remate_lote_semanal`) | `DIFERENCIAS_D_L.md` §1 | Tarea `remate_semanal` |
| BR-10 | Un negocio puede estar "cerrado: solo consulta" (Diamantes) | `config/funciones.php` | Columna `negocio_solo_consulta` |

## Comportamiento actual comprobado en el código de producción (2026-12-21)

No son reglas aprobadas: es lo que hace hoy el sistema. Detalle y defectos en [`FINDINGS-2026-12.md`](FINDINGS-2026-12.md).

| Id | Qué hace hoy | Fuente |
|---|---|---|
| CUR-01 | Interés de renovación = valor × tasa mensual × meses. La tasa se guarda como fracción en `compra.compra_sobre` (0.05 = 5 %). Lo calcula el navegador; el servidor no lo recalcula | `assets/js/renovacionInfo.js:23`, `C_RenovacionCompras.php:162` |
| CUR-02 | La renovación suma los meses al vencimiento (`compra_fecvenci + meses`) y acumula lo pagado en `compra_valpro`; no cambia el capital | `dipei.fn_prorroga_nueva` |
| CUR-03 | Abono a capital = retroventa completa del contrato + contrato nuevo (sufijo + 1) por `valor de los artículos − abono`, con la misma tasa. Exige al menos un mes desde el contrato cuando el sufijo es mayor que 1 | `C_RetroventaCompras.php:246-480` |
| CUR-04 | Pago en otra compraventa: se elige el negocio del contrato y todo (prórroga, factura, caja) queda en ese negocio | `V_Renovacion_Compras_Vigentes.php:40`, `fn_prorroga_nueva` |
| CUR-05 | Consecutivos de prórroga, factura y contrato: `MAX + 1` sin bloqueo | `fn_prorroga_nueva`, `fn_compra_nueva` |
| CUR-06 | Tipos de caja de la renovación: 15 (tipo de compra 1), 16 (tipo 3), 17 (tipo 4); factura automática solo para el tipo 1 si el negocio factura | `fn_prorroga_nueva` |

## Respuestas del dueño (2026-12-21)

Respondidas por Johan Velez en el hilo del plan maestro. Las que cambian el comportamiento actual (Q-01, Q-02, Q-03) **no se aplican todavía**: se diseñan e implementan en su fase (5 y 6), con pruebas de dinero en copias `_prueba` y por medio de `dipei.fn_*`. Hasta entonces CodeIgniter y Laravel siguen con CUR-01 a CUR-06.

| Id | Respuesta | Qué implica |
|---|---|---|
| Q-01 | **B**: si el cliente paga más que los intereses que debe, todo cuenta como pago adelantado de intereses (no baja el capital) | Fase 5. **Implementada 2026-12-26 con el tope de R-001: WCD-FIN-013**; el adelanto se registra en meses |
| Q-02 | **B**: un abono a capital no cierra el contrato; el mismo contrato sigue y solo baja el capital | Cambia CUR-03 (hoy: retroventa + contrato nuevo con sufijo). Fase 5, con migración de la lógica de `C_RetroventaCompras` a una función `dipei.fn_*` nueva y pruebas  **Implementada 2026-12-23: WCD-FIN-007** (interruptor `abono_capital_mismo_contrato`) |
| Q-03 | **B**: la plata queda en la sede donde pagó; para cuadrar las sedes se hace un movimiento de ingreso y egreso entre las cajas | Cambia CUR-04. Fase 6: definir los tipos de movimiento y el concepto del cruce entre sedes  **Implementada para prórrogas 2026-12-23: WCD-FIN-008 y WCD-FIN-009** (interruptor `prorroga_entre_sedes`; decisiones contables pendientes en `docs/modulos/4-cuentas-entre-sedes.md` §6) |
| Q-04 | **A**: contratos y facturas van seguidos, sin saltos y sin repetirse | CUR-05 (`MAX + 1` sin bloqueo) no lo garantiza: hace falta consecutivo con bloqueo por negocio (fase 9). Los 7 repetidos actuales se revisan aparte (FINDINGS §3) |
| Q-05 | El cierre calcula todo **como está hoy en el proyecto** | Se documenta la fórmula actual desde `M_CierreCaja` / `C_CierreCaja` (fase 7) y se migra igual |
| Q-06 | **A**: "Acumulado propio" muestra solo los usuarios de la sede donde se está | Confirma D-05 (H-01): Proyectodiamantes 3.9.0 y Laravel ya filtran `u.fk_negocio_id = negocio` |
| Q-07 | **A**: todas las sedes trabajan con la hora de Colombia | Zona `America/Bogota` para todo el negocio |
| Q-08 (pregunta 011) | Las tasas son **enteras, del 4 al 10 %**, sin decimales (Johan, 2026-12-26). Reemplaza la orden anterior sobre 7,5 % | WCD-FIX-022: crear, modificar y pedir cambio de porcentaje rechazan lo demás. Un contrato antiguo con otra tasa se renueva, se retira y se corrige con la suya. Se retiró la propuesta WCD-FIN-010, que nunca se aplicó |

## Decisiones del dueño (2026-12-22)

| Id | Decisión | Qué implica |
|---|---|---|
| A-1 | **Opción 3**: no se anula un separado que tenga abonos activos (el primer pago también es un abono). Para devolver lo abonado se **cancela** el separado en Separados (egreso de devolución); si los abonos fueron un error se anulan primero en Anular › Abono (eso reversa su caja) y después se anula el separado | WCD-FIN-005 en Laravel y en Proyectodiamantes (rama `claude/anular-separado-abonos`). Solo hacia adelante: no cambia separados, abonos ni cajas ya registrados, ni la base. Un separado cancelado ya queda cerrado: después de cancelarlo no hace falta anularlo |
| Sesión | **Opción 2**: cerrar o iniciar sesión borra también los ids de sesión rotados | WCD-SEC-009, activa por defecto en las dos aplicaciones |

## Respuestas del dueño (2026-12-26)

Respondidas por Johan Velez con la numeración del texto maestro. Valen para el laboratorio: ninguna está implementada todavía salvo que se indique, y nada pasa a producción sin su autorización.

| Id | Respuesta | Qué implica |
|---|---|---|
| R-001 | **A**: el cliente puede pagar hasta 3 meses adelantados, con aviso de que no se devuelven | Completa Q-01. `fn_prorroga_nueva` rechaza hoy los adelantos: hay que aceptar hasta 3 meses más de los que debe, avisar antes de confirmar y dejar el aviso en el recibo. **Implementada 2026-12-26: WCD-FIN-013** (interruptor `renovacion_meses_adelanto`) |
| R-002 | **A**: si falta dinero en un traslado entre sedes, un administrador decide caso por caso según lo ocurrido | La diferencia queda pendiente hasta que un administrador la cierre con motivo y responsable. No se asigna a nadie automáticamente |
| R-003 | **C**: el banco es una sola cuenta para todas las sedes; hace falta una etiqueta que diga de qué sede es cada pago | Una prórroga de otra sede pagada por banco no genera entrega de dinero entre cajas. Se registra la sede donde se pagó y la sede del contrato, y se muestran en consultas e informes. En un pago mixto solo se entrega la parte en efectivo |
| R-004 | **B, con A disponible**: D14 queda activa para consultas y se puede habilitar para operar si hace falta | Se usa `negocio_solo_consulta` (BR-10), con un cambio reservado a administradores y registrado **Implementada en laboratorio 2026-12-26: WCD-NEG-001** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |
| R-006 | **A**: toda diferencia de caja la aprueba un administrador; también se puede decidir desde la oficina | Sin valor mínimo. El cierre con diferencia queda pendiente de aprobación por un administrador de la sede o general **Implementada en laboratorio 2026-12-26: WCD-REQ-004** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |
| R-007 | **B**: todo descuento en un retiro lo aprueba un administrador | El cajero lo solicita con motivo por Peticiones; el retiro no se guarda con descuento sin aprobación. **Implementada 2026-12-26: WCD-FIN-014** (interruptor `descuento_retiro_aprobado`) |
| R-008 | **A**: se corrigen todos los errores heredados que se encontraron | Cada corrección se registra en `DIFERENCIAS_APROBADAS.md` |
| R-009 | El dueño delega el diseño, con administrador, contabilidad e informe | Diseño elegido: solicitud con motivo, aprobación de un administrador, salida del inventario y constancia, e informe para el contador. El asiento contable queda para la etapa de Mekano **Implementada en laboratorio 2026-12-26: WCD-REQ-005** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |
| R-010 | **A**: la descarga de la base queda solo para el administrador, que puede autorizar a otro usuario y retirarle esa autorización | Permiso por persona, no por perfil, que el administrador puede otorgar y retirar, con registro de cada descarga **Implementada en laboratorio 2026-12-26: WCD-SEC-014 y WCD-SEC-015** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |
| R-005 | Al quitar un artículo antes de guardar, el contrato conserva los demás y el total es la suma de los que quedan (ejemplo del dueño: 400 menos uno de 50 da 350) | En el programa nuevo ya se cumple (WCD-FIX-012 y WCD-FIX-015). Para el programa en uso se prepara el arreglo y se le muestra la prueba; instalarlo requiere su autorización |
| R-012 | **A**: el teléfono de pagos del contrato impreso queda como está | Sin cambios por ahora |
| R-013 | **B**: un contrato necesita aprobación de un administrador desde cierto valor | Se empieza con $5.000.000, el ejemplo de la pregunta, como valor configurable; el dueño puede cambiarlo. **Implementada 2026-12-26 en laboratorio: WCD-FIN-015.** El valor se cambia en Configuración (`contrato_valor_aprueba`; 0 la apaga). Cuenta el total de contratos, mayores y vehículos nuevos; no las compras directas ni el contrato que nace de un abono. Repartir un préstamo en dos contratos no se controla |
| R-014 | **A**: los precontratos sin terminar se ocultan a los 8 días; se pueden volver a ver y eliminar si no se usaron | Nada se borra solo. Eliminar uno no toca ni reserva el consecutivo de los contratos reales. **Implementada 2026-12-26 en laboratorio: WCD-CON-002** (`precontrato_dias_visible`; 0 los muestra siempre) |
| R-015 | Un contrato por el valor sugerido o por menos necesita aprobación de un administrador; por encima el programa solo avisa | Confirmada por el dueño el 2026-12-26 («así es»). Se compara artículo por artículo: peso del oro (o peso total) por el valor por gramo de Contrato de esa sede. Sin peso, sin pureza o sin precio no hay valor sugerido y no se pide nada. **Implementada 2026-12-26 en laboratorio: WCD-FIN-018.** Se apaga en Configuración (`contrato_sugerido_aprueba`). Cuenta contratos y mayores; no vehículos, compras directas ni el contrato que nace de un abono |
| R-016 | Hasta 3 fotos por contrato: todos los artículos, los artículos en la gramera y una adicional. Con una basta | El mínimo sigue en 1 (BR-05); el máximo es 3, y la pantalla guía cada foto. **Implementada 2026-12-26 en laboratorio: WCD-UX-021** |
| R-017 | **A, en análisis**: el faltante del conteo queda pendiente hasta que un administrador lo explique. Hoy la oficina investiga y habla con el administrador | No debe cambiar ni frenar el proceso actual: el pendiente es de seguimiento, no bloquea operaciones ni saca el artículo del inventario hasta aclarar los hechos. **Implementada en laboratorio** (WCD-REQ-008): el proceso de hoy no cambia; la oficina anota y un administrador cierra |
| R-018 | **A**: los artículos se mueven entre sedes con entrega y recibido | Función nueva: mientras está en camino no se puede vender ni aparece disponible en ninguna de las dos sedes. **Implementada en laboratorio** (WCD-REQ-007). R-065, **A** (dueño, 2026-12-26): la sede que vende no le debe nada a la de origen; el dinero queda donde se vende. **Queda apagada por R-076** (WCD-REQ-018) |
| R-019 | **A**: el descuento por días de gracia lo pide el cajero y lo aprueba un administrador, que decide el valor y cuántos días da en cada caso | Confirmada por el dueño el 2026-12-26. El mes se sigue cobrando completo y el descuento va aparte. Los días se cuentan desde el corte en que empezó el último mes que se debe; la aprobación vence al terminarlos. **Implementada 2026-12-26 en laboratorio: WCD-FIN-019.** Se apaga en Configuración (`descuento_dias_gracia`) |
| R-020 | **A**: no se recibe solo una parte del interés del mes | Se conserva como hoy |
| R-021 | **A**: interés y abono a capital se pueden pagar en una sola operación | Una sola confirmación, con las dos partes separadas en el recibo y en la caja. **Implementada 2026-12-26 en laboratorio: WCD-FIN-017** |
| R-022 | **B**: abono mínimo y capital mínimo, configurables | Se empieza con $10.000 en cada uno y se cambian desde el programa. **Implementada 2026-12-26 en laboratorio: WCD-FIN-016** (`abono_capital_minimo` y `abono_capital_restante_min`; 0 = sin mínimo) |
| R-023 | **A**: en otra sede solo se pagan prórrogas | Retroventas, abonos y separados siguen en su propia sede. Ya funcionaba así |
| R-024 | **A**: aviso a los administradores a los 2 días, aviso a la sede cada vez que abra el programa mientras tenga dinero por entregar, y día fijo opcional para el mensajero (15, 20) | **Implementada 2026-12-26 en laboratorio: WCD-NOT-003.** Los días de aviso y los días fijos se cambian en Configuración |
| R-025 | **A**: si llega más dinero del enviado se recibe lo exacto y se devuelve el resto | La base ya lo exigía; la pantalla ahora lo dice antes de confirmar |
| R-026 | **A**: una prórroga no se entrega por partes | Ya funcionaba así |
| R-027 | **A**: no se compensan deudas cruzadas, cada valor se entrega aparte | Ya funcionaba así |
| R-057 | El límite hacia atrás es de 3 días; solo el administrador puede ampliarlo, desde la interfaz, para una situación concreta (por ejemplo, una semana sin sistema) | Ampliación por persona o sede, con motivo, fecha de fin y registro. No hace falta tocar la base **Implementada en laboratorio 2026-12-26: WCD-REQ-006** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |
| Precios de venta (2026-12-26) | El valor de venta del almacén se cambia normalmente para todas las sedes a la vez | Precios Almacén viene con todas las sedes marcadas y se pueden quitar. **Implementada en laboratorio: WCD-REQ-010** (`docs/modulos/3-precios-almacen.md`) |
| Administradores (2026-12-26) | Solo la cuenta de administrador actual es administradora. Contabilidad y consulta conservan el privilegio de ver todas las sedes, pero no son administradores | Ver todas las sedes no depende de `usuario_admin`, así que no pierden nada. Antes de producción se revisa que solo esa cuenta lo tenga. Las bajas y las diferencias de caja del propio administrador las aprueba él mismo, con motivo y registro (dueño, 2026-12-26). **Implementada en laboratorio: WCD-REQ-009** (`docs/modulos/7-reglas-caja-bajas-permisos.md`) |

## Preguntas abiertas (necesitan al dueño o el código original)

| Id | Pregunta | Por qué importa | Cómo se responde |
|---|---|---|---|
| Q-01 (parcial: CUR-03) | Cuando un cliente paga más que los intereses pendientes, ¿cómo se distribuye el pago? ¿Primero intereses y el resto a capital? | Fase 5. El ejemplo del plan (500.000 / 50.000 / 150.000) es explícitamente sintético | Leer `fn_retiro_*`, `fn_prorroga_nueva` y `C_RetroventaCompras` (B-02) y confirmarlo con el dueño |
| Q-02 | ¿Un abono a capital cambia los intereses futuros? ¿Cómo se calcula el interés del periodo siguiente? | Fase 5 | Idem |
| Q-03 (parcial: CUR-04, falta decidir el modelo nuevo) | ¿Hoy se reciben pagos de intereses de un contrato de otra compraventa? ¿En qué caja queda el dinero y cómo se liquida entre negocios? | Fase 6, prioridad máxima del plan | Conversación histórica (B-01) + código CI (B-02) + dueño |
| Q-04 (hoy hay duplicados: FINDINGS §3) | ¿El negocio exige numeración sin saltos en algún consecutivo (contratos, facturas)? | Fase 9: una secuencia no garantiza ausencia de saltos | Dueño + auditoría de `dipei` |
| Q-05 | Fórmula de caja esperada y arqueo que usa hoy el cierre | Fase 7 | `M_CierreCaja`, `C_CierreCaja` (B-02) |
| Q-06 | H-01: ¿qué debe mostrar "Acumulado propio"? | Cambia cifras visibles | Dueño, por empresa |
| Q-07 | ¿Zona horaria de negocio America/Bogota en todas las sedes? | Fase 21 y cierres de caja | Dueño |

## Remates: reglas de dirección (28 de diciembre de 2026)

Dadas por Alejandra. Aplican solo en el Centro de Remates (WCD-REQ-011); las pantallas de siempre conservan sus cinco meses y su corte del día 17.

| Id | Regla |
|---|---|
| REM-01 | Se remata bajo demanda, sin calendario obligatorio. Nada se remata solo. |
| REM-02 | Candidato a los cuatro meses de calendario. Cinco es referencia, no límite. Más de cinco es caso especial. |
| REM-03 | Los aplazamientos los decide la gerencia. La cajera los registra. |
| REM-04 | El contrato se remata completo. Los artículos se compran después, de a uno o juntos. |
| REM-05 | Aplazar no cambia capital, intereses, vencimiento, caja ni inventario. |
| 066 | **Respondida (29-dic-2026, dirección), opción A**: renovar y retirar contratos de mayores (3) y vehículos (4) exige el permiso de ese tipo: 10 y 11 para renovar, 14 y 15 para retirar. El 9 y el 13 solo sirven para contratos normales (WCD-SEC-018). |
| 072 | **Respondida (28-dic-2026, dirección)**: renovar no reinicia los meses. Pagar al menos un mes saca el contrato de remate en la misma operación. Meses pendientes = debidos menos pagados; meses hábiles = pendientes. El capital no cambia. Hecho en WCD-REQ-012; detalle en `REGLAS_COMERCIALES_CONTRATOS_RENOVACIONES_REMATES.md`. |
| 073 | **Respondida (29-dic-2026, dirección), opción B**: los meses hábiles bajan uno por mes y el contrato vuelve a consideración cuando se acaban y además debe cuatro meses. Debía cinco y paga uno el 10 de junio: 10 de octubre (WCD-REQ-014). |
| 074 | **Respondida (29-dic-2026, dirección), opción A**: el administrador compra los artículos rematados. Tiene un permiso propio (170) que no abre «Compras Vencidas Almacén»; quien tiene el 35 sigue igual (WCD-REQ-015). |
| 075 | **Respondida (29-dic-2026, dirección)**: el plazo termina en el día de referencia del contrato, no en el del pago (WCD-REQ-016). |
| 076 | **Respondida (30-dic-2026, dirección), opción A**: cada sede vende solo lo que ella misma compró o se le venció, como en el programa original. El traslado de artículos (R-018) queda apagado y el archivo plano no cambia. Encenderlo exige una decisión nueva con el contador (WCD-REQ-018). |
