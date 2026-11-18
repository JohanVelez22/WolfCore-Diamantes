# Diferencias WolfCore Diamantes (D) vs WolfCore Dollar (L) y plan de unificación

Fecha del análisis: 2026-11-17. Solo lectura (ningún archivo, commit ni base tocados).

- **D** = `C:\Proyectos\WolfCore Diamantes` (grupo El Diamante, 17 negocios), HEAD `c959d37` (2026-11-16 22:19).
- **L** = `C:\Proyectos\WolfCore Dollar` (Joyerías El Dólar), HEAD `36781e1` (2026-11-16 21:44).
- Los dos árboles están limpios (`git status` vacío).
- Método: `diff -rqw --strip-trailing-cr` sobre `application/` (sin `third_party/aws` ni `logs/`), más `sql/`, `tests/`, `assets/`, `index.php`, `.env.example`, `.htaccess` y `composer.json`. Después se normalizaron las diferencias mecánicas para separar lo que de verdad cambia: `<script nonce>` frente a `<script>`, `data-dl-*` frente a `on*`, `html_escape()`, `csp_script()`, nombres de marca y etiquetas de peso.

---

## 0. Qué se adoptó de un lado al otro (historial git)

| Sentido | Qué | Commits |
|---|---|---|
| D → L (ronda 11, `r11-reglas`) | Vencimiento por día original y día hábil con festivos (P-1/P-2), foto obligatoria en el cierre (P-3), catálogo de conceptos de remate (P-5) | L `d63dc2a`, `fb966b3`, `a05e2ca`, `43b13fe` (origen D `48bab30`) |
| D → L (ronda 10, `r10-librerias`) | Bootstrap 4.6.2, Chart.js 2.9.4, DataTables 1.13.11 y extensiones | L `8d2d8c4` (D lo trae de vuelta en `f0d7efd`, "fusiona r-librerias de eldollar 8d2d8c48") |
| D → L (ronda 12) | Medio de pago efectivo/banco/mixto, cola de notas crédito, abono en remate, proceso de remate atómico, letra legible, insignia AA, Copias de Seguridad | L `ff12014`, `51670c1`, `9f3f83a`, `977ec53`, `b483a9f`, `f5aade3`, `24de67b`, `192a516` (origen D `8cde262`, `31f3b92`, `b526d81`) |
| D → L (ronda 13) | Pendientes en Mekano, recordatorios de remate/Mekano en Dashboard y campana, skin v8/v9, swal en Renovación/Mensajes, buscador de clientes con orden y tope | L `0c3cc23`, `550c58b`, `36781e1`, `83f75a4`, `bb825a8`, `647874a` (origen D `06e771b`, `f528cb8`, `7f56995`) |
| L → D | Límite por IP (V-16), permisos por pantalla (V-17), rol sin superusuario (V-07), `form_dropdown` escapado (V-19) | **D los hizo por su cuenta y de otra forma** en `9fcbec9` (3.8.0), no copiando el código de L (`74c5a65`, `29e5b88`, `4b2271a`, `ff6fc60`) |
| Solo D (aún no adoptado en L) | CSP con nonce (V-15), `Validar_documento`, QR firmado HMAC, escapado en vistas (3.6.0), refactor (funciones largas divididas), diseño v10 (campos de una caja, sin migas), Otras Compraventas, negocio "solo consulta" (El Dollar, negocio 18), remate semanal automático, fotos en almacén y fotos heredadas, contrato en ventana flotante, peso real/estimado, AWS SDK 3.402.5 | D `9fcbec9`, `4197f1a`, `5434682`, `11d0c99`, `1ebe608`, `e1fa0ed`, `31f3b92`, `8cde262`, `1b86858`, `c959d37` |
| Solo L | Cola de notas crédito dentro de Listar Facturas; `medio_pago_activo()` (funciona sin la migración); Pendientes en Mekano solo para contratos (tipos 1 y 3); `Verificar::denegar` con aviso en la sesión; retiro de código sin uso | L `9f3f83a`, `36781e1`, `4b2271a`, `09a4c01` |

Conclusión: **D es la rama más avanzada** (versión 3.8.0 con diseño v10). L adoptó casi todo lo funcional de D hasta la ronda 13 y además corrigió varias cosas que D no tiene. Por eso el punto de partida natural es **D + las correcciones de L**.

---

## 1. Resumen

**188 diferencias** bajo `application/`: 180 archivos que cambian y 8 que existen en un solo lado (7 solo en D, 1 solo en L).

| Clase | Archivos | Comentario |
|---|---|---|
| **Corrección-D** (seguridad o calidad que L no tiene) | **102** | 41 archivos difieren **solo** por la CSP con nonce (`<script nonce>`, `data-dl-*`, `csp_script()`). 43 difieren solo por `html_escape()` en vistas (D 3.6.0) o por la CSP. Quedan 18 de fondo: hooks `Csp` y `Validar_documento`, QR firmado, `limpiarResolucionesFE` roto en L y 3 refactors equivalentes (`C_Duplicados`, `M_Planos`, `planos_helper`). |
| **Marca / textos / colores / diseño** | **26** (+12 que solo cambian comentarios) | Nombre, skin `skin-diamante` frente a `skin-dolar`, azul `#002d53` frente a esmeralda, colores RGB de los PDF, logos, "Peso estimado/real" (D) frente a "Peso oro/total" (L). Diseño: v10 en D (sin migas, `dl-radios`) frente a v8/v9 en L. |
| **Corrección-L** (L corrige algo que D no) | **19** | Permisos por pantalla (V-17) más finos, aviso de permiso por sesión, doble escapado en desplegables de D, `procesoRemate` con -1, error de pago mixto en retroventa, PHP 8.1 `number_format(null)`, `medio_pago_activo()`, aviso de superusuario de la base, vista previa de renovación sin la migración. |
| **Exclusiva-D** | **16** | Otras Compraventas, negocio solo consulta, remate semanal automático (tarea), fotos en Compras Almacén y fotos heredadas, contrato en ventana flotante en Consulta de Clientes. |
| **Exclusiva-L** | **5** | Cola de notas crédito en Listar Facturas, fila "Autorizado sin fotos" en el cierre, script de Pendientes en Mekano como vista aparte. |
| **Regla distinta** | **8** | Límite de ingreso por IP (ventana fija en D, ventana deslizante en L), menú y permiso de Pendientes en Mekano (131 en D, 130 en L), qué compras llevan documento soporte (todas en D, solo contratos tipos 1 y 3 en L), detector de migraciones. |

### Reglas de negocio pedidas, una por una

