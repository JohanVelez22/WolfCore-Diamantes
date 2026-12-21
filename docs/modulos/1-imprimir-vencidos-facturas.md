# Ola 1 · Vencidos › Imprimir vencidos e Informes › Facturación

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (pantallas de parámetros; lo que calcula o guarda sigue en CodeIgniter) |
| Permisos | 37 (imprimir vencidos), 69 (facturas) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `imprimir_vencidos` → `informes/C_ImprimirComprasVencidas::imprimirVencidos`; `facturas` → `informes/C_Facturacion::facturacionDiaria`.
* **Vistas:** `informes/vencidos/V_Imprimir_Vencidos` con `V_Script_Vencidos` (ya convertido en WCD-FEAT-004); `informes/facturacion/V_Facturacion` y `V_Script_Facturacion`.

## 2. Especificación

* Cada pantalla exige su permiso; sin él, aviso de acceso y al tablero.
* **Imprimir vencidos:** fecha del usuario, tipo 1 y ruta `consulta_compras` ocultos; el formulario envía a `guardar_retroventa_vencida_auto`.
* **Facturas:** tipo (sobrecosto, ventas, ambas), estado (activa, anulada, ambas) y fecha; los botones abren `zeta` y `comprobante_ventas`.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-imprimir-vencidos-facturas.php`.
* **Controladores:** `app/Http/Controllers/Informes/ImprimirVencidosController.php` y `FacturacionController.php` (mismos datos de pantalla que el original).
* **Vistas:** `resources/views/informes/vencidos/imprimir.blade.php` y `resources/views/informes/facturacion/formulario.blade.php` (convertidas; el campo oculto `ruta` se arma en `$campoRuta` para no pisar la variable que usa el script, igual que en vencidos).
* **Siguen en CodeIgniter:** la búsqueda de retiros (AJAX de vencidos), `guardar_retroventa_vencida_auto`, `zeta` y `comprobante_ventas` (calculan totales y guardan).

## 4. Diferencias con el original

* Ninguna en lo que se ve.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/ImprimirVencidosFacturasTest.php` (2): permiso de cada pantalla, destino del formulario y campos ocultos, enlaces a zeta y comprobante de ventas.
* Paridad `tests/Paridad/casos/1-imprimir-vencidos-facturas.php` (8): cada pantalla con administrador, cajero, POST y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 8/8 iguales; suite completa 179/179. Captura `capturas/2026-12-21/18-laravel-facturas.png`.
* **Activación:** agregar `imprimir_vencidos` y `facturas` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
