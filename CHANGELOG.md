# Historial de cambios

Formato: versiones semánticas cuando haya entregas; cada línea cita su id de trazabilidad (`WCD-*`) y su commit. Detalle en `docs/enterprise/STATE.md`.

## [Sin publicar]

### Restauración y pruebas

* WCD-OPS-012 · Al restaurar un respaldo en otro servidor de PostgreSQL, parte de las operaciones se rechazaba con «evento_pkey», porque la auditoría numera con el contador de transacciones, que allí empieza de cero. `database/sql/tras_restaurar.sql` lo adelanta y actualiza las estadísticas. Paso obligatorio en `PLAN-DESPLIEGUE-REVERSION.md` §3.1.
* WCD-FIX-054 · Si un contrato se guardaba pero la respuesta no llegaba (corte de red), volver con «Atrás» y guardar otra vez creaba un segundo contrato con otra salida de caja. Ahora se reconoce como el mismo formulario y avisa que ya se había enviado. Lo que el programa rechazó sin guardar sí se puede corregir y enviar otra vez. En los dos diseños.
* WCD-DOC-020 · El manual de Renovaciones dice qué hacer si se va el internet al guardar o si el contrato cambió en otro equipo.
* WCD-QA-031 · `centro_remates.cjs` se puede repetir: cancela el lote que dejó una corrida interrumpida y prepara sus propios candidatos. `burbuja_ai.cjs` y `revision_visual.cjs` esperan a que la pantalla termine de cambiar en un equipo lento.
* WCD-FIX-059 · La burbuja de Diamantes AI se quedaba a medio camino al arrastrarla si tenía un enlace debajo. Ya llega hasta donde se suelta.
* WCD-FIX-058 · Informe de Caja › Recibidos y › Retroventas: un contrato anulado o para venta, o un retiro por baja, dejaba su fila sin la celda del estado, y la tabla entera quedaba sin buscador, Excel ni PDF. Ahora cada fila dice su estado. Sin cambios de base ni de totales. El programa anterior tiene el mismo error.
* WCD-FIX-057 · Anular una venta desactivaba también la caja de cualquier otra operación que tuviera el mismo número interno, aunque fuera una renovación de 2019 de otra sucursal; si esa sucursal está cerrada, la venta no se podía anular. Ahora solo desactiva la caja de la venta. **Aplicar `database/sql/2026-12_anular_venta_caja.sql`** (sirve para los dos programas; reversión en `reversion/`). No corrige anulaciones anteriores.
* WCD-FIX-056 · En el diseño de siempre, si una renovación se guardaba pero la respuesta no llegaba, volver con «Atrás» y guardar otra vez cobraba un segundo mes; lo mismo si dos cajeros renovaban el mismo contrato a la vez. Ahora esa pantalla envía el vencimiento que se vio al agregar el contrato, como ya hacía el diseño nuevo, y el servidor avisa sin cobrar.
* WCD-FIX-055 · Con una conexión lenta, al salir del grupo o del subgrupo antes de que llegaran sus listas los pesos quedaban bloqueados: un artículo de oro se podía guardar sin peso y sin pedir la aprobación del valor sugerido (R-015). Ahora los pesos siguen siendo obligatorios.
* WCD-QA-030 · Prueba nueva `ingreso.cjs`: inicio de sesión en el navegador con claves malas, bloqueo y desbloqueo, sesión vencida, dos pestañas y dos sucursales a la vez.
* WCD-QA-027 · Las pruebas de navegador esperan la pantalla en vez de un tiempo fijo, leen bien los acentos, los finales de línea y los PDF en Windows, y dan más detalle cuando algo falla. Ninguna comprobación se quitó.
* WCD-PERF-006 · El informe de inventario detallado leía todas las compras de todas las sucursales para mostrar las de un día. Con un índice nuevo lee 25 páginas en vez de 10.080, con el mismo resultado. **Aplicar `database/sql/2026-12_inventario_indice.sql`** con las cajas cerradas (tiene reversión). Sirve igual para los dos programas.
* WCD-PERF-005 · Anular un contrato o una compra directa leía completas las tablas de compras, renovaciones y caja. En la copia de laboratorio pasa de 5 segundos a menos de una décima, con el mismo resultado. **Aplicar `database/sql/2026-12_anular_compra_indice.sql`** (tiene reversión). Sirve igual para los dos programas.
* WCD-QA-028 · Pruebas de medios de pago y de los flujos del mostrador (aporte de Codex, adaptadas a `main`). `integridad_concurrencia.php` solo borra los contratos que crea; antes borraba desde el 990500 en adelante.
* WCD-QA-029 · Prueba nueva `respuesta_perdida.cjs`: el servidor guarda y la respuesta no llega, y dos cajeros guardan lo mismo a la vez. Las pruebas de Remates en navegador corren también en Windows.

### Documentación

* WCD-DOC-018 · Instalación en sucursales, lista para las pruebas físicas (cámara, impresora, Windows y personas) y manuales al día con los plazos de remate y los permisos por tipo de contrato: `docs/enterprise/INSTALACION-SUCURSALES.md` y `LISTA-PRUEBAS-FISICAS.md`.
* WCD-QA-007 · Procedimiento para probar el programa original y el nuevo lado a lado, con operaciones reales en copias de prueba: `docs/enterprise/LADO-A-LADO.md` y `tests/Comparacion`.
* WCD-DOC-017 · Respuestas del dueño: la sede que vende un artículo trasladado no le debe nada a la de origen, y solo hay una cuenta administradora. Contabilidad y consulta siguen viendo todas las sedes.
* WCD-DOC-016 · Tercera tanda de respuestas del dueño en las reglas de negocio: valor sugerido, fotos, faltantes, traslado de artículos, intereses y abonos.
* WCD-DOC-015 · Segunda tanda de respuestas del dueño en las reglas de negocio: artículos quitados, aprobación por valor, precontratos y días hacia atrás.
* WCD-DOC-014 · Respuestas del dueño del 26 de diciembre registradas en las reglas de negocio (adelantos, dinero entre sedes, caja, descuentos, bajas y descarga de respaldos). Todavía no cambian el programa.

### Reglas del dueño

