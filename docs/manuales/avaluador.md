# Manual del avaluador

Para: quien revisa y valora las joyas. Perfil en el sistema: **no tiene un perfil propio**. Las pantallas son iguales en la versión actual (CodeIgniter) y en la nueva (Laravel): este manual sirve para las dos.

Pasos detallados con imágenes de cada función: `docs/GUIA_DE_USO.md` del repositorio Proyectodiamantes (se cita por su número de sección).

En el sistema el avaluador **no es un usuario que inicia sesión**: es una persona de la lista Opciones › Avaluadores que se elige al hacer una compra, para que quede registrado quién avaluó. La compra la registra el cajero con su propio usuario.

## Lo que hace el avaluador en el sistema

1. **Al hacer una compra:** el cajero elige al avaluador en el formulario. Si no aparece, el jefe de sucursal lo agrega o lo habilita en Opciones › Avaluadores.
2. **Valor sugerido por el oro:** el formulario de compra sugiere el valor según el peso, la pureza y los precios del oro vigentes (la cinta de la barra superior). El avaluador decide el valor final.
3. **Precios del oro:** los fija un administrador en Gerencia › Avalúo de Joyas (guía §02).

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