| Regla | ¿Difiere? | Detalle |
|---|---|---|
| Cálculo de intereses / sobrecosto | **No** | Funciones de dinero y controladores de renovación y retroventa iguales. Solo cambia cómo se registra el medio de pago. |
| Remates automáticos | **Sí (exclusiva-D)** | D tiene `php index.php tareas remate_semanal` (`C_Tareas.php:117`), el ajuste `remate_lote_semanal` (activo, valor `'1'`) y el usuario técnico `tarea_auto`. L solo tiene el botón manual. |
| Abono en remate (aplazar si paga) | Igual en el fondo | Mismo disparador `tr_remate_aplazar_si_paga`. El filtro `xmin` de L también cubre la subtransacción y además inserta `fk_concepto` en el mismo INSERT (corrección-L en SQL). |
| Conceptos de remate (P-5) | Igual | L da un mensaje distinto cuando el concepto y el detalle juntos pasan de 300 caracteres (`C_Remates.php:100`). |
| Medio de pago | Igual en el fondo | L muestra el selector solo si la migración está aplicada (`medio_pago_activo()`, `pagos_helper.php:73`) y en la retroventa devuelve el error del pago mixto. |
| Nota crédito | Igual en la base | L la muestra además al final de Listar Facturas (`M_Facturas::getNotasCreditoPendientes`, L `M_Facturas.php:337`). D solo la muestra en Pendientes en Mekano. |
| Vencimientos (P-1/P-2) | Igual | L detecta si las funciones están parchadas (`original`) y su `renovacionInfo.js` sigue funcionando sin la migración. Las regex de parcheo de L toleran CRLF. |
| Fotos mínimas (P-3) | Igual (`fotos_minimas` = 1) | D la incluye dentro de `2026-11_diamante_vencimientos.sql`; L tiene `2026-11_fotos_minimas.sql` aparte. D además pide la foto en Compras Almacén y hereda fotos. |
| IP de ingreso (V-16) | **Sí** | D: ventana fija de `login_bloqueo_minutos` con `LOGIN_MAX_FALLOS_IP` (`config.php:417`). L: ventana deslizante con `LOGIN_IP_MAX_FALLOS`/`LOGIN_IP_MINUTOS`, segundos exactos que faltan (`M_Login::segundosBloqueoIp`, L `M_Login.php:27`). Índices con nombres distintos. |
| Pendientes en Mekano (soporte) | **Sí** | D: todas las compras activas que no vienen de otro contrato ni son importadas. L: solo contratos tipos 1 y 3 (`SQL_COMPRA_SOPORTE`, L `M_PendientesMekano.php:22`; "confirmado por el negocio el 16-nov-2026"). |

---

## 2. Tabla por archivo

Tipos: `marca` · `exclusiva-D` · `exclusiva-L` · `corrección-D` · `corrección-L` · `regla-distinta`.
"Adoptar D/L" quiere decir llevar esa lógica al servicio o controlador Laravel equivalente.

### 2.1 Diferencias triviales agrupadas (98 archivos)

| Grupo | Archivos | Tipo | Propuesta |
|---|---|---|---|
| `<script nonce="<?=csp_nonce()?>">` y `data-dl-click/change/keyup/blur/...` en lugar de `<script>` y `onclick=...`; `window.fn = ...` para exportar funciones llamadas desde `data-dl-*` | 41 vistas y scripts (p. ej. `V_Script_*` de admin, almacén, planos, avaluadores, clientes, anular, gerencia, imprimibles, informes, movimientos, negocio, sistema, usuarios; `V_Factura_Script`, `V_Mensajes`, `V_Script_Mensajes`) | corrección-D | Adoptar D. En Laravel: `@nonce` / `Vite::useCspNonce()` + middleware CSP; ningún `on*=` en Blade. |
| `html_escape($x)` en títulos, `$cardColor`, contadores, ids y `value` de `<option>` (D 3.6.0) | 43 vistas (informes de caja e inventario, vencidos, compras, usuarios, gerencia, `V_Alertas`, `V_PreciosAlmacen`, `V_PlanCuentas`, `V_ParametrosPlanos`, `V_Eventos`, `V_EstadoSistema`, `V_Configuracion`, `V_datos_contrato`, plantillas `factura`/`comprobante`/`historial`/`diario`/`zetaDiario`) | corrección-D | Blade `{{ }}` ya escapa: se resuelve solo al migrar. |
| Pie `WolfCore Diamantes · El Diamante` frente a `· Joyerías El Dólar`; "Peso estimado/real" frente a "Peso oro/total" en encabezados (`V_Constancia_Baja`, `V_Corregir_Datos`, `M_CorregirCompras`, `V_Baja_Compras_Almacen`, `V_Modificar_Compras_*`, `V_Abono/Separar/Venta_*`, `V_Retroventa_*`, `V_Renovacion_*`) | 14 + parte de los 43 | marca | `config('marca.nombre')`, `config('marca.textos.peso_parcial')` / `peso_total` (o archivos `lang/{marca}/`). |
| Solo comentarios: nombres de migración `diamante_*` frente a sin prefijo y "adoptado de Proyectodiamantes" | 12: `C_RenovacionCompras`, `C_SepararCompras`, `C_VentaCompras`, `M_CierreCaja`, `M_CajaDiario`, `MY_form_helper`, `V_Configuracion`, `V_Retroventa_Compras_Vigentes`, `V_Abono_Compras_Almacen`, `V_Separar_Compras_Almacen`, `V_Retroventa_Compras_Vigentes_Vencidas`, `V_Venta_Compras_Almacen` | marca | Sin acción (renombrar migraciones, sección 3). |

### 2.2 Diferencias relevantes (90 archivos)

