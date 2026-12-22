# Ola 3 · Administración › Información del Punto

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (escribe en `dipei.negocio` y versiona `dipei.info_factura`, que sale en facturas y tiquetes) |
| Permisos | 76 (todas las rutas) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `negocio` → `negocio/C_Negocios`; `actualizar_negocio`, `actualizar_impresion`, `actualizar_reglas` → `negocio/C_GuardarNegocio` (`guardarInfoNegocio`, `guardarImpresion`, `guardarReglas`).
* **Modelo:** `negocio/M_Negocio` (`datosNegocio`, `resolucion`, `verificarDatosNegocio`, `actualizarNegocio`, `actualizarInfoFactura`, `guardarInfoFactura`) y `M_GlobalMisc::getestados` / `getCiudadesOpciones`.
* **Vistas:** `negocio/V_Negocios`, `V_Script_Negocios`.

## 2. Especificación

* Pantalla: datos del negocio de la sesión con su `info_factura` vigente, departamento y ciudad, impresión (pies legales, pie comercial, impresora POS), reglas (plazo, sobrecosto, consecutivo manual, IVA, régimen) y, si el negocio factura, las resoluciones vigentes de ventas (V) y sobrantes (S).
* **Versionado de `info_factura`:** si los valores enviados ya existen en una versión, no se versiona. Si cambian, la vigente se inactiva y se crea una nueva que conserva lo que no cambió. El historial no se borra.
* Datos generales: código, correo y ciudad en `dipei.negocio`; nombre, NIT, dirección, teléfono, propietario y punto en la versión nueva. Todo en una transacción: si la versión nueva no se crea se reversa todo, con el aviso "No se pudieron guardar los datos del negocio." y la alerta `error_datos()`.
* Impresión y reglas: igual, sin transacción (como el original).
* Validación `required` de CodeIgniter: sin POST o con un campo vacío o de espacios no escribe y deja `error_datos()`. Resultado: `negocio_actualizado()` si algo cambió, si no `negocio_sin_actualizar()`. Todas responden `Refresh: 0;url=.../negocio`.
* Detalle heredado (se conserva): las resoluciones de facturación electrónica se piden en CodeIgniter con un tercer parámetro que el modelo ignora, así que salen iguales a las normales.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-negocio.php`.
* **Controlador:** `app/Http/Controllers/Parametrizacion/NegocioController.php`.
* **Servicio:** `app/Services/Parametrizacion/NegocioService.php` (mismo SQL; el insert usa `RETURNING info_id`).
* **Vista:** `resources/views/negocio/index.blade.php`. Se agregó `form_textarea()` (CodeIgniter 3.1.13) a `app/helpers.php`.

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).
* **Sigue en CodeIgniter:** `actualizar_resoluciones` (guardar resoluciones DIAN). Va con la facturación electrónica, que el dueño dejó para el final.

## 5. Pruebas

* PHPUnit `tests/Feature/Parametrizacion/NegocioTest.php` (5): versión nueva con lo que no cambió, sin cambios no versiona, campo vacío sin escritura, reversa si la versión nueva falla, sin permiso 76 no escribe.
* Paridad `tests/Paridad/casos/3-negocio.php` (12 casos, 10 con verificación de lo escrito y de los avisos). Cada caso de escritura restaura el negocio 13 y deja la versión 31 como única vigente.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 32/32 iguales (12 respuestas + 10 efectos en la base + 10 avisos).