* WCD-UX-044 · Precios del oro: el dólar del día lleva punto de mil al escribirlo y al volver a abrir la pantalla (4.000). Los centavos siguen con coma.
* WCD-UX-043 · Barra superior: el buscador y los botones ya no quedan pegados al borde del recuadro; hay el mismo aire arriba y abajo, también en celular.
* WCD-UX-042 · El interruptor «M» lleva la letra primero y la casilla a su derecha, con el mismo recuadro discreto de la fecha de trabajo. Solo la casilla cambia al marcarla.
* WCD-FIX-053 · Un abono a capital ya no cambia los informes de fechas anteriores. El contrato conserva su número y su fecha, y Gerencia, Indicadores, el tablero, los avisos, Recibidos, el Inventario a una fecha pasada, la ficha del cliente y el contrato impreso muestran el capital que había ese día. Lo recibido por abonos entra en «recuperado», y anular el abono deja todo como estaba. No cambia la base.
* WCD-UX-040 · Interruptor «M» en la barra superior: apagado se ve solo lo menor; encendido, también lo mayor. Da los mismos permisos que ya daba entrar con el usuario en MAYÚSCULAS, sin volver a ingresar. Solo diseño nuevo.
* WCD-UX-039 · Los gramos salen entre paréntesis junto a la descripción del artículo, en la consulta del contrato y en el resumen de la renovación.
* WCD-UX-041 · La franja de precios del oro dice la fecha de la última actualización; la hora sale al detener el puntero. Solo diseño nuevo.
* WCD-DOC-019 · El contrato y los tiquetes de renovación y de abono dicen desde qué día se cuentan los meses, que ese mismo día el mes ya se cobra y que desde el siguiente empieza otro. Después de un abono, el contrato impreso muestra el valor original, el abono y el capital que queda. La regla de cobro no cambia (publicar con Proyectodiamantes; no cambia la base).
* WCD-REQ-019 · Libro de remate mayores: compra, fecha, contrato, descripción con gramos, valor de compra y de venta, por fechas o por número, en pantalla y en PDF con firmas. Sale de las compras que ya se guardan en «Compras Vencidas Almacén Mayores», también las anteriores. No cambia la base.
* WCD-UX-038 · Diamantes AI sale de la barra superior y pasa a ser una burbuja en forma de diamante. Se arrastra, recuerda su lugar y se pone traslúcida cuando queda sobre textos, botones o campos; el clic sobre un botón tapado llega al botón. Solo diseño nuevo.
* WCD-FIX-052 · «Historial Abonos» de la consulta de contratos muestra cada abono a capital con su fecha, su valor, el capital antes y después, y si fue anulado. Solo leía la forma anterior de abonar, que creaba otro contrato, y el abono salía en 0 y sin fecha. Los contratos que nacieron de un abono se siguen viendo; si no hay abonos, lo dice. El botón de información ya no se monta sobre el título (publicar con Proyectodiamantes; no cambia la base).
* WCD-UX-037 · Los informes, terminados al detalle: las fechas en día/mes/año, las cifras alineadas a la derecha, los totales en su propia franja, el número de registros sin contar los totales, un aviso claro cuando no hay datos y sin el título repetido. El PDF e Imprimir salen en hoja carta con el mismo encabezado centrado; el PDF del inventario ya no se corta a la derecha. El Excel se descarga con el nombre del informe. Solo diseño nuevo.
* WCD-FIX-050 · «Acumulado por Fechas» ya no repite la retroventa cuando el mismo día hubo un abono a capital: la fila salía dos veces y el total de ingresos la sumaba doble. En Recibidos, el número de contrato ya no se lee como dinero (1.002). Venía del programa original; se corrige en los dos (publicar con Proyectodiamantes; no cambia la base).
* WCD-FIX-051 · En una demostración con `WOLFCORE_INTERFAZ_INICIAL=nueva` el programa abre siempre con el diseño nuevo, aunque el navegador tuviera guardado el otro. Para comparar, `/interfaz_actual` muestra el de siempre hasta cerrar el navegador y `/interfaz_nueva` regresa.
* WCD-QA-026 · Revisión automática del aspecto de los informes: `tests/Interfaz/informes_pulidos.cjs`.
* WCD-UX-036 · Orden en todo el programa, pantalla por pantalla. En los informes, el nombre de la compraventa y sus datos van centrados como un membrete, y debajo quedan, en su propio renglón, los botones de Excel, PDF e Imprimir a la izquierda y el buscador a la derecha. Las demás tablas siguen el mismo orden. Las etiquetas quedan sobre su campo, los campos parejos, las opciones como fichas y los recuadros a todo el ancho; en el celular y en pantallas grandes no quedan botones cortados ni fichas sueltas. Solo diseño nuevo.
* WCD-FIX-048 · El Inventario Global ya muestra los botones de exportar y el buscador. A la fila del total le faltaba una celda y la tabla no terminaba de armarse. Los valores no cambian.
* WCD-FIX-049 · Se puede vender, separar, abonar y consultar una compra directa con número menor de 100. En una sucursal que empieza de cero el programa creaba la compra 1, 2, 3… y después respondía «Número muy corto» (publicar con Proyectodiamantes).
* WCD-OPS-011 · Demostración desde cero: una base sin operaciones ni clientes, con los negocios, avaluadores ficticios y cuatro contratos para renovar, abonar, cobrar en otra sucursal y rematar (`wolfcore:demostracion --desde-cero`, `docs/enterprise/DEMOSTRACION.md` §7).
* WCD-QA-025 · Recorrido completo sobre esa base: `tests/Interfaz/recorrido_desde_cero.cjs`.
* WCD-REQ-018 · Regla 076: cada sede vende solo lo que ella misma compró, como en el programa original. El traslado de artículos queda apagado desde la instalación; el archivo plano y los faltantes del conteo no cambian.
* WCD-FIX-045 · Exportar otra vez el plano NIIF de un mes ya enviado, después de un abono a capital, da las mismas causaciones que la primera vez. Antes las calculaba con el capital ya rebajado y el archivo no coincidía con el entregado al contador (publicar con Proyectodiamantes; no cambia la base).
* WCD-UX-035 · Un solo aspecto en Contratos, Renovaciones, Dinero entre sucursales y Remates: los mismos recuadros, botones, títulos con su explicación, etiquetas, pasos y barra de acciones, en claro, en oscuro y en el celular. En Remates, los botones llevan icono, el tiempo sin pagar se lee en dos renglones y la configuración queda en columnas parejas. Los abonos a capital se ven en tabla desde 1340 px. «Buscar contrato» queda en el mismo renglón que el campo, el número de avisos deja ver la campana, la fecha de trabajo se lee día/mes/año y el foco del teclado es igual en todas partes. Solo diseño nuevo.
* WCD-UX-035 · En una copia de demostración se puede pedir que el programa abra con el diseño nuevo (`WOLFCORE_INTERFAZ_INICIAL=nueva`); sin eso abre como siempre. «Volver y corregir» se lee en oscuro y el aviso «Renovación registrada» se quita al cambiar de sucursal.
* WCD-FIX-047 · Renovación ya no muestra un número de factura que podía ser de una resolución anterior: dice «se asigna al guardar». El número que se guarda e imprime no cambia. Solo diseño nuevo.
* WCD-FIX-046 · Un saldo negativo del tablero se lee «-$508.257» y no «$-508.257».
* WCD-UX-034 · En tableta y en ventanas angostas, las opciones, fechas y botones de los informes, Gerencia e Información del Punto ya no se cortan ni se enciman: bajan a otra fila. El buscador de las tablas cabe en el celular con la letra más grande. Solo diseño nuevo.
* WCD-QA-024 · Prueba del archivo plano con abonos y prórrogas entre sedes, `tests/Financiero/planos_abono_y_sedes.php`. Los recorridos visuales ya no se salen del diseño nuevo ni toman por ilegible un color mezclado.
* WCD-QA-023 · Las pruebas de operaciones simultáneas esperan a que todos los procesos estén listos, así no fallan en un equipo lento (`sedes_concurrencia.php` e `integridad_concurrencia.php`). El programa no cambia.
* WCD-FIX-044 · El programa actual toma las fotos de los vencidos de su propio contrato, igual que WCD-FIX-042 (publicar con Proyectodiamantes).
* WCD-UX-033 · Revisión visual final: con letra extragrande, las tablas de Remates pasan a fichas, las palabras del menú caben enteras y la barra de confirmar no tapa el celular; las listas desplegables muestran completo el texto elegido, en varios renglones si hace falta («Primero Seleccione el Grupo», el nombre de la sucursal); «Buscar en el menú» se lee entero y el porcentaje no se separa de su número. La prueba visual revisa ahora también las listas y las seis pantallas de Remates (publicar con Proyectodiamantes).
* WCD-SEC-018 · Para renovar o retirar un contrato de mayores o de vehículos hace falta el permiso de ese tipo, en la pantalla, en los botones y al guardar. El permiso de contratos normales ya no alcanza. Un abono a capital lo registra quien puede retirar o renovar ese tipo. Publicar con Proyectodiamantes; no cambia la base.
* WCD-REQ-014 · Queda firme cómo vuelve un contrato a remate después de pagar: los meses hábiles bajan uno por mes. Quien debía cinco y paga uno el 10 de junio puede volver el 10 de octubre.
* WCD-REQ-015 · El administrador puede comprar los artículos rematados desde el Centro de Remates. Es un permiso propio (170): no abre «Compras Vencidas Almacén», y quien ya compraba sigue igual. La cajera solo consulta (repetir `2026-12_centro_remates.sql`).
* WCD-REQ-016 · El plazo termina en el día de referencia del contrato, aunque se pague otro día: contrato del 28 que paga el 10 de junio, 28 de octubre (mismo archivo SQL).
* WCD-UX-032 · Los avisos de error se quedan en pantalla hasta que la persona los cierra y los demás duran lo que tarda en leerse el texto. La letra y el botón de cerrar son más grandes, en los dos diseños (publicar con Proyectodiamantes).
* WCD-FIX-043 · Al abrir la compra de vencidos o de almacén, la acción que ajusta el peso según el grupo a veces se perdía si la página no había terminado de cargar. Ahora espera (cambio en Proyectodiamantes, en los dos diseños).
* WCD-SEC-017 · `egulias/email-validator` actualizado por dos avisos de seguridad publicados el 28 de diciembre. Una prueba recorre todas las direcciones del programa: ninguna abre sin sesión ni sin su permiso, y falla si alguien agrega una sin protegerla.
* WCD-QA-020 · Operaciones al azar sobre doce contratos (renovar, abonar, anular) comparadas con un cálculo hecho aparte: `tests/Financiero/secuencias_renovacion.php`.
* WCD-QA-021 · Pagos, entregas y recepciones simultáneas entre sucursales: `tests/Financiero/sedes_concurrencia.php`.
* WCD-QA-022 · Ventanas con importes de varios millones y nombres largos en doce tamaños y zoom, contratos de 45 artículos y fotos que no se cruzan. `integridad_concurrencia.php` crea su propio cliente y avaluador.
* WCD-FIX-042 · La compra para el almacén de algunos contratos vencidos se rechazaba con «No se pudo guardar la compra»: pasaba cuando el número del contrato no existía como identificador interno (en la copia, 43 contratos de mayores vigentes). Además, las fotos que hereda la compra ya no pueden ser las de otro contrato (repetir `2026-12_centro_remates.sql`).
* WCD-REQ-013 · Remates, orden del 29 de diciembre: motivos «Visita programada», «Renovación reciente» y «Acuerdo con el cliente», y fecha de revisión en todos. El Centro permite cambiar de sucursal y muestra los contratos de mayores y vehículos vencidos; **Retirar** abre su pantalla con el contrato ya escrito. En los dos diseños.
* WCD-QA-019 · Prueba de navegador de esa orden, `tests/Interfaz/remate_mayores.cjs`, y cinco tamaños de pantalla más en `centro_remates.cjs`.
* WCD-FIX-040 · Ya no se puede anular un remate si alguno de sus artículos ya se compró para el almacén. Antes el contrato volvía a estar vigente sin su prenda. El aviso dice qué compra hay que anular primero (repetir `2026-12_centro_remates.sql`).
* WCD-UX-031 · En Remates las tablas caben desde 1280 de ancho y por debajo pasan a fichas; ningún número ni palabra se parte en dos renglones. Al buscar un número y pulsar Enter manda el número exacto. Un contrato sin vencer dice «Vigente» y no «Al día». En los dos diseños.
* WCD-QA-018 · Prueba de navegador de la orden del 28 de diciembre para Remates, en los dos diseños: `tests/Interfaz/cierre_remates.cjs`.
* WCD-FIX-037 · Si falla el disco o el permiso de la carpeta de fotos, el contrato que ya se guardó se imprime igual y la pantalla avisa que solo faltan las fotos. Antes salía una página de error y parecía que no se había guardado.
* WCD-FIX-038 · Modificar compras y Corregir datos son todo o nada: si se rechazan, tampoco cambian el cliente, el avaluador ni la observación. Antes esos datos quedaban cambiados, sin registro en el segundo caso (publicar con Proyectodiamantes).
* WCD-FIX-039 · La cámara no se abre dos veces, se apaga si el permiso llega después de cancelar y al salir de la página. En los dos diseños y en las dos aplicaciones (caso de Codex; publicar con Proyectodiamantes).
* WCD-FIX-041 · Renovaciones quita la cuenta anterior al cambiar sucursal, fecha, meses o contratos, y solo la vuelve a mostrar con la lista completa. El asistente tampoco deja pulsar los meses de otra fecha. Las fechas de remate se presentan como estimadas (en parte de Codex).
* WCD-QA-017 · Pruebas de la orden del 29 de diciembre: cinco artículos con foto, contrato del día 31 con abono y cambio de fecha. `e2e_operaciones.php` crea sus propios datos y dice qué archivo SQL le falta a la base.
* WCD-UX-029 · El nombre largo de un cliente que no cabe en su campo, en celular con letra grande, se lee completo debajo (cambio en Proyectodiamantes).
* WCD-QA-016 · Una prueba de seguridad fallaba sin motivo si la instancia estaba configurada con la depuración encendida. El programa no cambia.
* WCD-UX-028 · Si la cámara no abre, la pantalla dice por qué (sin permiso, no hay, ocupada o el navegador no la ofrece) y deja seguir. En los dos diseños.
* WCD-UX-026 · Al renovar, antes de cobrar se ve cuántos meses debía el contrato, cuántos paga, cuántos quedan y si sale de remate. Lo repiten el aviso, el comprobante y la consulta del contrato, que además guarda las entradas y salidas de remate. En los dos diseños (requiere repetir `2026-12_centro_remates.sql`).
* WCD-UX-026, WCD-QA-015 · Los botones de meses de Renovaciones no se cortan en pantallas angostas (tomado de la entrega de Codex). Una prueba más comprueba que «Proceso de Remate», en la pantalla anterior de vencidos, no vuelve a incluir a quien acaba de pagar.
* WCD-REQ-012 · Renovar al menos un mes saca el contrato de remate en la misma operación. Queda debiendo lo que falta, con ese mismo número de meses hábiles, y no vuelve a entrar mientras los tenga (repetir `2026-12_centro_remates.sql`). Falta confirmar cómo bajan los hábiles (pregunta 073).
* WCD-FIX-036 · Confirmar un remate fallaba por permisos si `rol_aplicacion.sql` se había corrido antes que otras migraciones de diciembre. Ahora `2026-12_centro_remates.sql` da a sus funciones el acceso que necesitan (repetirlo). El orden de los archivos SQL quedó en el plan de despliegue.
* WCD-FIX-035 · Quien debía cinco meses y pagaba uno volvía a la lista de remate. Al anular ese pago el contrato no regresaba al remate abierto, y se podía anular la renovación de un contrato ya retirado.
* WCD-REQ-011 · Centro de Remates: revisar, aplazar y confirmar en una sola pantalla. Candidatos a los cuatro meses, 16 motivos, autorización de la gerencia, contrato completo y compra posterior de los artículos (requiere `2026-12_centro_remates.sql`). Las pantallas de siempre no cambian.
* WCD-UX-025 · En el Centro de Remates se marca un contrato escribiendo su número y Enter, y al aplazar hay fechas rápidas para hoy y hasta los cinco meses.
* WCD-FIX-034 · Un contrato rematado cuyo retiro se anuló se puede volver a rematar: antes la base rechazaba el remate completo. Si su artículo ya se compró, lo dice y no cambia nada (repetir `2026-12_centro_remates.sql`).
* WCD-FIX-032 · En Retirar Vencidos la fecha del aplazamiento se guarda bien aunque llegue con otro formato (reportado por Codex).
* WCD-QA-012, WCD-PERF-004 · Los 65 casos de la orden de remates, el recorrido de un contrato en navegador y la medición del proceso de siempre contra el nuevo.
* WCD-NEG-001 · Una sede en solo consulta la puede habilitar para operar un administrador, con motivo, y devolverla a consulta. Queda el historial de quién y cuándo.
* WCD-REQ-010 · Precios Almacén cambia el precio de venta en una, varias o todas las sedes a la vez, y se deshace en todas. También filtra por rango de peso, deja quitar artículos sueltos antes de aplicar y avisa de las compras que traen artículos de otra categoría.
* WCD-REQ-009 · El administrador puede aprobar su propia diferencia de caja o baja si escribe el motivo; queda anotado que la aprobó quien la pidió. Hay que repetir `2026-12_reglas_caja_bajas_permisos.sql`.
* WCD-REQ-004 · Todo cierre de caja con diferencia queda pendiente hasta que lo aprueba un administrador, de la sede o de la oficina. Si lo rechaza, el cierre se reabre (requiere actualizar también Proyectodiamantes).
* WCD-REQ-005 · Dar de baja un artículo es una solicitud con motivo: sale del inventario cuando un administrador la aprueba, con constancia. Informe de bajas para el contador, con Excel (requiere actualizar también Proyectodiamantes).
* WCD-SEC-014, WCD-SEC-015 · Las copias de la base las descargan los administradores. Ellos le dan el permiso a otra persona y se lo quitan desde Copias de Seguridad, con motivo. Queda registro de cada descarga y cada intento. Ya no hay que nombrar a nadie en la base (requiere actualizar también Proyectodiamantes).
* WCD-REQ-006 · Nadie registra ni anula con más de 3 días hacia atrás. Un administrador amplía el plazo desde Opciones › Días hacia Atrás, para una sede, una persona o todas, con motivo y fecha de fin; antes había que tocar la base (requiere actualizar también Proyectodiamantes y correr `2026-12_dias_atras.sql`).
* WCD-REQ-007 · Traslado de artículos entre sedes con entrega y recibido. En camino no se venden en ninguna sede; al recibirlos los vende o separa la sede que los tiene. Comprobante para firmar, novedades e historial (requiere `2026-12_inventario_traslados_faltantes.sql` y actualizar también Proyectodiamantes).
* WCD-REQ-008 · Lo que no aparece en el último conteo queda por explicar. La oficina anota lo que averigua y un administrador escribe la explicación. No bloquea ni saca el artículo del inventario. Recordatorio de contar, configurable.
* WCD-FIX-026 · Al consultar una compra directa para vender, separar o abonar ya no queda cargado el artículo de la consulta anterior, y el recuadro de medio de pago abre siempre (requiere actualizar también Proyectodiamantes).
* WCD-QA-008 · Prueba de navegador del traslado y de los faltantes.
* WCD-QA-006 · Prueba de navegador de esas cuatro reglas.