| Archivo | Tipo | Descripción | Propuesta |
|---|---|---|---|
| `hooks/Csp.php` (solo D) | corrección-D | Envía la cabecera CSP con nonce por sesión, sin `'unsafe-inline'` (V-15). | Middleware `ContentSecurityPolicy` (spatie/laravel-csp o propio); bandera `seguridad.csp_nonce=true` en las dos marcas. |
| `hooks/Validar_documento.php` (solo D) | corrección-D | Limpia y valida `Cedula_Cliente`/`cedula` (`/^[0-9A-Za-z][0-9A-Za-z .=\-]{0,49}$/`); acepta los documentos heredados que ya existen. | FormRequest / regla `DocumentoCliente`; aplicar en las dos marcas. |
| `config/hooks.php` | corrección-D | Registra los dos hooks anteriores. | Kernel de middleware. |
| `config/config.php` | corrección-D + regla-distinta | D: `enable_hooks=TRUE` (`:104`), `$config['csp']` (`:568`), `qr_firma_desde` (`:416`), `login_max_fallos_ip` (`:417`). L: `enable_hooks=FALSE`, `login_ip_max_fallos`/`login_ip_minutos` (L `:415-416`). Sesión **idéntica** (sección 4). | `config/seguridad.php` con las claves de L (más claras) más `csp` y `qr_firma_desde` de D. |
| `libraries/Metodos.php`, `controllers/consulta_qr/C_info_contrato.php`, `models/consulta_qr/M_vista_cliente.php` | corrección-D | QR del contrato con firma HMAC-SHA256 (`&f=`, `Metodos::firma`, D `:38`, `estadoFirma` `:51`). Los QR sin firma valen solo para contratos creados antes de `QR_FIRMA_DESDE` (`C_info_contrato::qrAceptado`, D `:249`). | Adoptar D (`URL::signedRoute` o HMAC propio); `seguridad.qr_firma_desde` por marca: la fecha de publicación de cada una. |
| `helpers/vista_helper.php` | corrección-D + exclusiva-D + corrección-L | D: `csp_nonce()`/`csp_script()` (`:83`, `:112`), `negocio_solo_consulta()` (`:49`). L: `reglas_vencimiento_js()` con `original` (detecta el parche). | Adoptar las dos: servicio `ReglasVencimiento` con `original`; helper de nonce. |
| `views/V_Footer.php` | corrección-D + marca | D vuelve a envolver con nonce el `<script>` guardado en flashdata `alerta`. Versiones `?v=` distintas. Texto de copyright. | Las alertas pasan a toasts JSON (sin `<script>` en flash). `config('marca.nombre')`. |
| `controllers/negocio/C_GuardarNegocio.php`, `C_AnularCompras.php`, `C_GlobalMisc.php`, `C_ComprasVencidas.php`, `C_ConsultaCompras.php`, `C_ModificarCompras.php`, `C_Duplicados.php`, `V_Modificar_Clientes.php`, `V_Venta_Compras_Almacen.php` (parte CSP) | corrección-D | `csp_script('fn();')` en lugar de `'<script> fn();</script>'` en las respuestas AJAX `{error}`. | Respuestas JSON con código de alerta (`{"alerta":"contrato_no_encontrado"}`); nunca HTML ejecutable. |
| `views/informes/vencidos/V_Script_Vencidos.php`, `views/mensajes/V_Script_Mensajes.php` | corrección-D (+ diseño) | `window.darGavela = ...`, `window.loginAccount = ...` (para `data-dl-*`). Botón Cancelar `btn-danger` (D) frente a `btn-secondary` (L). | Adoptar D; color del botón según el sistema de diseño unificado. |
| `views/negocio/V_Negocios.php` | corrección-D + diseño | L llama a `limpiarResolucionesFE()` (`V_Negocios.php:686`), pero la función se llama `limpiarResolucionesFe` (`V_Script_Negocios.php:30`): **el botón Restablecer de L no funciona**. D usa `dl-radios`. | Adoptar D. |
| `views/compras/V_Script_Compras.php` | corrección-D + marca + diseño | D: la lista de precontratos se recarga al abrir el select2 sin perder el filtro (`cargarPreContratos`). Mensaje "peso estimado/real" frente a "oro/total". Modal "Calcular el vuelto" con distinto marcado. | Adoptar D; textos desde `config('marca.textos')`. |
| `controllers/imprimibles/C_Duplicados.php` | corrección-D (refactor) | D dividió `consultarOperacion` en `duplicadoCompra`/`Retiro`/`Renovacion`/`Movimiento` + `etiqueta()`; mismo JSON. | Adoptar D (servicio `DuplicadosService`). |
| `models/archivos_planos/M_Planos.php` | corrección-D (refactor) + limpieza-L | D: `getMenores` dividido en `menoresCaja`/`menoresFactura`/`menoresCostoVenta` (mismo SQL). L quitó `getCajaTipo` (sin uso). | Adoptar D sin `getCajaTipo`. **Validar con una prueba dorada** (plano de Menores byte a byte) antes de dar el refactor por equivalente. |
| `helpers/planos/planos_helper.php` | corrección-D (refactor) | Plano de Mayores: D con `mekMayoresValor`/`mekMayoresAjusteNegocio`/`mekMayoresCuadre` y casos 19/20 juntos; misma salida esperada. | Igual que el anterior; los negocios 14/19/20/23 ("CAROLINA", Rolex) pasan a **configuración por negocio** (`negocios.mekano.centro`, `prefijo`, `cuenta_caja`). |
| `models/sistema/M_EstadoSistema.php` | corrección-D + corrección-L | D: revisa la CSP de la aplicación y avisa si está duplicada en `.htaccess`. L: revisa que la conexión **no sea superusuario** (V-07) y no cuenta `rol_aplicacion` como migración. | Unir las dos comprobaciones en el panel de Estado. |
| `models/sistema/M_Respaldos.php` | corrección-L (limpieza) | L quitó `baseVerificacionRegistrada` (sin uso). | Adoptar L. |
| `libraries/Verificar.php` | corrección-L | L: `PANTALLAS_COMPRAS`/`CAJA`/`CLIENTES`/`BUSCADOR` (L `:22`) + `verificarAlgunPermiso`: cada endpoint exige una pantalla que lo use. D: `verificarPermisoOperativo()` (D `:105`) acepta **cualquier** permiso 1–70 o `PERMISOS_OPERATIVOS` (`:96`), más laxo. L: aviso de "sin permiso" en `$_SESSION['dl_aviso_pendiente']` (L `:184`); D usa flashdata (`:185`), que una petición AJAX en curso puede consumir. | Adoptar L. En Laravel: Gates/Policies por pantalla (`can:pantalla.compras`). |
| `controllers/movimientos/C_Movimientos.php`, `controllers/imagenes/C_Imagenes.php`, `controllers/clientes/C_Clientes.php` (buscador), `controllers/imprimibles/C_Imprimibles.php`, `controllers/compras/C_ConsultaCompras.php`, `controllers/misc/C_GlobalMisc.php`, `controllers/compras/C_ModificarCompras.php` | corrección-L | V-17 por pantalla: L protege `C_Movimientos` (26–28), `C_Imagenes` (compras + 106/108) y `C_ModificarCompras`, que en D **solo exigen sesión**. `C_Imprimibles` en L exige 69 para facturas. | Adoptar L (middleware `can:`). |
| `controllers/compras/C_ModificarCompras.php` | corrección-L | `number_format((float) $row->valor_min_venta_admin)`: evita un aviso en PHP 8.1+ cuando no hay mínimo. | Adoptar L (cast en el modelo/DTO). |
| `models/movimientos/M_Movimientos.php`, `models/misc/M_Login.php` (`getNegocios`), `models/misc/M_GlobalMisc.php` (`getCiudadesOpciones`), `views/compras/renovaciones/V_Renovacion_Compras_Vigentes.php` | corrección-L | D escapa con `htmlspecialchars` en el modelo **y** `MY_form_helper` vuelve a escapar: **doble escapado** ("&amp;amp;"). L deja el texto tal cual y escapa una sola vez en la vista. | Adoptar L (escapar solo en Blade). |
| `views/gerencia/V_Script_Gerencia.php` | corrección-L | Contexto JS: `js_texto()` (L) frente a `html_escape()` (D). | Adoptar L (`@js()` en Blade). |
| `controllers/compras/C_ComprasVencidas.php`, `models/compras/M_ComprasVencidas.php` | corrección-L | L: `procesoRemate` devuelve -1 si la transacción falla (L `M_ComprasVencidas.php:142`) y el controlador avisa "no se cambió ningún contrato" (L `C_ComprasVencidas.php:109`). D devuelve 0 y dice "No hay contratos vencidos" (engañoso). D usa `procesoRemate` también desde la tarea semanal. | Adoptar L y conservar el uso por tarea de D. |
| `controllers/compras/C_RetroventaCompras.php` | exclusiva-D + corrección-L | D: `fotos_heredar` en el abono a capital (D `:514`). L: si el pago mixto falla, vuelve con el mensaje del helper (`$errorPago`) en lugar de un error genérico. | Adoptar las dos. |
| `helpers/pagos_helper.php`, `views/compras/V_Medio_Pago.php` | corrección-L | `medio_pago_activo()` cacheado; sin la migración el selector no aparece (en D aparece y luego se ignora). | Adoptar L. En Laravel, bandera `funciones.medio_pago` (en realidad siempre activa tras migrar). |
| `controllers/dashboard/C_Dashboard.php`, `controllers/misc/C_Notificaciones.php` | regla-distinta | Aviso de Mekano con permiso **131** (D) o **130** (L). L agrega `clave` a cada aviso y separa `grupoMekano()`. | Permiso con nombre `mekano.pendientes` (sin número de menú). |
| `controllers/facte/C_PendientesMekano.php`, `views/facte/V_Pendientes_Mekano.php`, `views/facte/V_Pendientes_Mekano_Script.php` (solo L) | regla-distinta + corrección-L | Permiso 131 (D) / 130 (L). L: solo AJAX POST con la migración (`exigirAjax`), marca por `factura_id`, script en vista aparte, reutiliza `M_Facturas::getNotasCreditoPendientes`. D: script en línea y marca por `nota_id`. | Adoptar L. |
| `models/facte/M_PendientesMekano.php` | regla-distinta + corrección-L | Compras con documento soporte: D todas (no importadas, sin origen); **L solo `fk_tipo_compra IN (1,3)`**. L: marcado de notas atómico (todo o nada, máximo 500, comprueba el negocio); no marca un mes sin compras; guarda `hecho_compras`. | Bandera `mekano.soporte_tipos_compra` (D: todos; L: `[1,3]`), **a confirmar con El Diamante**; adoptar la lógica atómica de L. |
| `controllers/facte/C_Facte.php`, `models/facte/M_Facturas.php`, `views/facte/V_Factura_estado.php` | exclusiva-L (+ diseño) | L muestra la cola de notas crédito al final de Listar Facturas. Las tarjetas KPI de D usan `dl-kpi` (v8/v10); L tiene tarjetas antiguas `bg-*-dark`. | Adoptar la sección de L con las tarjetas de D. Bandera `funciones.notas_credito_en_facturas` (true en las dos). |
| `views/movimientos/V_Cierre_Caja.php` | exclusiva-L | Muestra "Autorizado sin fotos" (`cierre_fotos_pendientes`). D guarda el dato pero no lo muestra. | Adoptar L. |
| `views/dashboard/V_Dashboard.php` | corrección-L (menor) + escapado D | `data-aviso` con la clave del aviso (lo usan las E2E de L). | Adoptar L + escapado D. |
| `controllers/informes/C_Remates.php` | corrección-L | Mensaje correcto cuando concepto + detalle pasan de 300 caracteres. | Adoptar L. |
| `models/informes/M_Remates.php` | exclusiva-D | `fn_remate_lote_abrir(..., usuario NULL)` para que la tarea semanal abra el lote. | Adoptar D (necesario para `funciones.remate_auto`). |
| `controllers/sistema/C_Tareas.php` | exclusiva-D | `remate_semanal` (`:117`): lote propuesto cada semana por negocio que opera, solo tipo 1, nunca retira, no toca lotes abiertos. `fotos_heredadas` (`:92`): copia de fotos del contrato de origen, se puede repetir. | Comandos Artisan + Scheduler. `funciones.remate_auto` (ajuste DB `remate_lote_semanal`): D `1`, L `0` (L no tiene la migración). |
| `helpers/subida_helper.php`, `controllers/compras/C_GuardarCompras.php` | exclusiva-D | `fotos_heredar()` (`subida_helper.php:90`): el artículo que pasa a almacén por remate o vencido, o el contrato nuevo por abono a capital, reutiliza las fotos del original (`C_GuardarCompras.php:97`). | Servicio `FotosCompra::heredar`; bandera `funciones.fotos_heredadas` (D true, L false; recomendable true). |
| `views/compras/ingresos/V_Compras_Almacen.php`, `V_Fotos_Compra.php` (solo D), `V_Pedir_Foto.php` (solo D), `V_Compras_Vigentes.php` | exclusiva-D (+ CSP) | D: componente de cámara/fotos compartido, también en Compras Almacén (`multipart`), y aviso modal para pedir la foto. L: cámara en línea solo en Compras Vigentes, con `onclick` y `style=` en línea. | Componente Blade/Livewire `<x-fotos-compra>`; bandera `funciones.fotos_en_almacen`. |
| `controllers/compras/C_ArticulosOtras.php`, `models/compras/M_ArticulosOtras.php`, `views/compras/consultas/V_Articulos_Otras.php` (solo D), `config/routes.php` | exclusiva-D | Consultas › Otras Compraventas (menú y permiso **130** en D): artículos de los otros negocios del grupo por grupo, peso y valor; excluye los negocios solo consulta. | Bandera `funciones.otras_compraventas` (D true; L false: L es un solo grupo, revisar si aplica). Permiso con nombre `consultas.otras_compraventas`. |
| `views/V_Menu.php` | exclusiva-D + diseño + escapado | D: franja "negocio cerrado: solo consulta" (`:81`); sin migas desde v10. L: migas de pan. `alt` del logo. | `funciones.negocios_solo_consulta`; `ui.migas` (D false, L true; elegir una); `config('marca.nombre')`. |
| `controllers/clientes/C_Clientes.php`, `models/misc/M_GlobalMisc.php`, `views/clientes/V_Clientes.php`, `assets/js/consultaClientes.js` | exclusiva-D | Consulta de Clientes: `contrato_resumen` (`C_Clientes.php:53`, `M_GlobalMisc::resumenContrato` `:315`) en ventana flotante; tabla con vence, artículos, peso, sobrecosto mensual (cuota = valor actual × `compra_sobre`) y meses vencidos. L conserva la tabla antigua. | Adoptar D (bandera `funciones.contrato_flotante` true en las dos). |
| `helpers/imprimibles/documentos_helper.php`, `controllers/movimientos/C_CierreCaja.php` | marca | PDF (contrato, cierre): D azul `(0,45,83)` / relleno `(230,238,246)` / ORIGINAL `(0,45,83)`; L verde `(13,71,53)` / `(232,240,236)` / ORIGINAL `(16,112,79)` (`documentos_helper.php:219,620`). D lee "PESO REAL/ESTIMADO" y L "PESO TOTAL/ORO" de la descripción armada en SQL (`M_GlobalMisc`). | `config('marca.pdf.color_primario')`, `relleno`, `color_original`; **las etiquetas de peso deben venir de la misma constante en SQL y en el analizador del PDF** (hoy están acopladas por texto). |
| `views/V_Header.php`, `views/index/V_Header_Index.php`, `views/index/V_Index.php`, `views/errors/V_Error_Pagina.php`, `views/errors/html/_estilo_error.php`, `views/admin/V_Sistema_Diseno.php`, `controllers/admin/C_SistemaDiseno.php`, `views/dashboard/V_Script_Dashboard.php`, `assets/js/gerencia.js` | marca | `skin-diamante.css/js` frente a `skin-dolar.css/js`; tokens `--dl-azul-*` frente a `--dl-esmeralda-*`; insignia del login `fa-gem` frente a `$`; textos alternativos de logo y copyright; colores de las gráficas. | Un solo skin con tokens CSS por marca: `config('marca.skin')` → `--dl-primario-*`. Renombrar `--dl-azul/esmeralda-*` a `--dl-primario-*`. |
| `views/compras/consultas/V_Consulta_Compras_Almacen.php`, `V_Consulta_Compras_Vigentes.php`, `views/admin/V_Eventos.php` | marca (diseño) | Colores de botones (primary/secondary en D, warning/dark/info en L), `form-control-sm` en L, `col-12` en D. | Diseño v10 de D. |
| `controllers/misc/C_Login.php`, `models/misc/M_Login.php` | regla-distinta | Límite por IP: D bloquea `login_bloqueo_minutos` completos con mensaje fijo; L calcula los segundos exactos hasta que el fallo más antiguo sale de la ventana y no cuenta esos rechazos para el usuario. | Adoptar L: `RateLimiter` de Laravel (`seguridad.login_ip_max_fallos=30`, `login_ip_minutos=15`). |
| `config/sistema.php` | regla-distinta | Detector de migraciones con nombres distintos y comprobaciones distintas (L exige las 5 funciones parchadas y separa `fotos_minimas`). | Sustituido por la tabla `migrations` de Laravel (sección 3). |
| `config/routes.php` | exclusiva-D | D: `contrato_resumen`, `articulos_otras_compraventas`, `articulos_otras_buscar` y Pendientes en Mekano arriba; L: Pendientes en Mekano abajo. | `routes/web.php` con middleware de bandera (`feature:otras_compraventas`). |

