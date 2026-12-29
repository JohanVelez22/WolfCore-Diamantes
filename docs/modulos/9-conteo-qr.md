# Contar con QR y etiquetas de almacén (WCD-REQ-017)

| | |
|---|---|
| Estado | Verificado en laboratorio (2026-12-29). Falta probar con celular, lector de mano e impresora reales |
| Riesgo | Medio: escribe conteos; no toca dinero ni el estado de los artículos |
| Permisos | 171 «Contar con QR» (lo recibe quien ya ve los conteos, 87). Leer en Venta y Separar: los de esas pantallas |

## 1. Lo que había y por qué dejó de servir

* **Etiqueta con QR** (`imprimibles/C_Imprimibles::estiquerContrato`, ruta `estiquer`): sigue funcionando. Su QR abre `…/i?c=<compra_id>`.
* **Aplicación del celular** (`SQLInventarioAPP.sql`: `dipei.inventario`, `inventario_detalle`, `fn_nuevo_inventario`): era la única que abría, leía y cerraba conteos. El programa web solo mostraba el informe (87). El código de esa aplicación no está en el proyecto y sus últimas lecturas son de abril de 2022.
* La dirección del QR cambió de `diamondpei.com/i?c=` a `diamondpei.com/diamond_nuevo/i?c=`: una etiqueta vieja apunta a la dirección anterior.
* Al leer la etiqueta con la cámara sin haber entrado, el programa mandaba al inicio y perdía el artículo.
* El QR de Vitrina y Etiquetas solo llevaba el número de la compra, que se repite entre sedes y entre tipos.

## 2. Qué hace ahora

* **Informes › Inventario › Contar con QR** (`conteo_qr`). Uno abierto por sede; varias personas leen a la vez. Se cuenta solo el almacén (tipos 2 y 5, por defecto) o también los contratos.
* Se lee con la cámara, con una foto del código, con un lector de mano USB (también con el teclado en español) o digitando el número. Si hay varios con ese número, se elige.
* Cada lectura responde: contado, ya contado, o por qué no se cuenta (otra sede, en camino, ya salió del inventario, contrato en un conteo de almacén). Lo que entró después de abrir se agrega. Una lectura se puede quitar.
* **Cerrar**: lo no leído pasa a Artículos que Faltan (ficha [8](8-traslados-y-faltantes.md)). No saca nada del inventario ni le cobra a nadie. **Descartar**, con motivo: no deja faltantes.
* Un conteo de solo almacén reemplaza los faltantes del almacén y deja los de contratos como estaban.
* **Venta** y **Separar**: «Leer QR», o el lector de mano sobre el campo del número. Si el artículo es de otra sede o de otro tipo, lo dice.
* **Vitrina y Etiquetas**: el QR lleva la dirección de la etiqueta individual. El código de barras sigue con el número.
* Leer la etiqueta con la cámara del celular sin haber entrado: al entrar se abre ese artículo.
* Los conteos de 2021 y 2022 que quedaron abiertos no se tocan.

La cámara en vivo exige **HTTPS** (o `localhost`). Sin él queda «Tomar foto del código». La imagen se lee en el equipo: no se guarda ni se envía. Con la cámara, el código de barras solo se lee en los navegadores que traen lector propio (Android); el QR, en todos.

## 3. Implementación

* SQL `database/sql/2026-12_conteo_qr.sql`: tabla `inventario_conteo`, funciones `fn_conteo_abrir`, `fn_conteo_leer`, `fn_conteo_terminar` y vista `inventario_faltante`.
* `ConteoQrController`, `ConteoQrService`, `App\Support\Qr\CodigoArticulo` (qué se entiende de un código), `routes/ci/4-conteo-qr.php`.
* Lector: `ci/parciales/lector_qr.blade.php`; en Venta y Separar, `compras/leer_qr.blade.php`. Usa `BarcodeDetector` del navegador o jsQR 1.4.0 (Apache 2.0), en `vendor/jsqr` de Proyectodiamantes.

## 4. Diferencias con el original

D-24.

## 5. Pruebas

* `ConteoQrTest`, `CodigoArticuloTest`, `InfoContratoTest`.
* `node tests/Interfaz/conteo_qr.cjs`: imprime las etiquetas en PDF y las lee de verdad, como foto y como cámara.

## 6. Activación

1. `2026-12_conteo_qr.sql` como `postgres`, después de `2026-12_inventario_traslados_faltantes.sql`. Se puede repetir; si se repite aquel, hay que repetir este.
2. Otra vez `rol_aplicacion.sql` de Proyectodiamantes, y publicar Proyectodiamantes a la vez (trae `vendor/jsqr`).
3. Volver a iniciar sesión.
4. En Nginx, a Laravel: `conteo_qr`, `conteo_qr_lista`, `conteo_qr_abrir`, `conteo_qr_leer`, `conteo_qr_terminar`, `qr_articulo` e `i`.

**Revertir:** `UPDATE dipei.menu SET menu_estado = false WHERE menu_id = 171;` y `git revert`.