### Contratos

* WCD-SEC-016 · Contratos y Renovaciones comprueban en el servidor y en la base lo que antes dependía de la pantalla: sucursal, estado, tipo de contrato y su permiso, capital, meses, fecha y número. Una foto guardada no se reemplaza. Las operaciones de dinero solo se aceptan una vez por formulario (requiere `2026-12_controles_contratos.sql` y actualizar también Proyectodiamantes).
* WCD-FIX-031 · Al recuperar una lista de renovaciones se vuelve a comprobar cada contrato, y la pantalla no falla si el cliente viene vacío (requiere actualizar también Proyectodiamantes).
* WCD-FIX-033 · Dos personas que suben fotos del mismo contrato a la vez ya no se tapan la foto. El retiro de varios vencidos guarda todos o ninguno. El registro de errores también omite los datos del cliente si la base responde en español (requiere actualizar también Proyectodiamantes).
* WCD-QA-013 · Manuales de Contratos y de Renovaciones. Prueba nueva con un artículo de cada categoría en un mismo contrato. La prueba de días de gracia espera a que el dato quede guardado y el recorrido del cliente entrega el contrato con el que sigue la prueba de Remates.
* WCD-UX-024 · Contratos, Renovaciones, Retroventa y Consulta se leen completos desde celulares pequeños hasta monitores grandes, y con zoom del navegador hasta 200 %.
* WCD-PERF-003 · Consultar un contrato y abrir la pantalla de Contratos hacen menos trabajo en la base. Los archivos del diseño se descargan comprimidos.
* WCD-QA-011 · Pruebas nuevas: la vida completa de un contrato desde el precontrato hasta la lista de remate, los intereses con cada tasa del 4 al 10 %, y el día de corte a 12, 24 y 36 meses.
* WCD-FIX-028 · Precontratos: el doble clic ya no guarda dos ni repite el cliente; al abrir uno, el contrato queda a nombre de su dueño aunque hubiera otro cliente escrito; 1.200.000 con puntos ya no se guarda como 1; y en el diseño nuevo se puede guardar el de un cliente ya registrado, que estaba bloqueado (requiere actualizar también Proyectodiamantes).
* WCD-FIX-029 · Una renovación del diseño nuevo no se cobra si la pantalla perdió el vencimiento de alguno de los contratos: pide buscarlo de nuevo.
* WCD-FIX-030 · Cinco migraciones de diciembre se detenían en bases cuyas funciones se crearon desde Windows. Ya se aplican, y el preparador de la comparación las corre en el orden correcto.
* WCD-UX-023 · Comprobante, factura e historial de renovaciones caben en los 72 mm útiles del papel de 80 mm, con las fechas completas en día/mes/año (requiere actualizar también Proyectodiamantes).
* WCD-QA-010 · Los 30 casos cruzados corren también en el diseño de siempre. Pruebas nuevas de precontratos y de tiquetes. Las pruebas de dinero terminan en error si algo las detiene; antes parecían aprobadas.
* WCD-FIN-018 · Un artículo recibido por su valor sugerido o por menos necesita la aprobación de un administrador; por encima, la pantalla solo avisa. Usa la misma solicitud de los contratos de valor alto. Se apaga en Configuración (requiere `2026-12_contrato_valor_sugerido.sql`).
* WCD-UX-022 · Contratos, Renovaciones y Retroventa: los nombres de los campos tienen la misma letra grande que los datos. Los pesos conservan las palabras del programa anterior. Renovaciones muestra meses transcurridos, renovaciones pagadas y por pagar, y resalta la opción que deja el contrato al día.
* WCD-FIN-017 · El cliente paga los meses que debe y abona a capital en una sola operación. El cajero escribe cuánto dinero trae y la pantalla lo reparte: primero los intereses y el resto a capital. Antes había que renovar primero.
* WCD-FIN-016 · Abono mínimo y capital mínimo que debe quedar, $10.000 cada uno para empezar. Se cambian en Configuración; con 0 no hay mínimo.
* WCD-UX-021 · Las fotos del contrato van en tres recuadros que dicen qué debe salir en cada una: todos los artículos, en la gramera y otra opcional. Con una basta.
* WCD-FIN-015 · Un contrato desde $5.000.000 necesita la aprobación de un administrador. El cajero la pide desde el mismo formulario, que queda guardado como precontrato, y lo termina cuando la aprueban. El valor se cambia en Configuración.
* WCD-CON-002 · Lista de precontratos con cliente, artículos, total y estado. Los de 8 días o más se ocultan, se pueden volver a ver y se eliminan sin tocar el consecutivo.

