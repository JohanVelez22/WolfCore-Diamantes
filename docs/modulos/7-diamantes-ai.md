# Diamantes AI (solo consulta) · WCD-AI-001

No existe en CodeIgniter: es una función nueva de la versión Laravel. Está dentro de la vista previa del diseño nuevo (cookie `wc_interfaz=nueva`, se activa en `/interfaz_nueva`).

## Qué hace

Un botón "Diamantes AI" abajo a la derecha abre un panel de conversación. Responde:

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
* Preguntas con fechas o comparaciones entre periodos: se agregan cuando cada indicador tenga su fuente validada.
