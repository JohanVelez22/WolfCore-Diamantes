# Ola 2 · Impresiones y QR

| | |
|---|---|
| Estado | En curso. Fechas de contratos vencidos y Duplicados verificados en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; los PDF siguen en CodeIgniter hasta pasarlos con FPDF) |
| Permisos | 37 (fechas de contratos vencidos); 48 (Duplicados, pantalla y consultas; con 5 muestra los tipos mayores y vehículos) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `contratos_vencidos_fechas` → `informes/C_ImprimirContratosVencidos::cargarFechas`; `imprimir_contratos_vencidos` (PDF FPDF).
* **Modelo:** `M_Vencidos::getFechas` (fechas distintas de `dipei.retiro` tipo `D` del negocio, 500, más reciente primero).
* **Vista:** `informes/V_Buscar_Fechas_Vencidos` con el script de vencidos.
* **Duplicados:** `duplicados`, `generar_duplicado` y `consultar_operacion_duplicado` → `imprimibles/C_Duplicados`; modelos `imprimibles/M_Imprimibles` (búsquedas por número), `misc/M_GlobalMisc::getFactura/getFacturaProrroga` y `M_Negocio::getResoluciones`; vistas `V_Duplicados`, `V_Duplicados_Modal`, `V_Script_Duplicados`.

## 2. Especificación

* Botón por fecha de remate; cada uno abre en otra pestaña el PDF de contratos vencidos de esa fecha.
* Sin permiso 37 vuelve al tablero; sin sesión, al inicio de sesión.
* Duplicados: el usuario elige operación (compra, renovación, retroventa, venta, separado, abono, movimiento), tipo, resolución y número; `consultar_operacion_duplicado` devuelve fecha, id, valor, clase y estado (renovación además `key`) o un script con la alerta (`error_datos` si falta código o tipo, `no_existe_operacion` si no hay fila). Ventas y renovaciones de tipo 1 y 2 se buscan por la factura (con resolución si es distinta de 0). `generar_duplicado` devuelve el id del contrato, movimiento o factura (sin POST, respuesta vacía). Las dos responden JSON con `Content-Type: text/html` como el `die()` original. Los comprobantes y facturas POS que abre el script siguen en CodeIgniter.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/2-impresiones.php`.
* **Controlador:** `app/Http/Controllers/Informes/ContratosVencidosFechasController.php` (mismo SQL).
* **Duplicados:** `app/Http/Controllers/Imprimibles/DuplicadosController.php`, `app/Services/Imprimibles/DuplicadosService.php` (mismo SQL), vista `resources/views/imprimibles/duplicados.blade.php` (las tres vistas convertidas).
* **Vista:** `resources/views/informes/vencidos/fechas.blade.php` (convertida; reutiliza `informes.vencidos.script`).
* **Siguen en CodeIgniter:** `facturaPOS`, `comprobantePOS` y el PDF `imprimir_contratos_vencidos` (se pasa a Laravel con FPDF, aprobado por el dueño el 2026-12-21).

## 4. Diferencias con el original

* Ninguna en las respuestas. Un número o tipo no numérico rompe la consulta en los dos (error de PostgreSQL); la página de error es la de cada marco.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/ContratosVencidosFechasTest.php` (1): permiso 37, consulta con el negocio de la sesión, orden y enlace al PDF.
* PHPUnit `tests/Feature/Imprimibles/DuplicadosTest.php` (4): permiso 48 en las tres rutas, tipos mayores con 5, respuestas de la consulta (vencida, renovación con key, no existe, faltan datos) y el contrato normal que cae al caso del mayor.
* Paridad `tests/Paridad/casos/2-impresiones.php` (31): fechas (administrador, cajero, sin sesión); Duplicados pantalla (con y sin 5, sin sesión), 16 consultas (todas las clases, vencida, por factura con y sin resolución, no existe, clase desconocida, sin código, cajero) y 9 de generar (contratos, vehículo, ingreso, egreso, facturas, operación desconocida, sin POST).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** fechas 3/3 iguales (214 fechas); Duplicados 28/28 iguales.