### Interfaz

* WCD-FIX-025 · Al consultar un contrato ya retirado, «Meses» muestra los de ese contrato hasta su retiro. Antes salían los de otro o 0 (requiere actualizar también Proyectodiamantes).
* WCD-FIN-019 · Descuento por días de gracia: el cajero lo pide al renovar o retirar, un administrador lo aprueba y dice cuántos días da. Vence al terminar esos días y sirve una sola vez. Sale en la confirmación y en el recibo (requiere volver a aplicar `2026-12_descuento_retiro.sql` y aplicar `2026-12_descuento_dias_gracia.sql`).
* WCD-FIX-027 · Un descuento de algo pagado por banco ya no se resta del efectivo de la caja.
* WCD-FIN-013 · El cliente puede pagar hasta 3 meses por adelantado. La pantalla avisa antes de agregar y antes de confirmar que ese dinero no se devuelve, y el recibo lo dice (requiere `database/sql/2026-12_renovacion_adelantada.sql` y actualizar también Proyectodiamantes).
* WCD-FIN-014 · Todo descuento en un retiro lo aprueba un administrador. El cajero lo pide con su motivo desde Retroventa, le llega aprobado a la pantalla y la base no guarda el retiro sin esa aprobación (requiere `database/sql/2026-12_peticiones.sql`, `2026-12_reglas_caja_bajas_permisos.sql` y `2026-12_descuento_retiro.sql`, en ese orden).
* WCD-FIX-023 · El tiquete de una venta hecha en el programa anterior muestra su propio medio de pago. Antes salía el de otra venta o ninguno, y a veces aparecía uno ajeno en tiquetes de renovación o retiro. La base no cambia (requiere actualizar también Proyectodiamantes).
* WCD-FIN-011 · Una prórroga de otra sucursal pagada por banco ya no queda como dinero por entregar: la cuenta es la misma para todas. En un pago mixto se debe solo el efectivo. Dónde se pagó y de qué sucursal es el contrato se ve en «Pagadas por banco», en el historial del contrato y en los informes de caja (requiere correr otra vez `2026-12_prorrogas_entre_sedes.sql`).
* WCD-FIN-012 · Si falta dinero en una entrega entre sucursales, un administrador puede cerrar la diferencia con quién responde y el motivo. No le cobra a nadie ni mueve dinero.
* WCD-NOT-003 · El dinero de otra sucursal tiene plazo de entrega: a los 2 días avisa a los administradores y, si se quiere, hay días fijos del mes para el mensajero. Mientras esté atrasado, la ventana sale cada vez que se abre el Panel. Los días se cambian en Configuración (requiere volver a aplicar `2026-12_prorrogas_entre_sedes.sql`).
* WCD-NOT-002 · Si una sucursal le debe a otra, sale una ventana al iniciar sesión y un aviso en la campana, con el botón para registrar la entrega o confirmar que llegó. Quien ve el reporte general ve también las deudas entre las otras sucursales.
* WCD-AI-004 · Diamantes AI responde la caja, los contratos y las renovaciones de cada sucursal por fechas, y entrega la respuesta en Excel, PDF o TXT. El administrador pregunta por todas las sucursales; los demás, solo por la suya. Si algo no lo puede responder con datos, lo dice. Sigue sin conexión externa.
* WCD-FIX-022 · El porcentaje de un contrato es un número entero del 4 al 10: al crear, modificar o pedir un cambio se rechaza cualquier otro sin guardar nada. Los contratos antiguos con otra tasa se renuevan y se retiran con la suya (requiere actualizar también Proyectodiamantes).
* WCD-FIX-021 · Un contrato o una compra que ya estaba anulada se dice como tal: antes la pantalla respondía «Operación fállida» en la segunda anulación y «Contrato no encontrado» al buscarlo. Si cambió de estado o tiene renovaciones se explica, sin dejar rastro de más en el histórico (requiere actualizar también Proyectodiamantes).
* WCD-UX-020 · En el celular, el conteo del Cierre de Caja cabe completo, con el nombre de cada billete a la vista. El aviso de un artículo quitado muestra su valor con puntos de miles.
* WCD-QA-005 · Prueba de navegador de toda la orden de cierre de Contratos y Renovaciones: de la pantalla al comprobante, anulación, vencimientos de fin de mes y dinero entre dos sucursales hasta el cierre de caja.
* WCD-UX-018 · Acabados en todas las pantallas de la vista previa: la barra de guardar es igual en todas, los informes muestran su encabezado ordenado, los botones de filtro dicen qué hacen, las fechas se leen completas, las tablas anchas avisan que se deslizan y Diamantes AI ya no tapa la paginación.
* WCD-UX-019 · «Atrás» y «Número» llevan tilde y Gerencia ya no muestra los milisegundos de la consulta (requiere actualizar también Proyectodiamantes).
* WCD-FIX-020 · En Avaluadores, el teléfono y la dirección salen debajo de su título (requiere actualizar también Proyectodiamantes).
* WCD-SEC-013 · Antes de vender se comprueba en la base el valor mínimo de cada artículo, su sucursal, que siga para la venta y que la suma dé el total; si algo no cuadra, no se guarda nada y se explica por qué (requiere actualizar también Proyectodiamantes).
* WCD-SEC-012 · La prórroga de un contrato en remate solo se acepta desde su pantalla (requiere actualizar también Proyectodiamantes).
* WCD-PERF-002 · El Centro de Configuración abre con una sola consulta para contar los contratos de las reglas de vencidos.
* WCD-UI-002 · Diseño nuevo del tablero y del menú (vista previa que cada usuario activa en `/interfaz_nueva`): accesos frecuentes según su perfil, caja de hoy, lo que requiere atención y gráficos a la vista; en el celular, barra inferior. Sin activarla todo sigue igual.
* WCD-UI-003 · La misma vista previa mejora las demás pantallas: opciones como tarjetas (Informe de caja), pestañas claras (Consulta de clientes), encabezados de tabla fijos y botones de guardar siempre visibles en formularios largos (Contrato nuevo).
* WCD-UI-004 · La vista previa también cambia el inicio de sesión (panel de marca y formulario más grande) y la barra superior (buscador ancho de clientes, contratos y pantallas; precios del oro en su propia franja). Revisado en modo claro y oscuro.
* WCD-AI-001 · Diamantes AI (solo consulta) en la vista previa: preguntas sobre la caja, los contratos que vencen, el almacén, búsqueda de clientes y contratos y pasos de los manuales, con los permisos de cada usuario. No hace operaciones ni se conecta a servicios externos; cada consulta queda registrada.
* WCD-DOC-013 · Tablero de avance en HTML (docs/enterprise/tablero-avance.html) con los frentes separados, las 20 áreas y las automatizaciones; se imprime a PDF.
* WCD-CON-001 · Consulta de contratos en la vista previa: se busca por número, cédula o nombre y se ve cuánto debe el cliente, cuánto paga por retirar, sus artículos o su vehículo y toda la historia, con botones para renovar, retirar, imprimir y ver las fotos.
* WCD-UX-010 · Contratos mayores y de vehículos con el mismo diseño: el resumen del vehículo ya muestra su valor y se pueden adjuntar fotos.
* WCD-FIX-008 · El motor y el chasis ya no salen cruzados en la consulta, la renovación y la retroventa de vehículos.
* WCD-FIX-009 · El precontrato de un vehículo conserva todos sus datos, y ningún precontrato se pierde si el contrato no se alcanzó a guardar.
* WCD-UX-011 · La pantalla del abono a capital se lee mejor y avisa cuando el abono quedó guardado, con el botón para imprimirlo. Contratos y Renovaciones se ven completos con letra extragrande, alto contraste y en el celular.
* WCD-FIX-010 · La historia de un contrato con abonos muestra el valor por el que se hizo, no el capital que queda.
* WCD-SEC-011 · Para guardar un contrato de mayores o de vehículo se exige el permiso de esa pantalla, y el historial de abonos solo muestra contratos de la sucursal.
* WCD-FIX-011 · Un artículo en $0 se avisa antes de enviar el contrato, sin perder lo escrito.
* WCD-FIX-012 · Quitar un artículo del medio de un contrato ya no deja por fuera el último artículo ni su valor (requiere actualizar también Proyectodiamantes).
* WCD-UX-012 · Con letra extragrande en el celular se ven completos los botones de confirmar y la lista de sucursales, y los avisos de error salen grandes debajo del campo.
* WCD-UX-013 · El contrato impreso muestra los artículos seguidos, en horizontal, y ajusta la letra para que el original y la copia salgan en una sola hoja (requiere actualizar también Proyectodiamantes).
* WCD-UX-016 · Cada artículo del contrato es una tarjeta con su número y su botón Quitar, que se puede deshacer. Renovaciones y Retroventa muestran cuántos contratos hay y el total por pagar. Las pantallas se ven completas de 320 a 2560 píxeles, con aumento de 200 % y letra extragrande (requiere actualizar también Proyectodiamantes).
* WCD-FIX-016 · Antes de confirmar, el servidor comprueba lo que quedó guardado; una renovación con una lista distinta a la de la pantalla no se guarda; el motivo de un rechazo siempre se ve y lo escrito se conserva, también al modificar un contrato; el navegador no usa archivos viejos después de actualizar (requiere actualizar también Proyectodiamantes).
* WCD-FIX-019 · Anular distingue renovación de retroventa: con el número de la otra explica cuál es y de qué contrato, y no anula nada. Antes dejaba anulada solo la factura.
* WCD-FIX-018 · Renovar un contrato con porcentaje decimal cobra lo correcto: $1.000.000 al 7,5 % son $75.000 al mes. Como la base solo guarda porcentajes enteros, un contrato o un cambio al 7,5 % se rechaza con un aviso en vez de quedar en 8 %.
* WCD-UX-017 · Abonos a capital y Dinero entre sucursales se leen completos en el celular (tarjetas), la barra superior del celular ocupa un solo renglón, los avisos ya no tapan Guardar, las observaciones de Retroventa se leen y los tiquetes de abono y de entrega caben en el papel de 80 mm (requiere actualizar también Proyectodiamantes).
* WCD-FIX-017 · Al confirmar un contrato, una renovación o un abono se comprueba que haya conexión, que la sesión siga abierta y que sean la misma sucursal y el mismo usuario; si no, no se guarda nada y lo escrito sigue en la pantalla. Un contrato que ya se renovó en otra pestaña o equipo no se cobra otra vez sin avisar.
* WCD-FIX-015 · Ningún artículo se pierde al modificar un contrato, al retomar un precontrato o al reimprimir, y no se guarda una compra cuyo valor no sea la suma de sus artículos (requiere actualizar también Proyectodiamantes).
* WCD-UX-014 · El botón Quitar se ve entero, con su nombre, en Contratos, Renovaciones y Retroventa, también en el celular, con letra extragrande y con zoom.
* WCD-UX-015 · Al pie de los artículos se ve siempre cuántos hay, cuánto suman y qué falta por completar. Si lo que llega al servidor es distinto, no se guarda nada y el formulario conserva lo escrito.
* WCD-DEMO-001 · `php artisan wolfcore:demostracion` crea contratos ficticios para mostrar Contratos y Renovaciones; el guion está en docs/enterprise/DEMOSTRACION.md.
* WCD-UI-005 · El inicio de sesión nuevo vuelve a ir centrado sobre el degradado, ahora con diamantes animados detrás.

