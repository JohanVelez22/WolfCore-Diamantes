# Centro de Automatizaciones (WCD-AUT-001)

Pantalla nueva (no existe en CodeIgniter): `GET /automatizaciones`, solo para administradores (`admin = 't'`). En el diseño nuevo sale en el menú
lateral como **Automatizaciones**. Pedido de la orden del dueño del 23-dic (§6).

## Qué muestra

* Cada tarea automática de WolfCore con: qué hace, dónde corre (Programador de tareas del servidor con CodeIgniter, programador de Laravel o a mano),
  frecuencia, estado (Programada, Apagada, La programa el servidor, Se corre a mano, Requiere autorización), última y próxima ejecución en hora de Colombia
  y el comando.
* Indicadores arriba: total, programadas, a mano o apagadas, las que esperan autorización y los errores del historial.
* Historial: las ejecuciones del programador de Laravel (`routes/console.php` las anota con `AutomatizacionesService::seguir`) y las simulaciones de la pantalla,
  en `storage/logs/automatizaciones.jsonl` (`WOLFCORE_AUTOMATIZACIONES_HISTORIAL`). No crea tablas en `dipei`.
* La última copia de seguridad sale de la tabla de respaldos (`Respaldos::estado`).

## Simular

El botón **Simular** corre la tarea EN SECO y muestra su salida: `wolfcore:tareas <tarea>` sin `--ejecutar`, o `wolfcore:avisos --en-seco`.
Nunca ejecuta de verdad. Lo que hace envíos reales (recordatorios por SMS/WhatsApp, facturación, DIAN, Mekano) no se puede simular aquí y queda marcado
"Requiere autorización".

## Inventario actual

| Tarea | Dónde corre hoy | Estado |
|---|---|---|
| Copia de seguridad diaria | Programador de tareas del servidor (CodeIgniter) | La programa el servidor |
| Comprobar el último respaldo, limpieza, restauración de prueba | A mano o Programador de tareas | Se corre a mano |
| Alerta de respaldo atrasado | Pantalla Copias de Seguridad y comando | Se corre a mano |
| Remate semanal | Programador de tareas del servidor (CodeIgniter) | La programa el servidor |
| Fotos de almacén heredadas | A mano, una vez | Se corre a mano |
| Avisos a gerencia | Programador de Laravel, cada minuto | Apagada (`WOLFCORE_AVISOS`) |
| Resumen de la mañana de Diamantes AI | Programador de Laravel, 7:30 a. m. | Apagada (`WOLFCORE_AI_CANAL`) |
| Recordatorios de vencimiento por SMS y WhatsApp | CodeIgniter | Requiere autorización |
| Facturación electrónica, DIAN y Mekano | CodeIgniter | Requiere autorización |

Pasar una tarea del Programador de tareas de CodeIgniter al de Laravel es decisión del dueño (CONVIVENCIA-DESPLIEGUE.md §3): se programa una sola de las dos.

## Pruebas

`tests/Feature/Automatizaciones/AutomatizacionesTest.php` (4): solo el administrador entra; simular llama el comando en seco y queda en el historial;
lo bloqueado y lo que pide un cajero no se ejecuta; próxima ejecución en hora de Colombia y nada si la tarea está apagada.