---

## 3. Migraciones SQL

### 3.1 Iguales en las dos bases (24, mismo nombre)

`mejoras_seguridad_rendimiento`, `integridad`, `consecutivos`, `auditoria`, `remates`, `correcciones_qa`, `facturacion`, `facturacion_estado`, `plan_cuentas`, `precios_almacen`, `baja_compras`, `modificar_movimientos`, `precios_oro`, `gerencia`, `respaldos`, `auditoria_completa`, `integridad_operaciones`, `configuracion`, `ronda5` (todas con prefijo `2026-11_`), **idénticas** salvo dos:

- `2026-11_ronda4.sql`: D agrega en `:180-181` `CREATE INDEX IF NOT EXISTS conexion_ip_fallos ON dipei.conexion (conexion_ip, conexion_fecha) WHERE NOT conexion_resultado;`. L crea el mismo índice con **otro nombre** (`conexion_ip_fallidos`) en `2026-11_ingreso_ip.sql:12`.
- `2026-11_ux_textos.sql`: D agrega (`:37-41`) `UPDATE dipei.perfil SET perfil_nombre='ADMINISTRADOR MAYORES' WHERE perfil_id=1 AND perfil_nombre='ADMINISTRADOR MAYORE'`.

### 3.2 Equivalentes con otro nombre (diff del contenido)

