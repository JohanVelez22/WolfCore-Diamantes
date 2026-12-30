# Traslado de artículos entre sedes y artículos que faltan

Respuestas de Johan Velez del 2026-12-26 (`docs/enterprise/BUSINESS-RULES.md`): **R-018** (WCD-REQ-007) y **R-017** (WCD-REQ-008). Ninguna de las dos existe en CodeIgniter ni en el programa original.
Viven en `database/sql/2026-12_inventario_traslados_faltantes.sql`. Sin ese archivo todo sigue como antes y las pantallas avisan que falta.

## 1. Traslado de artículos

Pantalla: Informes › Inventario › Traslado de Artículos (`traslado_articulos`, permiso 157; lo recibe quien ya vende compra directa).

| Paso | Quién | Qué pasa |
|---|---|---|
| Entregar | La sede que tiene el artículo | Marca los artículos, la sede y quién los lleva. Sale un comprobante de 80 mm para firmar |
| En camino | Nadie | No se vende, no se separa ni se da de baja en ninguna sede, y no aparece disponible |
| Recibir | La sede de destino | Deja marcado solo lo que llegó. Lo demás sigue en camino con la novedad escrita |
| Vender, separar, abonar | La sede que lo recibió | El dinero, la factura y el separado quedan en esa sede |
| Anular la entrega | La sede que entregó | Lo que sigue en camino vuelve a donde estaba, con motivo |
| Devolver | La sede que lo tiene | Es otra entrega, hacia la sede de origen |

Decisiones:

* **La compra no cambia de sede.** Conserva número, fotos, valor e historia. `dipei.articulo_traslado_detalle` dice dónde está y `dipei.articulo_fuera` lo resume. Por eso los informes de contabilidad y los precios los sigue llevando la sede de origen.
* Dos sedes pueden tener el mismo número. La consulta, la venta y el separado avisan y dejan elegir; se trabaja con el id de la compra.
* Solo viajan compras directas PARA VENTA, sin una baja por aprobar. Una sede de solo consulta no entrega ni recibe.
* Fuera de su sede un artículo solo se vende o se separa. Para darlo de baja o mandarlo a oro en desuso primero se devuelve.
* Registrar un traslado no mueve dinero de las cajas ni crea deuda entre sedes. Decisión del dueño (065 A): la sede que vende no le debe nada a la de origen.
* La base lo exige con disparadores en `dipei.compra` y `dipei.retiro_detalle`, así que CodeIgniter tampoco puede vender lo que está en otra sede. Lo recibido se vende desde Laravel: CodeIgniter no lo encuentra en la sede que lo recibió (D-22).

**Apagado por R-076 (WCD-REQ-018, 2026-12-30):** cada sede vende solo lo que compró, como en el programa original, donde no existe el traslado. El menú 157 nace apagado y `fn_articulos_entregar` rechaza las entregas; solo deja recibir, anular o devolver a su sede lo que ya estuviera trasladado. Los faltantes del conteo siguen encendidos.

* Por qué: el traslado no escribe nada en el archivo plano y la venta descuenta la cuenta de inventario de la sede que vende, no la de la sede que compró.
* Encenderlo exige antes una decisión con el contador: `UPDATE dipei.menu SET menu_estado = true WHERE menu_id = 157;`. Repetir el SQL conserva el estado que tenga, así que una copia donde ya estaba encendido se apaga con la misma orden y `false`.

## 2. Artículos que faltan

Pantalla: Informes › Inventario › Artículos que Faltan (`faltantes_inventario`, permiso 158; lo recibe quien ya ve los conteos).

* Lo que no apareció en el **último conteo cerrado** de cada sede queda «Por explicar». Los conteos se siguen haciendo igual, desde la aplicación del celular.
* La oficina o la sede anotan lo que van averiguando. **Solo un administrador** escribe la explicación final: qué pasó, quién lo explicó y el detalle. También puede volver a abrirlo.
* No bloquea, no saca el artículo del inventario y no le cobra a nadie. Si hay que darlo de baja, se pide en Dar de Baja con su aprobación.
* Si el conteo siguiente lo encuentra, deja de estar pendiente. La historia no se borra.
* Recordatorio de contar cada `conteo_inventario_dias` (30; con 0 no avisa), en el Centro de Configuración. Es un aviso, no una obligación.
* Cada sede cuenta lo que tiene: lo recibido entra, lo entregado y lo que va en camino no.

## 3. Activación

1. `2026-12_inventario_traslados_faltantes.sql` como `postgres`, **después** de `2026-11_integridad_dinero.sql`, `2026-12_peticiones.sql` y `2026-12_reglas_caja_bajas_permisos.sql`. Se puede repetir. Cambia `fn_separado_nuevo`, `fn_abono_nuevo` y `fn_nuevo_inventario`: si se repite un archivo que las reinstala, hay que repetir este.
2. Otra vez `rol_aplicacion.sql` de Proyectodiamantes.
3. Volver a iniciar sesión: el menú y los permisos se cargan al entrar.
4. En Nginx, a Laravel: `traslado_articulos`, `traslado_articulos_comprobante`, `traslado_articulos_entregar`, `traslado_articulos_recibir`, `traslado_articulos_anular`, `faltantes_inventario` y `faltante_registrar`.
5. Publicar a la vez Proyectodiamantes: comparte `consultaCompras.js` y `ventaInfo.js`.

Reversión: primero devolver a su sede lo que esté fuera; después apagar los menús 157 y 158 y revertir los commits. Las tablas se pueden dejar.

## 4. Pruebas

* `tests/Feature/Informes/TrasladosFaltantesTest.php` (PostgreSQL, base sintética).
* Paridad de consultas, ventas, separados, baja, vitrina, tablero, oro en desuso e inventario: igual cuando no hay artículos trasladados.
* Navegador: `node tests/Interfaz/traslados_faltantes.cjs` (`ACTUAL=1`, `MOVIL=1`, `CI_URL=...`).
