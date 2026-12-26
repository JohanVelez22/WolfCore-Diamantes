# Avisos, peticiones y Diamantes AI por WhatsApp y Telegram

Identificadores: **WCD-NOT-001** (avisos), **WCD-REQ-001** (bandeja de peticiones, R-033) y **WCD-AI-002** (Diamantes AI por canal, R-045).
No existen en CodeIgniter. Todo está **apagado por omisión** y, hoy, **solo usa un canal simulado**: ningún mensaje sale del servidor.
Un proveedor real (API oficial de WhatsApp Business o Bot API de Telegram) necesita autorización expresa del dueño.

## 1. Qué había antes (CodeIgniter)

| Pieza | Qué hace | Estado |
|---|---|---|
| `mensajes` / `C_Mensajes` (permiso 88) | WhatsApp a clientes por Meta y SMS por AWS SNS | Sigue en CI; envía de verdad: no se activa |
| `C_TareaAutomaticaWp` y `prevencimientos_enviar` | Recordatorios de vencimiento a clientes | Siguen en CI; envíos reales: no se activan |
| Telegram | No existía | Nuevo, simulado |

Lo nuevo **no escribe a clientes**: solo a administradores y gerencia, y sin datos personales de clientes.

## 2. Avisos a gerencia (WCD-NOT-001)

* `php artisan wolfcore:avisos [--desde=ID] [--en-seco]`, programado cada minuto (`routes/console.php`) solo si `WOLFCORE_AVISOS=1`.
* Lee los eventos nuevos de `dipei.evento` (los escriben CodeIgniter y Laravel) y avisa: anulaciones de retiro, abono, separado y movimiento;
  baja, modificación y corrección de compras; modificación de movimientos; cambio del valor mínimo de venta; modificación de clientes.
  Las anulaciones y bajas salen marcadas como urgentes.
* Un mensaje por operación (los eventos de una misma petición HTTP se avisan una vez). La primera vez solo marca el punto de partida: no manda el historial.
* El texto lleva sede, usuario, fecha y hora de Colombia, número de registro y observación (120 caracteres). **Nunca** nombre, cédula ni teléfono del cliente.
* Destinatarios en el `.env` (no se versionan): `WOLFCORE_AVISOS_DESTINATARIOS="Gerente|whatsapp|573001112233;Admin|telegram|123456789"`.
* Canal: `WOLFCORE_AVISOS_CANAL=simulador` (cualquier otro valor da error a propósito). La bandeja simulada es
  `storage/app/avisos/bandeja_salida.jsonl` (destino enmascarado) y el log `storage/logs/avisos-*.log`.

## 3. Bandeja de peticiones (WCD-REQ-001)

> Desde el 2026-12-26 también llegan aquí las diferencias de caja y las bajas, aunque `WOLFCORE_PETICIONES` esté en 0: `7-reglas-caja-bajas-permisos.md`.

Pantalla `GET /peticiones`: **Peticiones** para administradores y **Mis solicitudes** para los demás (menú lateral del diseño nuevo). Las peticiones ya no se
llenan en un formulario aparte: nacen del proceso normal (§3.1). Apagada con `WOLFCORE_PETICIONES=0` (por omisión).
Necesita la tabla nueva `dipei.peticion` de `database/sql/2026-12_peticiones.sql` (idempotente; aplicada solo en el laboratorio).
No cambia ninguna tabla ni función existente (ADR-002).

| Paso | Quién | Qué pasa |
|---|---|---|
| Pedir | Usuario sin el permiso de la pantalla | Hace el proceso normal y el botón final dice **Enviar a revisión** (§3.1); el motivo es la observación de la pantalla (mínimo 10 caracteres). Se revisa contra la base antes de guardar. Queda **pendiente** con fecha y hora. Si los avisos están prendidos, gerencia recibe "Nueva petición N.º X". |
| Aprobar | Administrador (`admin = 't'`) de la sede activa | Confirma y el cambio **se aplica solo** (decisión de Johan, 22-dic 7:43 p. m.), en nombre del administrador, con la función de la pantalla de origen. Queda **aprobada** con fecha, hora y quién. |
| Rechazar | Administrador | Escribe el motivo; no se cambia nada. Queda **rechazada** con fecha, hora y quién. |
| No se pudo aplicar | Sistema | Si el dato cambió desde que se pidió (otro valor, movimiento ya anulado, fecha fuera del rango del administrador), no se toca nada y queda **No se aplicó** con el motivo. |

Tipos de la versión 1:

