# Centro de Remates (WCD-REQ-011)

Una sola pantalla para revisar, aplazar las excepciones y confirmar. No existe en CodeIgniter. Las pantallas de siempre («Con Restricción» y «Retirar Vencidos») siguen iguales.

## 1. Reglas

Confirmadas por dirección (Alejandra) el 28 de diciembre de 2026:

* Se remata cuando se decide. Ninguna fecha es obligatoria y nada se remata solo.
* Un contrato es candidato a los **cuatro meses de calendario** sin pagar. Del 31 de octubre se cumplen el 28 o 29 de febrero.
* Cinco meses es la referencia habitual, no un límite. Más de cinco es un caso especial: se remata solo con una justificación escrita.
* La gerencia decide los aplazamientos. La cajera los registra y quedan por autorizar.
* El contrato se remata completo. Los artículos se compran después, de a uno o juntos.
* **Pagar al menos un mes saca el contrato de remate** en la misma operación (WCD-REQ-012, respuesta 072). Queda debiendo lo que falta y tiene ese mismo número de meses hábiles. No vuelve a entrar mientras los tenga.

Los meses hábiles bajan uno por mes y el plazo termina en el día de referencia del contrato (preguntas 073 y 075). Fórmulas, casos y ejemplos: `docs/enterprise/REGLAS_COMERCIALES_CONTRATOS_RENOVACIONES_REMATES.md`.

| Estado | Cuándo | Qué se puede hacer |
|---|---|---|
| Vigente | Menos de cuatro meses | Nada |
| Disponible, En consideración | De cuatro a cinco meses | Rematar o aplazar |
| Prioritario | Cinco meses cumplidos | Rematar o aplazar |
| Caso especial | Más de cinco meses | Aplazar, o rematar con justificación |
| Falta autorizar | La cajera propuso un aplazamiento | La gerencia aprueba o no |
| Aplazado | Aplazamiento autorizado y vigente | Esperar; la gerencia puede incluirlo |
| Promesa vencida, Reevaluar | Pasó la fecha del aplazamiento | Decidir otra vez |
| Renovado, Pagó en otra sucursal | Hay un pago que lo protege | Nada |
| Por verificar, Datos por corregir | Falta comprobar algo | Resolverlo antes de rematar |

`dipei.fn_remate_evaluar` es la única que clasifica. La usan la pantalla, el resumen, la confirmación y los informes.

## 2. Qué hace cada operación heredada

| Operación | Qué cambia | Caja | Inventario | Qué se simplificó |
|---|---|---|---|---|
| Con Restricción › Proceso de Remate | Pone los vencidos en proceso de remate (estado 8) y abre el remate | No mueve | No mueve | «Preparar remate» hace lo mismo con la regla de cuatro meses |
| Retirar Vencidos | Crea un retiro por contrato y lo deja retirado (estado 2). **Los que no se eligen vuelven a vigentes** | Entra capital más sobrecosto (tipo 22) | Los artículos salen del contrato | «Confirmar remate» llama a la misma función y deja el acta |
| Retroventas Vencidas (normales, mayores, vehículos) | El mismo retiro, contrato por contrato | Igual, uno por uno | Igual | Para contratos normales ya no hace falta: se comprobó que queda el mismo retiro y la misma caja |
| Imprimir Vencidos | Marca los retiros como impresos y factura el sobrecosto si la sede factura | Cambia el tipo de movimiento de 22 a 19 | No mueve | Se conserva |
| Compras Vencidas Almacén | Crea la compra del artículo para vender, a nombre de la sede | Sale el costo (tipo 6) | El artículo entra al almacén | «Artículos Rematados» hace la misma compra sin volver a digitar contrato, artículo, peso ni costo |
| Compras Vencidas Mayores | Lo mismo para contratos de mayores | Sale el costo | Entra al almacén | Se conserva: la base no admite retiro automático de mayores. El Centro los lista y abre el retiro con el contrato escrito (WCD-REQ-013) |

El sobrecosto son los meses, contando el mes empezado, por el capital y por la tasa. El Centro no calcula dinero: usa las funciones de siempre (ADR-002).

## 3. Implementación

* Base: `database/sql/2026-12_centro_remates.sql`. Tablas `remate_*`, funciones `fn_remate_*`, menús 159 a 170.
* Rutas: `routes/ci/4-centro-remates.php`. Servicios: `app/Services/Remates`. Vistas: `resources/views/remates`.
* Confirmar es una sola transacción. Lleva una huella de la lista: si alguien pagó, renovó o aplazó después del resumen, no se remata nada y se pide revisar otra vez. Repetir la confirmación devuelve la misma acta.
* Al renovar, `tr_remate_a_renovacion` guarda en `remate_renovacion` la foto de los meses dentro del mismo pago. `fn_contrato_meses(compra, fecha, meses)` da los meses y simula un pago sin guardar; `fn_contrato_remates(compra)` da las entradas y salidas. Las usan los tres módulos.
* Con meses hábiles, ninguna pantalla lo vuelve a poner en remate ni lo retira por vencido. `fn_compras_vencidas`, que usan los dos programas, deja de listarlo: es la única función existente que cambia.
* Con un remate abierto, la pantalla pregunta cada 30 segundos si alguien pagó, avisa y quita el contrato de la selección.
* Un remate con artículos ya comprados no se anula: `tr_remate_retiro_proteger` lo rechaza y dice qué compra anular primero, también si se compró en «Compras Vencidas Almacén» (WCD-FIX-040).
* Hay 19 motivos (`remate_plantilla`) y todos piden fecha. «Verificación pendiente», «Pago en otra sucursal» y «Renovación reciente» impiden rematar hasta comprobar. «Plazo vigente» no es un motivo: el programa lo dice solo, porque quien no ha cumplido el plazo no es candidato y no hay nada que aplazar.
* `compra.fk_compra_origen` guarda el **número** del contrato, no su identificador. La llave foránea de 2026-11 los confundía y rechazaba compras válidas: se quitó (WCD-FIX-042). `2026-11_integridad_dinero.sql` la vuelve a crear si se repite; por eso `2026-12_centro_remates.sql` va siempre de último.
* «Proceso de Remate», en la pantalla anterior, cierra la preparación que haya abierta y hace la suya, como siempre. No conviene usar las dos pantallas a la vez en una sucursal.
* Un disparador cumple la promesa cuando el cliente paga y la reabre si se anula el pago. Otro impide que las pantallas de siempre retiren un contrato aplazado.