| D | L | Diferencias de contenido |
|---|---|---|
| `2026-11_diamante_medio_pago.sql` | `2026-11_medio_pago.sql` | D sin `BEGIN/COMMIT`; D crea las CHECK `NOT VALID` y luego `VALIDATE`; D usa `EXECUTE FUNCTION` (PG ≥ 11), L `EXECUTE PROCEDURE`; L comprueba `conrelid`. **Esquema resultante igual** (`caja_medio`, `caja_valor_banco`, `fn_caja_medio_pago`, `tr_caja_medio_pago`). |
| `2026-11_diamante_nota_credito.sql` | `2026-11_nota_credito.sql` | L agrega el disparador de auditoría `tr_auditoria_delete` sobre `factura_nota_credito` y comentarios; L en transacción. Misma tabla y mismo disparador `tr_factura_nota_credito`. |
| `2026-11_diamante_pendientes_mekano.sql` | `2026-11_pendientes_mekano.sql` | **Menú y permiso 131 (D, `:40`) frente a 130 (L, `:68`)**; menú orden 9 frente a 3; ícono `fa fa-` frente a `fas fa-`. Permiso dado a los perfiles **con el permiso 95** (D) o a los **perfiles 1 y 2** (L). CHECK de período más estricto y con nombre en L. Ajuste `recordatorio_mekano_dia`: orden 6 (D) / 5 (L), mismo valor 25, descripción distinta. L agrega auditoría UPDATE. |
| `2026-11_diamante_remate_conceptos.sql` | `2026-11_remate_conceptos.sql` | Solo comentarios y `BEGIN/COMMIT`. Equivalentes. |
| `2026-11_diamante_secuencias.sql` | `2026-11_secuencias.sql` | Solo comentarios y `client_encoding`. Equivalentes. |
| `2026-11_diamante_vencimientos.sql` | `2026-11_vencimientos.sql` **+** `2026-11_fotos_minimas.sql` | D trae dentro el ajuste `fotos_minimas` y las columnas `caja_cierre.fk_usuario_autoriza_fotos`, `cierre_fotos_pendientes` (D `:245-251`); L los separa. Regex de parcheo: las de L toleran espacios y CRLF; las de D son literales (si la función tiene CRLF, D solo da WARNING y no parcha). Mismos festivos 2024-2030 y mismo valor por defecto. |
| `2026-11_diamante_remate_auto.sql` | `2026-11_remate_abono.sql` (parcial) | El disparador `fn_remate_aplazar_si_paga` está en las dos: el filtro `xmin` de L también cubre la subtransacción y L pone `fk_concepto` en el INSERT; L exige `remate_conceptos` antes (`RAISE EXCEPTION`). **Solo D**: ajuste `remate_lote_semanal`='1', usuario `tarea_auto` (inactivo, clave `!md5`) y `DELETE FROM dipei.configuracion WHERE clave='remate_aviso_dias'`. |
| `sql/rol_aplicacion.sql` | `sql/2026-11_rol_aplicacion.sql` | **Modelo distinto.** D: rol `wolfcore` con `CREATEDB` siempre y **dueño** del esquema `dipei` y de todas sus tablas y funciones (`ALTER ... OWNER`). L: rol `wolfcore_app` **solo con permisos** (SELECT/INSERT/UPDATE/DELETE, EXECUTE, USAGE), `NOCREATEDB` salvo `-v crear_bases=1`, `REVOKE CREATE ON SCHEMA public FROM PUBLIC`, privilegios por defecto. L es el de mínimo privilegio. |