### Dinero

* WCD-FIN-007 · Un abono a capital ya no cierra el contrato: sigue con el mismo número, la misma fecha y el mismo día de corte, y solo baja el capital. Con vista previa, tiquete, lista y anulación.
* WCD-FIN-008 · Prórrogas pagadas en otra sede: las dos sedes ven el aviso y la dueña confirma con un botón cuando recibe la plata.
* WCD-FIN-009 · Dinero entre sucursales: la sede que cobró registra la entrega al mensajero, la del contrato cuenta y confirma; si llega menos queda la diferencia a la vista. Con comprobante, historial, reporte por sucursal y empleado, y desglose en el cierre de caja.
* WCD-FIX-013 · Un abono a capital mayor o igual al capital se avisa; la pantalla ya no cambia el valor por su cuenta (vista previa).
* WCD-FIX-014 · Al contar el dinero de otra sucursal se puede escribir 80.000 o 80,000; los decimales se rechazan.
* WCD-REN-001 · Renovaciones en la vista previa: buscar por número, cédula o nombre, meses con su valor y su vencimiento nuevo, varios contratos del cliente en una sola renovación, abono a capital e historial con la sucursal donde se pagó.
* WCD-REN-002 · El comprobante de una renovación dice cuánto se pagó en efectivo y por banco y hasta cuándo queda el contrato (vista previa).
* WCD-REN-003 · El abono a capital muestra un resumen y pide confirmar antes de guardar (vista previa), y su fila dice lo que de verdad se cobra, no el retiro completo.
* WCD-FIX-007 · Al cambiar la fecha de pago, los contratos de día 29, 30 y 31 ya no muestran un mes menos después de un mes corto.
* WCD-FIX-006 · Los contratos de día 29, 30 y 31 ya pueden abonar en marzo después de abonar el 28 de febrero.
* WCD-FIX-005 · Los archivos de `database/sql` fijan UTF-8: en Windows `psql` dañaba las tildes de menús y avisos.

