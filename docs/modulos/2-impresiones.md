# Ola 2 · Impresiones y QR

| | |
|---|---|
| Estado | Ola 2 completa: fechas de contratos vencidos, Duplicados, consulta pública por QR, tiquetes POS y PDF verificados en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; los PDF salen byte a byte iguales a los de CodeIgniter con la misma FPDF) |
| Permisos | 37 (fechas de contratos vencidos); 48 (Duplicados, pantalla y consultas; con 5 muestra los tipos mayores y vehículos); consulta por QR: pública (sin sesión); tiquetes POS y PDF por id: cualquier permiso operativo (1–70 u operativos, V-17); PDF de contratos vencidos: 37 u 80 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `contratos_vencidos_fechas` → `informes/C_ImprimirContratosVencidos::cargarFechas`; `imprimir_contratos_vencidos` (PDF FPDF).
* **Modelo:** `M_Vencidos::getFechas` (fechas distintas de `dipei.retiro` tipo `D` del negocio, 500, más reciente primero).
* **Vista:** `informes/V_Buscar_Fechas_Vencidos` con el script de vencidos.
* **Duplicados:** `duplicados`, `generar_duplicado` y `consultar_operacion_duplicado` → `imprimibles/C_Duplicados`; modelos `imprimibles/M_Imprimibles` (búsquedas por número), `misc/M_GlobalMisc::getFactura/getFacturaProrroga` y `M_Negocio::getResoluciones`; vistas `V_Duplicados`, `V_Duplicados_Modal`, `V_Script_Duplicados`.
* **Tiquetes POS:** `facturaPOS`, `comprobantePOS`, `historialPOS`, `zeta` y `comprobante_ventas` → `imprimibles/C_Imprimibles`; modelos `misc/M_GlobalMisc` (factura, renovación, retiro, abono, compra, negocio) e `imprimibles/M_Imprimibles` (resoluciones y sumas del día); vistas `imprimibles/plantillas/*` (HTML independiente que se imprime al abrirse).
* **PDF:** `movimiento` / `imprimir_movimientos`, `contrato`, `contrato_vehiculo` y `estiquer` → `imprimibles/C_Imprimibles`; `imprimir_contratos_vencidos` → `informes/C_ImprimirContratosVencidos`; librerías `fpdf.php` (1.81 modificada), `pdf_html.php`, `Ciqrcode` + `qrcode/` (phpqrcode); helper `imprimibles/documentos_helper.php`; modelos `M_GlobalMisc` (contrato, vehículo, movimiento, formato del negocio), `M_ConsultaCompras::consultarContratoOrigen`, `M_Vencidos::getContratosImpresion`.
* **Consulta por QR:** `consulta_vista_cliente`, `consulta_vista_cedula` e `i` → `consulta_qr/C_info_contrato`; librería `Metodos` (ofuscación y firma del QR), modelo `consulta_qr/M_vista_cliente`, vistas `V_consulta_cedula_qr` y `V_datos_contrato` (con `V_Header` y `V_Footer`, sin menú ni modal de negocio).

## 2. Especificación

