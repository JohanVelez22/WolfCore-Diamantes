# Hallazgos de la migración

Durante la migración se copia el comportamiento de CodeIgniter tal cual, para que haya paridad. Lo que parece un error se anota aquí y se corrige después, uno por commit y con aprobación, porque cambia lo que hoy ven los usuarios.

## H-01 · Acumulado por usuario: el informe "propio" filtra usuarios con una condición equivocada

* **Dónde:**
  * CodeIgniter: `application/models/informes/M_AcumuladoXUsuario.php`, `getAcumuladoPropio()`.
  * Laravel: `app/Services/Informes/AcumuladoUsuarioService.php`.
  * El código es igual en Diamantes y en Dollar.
* **Qué hace:**
  ```sql
  ... WHERE c.fk_negocio = :negocio
      AND u.fk_negocio_id NOT IN (SELECT u1.usuario_id FROM dipei.usuario u1 WHERE u1.fk_negocio_id = :negocio)
  ```
  Compara el **negocio** del usuario con una lista de **ids de usuario**. El resultado depende de si algún id de usuario del negocio coincide por casualidad con el número de un negocio.
* **Efecto comprobado en las copias locales:**
  * **Dollar** (negocio 18): existe un usuario con id 18 en ese negocio, así que la condición excluye a todos los usuarios del negocio 18. "Acumulado Propio" **sale siempre vacío**, aunque la caja tiene 188 670 movimientos (2014-12-31 a 2026-10-30).
  * **Diamantes** (negocio 13): el informe sí trae filas (3 en el último mes, 39 en el histórico). Aun así puede estar dejando por fuera a usuarios de negocios cuyo número coincide con un id de usuario.
  * Además, el `JOIN dipei.negocio n ON u.fk_negocio_id = n.negocio_id` deja fuera a los usuarios sin negocio asignado.
* **Intención probable:** "lo que movieron en la caja de este negocio los usuarios **de este negocio**" (el "ajeno" es lo que movieron en otros negocios). Eso sería `u.fk_negocio_id = :negocio`, o `c.fk_usuario IN (SELECT usuario_id ... WHERE fk_negocio_id = :negocio)`.
* **Estado:** pendiente de decisión. Antes de corregirlo hay que confirmar con cada empresa qué deben mostrar las cifras.

## H-02 · Límite de ingreso por IP distinto entre empresas

* Diamantes cuenta los fallos en una ventana fija y bloquea la ventana completa. Dollar usa una ventana deslizante.
* Las variables de `.env` también se llaman distinto: `LOGIN_MAX_FALLOS_IP` en Diamantes, `LOGIN_IP_MAX_FALLOS` y `LOGIN_IP_MINUTOS` en Dollar.
* Laravel respeta la regla de cada una con `LOGIN_IP_MODO=fija|deslizante` y acepta los dos nombres.
* **Estado:** conservado. Unificarlo es una decisión de seguridad, que se recomienda tomar con la ventana deslizante de Dollar.

## H-03 · `admin == true` carga la lista de negocios para todos los usuarios

* En `C_Login::cargarSesion()`, `userdata('admin') == true` es verdadero tanto para `'t'` como para `'f'`, porque PHP compara un texto no vacío como verdadero.
* Por eso todos los usuarios reciben en su sesión la lista de negocios. La ventana para cambiar de negocio solo se dibuja para administradores y cajeros invitados.
* **Estado:** conservado para tener paridad; el riesgo es bajo, porque la lista solo queda en la sesión del servidor. Corregirlo (`=== 't'`) es trivial cuando se migre `cambiar_negocio`.

## H-04 · Búsqueda global: clientes con el mismo nombre salen en orden no fijo

