# Instalación en una sucursal

Procedimiento para la prueba piloto en **una sola sucursal** y, después, para las demás. **Producción no está autorizada**: esto se usa el día en que dirección lo autorice por escrito. El programa es uno solo en el servidor; en la sucursal no se instala nada más que el navegador, la impresora y la cámara.

El detalle del servidor está en `PLAN-DESPLIEGUE-REVERSION.md` y `CONVIVENCIA-DESPLIEGUE.md`. Las pruebas con equipos, en `LISTA-PRUEBAS-FISICAS.md`.

## 1. Una semana antes

| Paso | Quién | Listo |
|---|---|---|
| Elegir la sucursal piloto y una persona responsable en ella | Dirección | ☐ |
| Copia **reciente** de producción restaurada en una base terminada en `_prueba`, y pruebas completas sobre ella | Técnico | ☐ |
| Ensayo completo en esa copia: aplicar los SQL en su orden, abrir el programa, hacer una operación de cada tipo y revertir | Técnico | ☐ |
| Revisar los usuarios de la sucursal: cada persona con su cuenta y su perfil (§3) | Dirección y técnico | ☐ |
| Practicar con los manuales de Contratos, Renovaciones y Remates en la copia de prueba | Personas de la sucursal | ☐ |
| Pasar la lista de pruebas físicas en los equipos de esa sucursal | Técnico y sucursal | ☐ |

## 2. Cada equipo de la sucursal

1. Chrome o Edge actualizado. La dirección del programa debe abrir con **https**: sin eso, el navegador no ofrece la cámara.
2. Acceso directo en el escritorio a la dirección del programa. Zoom del navegador en 100 %; si la persona lo necesita más grande, hasta 200 % funciona.
3. Fecha, hora y zona horaria correctas (Bogotá).
4. Impresora de 80 mm como predeterminada para tiquetes: papel de 80 mm, escala 100 %, márgenes en «Ninguno», sin encabezado ni pie del navegador.
5. Cámara conectada. El permiso se da una sola vez, cuando el navegador lo pide.
6. Ventanas emergentes permitidas para la dirección del programa: los comprobantes abren en otra pestaña.

## 3. Permisos que se revisan antes de abrir

| Persona | Perfil | En los tres módulos |
|---|---|---|
| Cajera | CAJERO | Contratos y renovaciones normales. En remates prepara y registra aplazamientos; no confirma ni compra |
| Jefe de sucursal | ESTANDAR | Lo anterior, confirma remates y compra vencidos |
| Administrador | ADMINISTRADOR | Aprueba, autoriza, confirma y compra los artículos rematados desde el Centro (permiso 170) |
| Consulta | CONSULTA | Solo mira |

Solo la cuenta «administrador» es administradora. Se comprueba en **Usuarios** antes de abrir.

## 4. El día de la publicación

Fuera del horario de caja, con la caja de todas las sucursales cerrada: la base es la misma para todas.

1. Respaldo y **prueba de restauración** (`PLAN-DESPLIEGUE-REVERSION.md` §3). Si falla, se cancela.
2. Archivos SQL en el orden de `PLAN-DESPLIEGUE-REVERSION.md` §4.1. `2026-12_centro_remates.sql` va de última.
3. Publicar las etiquetas de los dos repositorios juntas. Nunca uno solo.
4. Activar las rutas por fases (§4 del mismo plan). El bloque de rutas es del servidor: vale para todas las sucursales a la vez. Para que el piloto sea de una sola, las demás siguen usando la dirección anterior y la sucursal piloto entra por una dirección propia, con su bloque de rutas, sobre la misma base. Esa dirección se ensaya antes en la copia de prueba.
5. Revisar con un usuario de cada perfil que ve solo lo suyo.

**Atención:** aunque las demás sucursales sigan en las pantallas anteriores, los cambios de la base son para todas. Las pantallas anteriores ya se compararon con esa base y dan lo mismo.

## 5. Primer día en la sucursal

| Hora | Qué se hace | Qué debe pasar |
|---|---|---|
| Antes de abrir | Entrar con cada usuario | Cada uno ve su sucursal y su menú |
| Primer contrato | Se hace acompañado, con foto e impresión | Contrato, tiquete, caja e inventario iguales |
| Primera renovación | Se compara el valor con el cálculo a mano | Igual |
| Mediodía | Cuadre parcial de caja | Sin diferencia |
| Cierre | Cierre de caja y `php artisan wolfcore:integridad` | Sin hallazgos nuevos |

## 6. Cuándo se detiene el piloto

Se vuelve atrás primero y se investiga después si pasa cualquiera de estas cosas:

* Una diferencia de dinero que no se explique en el momento.
* Un contrato, pago o comprobante repetido o perdido.
* Más de 15 minutos sin poder atender clientes.

Para volver atrás se quitan las rutas de la dirección del piloto (nivel 1 de `PLAN-DESPLIEGUE-REVERSION.md` §5): la sucursal sigue en las pantallas anteriores, con lo que ya registró.

## 7. Cuándo se pasa a las demás

Propuesta para que dirección la apruebe: dos semanas seguidas, con al menos un cierre de mes o de quincena, sin diferencias de dinero y con todos los puntos de `LISTA-PRUEBAS-FISICAS.md` aprobados. Después, una sucursal por día, repitiendo los puntos 2, 3 y 5.
