# Diamantes AI (solo consulta) · WCD-AI-001

No existe en CodeIgniter: es una función nueva de la versión Laravel. Está dentro de la vista previa del diseño nuevo (cookie `wc_interfaz=nueva`, se activa en `/interfaz_nueva`).

## Qué hace

Una burbuja en forma de diamante, abajo a la derecha, abre un panel de conversación (WCD-UX-038). Se comporta como el asistente de WolfCore Dev:

* Se arrastra con el ratón o el dedo, o se mueve con las flechas, y recuerda el lugar en ese navegador. Sin moverla, queda encima de la barra de Guardar o Confirmar.
* Se pone traslúcida según lo que tenga debajo: 40 % sobre un cuadro, 25 % sobre un botón o un campo, 15 % sobre texto. En pantallas táctiles no baja del 35 %, porque no hay ratón que le devuelva el color.
* El clic sobre un botón o un campo tapado llega a ese botón. Si el puntero se detiene 0,8 segundos encima, la burbuja recupera el color y se puede abrir o mover.
* Queda por debajo de las ventanas de confirmación.

Prueba: `tests/Interfaz/burbuja_ai.cjs`. Responde:

| Pregunta (ejemplos) | De dónde sale la respuesta | Permiso que exige |
|---|---|---|
| "¿Cuál es el saldo en caja?", "ingresos del día" | Las mismas cifras del tablero (`DashboardController::datosTablero`) | 58 (caja) |
| "¿Cuántos contratos vencen esta semana?", "vencidos", "remate" | Cifras de cartera del tablero | Los de cartera del tablero por tipo de compra |
| "¿Cuántos contratos nuevos llevamos este mes?", "renovaciones", "ventas" (WCD-AI-003) | "Operaciones del mes" del tablero | 58 (caja) |
| "Compara las ventas de este mes con el anterior", "mes pasado" (WCD-AI-003) | `DashboardController::comparacionMes`: las mismas consultas de caja del tablero, del 1 a la fecha de trabajo frente al mismo corte del mes anterior. Solo resta y porcentaje: no proyecta | 58 (caja) |
| "Genera un informe gerencial del mes", "resumen" (WCD-AI-003) | Caja, operaciones, cartera y almacén juntos; solo las partes que el perfil puede ver | Los de cada parte |
| "¿Cómo está el almacén?", "separados" | Cifras de almacén del tablero | Los de almacén del tablero |
| "buscar el contrato 1234", "cliente Pérez", "cierre de caja" | La búsqueda global Ctrl+K (`BusquedaGlobalController::resultados`) | Los mismos de la búsqueda global |
| "¿Cómo renuevo un contrato?", "pasos para el cierre" | Renglones de los manuales por perfil (`docs/manuales/*.md`) | Ninguno (texto de los manuales) |

Si el perfil no tiene el permiso, responde que no puede mostrar esas cifras. No calcula nada nuevo: repite las cifras que ya muestra el tablero.

## Cifras por sucursal, por fechas y en archivo (WCD-AI-004)

| Pregunta (ejemplos) | Qué responde | Permiso |
|---|---|---|
| "Caja de hoy de todas las sucursales" | Ingresos, egresos y saldo de cada sede, con total | 58 |
| "¿Cuántos contratos y renovaciones hizo cada sucursal este mes?" | Cantidad y valor por sede (también retroventas, ventas, abonos a separado y compras directas) | 58 |
| "Contratos vigentes de D04", "almacén de cada sede" | Estado de este momento; no existe para una fecha pasada, y lo dice | Los de cartera y almacén |
| "¿Quién le debe a quién?" | Dinero entre sucursales sin cerrar (ver [4-cuentas-entre-sedes](4-cuentas-entre-sedes.md)) | 150; de todas las sedes, 152 |
| "Renovaciones de noviembre por sucursal en Excel" (o "en PDF", "en TXT") | Lo mismo, y descarga el archivo | Los del tema |