| Tipo | Datos | Cómo se aplica (misma lógica que la pantalla de origen) |
|---|---|---|
| Cambiar el valor mínimo de venta | Número y tipo de la compra, valor nuevo | `ModificarComprasService::cambiarValorMinimoAdmin` + evento `deco` "Actualiza deco_valor_min_admin" |
| Cambiar el porcentaje de un contrato (10 %, 5 %, 4 %, 7 %…) | Número y tipo del contrato, porcentaje nuevo | `dipei.fn_compra_modificar` (Modificar compras) con los demás datos iguales y valor 0 para conservar el valor; la función guarda el histórico y el evento "MODIFICA COMPRA". Solo contratos vigentes o para venta, sin renovaciones ni abonos (las mismas reglas de la función) |
| Anular un ingreso o egreso | Número y clase del movimiento | `AnularService::inactivar('movimiento')` = `dipei.fn_movimiento_inactivar`, con la regla de rango de fechas de Anular |
| Anular una operación (desde Anular) | Lo que la pantalla consultó: tipo, número, clase, código, fecha y valor | `AnularService::inactivar(<tipo>)` con la misma `fn_*_inactivar` de la pantalla, el rango de fechas del administrador y la regla A-1 (separado con abonos activos: cancelar primero) |
| Descuento en un retiro (WCD-FIN-014, desde Retroventa) | Contrato, descuento y el sobrecosto de ese día | Deja la aprobación en `dipei.retiro_descuento`; el retiro lo hace después el cajero. Ver `4-retroventas.md` |
| Descuento por días de gracia (WCD-FIN-019, desde Renovaciones) | Contrato, descuento, lo que debe, el corte y los días que lleva | El administrador escribe los días que da. Deja la aprobación en `dipei.prorroga_descuento`; la renovación la hace después el cajero. Ver `4-renovaciones.md` |
| Contrato de valor alto o por el valor sugerido (WCD-FIN-015 y 018, desde Contratos) | Cliente, tipo de contrato y total | Deja la aprobación en `dipei.contrato_alto`; el contrato lo guarda después el cajero. Ver `4-contratos.md` |
| Actualizar datos de un cliente | Documento y los datos que cambian (teléfono, correo, dirección, nombres, apellidos, municipio) | `ClientesService::actualizarPorCedula` + evento `persona` "Modificacion de Cliente" |

Reglas:
* La observación del evento dice "Petición N.º X de *usuario*, aprobada por *administrador*: *motivo*", y el evento queda a nombre del administrador.
* Un administrador no aprueba su propia petición. Solo ve y resuelve las de la sede activa.
* La fila se bloquea al resolver (`SELECT … FOR UPDATE`): dos administradores no aprueban la misma petición.
* El resumen de una petición de cliente no repite datos personales (muestra los 3 últimos dígitos del documento y los campos que cambian).

### 3.1 Modo revisión: la petición nace del proceso normal (WCD-REQ-003)

Pedido de Johan (22-dic 8:11 p. m.): que para el usuario sea hacer el proceso de siempre, que el botón final lo deje "en revisión" y que le llegue el aviso
cuando lo aprueben o lo rechacen; el apartado para aprobar solo lo ve el administrador.

| Pantalla | Permiso que se revisa | Qué queda en revisión |
|---|---|---|
| Anular (`/anular`) | 49 | La anulación de la operación consultada (contrato, factura, movimiento, abono…) |
| Modificar compras, contratos (`/modificar_compras`) | 43 | El porcentaje del contrato (otros cambios de la misma pantalla siguen necesitando el permiso) |
| Modificar compras de almacén (`/modificar_compras_almacen`) | 46 | El valor mínimo de venta |
| Actualizar clientes (`/actualizar_clientes`) | 86 | Los datos del cliente que cambian |

* Middleware `ci.permiso_revision` (`App\Http\Middleware\RequierePermisoORevision`): si el usuario tiene el permiso, todo sigue igual que en CodeIgniter.
  Si no lo tiene y el modo revisión está disponible (bandeja prendida **y** diseño nuevo), deja entrar en modo revisión; si no, niega igual que CodeIgniter.
* En modo revisión la pantalla muestra un aviso "En revisión" y el botón final dice **Enviar a revisión**. Al enviarlo no se toca ningún dato: queda una petición
  pendiente con `peticion_origen` = la pantalla, y sale el mensaje "Enviado a revisión (petición N.º X)…".