### 3.3 Exclusivas

- **Solo D**:
  - `2026-11_diamante_negocio_consulta.sql`: columna `negocio.negocio_solo_consulta`, `UPDATE negocio 18` (fijo en el código) y disparador en 14 tablas.
  - `2026-11_diamante_articulos_otras.sql`: menú 130 "Otras Compraventas", permiso para quien tiene el 55, índice `ix_compra_negocio_estado_tipo`.
- **Solo L**:
  - `2026-11_fotos_minimas.sql` (en D va dentro de vencimientos).
  - `2026-11_remate_abono.sql` (en D va dentro de `remate_auto`).
  - `2026-11_ingreso_ip.sql` (en D va dentro de `ronda4`, con otro nombre de índice).
  - `2026-11_rol_aplicacion.sql`.

### 3.4 Qué le falta a cada base respecto a la otra

- **A la base de D**: el disparador de auditoría DELETE de `factura_nota_credito`, auditoría UPDATE de `mekano_soporte_mes`, el filtro `xmin` por subtransacción, `ux_textos`/`ronda4` ya son superconjunto. Nada de esquema que L tenga y D no, salvo esos disparadores de auditoría y el rol de mínimo privilegio.
- **A la base de L**: `negocio_solo_consulta` y su disparador, menú 130 Otras Compraventas (choca con el 130 de Pendientes en Mekano de L), `remate_lote_semanal`, usuario `tarea_auto`, el índice `ix_compra_negocio_estado_tipo`.

### 3.5 Destructivas o con riesgo

| Migración | Qué hace | Riesgo |
|---|---|---|
| D `diamante_remate_auto.sql:74` | `DELETE FROM dipei.configuracion WHERE clave='remate_aviso_dias'` | Bajo (borra un ajuste de una versión anterior). |
| D `diamante_negocio_consulta.sql:18` | `UPDATE dipei.negocio SET negocio_solo_consulta=true, estado_informe_global=false WHERE negocio_id=18` | **Alto si se corre en la base de L**: el negocio 18 de L sería otro negocio, que quedaría bloqueado para escribir. El id está fijo en el código: debe ser un dato o seeder por marca. |
| D `diamante_articulos_otras.sql` / D `diamante_pendientes_mekano.sql` / L `pendientes_mekano.sql` | `UPDATE dipei.perfil SET perfil_control = overlay(...)` en las posiciones 130/131 | **Choque de ids**: en D el 130 es Otras Compraventas y el 131 Pendientes en Mekano; en L el 130 es Pendientes en Mekano. Aplicar la de L sobre D daría a los perfiles 1 y 2 el permiso de Otras Compraventas, y la de D sobre L daría a algunos perfiles Pendientes en Mekano con el bit equivocado. |
| D `ux_textos.sql` | `UPDATE perfil` nombre del perfil 1 | Bajo (cosmético). |
| D `rol_aplicacion.sql` | `ALTER ... OWNER TO wolfcore` sobre todo `dipei` | Difícil de revertir; el rol puede hacer DDL. No destruye datos. |
| L `rol_aplicacion.sql` | `REVOKE CREATE ON SCHEMA public FROM PUBLIC` | Puede romper otras aplicaciones que creen objetos en `public` en el mismo servidor. |
| D medio_pago / nota_credito / pendientes / remate_auto / negocio_consulta / articulos_otras | Sin `BEGIN/COMMIT` | Una falla a mitad deja la migración a medias (son idempotentes; se pueden repetir). |
| Índices `conexion_ip_fallos` (D) + `conexion_ip_fallidos` (L) | El mismo índice con dos nombres | Duplicado si se aplican las dos: hay que borrar uno. |

### 3.6 Orden unificado propuesto (migraciones Laravel)

1. **Línea base**: `pg_dump --schema-only` de `dipei` tras las 19 comunes (de `mejoras_seguridad_rendimiento` hasta `configuracion`), con `ronda4` (índice con nombre `conexion_ip_fallidos`) y `ux_textos` de D.
2. `secuencias` (la versión de L; idempotente, repetible tras restaurar).
3. `vencimientos` (texto de L: regex tolerante a CRLF) **sin** fotos.
4. `fotos_minimas` (de L).
5. `remate_conceptos`.
6. `medio_pago` (de L, con la variante `NOT VALID`+`VALIDATE` de D, que bloquea menos la tabla `caja`).
7. `nota_credito` (de L, con auditoría DELETE).
8. `remate_abono` (disparador de L).
9. `remate_auto` (solo lo de D que falta: `remate_lote_semanal` con valor **por marca** y usuario `tarea_auto`; el `DELETE remate_aviso_dias` como paso de limpieza).
10. `negocio_solo_consulta` (columna + disparador **sin** el `UPDATE ... 18`; el negocio cerrado se marca con un seeder o comando por marca).
11. **Renumeración de menús**: una migración que en la base de D mueva el bit 130→132 (Otras Compraventas) y el 131→130 (Pendientes en Mekano), y actualice `dipei.menu` antes de aplicar 12 y 13. Mejor aún, sustituir `perfil_control` posicional por una tabla `perfil_permiso(perfil_id, permiso_clave)`.
12. `pendientes_mekano` (de L, con menú 130; a qué perfiles se da el permiso: decisión por marca).
13. `articulos_otras` (menú 132, índice).
14. `ingreso_ip` (de L; además `DROP INDEX IF EXISTS dipei.conexion_ip_fallos` en las bases de D).
15. `rol_aplicacion` (modelo de L, de mínimo privilegio) como paso de despliegue, no como migración. `CREATEDB` solo si se usa "Restaurar en base de prueba".

Las bases ya migradas con nombres viejos: marcar como aplicadas en `migrations` según el detector de `config/sistema.php` de cada lado (las consultas de detección sirven tal cual).

---

## 4. Seguridad

