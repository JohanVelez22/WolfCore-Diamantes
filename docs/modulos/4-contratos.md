# Ola 4 · Compras › Contratos y compra directa

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (crea el contrato, su consecutivo y el egreso de caja) |
| Permisos | 3 contrato, 4 mayores, 5 vehículos, 6 compra directa, 7 directa mayores, 35 y 36 compras vencidas de almacén; guardar con el del tipo que se crea (WCD-SEC-011); precontratos y cliente por AJAX con 3–7 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `compras`, `compras_mayores`, `compras_vehiculos`, `compras_almacen`, `compras_almacen_mayores`, `vencidas_compras_almacen`, `vencidas_compras_almacen_mayores` → `compras/C_Compras`; `guardar_compras` → `compras/C_GuardarCompras::guardarCompras`; AJAX `compras/C_Compras/{compraTemporal, listarPreContrato, listadoPreContratos, eliminarPreContrato}` y `compras/C_GuardarCompras/{crearPersonaPreContrato, actualizarDatosCliente}`.
* **Modelos:** `compras/M_IngresoCompras::getNumeroContrato` (siguiente número con las listas de exclusión por negocio), `compras/M_GuardarCompras` (`guardarCompra`, `guardarDetalleCompra`, `guardarDetalleVehiculo`), `misc/M_GlobalMisc` (grupos, avaluadores, precontratos, cliente).
* **Vistas:** `compras/ingresos/V_Compras_Vigentes`, `V_Compras_Almacen`, `V_Fotos_Compra`, `V_Pedir_Foto`, `compras/vencidos/V_Compras_Vencidas_Almacen`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_compra_nueva` (turno del negocio, número libre si otra cajera ya lo usó, compra, caja de egreso y su enlace); `dipei.deco`, `dipei.vehiculo`, `dipei.compra_tmp`, `dipei.persona`. Fotos en `public/imagen/<negocio>/compras/<id>/` de la carpeta pública de CodeIgniter.

## 2. Especificación

* Pantallas: número siguiente si la numeración no es manual (`manual = 'f'`), departamentos, ciudades, grupos, avaluadores activos del negocio y, en contratos (1, 3, 4), los precontratos del tipo.
* Guardar, en una transacción: valida tipo 1–5, fecha dentro del rango de trabajo (salvo compras vencidas), valores en pesos enteros no negativos, porcentaje 0–100 y plazo 0–120 (no en compra directa) y al menos un artículo con valor; crea o actualiza el cliente (contratos) o usa la persona del negocio (compra directa, estado 3); llama `fn_compra_nueva` con los mismos 16 parámetros y luego inserta artículos (valor mínimo = valor si no se da) o el vehículo. Después de confirmar guarda `foto_1..3` (`<id>_.jpg`, `<id>_1.jpg`, `<id>_2.jpg`; solo imágenes reales) y, si hay contrato de origen, copia sus fotos si la compra nueva no tiene. Vuelve a la pantalla con `?print=contrato | contrato_vehiculo | qr&idCompra=`.
* Error de la base: vuelve con el motivo `DL: ...` o "No se pudo guardar la compra. No se registró ningún cambio; intente de nuevo."
* Precontratos: guardar (valor = suma de los artículos), listar, datos de uno (o valores por defecto: plazo 4, porcentaje 10) y borrar (solo del negocio; con el id "0" responde `false`).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-contratos.php`.
* **Controlador:** `app/Http/Controllers/Compras/ComprasController.php` (pantallas, AJAX, guardar y fotos).
* **Servicio:** `app/Services/Compras/ComprasService.php` (mismo SQL; exclusiones del consecutivo copiadas tal cual).
* **Vistas:** `resources/views/compras/ingresos/{vigentes,almacen,fotos_compra,pedir_foto}.blade.php`, `resources/views/compras/vencidos/vencidas_almacen.blade.php` (convertidas literal) y el script ya migrado `compras/script.blade.php`.

## 4. Diferencias con el original

* Precontratos (D-11) y permiso por tipo al guardar (D-12). Ninguna otra en pantallas, respuestas, lo escrito (compra, caja, artículos, vehículo, cliente, precontratos) ni las fotos.
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.

## 5. Observaciones para el dueño (se conservan iguales; no se corrigen sin su visto bueno)

* O-42a (porcentaje con coma, error 500): corregida el 2026-12-24 (WCD-FIX-018). Ver "Porcentajes con decimales".
* O-42b y O-42c (precontrato de vehículo sin datos y precontrato borrado sin guardar): corregidas el 2026-12-23 (WCD-FIX-009).

## 6. Pruebas

