# Ola 3 · Clientes (consulta y actualización)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (cambia datos personales de clientes; deja rastro en Eventos) |
| Permisos | 51 (Consulta de Clientes y resumen de contrato), 86 (Actualizar Clientes), permiso operativo (buscador por nombre) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `consulta_clientes`, `contrato_resumen` (solo GET), `actualizar_clientes`, `modificar_clientes` y la ruta automática `clientes/C_Clientes/consultaInfoCliente` (buscador de `diamond.js`) → `clientes/C_Clientes`. `guardar_clientes` apunta a un método que no existe (404 en las dos; no se migra).
* **Modelos:** `misc/M_GlobalMisc` (`consultarCliente`, `consultarDocumentoCliente`, `getestados`, `getciudad`, `resumenContrato`, `modificarCliente`) y `compras/M_GuardarCompras::guardarEvento`.
* **Vistas:** `clientes/V_Clientes`, `V_Script_Clientes`, `V_Modificar_Clientes` y `compras/V_Script_Compras` (lo comparten las pantallas de compras de la ola 4).

## 2. Especificación

* Consulta de Clientes: buscador por cédula (`?cedula=` la abre con esa búsqueda); las consultas de compras que hace la pantalla siguen en CodeIgniter.
* `contrato_resumen?compra=`: JSON con cabecera, artículos, renovaciones activas (24), vehículo y números de foto, solo si la compra es del negocio de la sesión; si no, `ok: false`. Por POST, 404.
* Buscador por nombre: solo AJAX y con nombre; busca el texto en mayúsculas (con tildes y Ñ) en nombre o apellido, con `%`, `_` y `!` escapados; máximo 100, en orden estable.
* Actualizar Clientes: busca por `Cedula_Cliente`; si no existe, aviso de error y vuelve. Si existe, actualiza cédula, teléfono, nombres, apellidos, dirección, correo y municipio, y deja en `dipei.evento` un registro con la observación y los valores anteriores y nuevos (con las mismas claves de hoy, erratas incluidas: "Cedula Anteriror", "Nombre Anteriro"). Además el disparador de auditoría registra el cambio de la fila. Vuelve con `?estado=true` (aviso de éxito).
* Heredado (se conserva): si falta un campo obligatorio de `dipei.persona` (p. ej. el teléfono) la base rechaza el cambio con error.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-clientes.php`.
* **Controlador:** `app/Http/Controllers/Clientes/ClientesController.php`.
* **Servicio:** `app/Services/Clientes/ClientesService.php` (mismo SQL; las fotos se buscan en la carpeta pública de CodeIgniter, `CI_RUTA_PUBLICA`).
* **Vistas:** `resources/views/clientes/{consulta,modificar}.blade.php` (convertidas); reutiliza `resources/views/compras/script.blade.php`, ya migrado con Consulta de compras.

## 4. Diferencias con el original

* Ninguna en las respuestas, en lo escrito (fila y los dos registros de Eventos) ni en los avisos.

## 5. Pruebas

* PHPUnit `tests/Feature/Clientes/ClientesTest.php` (4): cédula inexistente sin escrituras, registro en Eventos con lo anterior y lo nuevo, comodines del buscador y resumen sin id numérico.
* Paridad `tests/Paridad/casos/3-clientes.php` (25 casos, 8 con verificación de lo escrito y de los avisos). Persona sintética 990301.
* WCD-FIX-002 (2026-12-21): el gancho `Validar_documento` de CodeIgniter no estaba en Laravel; un documento nuevo con espacios dobles o caracteres no válidos se guardaba distinto. Ahora es el middleware `ValidarDocumento` del grupo `ci` (todas las rutas migradas), con casos de paridad `guardar_documento_*` y `envio_unico_*`.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 29/29 iguales; con WCD-FIX-002 y WCD-FEAT-037, 41/41.