### Avisos, peticiones y Diamantes AI por WhatsApp y Telegram (simulados, apagados)

* WCD-NOT-001 · Avisos a administradores y gerencia de anulaciones, bajas y modificaciones, sin datos de clientes (`php artisan wolfcore:avisos`).
* WCD-REQ-001 · Bandeja de peticiones: un usuario pide cambiar el valor mínimo de venta, anular un ingreso o egreso o actualizar un cliente, y un administrador aprueba (se aplica solo, a su nombre) o rechaza. Muestra fecha y hora de cada paso y quién lo hizo.
* WCD-AI-002 · Diamantes AI responde por WhatsApp y Telegram a números autorizados (caja, contratos nuevos, cartera, peticiones) y manda un resumen en la mañana. Solo consulta.
* WCD-REQ-002 · Las peticiones también permiten cambiar el porcentaje de un contrato (10 %, 5 %, 4 %…), y Diamantes AI por WhatsApp/Telegram dice a qué porcentaje se hicieron los contratos del día.
* WCD-AUT-001 · Centro de Automatizaciones: cada tarea automática con su estado, última y próxima ejecución, historial y un botón para simularla en seco.
* WCD-AI-003 · Diamantes AI dice los contratos nuevos, renovaciones, retroventas y ventas del mes, compara con el mes anterior y arma el informe del mes.
* WCD-UX-005 · Diseño para personas mayores en la vista previa: letra de 18 px que se puede agrandar, botón «Aa Ver» con letra, contraste, colores, espacio y movimiento; botones y campos de 48 px o más; importes alineados en las tablas de caja.
* WCD-UX-006 · Inicio de sesión: el original sigue por omisión; para comparar, `?fondo=a` (degradado petróleo) y `?fondo=b` (diamantes facetados en los bordes con movimiento opcional). El botón del ojo dice «Mostrar» u «Ocultar».
* WCD-UX-007 · El inicio de sesión nuevo queda con los diamantes facetados detrás (elección del dueño). El original sigue en `?fondo=original`.
* WCD-UX-009 · Contratos y Renovaciones en el celular: los botones ya no tapan el formulario; fechas del resumen en dd/mm/aaaa. Recorrido completo probado en el laboratorio (contrato, renovación, abono a capital, renovación en otra sucursal, entrega y recepción del dinero).
* WCD-UX-008 · Contratos y Renovaciones en la vista previa: pasos claros, artículos con campos grandes, resumen con el valor, el interés por mes, los meses y el nuevo vencimiento, y una ventana para revisar antes de crear el contrato o confirmar la renovación. Después de guardar sale un aviso con el botón para imprimir.
* WCD-REQ-003 · Modo revisión: quien no tiene el permiso hace el proceso de siempre (anular, cambiar porcentaje o valor mínimo, actualizar cliente) y el botón dice "Enviar a revisión". Solo el administrador ve Peticiones, y a quien pidió le llega la respuesta en la campana.

### Cierre de caja

* WCD-UX-003 · Cierre y reapertura usan el mismo conteo de texto útil al confirmar. Se agregó una prueba en navegador con operaciones simuladas.

* WCD-UX-004 · La ayuda de la observación cuenta caracteres Unicode y agrupa espacios antes de confirmar una diferencia. Las tablas con desplazamiento se pueden enfocar con el teclado.

### Control de pruebas

* WCD-QA-003 · Comprueba los módulos actuales, distingue la referencia histórica de la ejecución completa y permite ejecutar en Windows las pruebas de respaldos y de la configuración de Nginx.

* WCD-QA-002 · El control de paridad de Diamantes detecta casos ausentes, lotes mezclados y resultados incompletos. El panel local muestra el avance de cada módulo sin publicar registros.