| Tema | D | L | Propuesta |
|---|---|---|---|
| **CSP** | Cabecera desde la aplicación (`hooks/Csp.php`, `config.php:568`), `script-src 'self' 'nonce-{nonce}' 'unsafe-eval' connect.facebook.net`, **sin `'unsafe-inline'`**. Nonce **por sesión** (`vista_helper.php:83`) para que las respuestas AJAX con `<script nonce>` sigan corriendo. 132 usos de `data-dl-*` en vistas + `assets/js/seguridad.js` (117 líneas distintas) que los delega. `.htaccess` no repite la CSP. | CSP fija en `.htaccess` con **`'unsafe-inline'`** (cualquier XSS se ejecuta). `onclick=` en línea; `$('#sweet_alert').html('<script>...')` en `consultaCompras.js`, `modificarCompras.js`, `diamond.js`. | Adoptar D. En Laravel, nonce por petición (Vite) y respuestas AJAX en JSON en lugar de scripts, para no necesitar un nonce por sesión. Quitar `'unsafe-eval'` cuando se reemplacen las librerías antiguas. |
| Validación de documento | Hook `Validar_documento` (`enable_hooks=TRUE`) | No | Adoptar D (regla de validación). |
| QR del contrato | Firma HMAC + `QR_FIRMA_DESDE` | Sin firma: cualquiera arma la URL del QR de otro contrato | Adoptar D. |
| Escapado en vistas | `html_escape` generalizado (3.6.0) + `tests/auditoria_escapado.php` (solo D) | Parcial; pero `form_dropdown` sin doble escapado | Blade lo resuelve; adoptar el criterio de L: escapar solo al imprimir. |
| **Intentos de login por usuario** | `login_max_fallos`=5, `login_bloqueo_minutos`=15 | Igual | `RateLimiter` por usuario. |
| **Intentos por IP** | `LOGIN_MAX_FALLOS_IP` (30) en los últimos `login_bloqueo_minutos`; bloqueo fijo | `LOGIN_IP_MAX_FALLOS` (30) en `LOGIN_IP_MINUTOS` (15); ventana deslizante, segundos exactos; los rechazos no cuentan para el usuario | L. **Nombres de variable `.env` distintos**: unificar en `LOGIN_IP_MAX_FALLOS`/`LOGIN_IP_MINUTOS`. |
| **Permisos por pantalla** | `verificarPermisoOperativo()`: cualquier permiso operativo abre las consultas AJAX e imprimibles; `C_Movimientos`, `C_Imagenes`, `C_ModificarCompras::consultar` solo exigen sesión | Grupos `PANTALLAS_*` y `verificarAlgunPermiso` en ~66 puntos | L. En Laravel: Policies/Gates por pantalla y permisos con nombre en lugar de posición en `perfil_control`. |
| Aviso de "sin permiso" | flashdata (se pierde con AJAX concurrente) | `$_SESSION['dl_aviso_pendiente']` | L (flash de Laravel, que no lo consume una petición AJAX si se marca `reflash`/`now`). |
| Rol de la base | Dueño del esquema (`wolfcore`) | Mínimo privilegio (`wolfcore_app`); el panel avisa si es superusuario | L. |
| **Sesión** | `files`, `sess_save_path` = `SESS_SAVE_PATH` o `session.save_path`/tmp, cookie `ci_session_diamond`, 14400 s, `sess_time_to_update` 300, `SameSite=Lax`, `httponly`, `secure` según HTTPS | **Idéntica** (mismo nombre de cookie) | En Laravel, `SESSION_COOKIE` y `SESSION_DRIVER` por instalación (`wolfcore_<marca>_session`, driver `database` o `redis`). Si las dos marcas comparten dominio, el mismo nombre de cookie las pisaría. |
| CSRF | `csrf_diamond` (token y cookie), 28800 s, sin regenerar, excluye `api/mensajes-auto` y la tarea de WhatsApp | Idéntico | `VerifyCsrfToken` con las mismas excepciones. |
| `config.php` restante | `base_url`, `encryption_key`, `log_threshold`, `proxy_ips`, cookies: **iguales** | — | `.env` por instalación. |

---

## 5. Impresión e integraciones

### Impresión

- **PDF de contratos y de cierre de caja** (`documentos_helper.php`, `C_CierreCaja.php:166-173`): misma maquetación. Cambian los colores de marca (azul o verde, relleno, color de "ORIGINAL") y las etiquetas "Peso real/estimado" frente a "Peso total/oro". El analizador `documentos_helper.php:170-174` busca `- PESO ESTIMADO:` (D) o `- PESO ORO:` (L) en la descripción que arma `M_GlobalMisc` en SQL (`:563`): **si se cambia la etiqueta en un solo sitio, la tabla de artículos del PDF queda vacía**. Unificar con una constante o `config('marca.textos.peso_*')` usada en los dos lugares, o mejor devolver las columnas de peso por separado.
- **Plantillas** `factura`, `facturaVencidos`, `comprobante`, `historial`, `diario`, `zetaDiario`: solo `html_escape` (D).
- **POS** (`comprobantePOS`): sin diferencias en `application/` (D `3a9e2ba` ya está en las dos).
- **Imprimibles por id** (`C_Imprimibles`): permisos por pantalla (L) frente a un permiso operativo cualquiera (D).
- **Duplicados**: refactor de D, mismo JSON.

### Mekano

- Planos de Mayores y Menores: refactor de D, salida esperada igual. Hay reglas fijas por negocio (14 → caja 11050511; 19/20 → centro 01/02, prefijo 2017/2018, un usuario fijo en el código; 23 Rolex → NIT y propietario): llevarlas a la configuración de cada negocio.
- Pendientes en Mekano: regla distinta de compras con documento soporte y menú 131 frente a 130 (sección 2).
- Cola de notas crédito: en Listar Facturas solo en L.
- Ningún lado envía notas crédito automáticamente.

### AWS SNS (SMS)

- `M_AwsMessages.php` igual en las dos y carga `third_party/aws/aws-autoloader.php`.
- D: SDK **3.402.5** instalado con Composer solo con el servicio Sns (`third_party/aws/composer.json`, PHP ≥ 8.2, `c959d37`).
- L: SDK empaquetado **3.92.1** (2019).
- `composer.json` raíz idéntico (dompdf 0.8, phpspreadsheet 1.3).
- Propuesta: `aws/aws-sdk-php` ^3.402 en el `composer.json` de Laravel (o `laravel-notification-channels/aws-sns`).

### WhatsApp

- Controladores y modelos iguales. Solo cambian las vistas (`V_Mensajes`, `V_Script_Mensajes`): nonce, `window.loginAccount = ...` y `(int)` en el id de la cuenta (D).
- Las dos guardan la excepción CSRF de `api/mensajes-auto`, y la CSP permite `connect.facebook.net`/`*.facebook.com`.
- `tests/regresion/whatsapp_exchange.php` existe en las dos, pero solo L lo documenta en `PRUEBAS.md`.

