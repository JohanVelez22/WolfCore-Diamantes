# Manual del usuario de consulta

Para: auditores, contadores o personal que solo revisa. Perfil en el sistema: **CONSULTA (8); en modo mayores, CONSULTA MAYORES (7)**. Las pantallas son iguales en la versión actual (CodeIgniter) y en la nueva (Laravel): este manual sirve para las dos.

Pasos detallados con imágenes de cada función: `docs/GUIA_DE_USO.md` del repositorio Proyectodiamantes (se cita por su número de sección).

## Lo que ve en el menú

* Consultas › Clientes
* Consultas › Compra Restricción
* Consultas › Compra Directa
* Consultas › Ficha del Cliente
* Consultas › Otras Compraventas
* Informes › Inventario › Con Restricción
* Informes › Inventario › Compra Directa
* Informes › Operaciones Diarias
* Informes › Compras Vencidas › Con Restricción
* Informes › Compras Vencidas › Con Restricción M

Este perfil no registra operaciones: solo consulta clientes, contratos, inventarios y la caja del día. Útil para revisar sin riesgo de cambiar nada.

## Atajos que sirven en todas las pantallas

| Tecla | Qué hace |
|---|---|
| `Ctrl+K` | Buscar contratos, clientes o pantallas |
| `/` | Buscar en el menú |
| `?` | Ver todos los atajos |
| `F2` | Cambiar de negocio (sede) |
| `F4` | Buscar un documento |
| `F7` / `F8` | Consulta de compras vigentes / del almacén |
| `F9` | Caja del día (Operaciones Diarias) |
| `F10` | Información del punto |
| `Esc` | Cerrar la ventana abierta |

## Si algo sale mal

* **Una operación no se guardó:** el sistema deshace todo; no queda nada a medias. Repita la operación una sola vez y revise en Consultas que no quedó doble.
* **Doble clic o se fue la conexión:** el sistema descarta el segundo envío del mismo formulario. Revise en Consultas antes de repetir.
* **El día ya está cerrado:** no se pueden registrar ni corregir movimientos de esa fecha. Un administrador puede reabrir el cierre con un motivo.
* **Un mensaje que no entiende:** tome una captura de la pantalla completa (con la hora) y envíela al administrador.