### Módulos migrados
* WCD-FEAT-051: Vencidos › Retirar vencidos y decisión de remate en Laravel, igual a la original en 79/79 (`docs/modulos/4-remates.md`).
* WCD-FEAT-052: Operaciones › Modificar compras y Corregir datos en Laravel, igual a la original en todos los casos comparados (`docs/modulos/4-modificar-compras.md`).
* WCD-FEAT-053: Consultas AJAX de una compra (lo que debe, meses, artículos, renovaciones, retiros, abonos) en Laravel, igual a la original en 37/37 (`docs/modulos/4-consultas-compra.md`).
* WCD-FEAT-054: Consultas AJAX compartidas y cambio de negocio y de fecha en Laravel, igual a la original en 38/38 (`docs/modulos/4-global-misc.md`).
* WCD-FEAT-055: Retiro automático de vencidos (facturas), retiros por remate del día y ruta de consulta de clientes en Laravel, iguales a la original (`docs/modulos/4-retroventa-automatica.md`).
* WCD-FEAT-056: Inventario con la app móvil (permiso 87) en Laravel, igual al original (`docs/modulos/4-inventario-app-movil.md`).
* WCD-FEAT-057: Páginas de error y mantenimiento en Laravel, iguales al original; `comprobante_zetas` es una ruta muerta en CodeIgniter (`docs/modulos/4-errores.md`).
* WCD-FEAT-058: `codificar_password` (comprobar la clave anterior en Editar Password) en Laravel, igual al original (`docs/modulos/3-usuarios.md`).
* WCD-FEAT-059: Copias de Seguridad y Estado del Sistema en Laravel, solo lectura (`docs/modulos/4-sistema.md`).
* WCD-FEAT-060: Tareas programadas en seco con `php artisan wolfcore:tareas` (`docs/modulos/4-sistema.md` §7).
* WCD-FEAT-061: Pantalla de inicio de sesión en Laravel, igual a la original en 30/30; la cookie de sesión se reenvía solo en AJAX o al regenerar, como en CodeIgniter (`docs/modulos/1-inicio.md`).
* WCD-FEAT-062: `sesion_actividad` y el texto del aviso de pre-vencimientos (`prevencimientos_aviso`, sin envío) en Laravel, iguales al original (`docs/modulos/1-inicio.md`, `docs/modulos/1-prevencimientos.md`).
* WCD-FEAT-063: Copias de Seguridad: «Conservar» y descarga del respaldo en Laravel, iguales al original (`docs/modulos/4-sistema.md` §8).
* WCD-FEAT-064: Copias de Seguridad: crear, verificar, eliminar, retención, probar restauración y borrar la base de verificación en Laravel, iguales al original (`docs/modulos/4-sistema.md` §9).
* WCD-FEAT-065: `php artisan wolfcore:tareas ... --ejecutar` hace de verdad las tareas de respaldos, igual que CodeIgniter (`docs/modulos/4-sistema.md` §7).
* WCD-OPS-001: `php artisan wolfcore:nginx` genera el bloque de Nginx con las rutas migradas; guía de convivencia y producción en `docs/enterprise/CONVIVENCIA-DESPLIEGUE.md`.
* WCD-SEC-009: cerrar sesión invalida también las llaves de sesión rotadas (opción 2, elegida por el dueño), activa por defecto en Laravel y CodeIgniter.
* WCD-FIN-005: no se anula un separado con abonos activos (regla A-1, opción 3 del dueño); se cancela o se anulan antes sus abonos.
* WCD-DOC-009: guía para probar en el equipo local después de la fusión (`docs/enterprise/GUIA-PRUEBA-LOCAL.md`).
* WCD-DOC-010: tablero de avance (`REPORTE_AVANCES.md`) y archivo de continuidad (`CONTINUIDAD_AUTONOMA.md`).
* WCD-FIN-006: la auditoría de integridad revisa separados, abonos de separados anulados, anulaciones de vehículos y compras separadas.
* WCD-SEC-010: matriz del permiso 102 (descargar la base) por perfil, comprobada en el laboratorio (`docs/enterprise/MATRIZ-PERMISO-102.md`).
* WCD-DOC-012: manuales por perfil en `docs/manuales/`.
* WCD-PERF-001: medición de rendimiento antes y después (`docs/enterprise/RENDIMIENTO.md`, `tests/Rendimiento/tiempos.php`): como producción, Laravel 14,2 s contra 13,0 s de CodeIgniter en 305 pantallas.
* WCD-UI-001: recorrido visual en navegador de las 83 pantallas del menú (iguales a CodeIgniter en escritorio y celular) y accesibilidad estructural: fallas de axe de 3.693 a 650.
* WCD-DOC-011: plan de despliegue por fases y de reversión; respaldo y restauración comprobados en el laboratorio.
* WCD-FEAT-066: `php artisan wolfcore:tareas fotos_heredadas|remate_semanal --ejecutar` hacen de verdad lo mismo que CodeIgniter; ya están todas las tareas programadas en Laravel (`docs/modulos/4-sistema.md` §7).
* WCD-FIN-004: prueba por HTTP de doble envío simultáneo (Laravel y entre aplicaciones) y de permisos en operaciones de dinero (`tests/Financiero/http_doble_envio.php`, 10/10).
* WCD-SEC-008: Laravel quita la cabecera `X-Powered-By` en todas las respuestas, como CodeIgniter.
* WCD-SEC-007: Opción 2 de la política de sesión preparada en ramas locales aparte (`claude/sesion-opcion-2` en los dos repositorios), desactivada por defecto; espera la decisión del dueño.
* WCD-FEAT-050: Vencidos › botones de Proceso de remate (listar, rematar, retiro automático, cancelar) en Laravel, igual a la original en 32/32 (`docs/modulos/4-compras-vencidas.md`).
* WCD-FEAT-049: Operaciones › Dar de baja en Laravel, igual a la original en 27/27 casos (`docs/modulos/4-baja.md`).
* WCD-FEAT-048: Compras › Anular en Laravel (todas las operaciones, con validación previa y doble envío sin cambios), igual a la original en 64/64 casos (`docs/modulos/4-anular.md`).
* WCD-FEAT-047: Compras › Venta de compra directa en Laravel (multipago, valor mínimo, factura compartida), igual a la original en 58/58 casos (`docs/modulos/4-ventas.md`).
* WCD-FEAT-046: Compras › Separados y abonos en Laravel (separar, abonar, venta al saldar y cancelación), iguales a la original en 76/76 casos; opciones de A-1 documentadas sin cambiar la regla (`docs/modulos/4-separados.md`).
* WCD-FEAT-045: Compras › Retroventas en Laravel (pantallas, retiro con descuento, abono a capital y retiro manual de vencidos), iguales a la original en 80/80 casos (`docs/modulos/4-retroventas.md`).

* WCD-FEAT-043: Renovaciones con medio de pago y factura de sobrecosto; la factura queda por enviar a Mekano hasta la etapa de facturación electrónica (paridad 52/52 del módulo).

* WCD-FEAT-042: Contratos: formularios de compra, precontratos y guardar_compras con fotos (paridad 96/96 del módulo).
* WCD-FEAT-041: Centro de Configuración, pantalla y panel de estado (ola 3 completa; paridad 64/64 del módulo).
* WCD-FEAT-040: Cierre de Caja con arqueo, reapertura y comprobante PDF (paridad 39/39).
* WCD-FEAT-039: Modificar › Movimientos con dipei.fn_movimiento_modificar (paridad 36/36).
* WCD-FEAT-038: Movimientos de caja: ingresos, egresos, movimientos M y guardar (paridad 46/46).
* WCD-FEAT-036: Gerencia: resumen ejecutivo en PDF y etiquetas de Vitrina (paridad 16/16).
* WCD-FEAT-035: Gerencia: retirar oro en desuso para fundición con dipei.fn_compra_baja (paridad 20/20).
* WCD-FEAT-034: Gerencia: exportaciones a Excel de los seis módulos (paridad 26/26, libros iguales).
* WCD-FEAT-033: Imágenes de las compras: subir fotos, QR, contar y ver foto (paridad 47/47, fotos idénticas).
* WCD-FEAT-032: Gerencia: recalcular Score, guardar metas de Indicadores y precios del oro/dólar del Avalúo (escrituras, paridad 44/44).
* WCD-FEAT-031: Exportar a Plano, Parámetros Planos y Plan de Cuentas migrados; los planos contables salen idénticos byte a byte a los de CodeIgniter (14 archivos comparados) y se escriben en la misma carpeta, así las dos aplicaciones entregan el mismo archivo. La paridad admite la clave `archivo`.
* WCD-FEAT-030: Centro de Configuración, acciones AJAX (ajustes, vista previa del aviso, reglas de vencidos, conceptos de remate). La pantalla sigue en CodeIgniter.
* WCD-FEAT-029: Precios Almacén (ajuste de precios de venta del almacén por porcentaje o gramo, con historial y reversa).
* WCD-FEAT-028: Información del Punto (datos del negocio, impresión y reglas; info_factura versionada, sin borrar historial). Guardar resoluciones sigue en CodeIgniter.
* WCD-FEAT-027: Clientes: consulta, resumen de contrato, buscador por nombre y actualización con registro en Eventos.
* WCD-FEAT-026: Usuarios (crear, editar, clave, habilitar, deshabilitar, desbloquear) con las mismas reglas de CodeIgniter.
* WCD-FEAT-025: Avaluadores (crear, editar, habilitar, deshabilitar) y contexto de auditoría en la conexión de Laravel.
* WCD-FEAT-024: PDF de movimientos, contratos, contrato de vehículo, etiquetas y contratos vencidos con la misma FPDF de CodeIgniter.
* WCD-FEAT-023: Imprimibles › Tiquetes POS: facturaPOS, comprobantePOS, historialPOS, zeta y comprobante_ventas (ola 2).
* WCD-FEAT-022: Consulta pública del contrato por QR (ola 2): firma HMAC compatible con CodeIgniter, límite de cédulas erradas; H-09 (error 500 con sesión) corregido en Proyectodiamantes PR 2.
* WCD-FEAT-021: Imprimibles › Duplicados: pantalla, consultar_operacion_duplicado y generar_duplicado (ola 2).
* WCD-FEAT-020: Vencidos › Imprimir contratos vencidos: pantalla de fechas (ola 2; el PDF sigue en CodeIgniter).
* WCD-FEAT-019: Página del sistema de diseño (sistema_diseno) en Laravel.
* WCD-FEAT-018: Administración › Eventos (visor de la auditoría) en Laravel; EventosNegocio es port literal de Eventos_negocio.
* WCD-FEAT-017: Gerencia › Avalúo de Joyas en Laravel (pantalla y precios_oro_vigentes; guardar precios y purezas siguen en CodeIgniter).
* WCD-FEAT-016: Gerencia › Herramientas Gerenciales en Laravel (resumen, temporal, rankings, operacional; Excel y PDF siguen en CodeIgniter).
* WCD-FEAT-015: Gerencia › Indicadores y Metas en Laravel (pantalla y datos; metas_guardar sigue en CodeIgniter). Nuevo GerenciaService (port de M_Gerencia).
* WCD-FEAT-014: Gerencia › Score de Clientes en Laravel (pantalla, ranking y chip), igual a la original en 17/17 casos; recalcular y Excel siguen en CodeIgniter (`docs/modulos/1-score.md`).
* WCD-FEAT-013: Gerencia › Oro en Desuso en Laravel (pantalla y datos), igual a la original en 9/9 casos; retirar y Excel siguen en CodeIgniter (`docs/modulos/1-oro-desuso.md`).
* WCD-FEAT-012: Gerencia › Pre-vencimientos en Laravel (pantalla y datos), igual a la original en 11/11 casos; aviso, envío y Excel siguen en CodeIgniter (`docs/modulos/1-prevencimientos.md`).
* WCD-FEAT-011: Gerencia › Vitrina y Etiquetas en Laravel (pantalla y datos), igual a la original en 15/15 casos; Excel y PDF de etiquetas siguen en CodeIgniter (`docs/modulos/1-vitrina.md`).
* WCD-FEAT-010: Gerencia › Flujo de Caja en Laravel (pantalla y datos), igual a la original en 13/13 casos; el Excel sigue en CodeIgniter (`docs/modulos/1-flujo-caja.md`).
* WCD-FEAT-009: Consultas › Otras Compraventas en Laravel (pantalla y búsqueda), igual a la original en 15/15 casos; el texto de búsqueda va como parámetro (H-07, inyección SQL en el original) (`docs/modulos/1-articulos-otras.md`).
* WCD-FEAT-008: Consultas › Ficha del Cliente en Laravel (`ficha_cliente`), igual a la original en 11/11 casos (`docs/modulos/1-ficha-cliente.md`).
* WCD-FEAT-007: Vencidos › Imprimir vencidos e Informes › Facturación en Laravel, iguales a la original en 8/8 casos; búsqueda, guardado, zeta y comprobante de ventas siguen en CodeIgniter (`docs/modulos/1-imprimir-vencidos-facturas.md`).
* WCD-FEAT-006: Consultas › Compras en Laravel (5 pantallas, permisos 52–56), iguales a la original en 19/19 casos; los AJAX de consulta siguen en CodeIgniter (`docs/modulos/1-consulta-compras.md`).
* WCD-FEAT-005: Informes › Inventario en Laravel: 5 formularios, detallado (10 categorías, filtros, global) y acumulado, iguales a la original en 38/38 casos; la app móvil sigue en CodeIgniter (`docs/modulos/1-inventario.md`).
* WCD-FEAT-004: Vencidos › Proceso de remate en Laravel (`compras_vencidas_restriccion`, `_mayor`, `_vehiculo`): las tres pantallas, iguales a la original en 11/11 casos; los botones siguen en CodeIgniter (`docs/modulos/1-compras-vencidas.md`).
* WCD-FEAT-003: Búsqueda global (Ctrl+K) en Laravel (`buscar_global`): pantallas, contratos y clientes con las mismas acciones por permiso, igual a la original en 34/34 casos (`docs/modulos/1-busqueda-global.md`).
* WCD-FEAT-002: Informes › Caja (Operaciones Diarias) en Laravel: formulario y los 10 informes (`operaciones_diarias`, `informe_caja`), iguales a la original en 29/29 casos (`docs/modulos/1-informe-caja.md`).
* WCD-FEAT-001: Tablero (Panel) en Laravel: página y cifras (`dashboard`, `dashboard/estadisticas`), igual a la original en 9/9 casos de paridad (`docs/modulos/1-dashboard.md`).

