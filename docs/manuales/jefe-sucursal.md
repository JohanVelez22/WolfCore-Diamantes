# Manual del jefe de sucursal

Para: quien responde por una sede. Perfil en el sistema: **ESTANDAR (4); en modo mayores, ESTANDAR MAYORES (3)**. Las pantallas son iguales en la versión actual (CodeIgniter) y en la nueva (Laravel): este manual sirve para las dos.

Pasos detallados con imágenes de cada función: `docs/GUIA_DE_USO.md` del repositorio Proyectodiamantes (se cita por su número de sección).

Lectura propia: en el sistema no existe un perfil llamado «jefe de sucursal»; el perfil ESTANDAR es el que tiene las tareas de control de una sede (anular, dar de baja, vencidos, ingresos y egresos). Si en su empresa el jefe usa otro perfil, siga el manual de ese perfil.

## Lo que ve en el menú

* Operaciones › Compras › Con Restricción
* Operaciones › Compras › Directa
* Operaciones › Duplicados
* Operaciones › Anular
* Operaciones › Renovaciones › Con Restricción
* Operaciones › Retroventa › Con Restricción
* Operaciones › Venta › Compra Directa
* Operaciones › Separar › Compra Directa
* Operaciones › Abonar › Compra Directa
* Operaciones › Movimientos de Caja › Ingreso
* Operaciones › Movimientos de Caja › Egreso
* Operaciones › Movimientos de Caja › Cierre de Caja
* Operaciones › Vencidos › Imprimir Vencidos
* Operaciones › Vencidos › Retirar Vencidos
* Operaciones › Dar de Baja › Compra Directa
* Operaciones › Modificar › Compra Restricción
* Operaciones › Modificar › Compra Directa
* Consultas › Clientes
* Consultas › Compra Restricción
* Consultas › Compra Directa
* Consultas › Ficha del Cliente
* Consultas › Otras Compraventas
* Informes › Inventario › Con Restricción
* Informes › Inventario › Compra Directa
* Informes › Operaciones Diarias
* Informes › Compras Vencidas › Con Restricción
* Informes › Facturas
* Informes › Compras Vencidas › Retiro Clientes
* Herramientas › Exportar a Plano
* Opciones › Información Punto
* Opciones › Avaluadores
* Vencidos › Retroventas › Con Restricción
* Vencidos › Compras › Directa

## Tareas de control

1. **Todo lo de la caja:** las mismas operaciones del manual del cajero.
2. **Ingresos y egresos:** Operaciones › Movimientos de Caja › Ingreso / Egreso: tercero, concepto, observación y valor. Sale el comprobante.
3. **Anular una operación:** Operaciones › Anular. Busque la operación, revise los datos y confirme con el motivo. La anulación devuelve la caja y el inventario como corresponde. No se anula un separado con abonos activos.
4. **Duplicados:** Operaciones › Duplicados, para reimprimir un documento.
5. **Vencidos:** Operaciones › Vencidos › Imprimir Vencidos y Retirar Vencidos (guía §09). Retirar pasa los contratos vencidos al almacén.
6. **Dar de baja:** Operaciones › Dar de Baja › Compra Directa, con motivo (guía §09).
7. **Modificar una compra:** Operaciones › Modificar (guía §08).
8. **Revisión del día:** Informes › Operaciones Diarias (`F9`) y Consultas › Ficha del Cliente para casos puntuales.
9. **Avaluadores:** Opciones › Avaluadores, para mantener la lista de personas que avalúan en la sede.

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