* PHPUnit `tests/Feature/Compras/ComprasTest.php` (4): motivo de la base, aviso por defecto, impresión y carpeta de fotos, porcentaje con coma.
* Paridad `tests/Paridad/casos/4-contratos.php` (47 casos, 96 verificaciones): las 7 pantallas, permisos y sesión, precontratos, cliente por AJAX y 20 escrituras con verificación de lo escrito (contrato, mayores, vehículo, directa, directa mayores, vencida con fotos heredadas, fotos válidas y falsas, validaciones). Compras de prueba con id 990500+ y precontratos 990600+; se borran después con su caja, artículos y vehículo, y las secuencias vuelven al máximo.

## 7. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 96/96 iguales; regresión completa 1252/1252, PHPUnit 202/202.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.

## 8. Vista previa (WCD-UX-008 y WCD-UX-010)

* `resources/views/ci/parciales/rediseno_contratos.blade.php`: pasos, resumen vivo y confirmación en contrato, mayores y vehículos. El vehículo va en rejilla y las fotos se toman o se adjuntan (hasta 3; se reducen a 1600 px antes de subir y el servidor las valida igual).
* Recorrido en navegador del 2026-12-23 con clientes de prueba, uno por tipo (1, 3 y 4): precontrato guardado y retomado, fotos, resumen, doble clic en confirmar (un solo contrato), egreso en caja, PDF, consulta, renovación mixta y su historia.

## 9. Artículos completos y reconteo (WCD-FIX-015 y WCD-UX-015, 2026-12-24)

* El pie de los artículos se recalcula desde las filas de la pantalla en cada cambio: cantidad, total y campos por completar. El grupo sin elegir se avisa, pero no impide guardar, como antes.
* El formulario envía `Conteo_Articulos` y `Conteo_Total`. `ComprasService::conteoDistinto` los compara con lo recibido y también con `TotalFilas`, que ya enviaban las páginas anteriores: así se detecta una fila con el número repetido aunque el JavaScript sea viejo.
* Si algo no coincide no se escribe nada. Lo recibido vuelve en `compra_devuelta` (una sola vez, en la sesión) y `restaurarCompraDevuelta` lo pone otra vez en la pantalla. Las fotos se eligen de nuevo.
* El precontrato incompleto o que no cuadra responde 409 y no se guarda. Guardar un precontrato no toca `dipei.deco`.
* Prueba de navegador: `tests/Interfaz/articulos_y_total.cjs`.

## 10. Tarjetas, deshacer y avisos que no se pierden (WCD-UX-016 y WCD-FIX-016, 2026-12-24)

* Cada artículo es una tarjeta en todos los tamaños de pantalla. Quitar dice qué artículo es y se puede deshacer; no se guarda un contrato sin artículos.
* Después de escribir la compra y antes de confirmarla, el servidor cuenta y suma lo que quedó en la base. Si no es lo de la pantalla deshace todo, avisa, devuelve lo escrito y deja el caso en el registro, sin datos del cliente.
* `asset_v` siempre pone versión a los archivos propios, para que el navegador no use un JavaScript anterior después de actualizar.
* Una consulta en segundo plano ya no consume el aviso de la pantalla siguiente (`SesionCi::envejecerFlash` y `MY_Session` en CodeIgniter). Antes una operación podía rechazarse sin que se viera el motivo.
* Modificar compras: `modificarCompras.js` guarda lo escrito en la pestaña al enviar y lo recupera si el servidor lo rechaza.
* Pruebas de navegador: `secuencias_articulos.cjs`, `modificar_conserva.cjs`, `revision_visual.cjs` y `avisos_y_teclado.cjs`.
* Datos largos de solo lectura (por ejemplo, el nombre del avaluador): si no caben en su campo, `interfaz.js` (bloque 17) los muestra completos en varias líneas.
* Barra superior: en pantallas angostas el buscador y el perfil quedan enteros; Accesos y el tema se abren desde el menú y «Aa Ver». `tests/Interfaz/revision_visual.cjs` también revisa la barra.

## 11. Fallas de mostrador (WCD-UX-017 y WCD-FIX-017, 2026-12-24)

Solo en el diseño nuevo. Al pulsar Confirmar, la pantalla llama `GET operacion_lista` (`{ok, negocio, usuario}`, exige sesión) antes de enviar:

| Qué pasa | Qué ve el empleado |
|---|---|
| No hay conexión, o el servidor no responde en 30 s | Aviso dentro de la ventana de confirmar. Lo escrito sigue; se confirma otra vez cuando vuelva |
| La sesión terminó | Aviso con el enlace «Entrar en otra pestaña». Al volver se confirma sin escribir de nuevo |
| La sucursal o el usuario cambiaron en otra pestaña | Aviso. No se guarda en otra sucursal ni a nombre de otra persona |
| Pulsa Volver mientras comprueba | Se cancela; no se envía nada |