* `M_BusquedaGlobal::clientes` ordena por nombre y apellido y corta en 6 (`LIMIT 6`). Si hay más de 6 personas con el mismo nombre, PostgreSQL puede devolver cualquiera de ellas, y dos búsquedas seguidas pueden mostrar clientes distintos.
* En la copia anonimizada pasa mucho (321 nombres distintos para 213.221 personas); en producción solo con homónimos reales.
* **Estado:** conservado para tener paridad. Propuesta (no aplicada): añadir `p.persona_id` como desempate al final del `ORDER BY`. La paridad compara esas búsquedas sin documento ni teléfono.

## H-05 · Compras vencidas: caracteres de control junto a "Parámetros"

* `informes/vencidos/V_Compras_Vencidas.php` (línea 133) tiene los bytes de control `\x01` y `\x02` alrededor de la palabra "Parámetros". El navegador los dibuja como cuadritos.
* **Estado:** corregido en los dos sistemas (WCD-FIX-020, 2026-12-26), también en Avaluadores y en tres informes de caja.

## H-06 · Inventario de compra directa por contrato: la vista lee columnas que no existen

* `V_Inventario_Detallado.php` suma `compra_pagado` y `compra_valcobrar` en todas las filas, pero la consulta de compra directa (tipo 2 o 5, por contrato) no trae esas columnas.
* En producción PHP oculta el aviso y la suma queda en 0 (no se muestra para compra directa). En desarrollo, CodeIgniter pinta dos avisos por fila.
* **Estado:** Laravel hace lo mismo que producción (`?? null`, suma 0, sin avisos). La paridad quita los avisos de desarrollo de CodeIgniter antes de comparar.

## H-07 · Otras compraventas: el texto de búsqueda entra sin escapar en el SQL (inyección)