* Botón por fecha de remate; cada uno abre en otra pestaña el PDF de contratos vencidos de esa fecha.
* Sin permiso 37 vuelve al tablero; sin sesión, al inicio de sesión.
* Duplicados: el usuario elige operación (compra, renovación, retroventa, venta, separado, abono, movimiento), tipo, resolución y número; `consultar_operacion_duplicado` devuelve fecha, id, valor, clase y estado (renovación además `key`) o un script con la alerta (`error_datos` si falta código o tipo, `no_existe_operacion` si no hay fila). Ventas y renovaciones de tipo 1 y 2 se buscan por la factura (con resolución si es distinta de 0). `generar_duplicado` devuelve el id del contrato, movimiento o factura (sin POST, respuesta vacía). Las dos responden JSON con `Content-Type: text/html` como el `die()` original. Los comprobantes y facturas POS que abre el script siguen en CodeIgniter.
* Tiquetes POS: sin parámetros GET responden vacío. Factura y comprobantes de retiro, salida de almacén y abono solo de los negocios permitidos (el de la sesión y su lista `negocios`); la renovación usa `?n=` si está permitido. Factura inexistente: vacío y aviso "No se encuentran registros." para la pantalla siguiente; comprobante inexistente o `idTipo` no numérico: "No se encuentran registros.". Historial e informe diario dejan "Historial impreso." / "Comprobante impreso."; el diario con anuladas responde "Estado anulados genera sumas en cero." y una resolución de venta sin líneas antepone "Sin Datos para Imprimir" (el echo del modelo).
* PDF: comprobante de ingreso/egreso; contrato (formato 1 del negocio: ORIGINAL y COPIA en la misma hoja con el QR firmado de la consulta pública; otro formato: `contratoOld`), con `?duplicado`; contrato de vehículo con QR; etiqueta con el QR `i?c=` según el tipo de compra; contratos vencidos de una fecha (dos por hoja). Sin parámetros: vacío (la etiqueta, "No hay datos"); sin datos o de un negocio no permitido: página de error 404 "No se encontraron los datos …". Se entregan en línea con el nombre `Contrato_<id>-AAMMDDHHMMSS.pdf` (etc.) y las cabeceras de FPDF.
* Consulta por QR: el parámetro del QR (base64 con relleno y firma HMAC `f=` con `APP_ENCRYPTION_KEY`) se decodifica encima de los parámetros normales; si `CompraId` es un número y el QR se acepta (firma correcta, o sin firma si `QR_FIRMA_DESDE` está vacía o el contrato es anterior) queda en la sesión compartida como `compra_id`. Con sesión del mismo negocio el QR lleva a la Consulta de compras del tipo (1, 3, 4; la etiqueta `i?c=` también 2 y 5); si no, formulario de la cédula con el logo del negocio. La cédula correcta muestra estado, fechas, valor, total de retiro a la fecha de trabajo (meses empezados x sobrecosto - prórrogas pagadas + valor, nunca menos que el valor), porcentaje, artículos o vehículo y renovaciones. Máximo 5 cédulas erradas por IP en 15 minutos y 10 por contrato en 1 hora.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/2-impresiones.php`.
* **Controlador:** `app/Http/Controllers/Informes/ContratosVencidosFechasController.php` (mismo SQL).
* **Duplicados:** `app/Http/Controllers/Imprimibles/DuplicadosController.php`, `app/Services/Imprimibles/DuplicadosService.php` (mismo SQL), vista `resources/views/imprimibles/duplicados.blade.php` (las tres vistas convertidas).
* **Vista:** `resources/views/informes/vencidos/fechas.blade.php` (convertida; reutiliza `informes.vencidos.script`).
* **Tiquetes POS:** `app/Http/Controllers/Imprimibles/TiquetesController.php`, `app/Services/Imprimibles/TiquetesService.php` (mismo SQL; los filtros armados con `sql_texto` / `sql_booleano` van como parámetros o como TRUE/FALSE fijos), middleware `ci.operativo` (`RequierePermisoOperativo`), vistas `resources/views/imprimibles/tiquetes/*` (convertidas).
* **PDF:** `app/Http/Controllers/Imprimibles/DocumentosController.php`, `app/Services/Imprimibles/DocumentosService.php` (mismo SQL), `app/Support/Pdf/Documentos.php` (carga y respuesta en línea), `app/Support/Pdf/Qr.php` (Ciqrcode), y en `app/Support/Pdf/Terceros/` las copias de FPDF, fuentes, `pdf_html`, phpqrcode y el port de `documentos_helper` (ver su `LEEME.md`; fuera de Pint). Los QR temporales van a `storage/app/qr_temp` y se borran al terminar.
* **Consulta por QR:** `app/Http/Controllers/ConsultaQr/InfoContratoController.php`, `app/Services/ConsultaQr/VistaClienteService.php` (mismo SQL), `app/Support/Qr/Metodos.php` (port literal), vistas `resources/views/consulta_qr/*`. Llave y fecha en `config/wolfcore.php` (`qr`): `APP_ENCRYPTION_KEY` debe ser la MISMA que la de CodeIgniter, o los QR impresos por una no sirven en la otra.
* **Siguen en CodeIgniter:** los PDF de otras olas (remates, cierre de caja, gerencia) y las etiquetas de vitrina; se pasan con su módulo usando la misma FPDF.

## 4. Diferencias con el original

* Ninguna en las respuestas. Un número o tipo no numérico rompe la consulta en los dos (error de PostgreSQL); la página de error es la de cada marco.
* Consulta por QR: los intentos fallidos se cuentan en la caché de Laravel (en CodeIgniter, su caché de archivos): al activar la ruta en Nginx los contadores empiezan en cero. Un QR de otra sede abierto con sesión iniciada daba error 500 en el original (H-09, corregido también en CodeIgniter).
* PDF: ninguna en el documento (solo cambia la fecha de creación). En Linux, CodeIgniter no genera ningún PDF por las mayúsculas del nombre de la librería (H-10); Laravel sí.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/ContratosVencidosFechasTest.php` (1): permiso 37, consulta con el negocio de la sesión, orden y enlace al PDF.
* PHPUnit `tests/Feature/Imprimibles/DuplicadosTest.php` (4): permiso 48 en las tres rutas, tipos mayores con 5, respuestas de la consulta (vencida, renovación con key, no existe, faltan datos) y el contrato normal que cae al caso del mayor.
* Paridad `tests/Paridad/casos/2-impresiones.php` (31): fechas (administrador, cajero, sin sesión); Duplicados pantalla (con y sin 5, sin sesión), 16 consultas (todas las clases, vencida, por factura con y sin resolución, no existe, clase desconocida, sin código, cajero) y 9 de generar (contratos, vehículo, ingreso, egreso, facturas, operación desconocida, sin POST); consulta por QR (20): redirección por tipo con sesión del mismo negocio, `CompraId` sin ofuscar, otro negocio (formulario con su logo), cédula correcta en restricción, mayor y vehículo, cédula errada, por GET, sin parámetro, firma errada, QR sin firma, anónimo, y la etiqueta `i` (mismo negocio, otro, no numérica, anónimo).
* PHPUnit `tests/Feature/Imprimibles/TiquetesTest.php` (4): permiso operativo, factura inexistente (negocios permitidos y aviso), negocio del comprobante de renovación, informe diario (aviso antepuesto, "Comprobante impreso." y anuladas).
* Paridad tiquetes POS (20): factura de renovación, de venta, de otro negocio, sin parámetros; comprobante de renovación (normal y mayor con `n`), retiro, salida de almacén, abono, id vacío, negocio no permitido; historial (existe y no); Zeta (pagadas, anuladas de venta, día sin facturas); diario (pagadas, todas, anuladas, sin facturas); sin sesión. La hora `now()` del Zeta y del diario se normaliza.
* **Artículos del contrato (WCD-UX-013, 2026-12-23):** van seguidos, en horizontal y numerados, con peso real y estimado. `docContratoLetra` mide la copia y elige la letra más grande (8 a 5,6 puntos) con la que ocupa como máximo 143 mm, así el original y la copia salen en una hoja. Con más de unos 12 artículos corrientes la copia se acerca al borde y, cuando ya no cabe, pasa completa a otra hoja sin recortar nada. El texto legal no cambió.
* PHPUnit `tests/Feature/Imprimibles/DocumentosTest.php` (6): original y copia en una hoja con 1, 4 y 10 artículos, 404 sin datos con los negocios permitidos, "No hay datos" de la etiqueta, permisos 37/80 de contratos vencidos y PDF en línea.
* Paridad PDF (16): movimiento (ingreso, egreso, otro id), contrato (normal, duplicado, mayor, otra sede permitida), contrato de vehículo, etiquetas (restricción, directa, directa mayor, vehículo, tipo desconocido, sin parámetros) y contratos vencidos (con y sin contratos). Iguales byte a byte salvo `/CreationDate`, y las cabeceras salvo la hora del nombre del archivo.
* PHPUnit `tests/Feature/ConsultaQr/InfoContratoTest.php` (4): firma y decodificación, solo un QR bien firmado guarda la compra, bloqueo a la sexta cédula tras 5 erradas, y valor de retiro a la fecha de trabajo.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** fechas 3/3 iguales (214 fechas); Duplicados 28/28 iguales; consulta por QR 20/20 iguales; tiquetes POS 20/20 iguales; PDF 16/16 iguales (con H-10 resuelto en el laboratorio de CodeIgniter con enlaces) (con H-09 corregido en el CodeIgniter del laboratorio).

## 7. Papel de 80 mm (WCD-UX-023, 2026-12-28)

* Comprobante, factura e historial miden 72 mm, el ancho útil del papel; antes medían 84,7 mm y el navegador los encogía o cortaba. Las fechas salen completas en día/mes/año, y «Hasta» y «Vence» en filas aparte.
* La tabla de la factura usa letra de 12 px para que código, detalle, meses y total quepan. En el historial, el teléfono salía fuera de la tabla.
* Zeta, informe diario y facturas de vencidos conservan su ancho anterior: son de Caja.
* Prueba: `tests/Interfaz/tiquetes_80mm.cjs` (hoja y PDF del navegador). Falta comprobarlo en una impresora física.
