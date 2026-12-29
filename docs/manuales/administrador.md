# Manual del administrador y gerente

Para: los dueños y la gerencia. Perfil en el sistema: **ADMINISTRADOR (2); en modo mayores, ADMINISTRADOR MAYORES (1)**. Las pantallas son iguales en la versión actual (CodeIgniter) y en la nueva (Laravel): este manual sirve para las dos.

Pasos detallados con imágenes de cada función: `docs/GUIA_DE_USO.md` del repositorio Proyectodiamantes (se cita por su número de sección).

Lectura propia: el perfil ADMINISTRADOR cubre administración y gerencia (Gerencia, Usuarios, Configuración, Copias de Seguridad). Si quiere separar «gerente» de «administrador», hoy haría falta un perfil nuevo (decisión del dueño).

## Lo que ve en el menú (además de todo lo del jefe de sucursal)

* Consultas › Compra Directa M
* Consultas › Compra Restricción V
* Facturación Electrónica › Enviar Factura
* Facturación Electrónica › Pendientes en Mekano
* Gerencia › Análisis Gerencial
* Gerencia › Avalúo de Joyas
* Gerencia › Flujo de Caja
* Gerencia › Indicadores y Metas
* Gerencia › Oro en Desuso
* Gerencia › Pre-vencimientos
* Gerencia › Score de Clientes
* Gerencia › Vitrina y Etiquetas
* Herramientas › Copias de Seguridad
* Herramientas › Estado del Sistema
* Herramientas › Eventos
* Herramientas › Precios Almacén
* Informes › Acumulado Usuario
* Informes › Compras Vencidas › Con Restricción M
* Informes › Compras Vencidas › Con Restricción V
* Informes › Inventario › Compra Directa M
* Informes › Inventario › Con Restricción M
* Informes › Inventario › Con Restricción V
* Opciones › Centro de Configuración
* Opciones › Parámetros Planos
* Opciones › Plan de Cuentas
* Operaciones › Abonar › Compra Directa M
* Operaciones › Dar de Baja › Compra Directa M
* Operaciones › Modificar › Clientes
* Operaciones › Modificar › Movimientos
* Operaciones › Movimientos de Caja › Movimientos M
* Operaciones › Separar › Compra Directa M
* Usuarios
* Vencidos › Retroventas › Con Restricción V

## Remates

En **Operaciones › Remates** autorizas los aplazamientos, confirmas el remate y compras los artículos rematados, uno por uno o varios juntos. La compra queda con tu nombre, la fecha y el precio. Pasos: [Manual de Remates](remates.md).

## Gerencia (guía §02 a §06)

* **Avalúo de Joyas:** precios del oro por pureza; la cinta de precios de la barra superior se actualiza con ellos.
* **Análisis Gerencial, Indicadores y Metas, Flujo de Caja:** cifras del periodo por sede, con exportación a Excel y PDF.
* **Score de Clientes y Pre-vencimientos:** clientes por comportamiento de pago y contratos por vencer. El envío de avisos por SMS o WhatsApp **no está activo** en la versión nueva.
* **Vitrina y Etiquetas, Precios Almacén:** artículos para la venta y sus precios.
* **Oro en Desuso:** artículos para fundición.

## Administración (guía §11 y §12)

* **Usuarios:** crear, editar, bloquear y desbloquear. Cada usuario hereda los permisos de su perfil.
* **Permisos de mayores y de vehículos:** las prórrogas y las entregas de esos tipos piden el permiso del tipo. Los perfiles Administrador, Estándar y Cajero no lo tienen: se entra con el usuario escrito en MAYÚSCULAS, que usa el perfil de mayores.
* **Centro de Configuración:** ajustes del sistema (vencimientos, conceptos, remate semanal, etc.). Cada cambio queda en el historial.
* **Plan de Cuentas y Parámetros Planos:** contabilidad y archivos planos.
* **Eventos:** auditoría de quién hizo qué y cuándo.
* **Copias de Seguridad:** crear, verificar, probar restauración y descargar. Descargar exige el permiso 102: ver `docs/enterprise/MATRIZ-PERMISO-102.md` antes de decidir quién lo tiene.
* **Reabrir un cierre de caja:** en Cierre de Caja, con motivo de al menos 10 caracteres.
* **Modificar movimientos:** Operaciones › Modificar › Movimientos, con motivo; queda el antes y el después en Eventos (guía §07).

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

## Contar el inventario con QR

1. Imprima las etiquetas en Gerencia › Vitrina y Etiquetas, con la opción **Código QR**, y péguelas.
2. En Informes › Inventario › **Contar con QR** pulse **Empezar el conteo**. «Solo el almacén» es lo normal.
3. Pulse **Leer con la cámara** y pase cada etiqueta. También sirve un lector de mano o digitar el número. Varias personas pueden contar a la vez.
4. Si dice **No se contó**, aparte el artículo y revise lo que indica.
5. Al final, **Cerrar el conteo**. Lo que no se leyó queda en **Artículos que Faltan**. Nada sale del inventario por eso.