* Menú: el administrador ve **Peticiones**. Los demás ven el grupo **Con aprobación** (las pantallas de la tabla que no tienen por permiso) y **Mis solicitudes**.
* Campana: al administrador le sale "Peticiones por aprobar" de su sede; a quien pidió le sale "Respuesta a sus solicitudes" (aprobada ✅, rechazada ❌ con el motivo,
  no se pudo aplicar ⚠️) de primero, hasta que abre Mis solicitudes (`peticion_visto`).
* Sin el diseño nuevo (sin cookie) el HTML y los permisos son idénticos a CodeIgniter: la paridad no cambia.
* Columnas nuevas en `dipei.peticion`: `peticion_origen`, `peticion_visto` (mismo archivo SQL, idempotente).

## 4. Decisiones del dueño

* 22-dic 7:43 p. m.: al aprobar, el cambio se aplica solo.
* 22-dic 8:09 p. m.: "el porcentaje de un contrato" es el % del contrato (10, 5, 4, 7…), columna `compra_sobre`. Se agregó como tipo de petición y
  Diamantes AI por canal reporta los contratos de hoy por porcentaje.
* 22-dic 8:11 p. m.: las peticiones nacen del proceso normal con el botón "Enviar a revisión", y el usuario recibe el aviso de la respuesta (§3.1).
* 22-dic 8:09 p. m.: la activación real de WhatsApp y Telegram queda para las pruebas finales. Falta entonces el proveedor y los números.

## 5. Diamantes AI por WhatsApp y Telegram (WCD-AI-002)

* `php artisan wolfcore:ai-canal telegram 100200300 "¿cómo va la caja?"` simula un mensaje entrante y muestra la respuesta.
* `php artisan wolfcore:ai-canal --resumen-diario` manda el resumen de la mañana; programado a las `WOLFCORE_AI_CANAL_HORA_RESUMEN` (7:30 a. m. por omisión, hora de Colombia).
* Apagado con `WOLFCORE_AI_CANAL=0`. Contactos autorizados con sus sedes: `WOLFCORE_AI_CANAL_CONTACTOS="Gerente|telegram|100200300|13,22"`.
* Responde caja (saldo, entradas y salidas de hoy), contratos nuevos (hoy y mes, y los de hoy por porcentaje: "4 al 10 %, 2 al 5 %"), cartera, almacén, peticiones pendientes y "resumen". Las cifras salen
  de las mismas consultas del tablero (`CifrasTableroService`), con todos los tipos de compra (vista de gerencia). No hay fórmulas nuevas.
* Rechaza operaciones ("anula…", "modifica…") y remite a WolfCore o a Peticiones. No busca clientes ni manda datos personales.
* A un número no autorizado no le responde (no le confirma que el servicio existe); queda en `storage/logs/asistente-*.log`.

## 6. Pruebas

* `tests/Feature/Avisos/AvisosGerenciaTest.php` (7), `tests/Feature/Peticiones/PeticionesTest.php` (12), `tests/Feature/Asistente/AsistenteCanalTest.php` (4).
* Recorrido real en el laboratorio (`diamond_app_prueba`): la cajera pidió subir el valor mínimo de un contrato, el administrador aprobó, el valor y el evento
  quedaron a su nombre con la observación de la petición; luego se devolvió el valor original. También se cambió el porcentaje de ese contrato de 10 % a 5 % y de vuelta a 10 % por dos peticiones: valor,
  vencimiento y caja quedaron iguales y cada cambio dejó su evento "MODIFICA COMPRA" a nombre del administrador.
* Modo revisión en el laboratorio (22-dic): la cajera sin permiso 86 cambió el teléfono de un cliente sintético en Actualizar clientes, el botón dijo "Enviar a revisión",
  el administrador aprobó y la campana de la cajera mostró "N.º 37 aprobada ✅". Capturas en project-files `capturas/2026-12-22/modo-revision/`.

## 7. Cómo probarlo en local

1. Aplicar `database/sql/2026-12_peticiones.sql` en la base `_prueba` (como postgres).
2. En el `.env` de la instancia: `WOLFCORE_PETICIONES=1`, y si se quieren ver los avisos simulados `WOLFCORE_AVISOS=1`, `WOLFCORE_AVISOS_DESTINATARIOS=...`,
   `WOLFCORE_AI_CANAL=1`, `WOLFCORE_AI_CANAL_CONTACTOS=...` (números inventados).
3. Entrar con un usuario sin el permiso 86 (o 49, 43, 46), activar el diseño nuevo (`/interfaz_nueva`), hacer el proceso en la pantalla y pulsar **Enviar a revisión**.
   Luego entrar como administrador y abrir **Peticiones**. Para los avisos: `php artisan wolfcore:avisos --en-seco`.