* **Quién ve qué sede.** El administrador (`admin = 't'`), todas las de su lista. Cualquier otro usuario, solo la sede en la que está trabajando. Sin el permiso 5 se suman solo las compras de menores, y la respuesta lo dice.
* **Fechas:** hoy, ayer, esta semana, la semana pasada, últimos N días, un mes, "de octubre a noviembre", "del 1 al 15 de diciembre", 05/12/2026, un año. Máximo un año por pregunta. Sin fecha: la caja es la de hoy y las operaciones, las del mes.
* **No inventa.** Las cifras salen siempre de `CifrasTableroService` (las consultas del tablero). El intérprete solo decide qué consultar. Si la fecha no existe, la sede no se reconoce o no hay una fuente (utilidad, ganancia, proyección), lo dice. Si una palabra no cambió la consulta ("contratos de María"), avisa que no la tuvo en cuenta y no descarga el archivo solo.
* **Archivos:** `GET diamantes_ai/archivo`. El enlace no se da por bueno: vuelve a validar temas, fechas, sedes y permisos, y consulta otra vez. Usa `XlsxSimple` y la FPDF del programa. Trae el detalle por contrato sin datos del cliente, hasta 5.000 registros; en el PDF, hasta 200. Si se corta, lo dice.
* **"Todas las sucursales"** son las que tuvieron caja en el periodo o en los 60 días anteriores; las demás se nombran al final.
* **Modelo de IA:** entraría como otro `App\Support\Asistente\Interprete`. Recibiría la pregunta, nunca las cifras, y lo que devuelva pasaría por las mismas validaciones. No está construido: espera autorización del dueño.

Archivos: `ConsultaSedesService` (cifras y permisos), `InterpreteReglas`, `Periodo`, `ContextoConsulta`, `Consulta`, `RedactorSedes`, `ArchivoConsulta`. Pruebas: `tests/Unit/InterpreteReglasTest.php` y `tests/Feature/Asistente/ConsultaSedesTest.php`. En la copia anonimizada (2026-12-26), 168 cifras de contratos y renovaciones de 6 periodos contra `dipei.compra` y `dipei.prorroga`, y 21 de caja contra `dipei.caja`: 0 diferencias.

## Lo que no hace (límites del dueño)

* No anula, no modifica saldos, no registra operaciones, no envía mensajes ni facturas. Si la pregunta pide una operación ("anula", "borra", "registra", "cambia el saldo", "envía"…) responde que solo consulta, sin consultar ningún dato.
* No llama servicios externos. El único proveedor es `simulador` (plantillas en `App\Support\Asistente\SimuladorLocal`, sin red). Cualquier otro valor de `WOLFCORE_ASISTENTE_PROVEEDOR` hace fallar la consulta a propósito: conectar un proveedor de IA externo necesita autorización del dueño y, aun así, solo recibiría los datos ya filtrados por permisos.
* Solo enlaza acciones GET (abrir una pantalla); nunca envía formularios.

## Trazabilidad

Cada consulta queda en `storage/logs/asistente-AAAA-MM-DD.log` (canal `asistente`): usuario, sede, intención, proveedor, pregunta y cantidad de resultados. Se conserva 365 días (`WOLFCORE_ASISTENTE_DIAS_REGISTRO`).

## Configuración

* `WOLFCORE_ASISTENTE=0` apaga el panel y la ruta (404).
* `WOLFCORE_ASISTENTE_PROVEEDOR=simulador` (único valor permitido hoy).

## Ruta y archivos

* `GET diamantes_ai/consulta?q=` (solo AJAX/JSON, con sesión). `routes/ci/7-diamantes-ai.php`.
* `app/Http/Controllers/Asistente/DiamantesAiController.php`, `app/Support/Asistente/` (Intencion, Manuales, Proveedor, SimuladorLocal).
* Panel: `resources/views/ci/parciales/diamantes_ai.blade.php` (todo el texto se pinta con `textContent`).
* Pruebas: `tests/Feature/Asistente/DiamantesAiTest.php`.

## Pendiente

* Proveedor de IA real: espera autorización del dueño (proveedor, costo y qué datos puede recibir).
* Cifras por empleado, por clase de artículo o de operaciones anuladas: hoy avisa que no las separa.
