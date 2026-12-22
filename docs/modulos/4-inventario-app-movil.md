# Informes › Inventario con la app móvil

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 87 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `inventarios_app_movil` → `informes/C_Informes::informeInventariosAppMovil`; `informe_inventarios_app` → `informes/C_InformeInventario::getInventarioAppMovil`.
* **Modelos:** `misc/M_GlobalMisc::getInventariosCerrados` (24 últimos inventarios cerrados del negocio), `informes/M_Inventario::getContratosInventario`.
* **Vistas:** `informes/inventario/V_Inventarios_App_Movil`, `V_Informe_Inventario` (tipo 7) con `V_Inventario_App_Movil_Tabla`, `V_Script_Inventarios`.

## 2. Especificación

* Formulario: desplegable con los inventarios cerrados (`inv_estado` verdadero) del negocio de la sesión, del más reciente al más antiguo, con fecha de inicio y de cierre (solo la fecha).
* Informe: contratos del inventario elegido (solo si el inventario es del negocio de la sesión), ordenados por fecha de conteo, con tipo de compra, fecha y hora hasta los minutos y estado «Inventariado» (`t`) o «Faltante»; al final total, inventariados y faltantes. El informe no revisa si el inventario está cerrado: con el número de uno abierto también responde.
* Sin inventario elegido responde vacío (200 sin contenido). El informe no carga la ventana de cambio de negocio.

## 3. Implementación (Laravel)

* `InventarioController::appMovil` y `appMovilInforme`; `InventarioService::inventariosCerrados` y `contratosInventario` (mismo SQL, el número del inventario como parámetro).
* Vistas `resources/views/informes/inventario/app_movil.blade.php` y `app_movil_tabla.blade.php` (la incluye `resultado.blade.php` con el tipo 7).
* Rutas en `routes/ci/1-inventario.php` con `ci.permiso:87`.

## 4. Diferencias con el original

* Ninguna en lo comparado. La vista de CI declara `$fecha;` sin valor (aviso de PHP en desarrollo); Laravel no lo repite.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/InventarioTest.php` (+2): formulario con los inventarios del negocio y sin permiso; conteo de inventariados y faltantes y respuesta vacía sin inventario.
* Paridad `tests/Paridad/casos/4-inventario-app-movil.php` (14): formulario en los negocios 13 y 16, sin sesión, inventario cerrado, abierto, de otro negocio, del negocio 16, inexistente, vacío, sin datos, por GET, sin sesión y cajero sin el permiso.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 14/14 sin diferencias; PHPUnit del módulo 10/10.
* Activación: agregar las dos rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