* **Dónde:** Proyectodiamantes 3.9.0, `application/models/compras/M_ArticulosOtras.php`, `buscar()`: `like('d.deco_descrip', $f['texto'], 'both', FALSE)`. Con `FALSE` CodeIgniter 3 no escapa el valor y lo pega entre comillas.
* **Efecto:** cualquier usuario con el permiso 130 puede escribir SQL en "Descripción" (hasta 60 caracteres, en mayúsculas). Probado en el laboratorio: `x' or 1=1 --` devuelve todos los artículos en CodeIgniter. El driver de PostgreSQL acepta varias sentencias en una consulta, así que también podría modificar datos.
* **Severidad:** alta. Es una pantalla nueva de Proyectodiamantes (no está en el código de producción actual), pero se desplegaría con las migraciones.
* **Estado:** corregido en los dos lados. Laravel manda el texto como parámetro. En Proyectodiamantes el dueño autorizó la corrección (2026-12-21): rama `claude/h07-otras-compraventas`, [PR 1 de Proyectodiamantes](https://github.com/JohanVelez22/Proyectodiamantes/pull/1); el texto entra como literal escapado y `%` y `_` siguen siendo comodines. La paridad incluye los casos `h07_inyeccion` y `h07_comilla`.

## H-08 · Vitrina: buscar un texto con comilla simple no encuentra nada

* **Dónde:** Proyectodiamantes 3.9.0, `M_Vitrina::lista()`: el texto pasa por `escape_like_str()` (que en PostgreSQL duplica la comilla) y además va como parámetro enlazado, así que `D'ORO` se busca como `D''ORO`.
* **Efecto:** una búsqueda por descripción con apóstrofo no devuelve resultados. No es un riesgo de seguridad. Visto leyendo el código; en la copia no hay artículos de vitrina con comilla para comprobarlo con datos.
* **Estado:** Laravel hace lo mismo por paridad (`VitrinaService::escaparLike`). Corregirlo es quitar la duplicación cuando se apruebe la diferencia.

## H-09 · Consulta por QR con sesión iniciada: error 500

* **Dónde:** Proyectodiamantes 3.9.0, `herramientas/V_Inactividad.php` (la incluye `V_Footer`): usa `$this->configuracion` desde el Loader, que solo existe si el controlador ya cargó la librería (`Verificar`). `consulta_qr/C_info_contrato` no carga `Verificar`.
* **Efecto:** un usuario con sesión que abre el QR de un contrato de otra sede, o consulta por cédula, recibe un error 500 (`Call to a member function entero() on null`). El cliente sin sesión no se ve afectado. Visto en la paridad de la ola 2.
* **Estado:** Laravel muestra la página bien. Corregido en Proyectodiamantes (rama `claude/h09-qr-pie-sesion`, [PR 2 de ese repositorio](https://github.com/JohanVelez22/Proyectodiamantes/pull/2)); el laboratorio de CodeIgniter corre con H-07 y H-09 juntos.

## H-10 · CodeIgniter en Linux: ningún PDF se genera (mayúsculas en el nombre de la librería)

* **Dónde:** Proyectodiamantes 3.9.0 (y `diamond_nuevo`): los controladores cargan `$this->load->library('FPDF')` y `library('PDF_HTML')`, pero los archivos se llaman `libraries/fpdf.php` y `libraries/pdf_html.php`; además `pdf_html.php` hace `require('FPDF.php')`. CodeIgniter 3.1 busca `FPDF.php` / `PDF_HTML.php` con esas mayúsculas.
* **Efecto:** en un servidor con sistema de archivos que distingue mayúsculas (Linux) todos los PDF (contratos, movimientos, etiquetas, contratos vencidos, remates, cierre de caja) responden "Unable to load the requested class: FPDF". En Windows funcionan. Importa si el sistema se lleva a un servidor Linux.
* **Estado:** Laravel no tiene el problema (carga los archivos por ruta). En el laboratorio de CodeIgniter se agregaron enlaces `FPDF.php → fpdf.php` y `PDF_HTML.php → pdf_html.php` (sin versionar) para poder comparar. La corrección en CodeIgniter (renombrar los archivos) queda propuesta, no aplicada: un cambio solo de mayúsculas en Git sobre Windows es delicado y hoy no hace falta.

## H-11 · Avaluadores: teléfono y dirección cruzados

* **Dónde:** Proyectodiamantes 3.9.0, `avaluadores/V_Avaluadores.php`: los títulos dicen Teléfono y Dirección, y las celdas iban al revés.
* **Estado:** corregido en los dos sistemas (WCD-FIX-020).

## H-12 · Ventas: comprobaciones que dependían del formulario

* **Dónde:** Proyectodiamantes 3.9.0, `compras/C_VentaCompras::guardarVenta`. Con varios artículos, el total solo se comparaba con el mínimo del último que se consultó.
* **Estado:** corregido en los dos sistemas (WCD-SEC-013): el mínimo, la sucursal, el estado y el IVA salen de la base. Renovaciones, retroventas y abonos ya se comprobaban en la base.

## H-13 · Identificadores HTML repetidos

* **Dónde:** vistas heredadas: `tipoInventario`, `anularOperaciones`, `duplicarOperaciones`, `tipo`, `negocio` (resoluciones) y `dl-tab-vtPanel`.
* **Efecto:** ninguno visible; los guiones los buscan dentro de su formulario.
* **Estado:** conservado; cambiarlos exige tocar también los guiones compartidos.

## H-14 · Consulta de un contrato retirado: los meses que muestra no son los suyos

* **Dónde:** `compras/M_ConsultaCompras::consultarTiempoTranscurrido` (original y Proyectodiamantes) y `ConsultaComprasService::mesesHastaRetiro`. Une el retiro por `retiro_compra`, que es el número del contrato, con el identificador interno de la compra.
* **Efecto:** en un contrato ya retirado, «Meses» sale en cero o con los meses de otro contrato. Es solo lo que se ve en la consulta: no cambia lo cobrado, la caja ni los informes.
* **Estado:** corregido en WCD-FIX-025 (D-20), por la regla R-008 del dueño. Se cuenta desde la fecha del contrato hasta su propio retiro, y «Meses Vencidos» queda en 0 porque ya no debe.