| Permiso | Para qué | Quién lo recibe |
|---|---|---|
| 160 a 165 y 169 | Consultar, preparar, marcar y proponer aplazamientos | Cajero, administrador y quien ya retiraba vencidos |
| 168 | Autorizar y confirmar | Administrador y quien ya retiraba vencidos, menos los perfiles de cajero |
| 166 | Informes y actas | Quien ya retiraba o consultaba vencidos |
| 167 | Motivos, fechas y reglas | Quien ya entra al Centro de Configuración |
| 170 | Comprar los artículos rematados, solo desde el Centro | Administrador (pregunta 074, WCD-REQ-015) |
| 35 (existente) | Lo mismo, y además «Compras Vencidas Almacén» | No cambió |

## 4. Pruebas

| Prueba | Resultado (29 de diciembre de 2026, copia de laboratorio) |
|---|---|
| `php tests/Financiero/remates.php` | 69 de 69, con el usuario del programa y no con el administrador. Todo en una transacción que se deshace. Las sedes 13 y 16 no pueden tener un remate abierto |
| `php tests/Financiero/salida_remate.php` | 42 de 42. Los once casos de la respuesta 072, renovaciones seguidas, otra sucursal, anulación, pagos que fallan, día 31 y bisiesto |
| `node tests/Interfaz/pago_durante_remate.cjs` | 9 de 9 en cada diseño (`ACTUAL=1` para el de siempre). Alguien paga mientras la gerencia prepara el remate |
| `node tests/Interfaz/centro_remates.cjs` | 66 de 66 en cada diseño. Dieciséis combinaciones de tamaño y aumento, sin recortes ni palabras partidas, sin conexión, doble clic, dos personas |
| `node tests/Interfaz/recorrido_remate.cjs` | 31 de 31 en cada diseño. Un contrato de cinco artículos entra a remate, paga un mes, sale, vuelve a los cuatro meses, se aplaza, se remata y se compra. Con `CONTRATO_ID=<id>` sigue el que deja `recorrido_cliente.cjs` |
| `node tests/Interfaz/cierre_remates.cjs` | 30 de 30 en cada diseño. Candidatos por fecha, plantilla y autorización, pagos de 1, 2 y 5 meses con el remate abierto, cinco artículos en una compra, anulaciones en orden, permisos, acta y Excel |
| `node tests/Interfaz/remate_mayores.cjs` | 12 de 12 en cada diseño. Motivos con fecha de revisión, cambio de sucursal, y un contrato mayor desde el Centro hasta su compra |
| `node tests/Rendimiento/remates_antes_despues.cjs` | Compara clics, datos y espera con 100 y 500 contratos |
| Paridad `4-remates`, `4-compras-vencidas`, `1-compras-vencidas`, `4-renovaciones`, `4-anular`, `4-retroventas` y `4-contratos` | Sin diferencias |

Los casos 18, 19, 20, 26, 27, 38 y 39 de la orden están en la prueba de navegador; el resto de los 65, en la financiera.

### Libro de remate mayores (WCD-REQ-019)

`GET libro_remate_mayores` (permiso 36 o 56) reemplaza el libro escrito a mano. Lista las compras tipo 5 de clase `R` de la sede con el contrato escrito en `fk_compra_origen`, por fechas (`desde`, `hasta`; hoy si no se dicen) o por `numero`; `formato=pdf` lo entrega en carta, con totales y firmas. Solo lee. Las anuladas salen marcadas y no suman. Si el número de contrato no existe en la sede, la pantalla lo avisa. Se abre desde Compras Vencidas Almacén Mayores (diseño nuevo). No necesita el SQL del Centro de Remates.

## 5. Activación y reversión

1. Respaldo probado de la base.
2. Las migraciones en el orden de `docs/enterprise/PLAN-DESPLIEGUE-REVERSION.md` §4.1: `2026-12_centro_remates.sql` va de última. Si después se corre `rol_aplicacion.sql` u otra migración, hay que repetirla: `rol_aplicacion.sql` le devuelve al programa la escritura directa en las tablas `remate_*`, y este archivo se la quita y le da a sus funciones acceso a lo nuevo.
3. Agregar al bloque de Laravel en Nginx las rutas del módulo (`php artisan wolfcore:nginx`).

Para apagarlo: `database/sql/reversion/2026-12_centro_remates_revertir.sql`. Quita menús, permisos y disparadores y no borra datos. Ensayada en la copia: apagar, repetir y volver a encender. Al apagarlo, las pantallas de siempre dejan de respetar los aplazamientos; el archivo dice cuántos quedan.

Producción necesita autorización de dirección.
