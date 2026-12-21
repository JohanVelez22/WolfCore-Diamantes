# Ola 1 · Consultas › Compras

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (la pantalla solo lee; las operaciones siguen en CodeIgniter) |
| Permisos | 52 (vigentes), 53 (mayores), 54 (vehículos), 55 (almacén), 56 (almacén mayores) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `consulta_compras`, `consulta_compras_mayores`, `consulta_compras_vehiculos`, `consulta_compras_almacen`, `consulta_compras_almacen_mayores` → `C_Compras`.
* **Vistas:** `compras/consultas/V_Consulta_Compras*` y el script común `V_Script_Compras` (impresión de contrato, factura, comprobante y movimiento).

## 2. Especificación

* Cada pantalla exige su permiso; sin él, aviso de acceso y al tablero.
* `?numero=` precarga el contrato (vacío se ignora; el valor se escapa).
* Los parámetros de impresión (`imprimir`, `factura`, `comprobante`, `movimiento`) abren la misma ventana que el original.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-consulta-compras.php`.
* **Controlador:** `app/Http/Controllers/Compras/ConsultaComprasController.php` (tabla `PANTALLAS` con título, enlace activo, color y vista).
* **Vistas:** `resources/views/compras/consultas/*` y `resources/views/compras/script.blade.php` (convertidas; JS sin cambios, con nonce; `$_GET` reemplazado por la consulta de la petición).
* **Siguen en CodeIgniter:** los AJAX de la pantalla (`consultarCompras`, meses vencidos, detalle, prórrogas, retiros, separados, abonos). Los usan también otras pantallas de operación y calculan lo que debe el cliente, así que se migran con las operaciones (olas siguientes).

## 4. Diferencias con el original

* Ninguna en lo que se ve.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/ConsultaComprasTest.php` (3): cada pantalla exige su permiso, número de la URL escapado, impresión (solo contratos) y parámetros de factura codificados.
* Paridad `tests/Paridad/casos/1-consulta-compras.php` (19): 5 pantallas × administrador y cajero (negadas en sesión aparte), número, HTML en el número, impresión de contrato y otros, factura, comprobante, movimiento, POST y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 19/19 iguales; suite completa 171/171. Captura `capturas/2026-12-21/17-laravel-consulta-compras.png` (contrato cargado por el AJAX de CodeIgniter dentro de la página de Laravel).
* **Activación:** agregar las 5 rutas al `location` de Laravel en Nginx. **Revertir:** quitarlas.