Si Nginx todavía no manda `operacion_lista` a Laravel, CodeIgniter responde 404 y la operación se envía como siempre, sin esas comprobaciones: activar la ruta junto con las de Contratos.

Porcentaje del contrato (WCD-FIX-022, 2026-12-26; reemplaza la parte de decimales de WCD-FIX-018):

* Regla del dueño: enteros del 4 al 10 (`BUSINESS-RULES.md`, Q-08). Los formularios ya lo pedían, pero el servidor aceptaba de 0 a 100.
* Guardar, modificar y pedir un cambio de porcentaje rechazan cualquier otro valor con un aviso, sin guardar nada (`ComprasService::porcentajeNoPermitido`, `M_GuardarCompras::porcentajeNoPermitido`).
* Un contrato antiguo con otra tasa se renueva, se retira y se corrige con la suya; solo se rechaza ponerle otra fuera de la regla.
* Se quitó la excepción del formulario de Modificar que dejaba bajar a 3 % a un usuario.

Pruebas: `tests/Interfaz/fallas_reales.cjs`, `aceptacion_30.cjs` (los 30 pasos del dueño), `mayores_vehiculos.cjs` y `secuencias_articulos.cjs` (1, 2, 3, 5, 10, 20 y 25 artículos).

Recorrido completo de la orden del 2026-12-26 (WCD-QA-005): `tests/Interfaz/cierre_orden.cjs` registra tres artículos, quita el del medio, agrega otro, guarda, reabre en Modificar y en Consulta, revisa inventario, caja y comprobante, y anula desde dos pestañas.

## 12. Contratos de valor alto y precontratos (WCD-FIN-015 y WCD-CON-002, 2026-12-26)

Reglas R-013 y R-014 del dueño. Requieren `database/sql/2026-12_contrato_alto_y_precontratos.sql`.

| Ajuste (Configuración) | Inicial | Qué hace |
|---|---|---|
| `contrato_valor_aprueba` | 5000000 | Total desde el que un contrato nuevo necesita aprobación. 0 la apaga |
| `precontrato_dias_visible` | 8 | Días que un precontrato sigue en la lista. 0 los muestra siempre |

* Al llegar a ese total, el formulario lo dice y ofrece pedir la aprobación. El contrato queda como precontrato mientras tanto. Un administrador guarda directamente y queda a su nombre.
* La aprobación vale para ese cliente, esa sede, ese tipo y hasta ese total. Se usa una sola vez y no vence.
* Lo exige la base, no solo la pantalla: `fn_compra_nueva` al guardar y `fn_compra_modificar` si se sube un contrato hasta ese valor (solo un administrador).
* No aplica a compras directas ni al contrato que nace de un abono. No detecta un préstamo repartido en dos contratos.
* Un precontrato oculto no se borra: «Ver los de 8 días o más» lo muestra. Eliminarlo pide confirmación y no toca `dipei` ni el consecutivo.
* Pruebas: `tests/Financiero/contrato_alto.php` y `tests/Interfaz/contrato_alto_y_precontratos.cjs`.

### 12.1 Valor sugerido (WCD-FIN-018, 2026-12-26)

Regla R-015 del dueño. Requiere `database/sql/2026-12_contrato_valor_sugerido.sql`, después de la anterior. Ajuste `contrato_sugerido_aprueba` (encendido al instalar).

* Valor sugerido = peso del oro, o peso total si no se escribió, por el valor por gramo de Contrato de la pureza en esa sede (Gerencia › Avalúo de Joyas). Lo calcula `dipei.fn_valor_sugerido`, igual que la ayuda que ya salía debajo del valor.
* Igual o por debajo en un artículo: el cajero pide la aprobación con el motivo; el administrador ve lo que vale y lo sugerido. Por encima: sale un aviso y se guarda.
* La aprobación es la de la sección 12. Aquí el contrato debe valer exactamente lo aprobado: si cambia, se pide de nuevo. Con las dos reglas a la vez basta una aprobación.
* En Modificar, un artículo nuevo por el valor sugerido o por menos solo lo agrega un administrador. Corregir el peso o la pureza de un contrato ya guardado no se vuelve a comparar.
* Lo exige la base con `tr_contrato_sugerido` al escribir los artículos. `fn_compra_nueva` y `fn_compra_modificar` le dicen qué compra revisar; una carga de datos no pasa por la regla.
* Consecuencia: si el precio por gramo de Contrato es el que se paga normalmente, casi todos los contratos de oro van a pedir aprobación. El precio por gramo o el ajuste se cambian desde el programa.
* Pruebas: `tests/Financiero/valor_sugerido.php` y `tests/Interfaz/valor_sugerido.cjs`.

## 13. Fotos con recuadro (WCD-UX-021, 2026-12-26)