### Correcciones

* WCD-FIX-004: el comprobante del retiro de un vehículo muestra el contrato, el vehículo y el total (antes salía en $0).
* WCD-FEAT-044: los avisos de la barra superior (`/notificaciones`) ya responden en Laravel (antes 404).
* WCD-UX-002: accesibilidad: nombres accesibles en el menú superior; el resto va en los recursos compartidos de CodeIgniter.
* WCD-UX-001: Cierre de Caja avisa antes de guardar que la observación pide mínimo 10 caracteres cuando hay diferencia.
* WCD-FIX-003: compatibilidad con Windows: el generador de planos se renombró a `funciones_planos.php` (chocaba con `Planos.php` y daba 500 en Plan de Cuentas) y dos pruebas dejaron de depender de Linux (`rm -rf`, arranque de procesos en 0,5 s).
* WCD-FIX-002: el documento del cliente (Cedula_Cliente / cedula) se valida y limpia en Laravel igual que el gancho Validar_documento de CodeIgniter (faltaba en las rutas migradas).
* WCD-FIX-001: marco común, cierre de sesión y piloto "Acumulado por usuario" alineados con Proyectodiamantes 3.9.0 (cierre de sesión solo por POST, informe "Mayor" solo con permiso 5, fechas inválidas sin error 500, filtro "Propio" corregido, página 404). Paridad completa 41/41.

### Seguridad
* WCD-SEC-006: cerrar sesión invalida también el identificador anterior cuando la petición lo rotó por tiempo (Laravel y CodeIgniter).
* WCD-SEC-005: `package-lock.json` versionado; instalación limpia reproducible y sin avisos.
* WCD-SEC-004: `league/commonmark` 2.11.1 (GHSA-3jp3-hwvj-8g9p); auditoría de dependencias, librerías heredadas, permisos por sede y secretos (informe privado del proyecto).
* WCD-FEAT-037: envío único de formularios (doble clic, F5) y fecha de operación validada en Laravel, sobre la misma tabla de CodeIgniter; pruebas de concurrencia en PostgreSQL (E4).
* WCD-SEC-003: H-07 corregido también en Proyectodiamantes (búsqueda de Otras compraventas escapada), autorizado por el dueño; casos de inyección en la paridad.
* WCD-SEC-001: dependencias con avisos de seguridad actualizadas; `composer audit` sin avisos (`78b5400`).
* WCD-SEC-002: `migrate`, `db:wipe`, `db:seed` y demás comandos destructivos bloqueados fuera de bases desechables (`83a6767`).

### Finanzas
* WCD-FIN-003: validación de principio a fin de las operaciones de dinero en la copia (39/39), sin dejar nada escrito.
* WCD-FIN-002: prueba de integridad con concurrencia real (contratos y renovaciones simultáneos, reverso, rechazo y centavos), 13/13 en la copia.
* WCD-DOC-007: auditoría financiera (E2), parte 3: movimientos de caja, medio de pago y cierre de caja.
* WCD-DOC-008: auditoría financiera (E2), parte 4: vencidos, remates y anulaciones.
* WCD-DOC-006: auditoría financiera (E2), parte 2. Separados, sus abonos y la venta, con el cálculo del IVA. Observaciones de datos para revisar con el dueño al final, con la facturación electrónica.
* WCD-DOC-005: auditoría financiera (E2), parte 1. `docs/enterprise/FINANCIAL-FORMULAS.md` documenta la liquidación, el vencimiento y el día hábil, la renovación y la retroventa. `tests/Financiero/verificar_formulas.py` las verifica contra la base (65.500 cálculos sin diferencias).
* WCD-FIN-001: `php artisan wolfcore:integridad`, auditoría diaria de solo lectura de consecutivos repetidos, dobles operaciones, abonos a capital huérfanos y fechas imposibles.

### Base de datos
* WCD-DB-001: migraciones SQL de WolfCore probadas sobre la copia de producción, con prueba de concurrencia antes y después (`docs/enterprise/SCHEMA-ALIGNMENT.md`).

### Documentación
* WCD-DOC-004: respuestas del dueño a Q-01..Q-07, D-05 aprobada y ADR-006 (el Dollar es la sede 18 de la base de Diamond).
* WCD-DOC-001: Laravel Boost e instrucciones del proyecto en `CLAUDE.md` y `AGENTS.md` (`971aabe`).
* WCD-DOC-002: documentación persistente en `docs/enterprise/` (contexto, fuentes, requisitos, reglas, plan, estado, riesgos, auditoría de base) (`cfbabe7`).
* WCD-DOC-003: hallazgos sobre el respaldo y el código de producción (`docs/enterprise/FINDINGS-2026-12.md`).

## 0.1.0 · 2026-11-18 (primera etapa, sin etiqueta)

* Ola 0: sesión compartida con CodeIgniter, inicio y cierre de sesión, layout, CSRF, CSP con nonce y permisos (`f9c5782`, `57e11c5`, `c6fe355`, `ddf78e7`).
* Piloto: Informes › Acumulado por usuario (`aab1786`), activo en el sitio local de Diamantes (`51b3963`).
* Pruebas de paridad contra CodeIgniter: 31 casos iguales en Diamantes y Dollar (`2f863e1`, `69de613`).
* Decisiones ADR-001 a ADR-004 (`758861d`).