### Tests

- `tests/PRUEBAS.md`: L documenta `finanzas/vencimientos.sql`, `whatsapp_exchange.php`, `27_adopcion`, `28_uniformidad`, `29_pendientes_mekano`. D documenta `28_simetria` (v10) y `25_escapado` (3.6.0).
- E2E propias: D tiene `27_uniformidad` y `28_simetria`; L tiene `27_adopcion`, `28_uniformidad` y `29_pendientes_mekano`. Además D tiene `tests/auditoria_escapado.php`, y L tiene `regresion/ajustar_bd_prueba.sql` y `regresion_completa.sh`.
- 15 apartados E2E y 9 scripts de regresión difieren (sobre todo por el negocio de prueba y la marca).

### Assets

- Skin: D tiene `_acabado.css` y `_campos.css` (v10); L tiene `_pendientes.css`; los otros 20 módulos difieren por tokens. `skin-diamante.css/js` frente a `skin-dolar.css/js`.
- Logos por negocio en `assets/img/<globus>/{1,2,3}.png`. D tiene D24–D29 y `img/marca/`, que L no tiene. `logo_diamante_inicio.png` y `favicon.png` distintos con el **mismo nombre**.
- `.env.example`: variables de IP y QR distintas (sección 4).
- `index.php` y `composer.json`: idénticos.

---

## 6. Banderas de configuración propuestas

| Clave | Diamantes | Dollar | Nota |
|---|---|---|---|
| `marca.nombre` | `El Diamante` | `Joyerías El Dólar` | Copyright, `alt`, títulos |
| `marca.producto` | `WolfCore Diamantes · El Diamante` | `WolfCore Diamantes · Joyerías El Dólar` | Pie de las páginas de error |
| `marca.descripcion_login` | `El Diamante - Joyería y Compraventa` | `Joyerías El Dólar - Compraventa` | `alt` del logo de inicio |
| `marca.insignia_login` | `fa-gem` | `$` | |
| `marca.skin` | `diamante` | `dolar` | Un solo CSS con tokens `--dl-primario-*` |
| `marca.color_primario` | `#002d53` (azul marino) | `#0d4735` / `#12704f` (esmeralda) | Tokens 500/600/700/900 |
| `marca.color_acento` | `#ffcf00` (amarillo) | `#ecc463` / `#e0b54a` (oro) | |
| `marca.pdf.color_primario` (RGB) | `[0,45,83]` | `[13,71,53]` | Contrato, cierre de caja |
| `marca.pdf.color_original` | `[0,45,83]` | `[16,112,79]` | Texto "ORIGINAL" |
| `marca.pdf.relleno` | `[230,238,246]` | `[232,240,236]` | Encabezado de tabla |
| `marca.logo_inicio` / `favicon` | `img/marca/diamante/...` | `img/marca/dolar/...` | Hoy el mismo nombre con contenido distinto |
| `marca.textos.peso_total` | `Peso real` | `Peso total` | También en SQL y en el analizador del PDF |
| `marca.textos.peso_parcial` | `Peso estimado` | `Peso oro` | Ídem |
| `negocios` (logos por globus) | D01…D29 (17 activos) | D01…D18, 21 | `assets/img/<globus>` → almacenamiento por negocio |
| `funciones.csp_nonce` | `true` | `false` → **`true`** | Seguridad: activar en las dos |
| `funciones.validar_documento` | `true` | `false` → **`true`** | |
| `seguridad.qr_firma_desde` | fecha de la v10 de D | fecha de la publicación unificada | `QR_FIRMA_DESDE` |
| `seguridad.login_max_fallos` / `login_bloqueo_minutos` | 5 / 15 | 5 / 15 | |
| `seguridad.login_ip_max_fallos` / `login_ip_minutos` | 30 / 15 (`LOGIN_MAX_FALLOS_IP`) | 30 / 15 (`LOGIN_IP_*`) | Ventana deslizante (L) |
| `seguridad.permisos_por_pantalla` | grueso (operativo) | por pantalla | **Por pantalla** en las dos |
| `db.rol` | `wolfcore` (dueño) | `wolfcore_app` (permisos) | Modelo de L |
| `sesion.cookie` / `csrf.nombre` | `ci_session_diamond` / `csrf_diamond` | igual | Distinto por instalación |
| `funciones.otras_compraventas` | `true` | `false` | |
| `funciones.negocios_solo_consulta` | `true` (negocio 18 El Dollar) | `false` | El negocio cerrado como dato, no como id fijo |
| `funciones.remate_auto` (ajuste DB `remate_lote_semanal`) | `1` | — (0) | Tarea semanal del Scheduler |
| `funciones.fotos_heredadas` | `true` | `false` | Recomendable `true` en las dos |
| `funciones.fotos_en_almacen` | `true` | `false` | |
| `funciones.contrato_flotante` | `true` | `false` | Consulta de Clientes |
| `funciones.notas_credito_en_facturas` | `false` | `true` | Recomendable `true` en las dos |
| `ui.migas` | `false` (v10) | `true` | Decisión de diseño |
| `ui.version_diseno` | v10 | v8/v9 | Partir de v10 |
| `fotos_minimas` (ajuste DB) | 1 | 1 | Igual |
| `vencimiento_dia_habil` (ajuste DB) | 1 | 1 | Igual |
| `medio_pago` | activo | activo (con detección) | Siempre activo tras migrar |
| `mekano.soporte_tipos_compra` | todos (sin origen ni importados) | `[1,3]` | **Confirmar con El Diamante** |
| `mekano.permiso_pendientes` | menú 131, perfiles con el 95 | menú 130, perfiles 1 y 2 | Permiso con nombre `mekano.pendientes` |
| `mekano.recordatorio_dia` (ajuste DB) | 25 | 25 | |
| `mekano.ajustes_negocio` | 14/19/20/23 en el código | ídem | Pasar a la tabla de negocios |
| `aws.sdk` | 3.402.5 (Composer, solo Sns) | 3.92.1 empaquetado | Composer en Laravel |

---

### Riesgos principales para la unificación

1. **Los ids de menú y permiso chocan** (130 = Otras Compraventas en D y Pendientes en Mekano en L; 131 = Pendientes en Mekano en D), y `perfil_control` es una cadena posicional. Hay que renumerar o, mejor, pasar a permisos con nombre antes de compartir código.
2. `UPDATE negocio 18` fijo en el código de la migración de "solo consulta" de D.
3. Las etiquetas de peso están acopladas por texto entre el SQL de `M_GlobalMisc` y el analizador del PDF.
4. L no tiene CSP con nonce (cualquier XSS se ejecuta) ni QR firmado; D tiene permisos AJAX más laxos y doble escapado en los desplegables.
5. Los refactors de D en planos de Mekano deben validarse con salida dorada antes de descartar la versión de L.
