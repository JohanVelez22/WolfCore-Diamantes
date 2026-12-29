# Manual del cajero

Para: la persona que atiende la caja de una sede. Perfil en el sistema: **CAJERO (6); en modo mayores, CAJERO MAYORES (5)**. Las pantallas son iguales en la versión actual (CodeIgniter) y en la nueva (Laravel): este manual sirve para las dos.

Pasos detallados con imágenes de cada función: `docs/GUIA_DE_USO.md` del repositorio Proyectodiamantes (se cita por su número de sección).

## Lo que ve en el menú

El menú muestra solo lo que su perfil permite (copia de producción del 2026-12-19):

* Operaciones › Compras › Con Restricción
* Operaciones › Compras › Directa
* Operaciones › Renovaciones › Con Restricción
* Operaciones › Retroventa › Con Restricción
* Operaciones › Venta › Compra Directa
* Operaciones › Separar › Compra Directa
* Operaciones › Abonar › Compra Directa
* Operaciones › Movimientos de Caja › Cierre de Caja
* Gerencia › Avalúo de Joyas
* Gerencia › Pre-vencimientos
* Gerencia › Vitrina y Etiquetas
* Facturación Electrónica › Enviar Factura

## El día de trabajo

1. **Inicio:** entre con su usuario y revise arriba a la derecha que la sede y la fecha de trabajo sean las correctas (`F2` cambia la sede).
2. **Compra (contrato nuevo):** Operaciones › Compras › Con Restricción. Cédula del cliente (si ya existe, sus datos se llenan solos), los artículos con su peso y valor, el plazo, y Terminar. Se imprime el contrato.
3. **Renovación:** Operaciones › Renovaciones › Con Restricción. Número del contrato, meses que paga, Agregar y Terminar. Se imprime la factura (guía §13).
4. **Retroventa (el cliente recupera la prenda):** Operaciones › Retroventa › Con Restricción. Para un abono a capital, marque la casilla de abono: el contrato sigue con el mismo número y la misma fecha de corte, y solo baja el capital. El cliente debe estar al día con los meses.
5. **Venta del almacén:** Operaciones › Venta › Compra Directa. Código o lector de la etiqueta, cédula, valor (no menor que el mínimo del almacén), forma de pago y Terminar (guía §13).
6. **Separado y abonos:** Operaciones › Separar y Operaciones › Abonar. Un separado con abonos no se puede anular: primero se cancela (devolución) o se anulan sus abonos (regla del dueño del 2026-12-22).
7. **Cierre de caja:** Operaciones › Movimientos de Caja › Cierre de Caja. Cuente billetes y monedas por denominación; el sistema muestra la diferencia. Si hay diferencia, escriba una observación de al menos 10 caracteres (el aviso en vivo dice cuántos lleva). Cerrar caja y firmar el comprobante (guía §07).

## Lo que no puede hacer (y quién sí)

* Anular, modificar movimientos, dar de baja o reabrir un cierre: jefe de sucursal o administrador.
* Autorizar aplazamientos, confirmar un remate o comprar los artículos rematados: gerencia o administrador.
* Copias de seguridad, usuarios y configuración: administrador.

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