Regla R-016: hasta 3 fotos y con una basta. En el diseño nuevo cada foto tiene su recuadro: todos los artículos, en la gramera y otra opcional (en vehículos, el vehículo completo y dos opcionales). La cámara dice cuál se está tomando. El servidor las recibe como antes, sin guardar a qué recuadro pertenecía cada una. Prueba: `tests/Interfaz/fotos_contrato.cjs`.

## 14. Letra y nombres conocidos (WCD-UX-022, 2026-12-26)

Solo en el diseño nuevo, en Contratos, Renovaciones y Retroventa:

* Los nombres de los campos pasan de 15 a 18 px, el mismo tamaño de los datos.
* «Peso estimado (oro)» y «Peso real (total)» recuerdan los nombres del programa original: Peso Oro y Peso Total.
* Renovaciones muestra meses transcurridos, renovaciones pagadas, renovaciones por pagar y el total si retira hoy, y resalta la opción que deja el contrato al día. El campo «Meses a Pagar» y su botón Agregar aparecen al abrir la ficha completa.

## 15. Precontratos seguros (WCD-FIX-028, 2026-12-28)

Vale en los dos diseños y en las dos aplicaciones:

* Guardar precontrato queda ocupado hasta que el servidor responde: el doble clic no crea otro ni repite el cliente. Mientras tanto no se envía el contrato.
* Al abrir un precontrato, la pantalla toma también el cliente que lo guardó (`idCliente` en `listarPreContrato`). Antes conservaba el que estuviera escrito: el contrato quedaba a nombre de esa persona y sus datos se cambiaban por los de la otra.
* Si se eligen dos seguidos, vale el último aunque la respuesta del primero llegue después.
* Los valores aceptan coma o punto de miles; una cifra a medias (`100.00`) no se guarda. Un vehículo sin datos o sin valor tampoco.
* En el diseño nuevo, la caja vacía de Diamantes AI contaba como campo obligatorio y no dejaba guardar el precontrato de un cliente ya registrado.
* Prueba: `tests/Interfaz/precontrato_cliente.cjs`.

## 16. Controles del servidor y de la base (WCD-SEC-016, 2026-12-28)

Vale en los dos diseños y en las dos aplicaciones. Ninguna fórmula ni regla cambió:

* Crear y modificar exigen el permiso del tipo de contrato guardado (normal, mayores o vehículos), no el que diga la pantalla.
* El número lo asigna siempre el sistema. La fecha se comprueba siempre contra el rango de trabajo y no cambia al modificar.
* Retirar un vencido y facturarlo comprueba sucursal, estado, tipo, capital, sobrecosto y meses con `fn_compra_liquidacion`, y el contrato queda bloqueado mientras se guarda (`2026-12_controles_contratos.sql`, al final del orden).
* Las operaciones de dinero exigen el número de envío del formulario (`dl_envio`): una sola vez por formulario, también con doble clic o al recargar.
* Una foto guardada no se reemplaza: la nueva toma el siguiente número.
* Pruebas: `tests/Financiero/cierre_contratos.php`, `tests/Interfaz/recorrido_cliente.cjs`, `tests/Feature/Compras` y `tests/Feature/Sistema/EnvioUnicoTest.php`.

## 17. Fotos y cámara que fallan (WCD-FIX-037 y WCD-UX-028, 2026-12-28)

* Las fotos se guardan después de confirmar el contrato. Si la carpeta no se puede crear o escribir, el contrato se imprime y el aviso dice que solo faltan las fotos, para que nadie lo repita.
* Si la cámara no abre, la pantalla dice el motivo y se puede adjuntar o guardar sin foto. El navegador solo ofrece la cámara con https o en el mismo equipo.
* Pruebas: `ComprasTest` y `tests/Interfaz/camara_no_disponible.cjs`.
* La cámara se abre una sola vez aunque se pulse dos. Si se cancela mientras el navegador pide permiso, la respuesta que llega tarde se apaga sola; también se apaga al salir de la página (WCD-FIX-039, `tests/Interfaz/camara_solicitudes.cjs`, sin cámara real).
* Cinco artículos con foto, quitar el del medio, agregar otro y emitir: `tests/Interfaz/cinco_articulos_y_dia31.cjs`, en los dos diseños.
* Hasta 45 artículos en un contrato, con total, impresión y guardado comprobados: `tests/Interfaz/secuencias_articulos.cjs`.

## 18. Avisos que se alcanzan a leer (WCD-UX-032, 2026-12-29)

* Un error se queda hasta que se cierra. Los demás avisos duran al menos 8 segundos, más si el texto es largo, y esperan mientras el mouse o el teclado estén encima.
* «Sin conexión» sale una sola vez y se quita solo cuando vuelve la red.
* Vale para todos los módulos, en los dos diseños. Prueba: `tests/Interfaz/avisos_duran.cjs`.
