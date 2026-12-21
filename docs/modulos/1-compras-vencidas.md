# Ola 1 · Vencidos › Proceso de remate (Compras vencidas)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (la pantalla solo lee; los botones siguen enviando a CodeIgniter) |
| Permisos | 60 (con restricción), 61 (mayores), 62 (vehículos). El botón "Decidir y Retirar" solo con 38 y solo en con restricción |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `compras_vencidas_restriccion`, `compras_vencidas_restriccion_mayor`, `compras_vencidas_restriccion_vehiculo` → `informes/C_InformesComprasVencidas`.
* **Modelo:** `informes/M_Vencidos::getParametros` (`dipei.parametros_vencidos`, solo activos).
* **Vistas:** `informes/vencidos/V_Compras_Vencidas` y `V_Script_Vencidos`, más el marco.

## 2. Especificación

* Formulario con la fecha de trabajo, el grupo (oro, electrodomésticos, ambos; vehículos va oculto), la tabla de parámetros del tipo y la casilla de descripción.
* Botones: "Listar Vencidos" (POST a `listar_vencidas`, PDF), y en con restricción "Proceso de Remate" (`rematar`), "Cancelar Remate" (`cancelar_remate`) y "Decidir y Retirar". Esas rutas **siguen en CodeIgniter** (escriben o generan el PDF con FPDF).
* `?respuesta=0` (vuelta de `listar_vencidas` sin contratos) muestra el aviso "Sin registros".
* Vehículos usa la ruta `compras_vencidas_restriccion` en el campo oculto, igual que el original.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-compras-vencidas.php` con `ci.sesion` y `ci.permiso:60/61/62`.
* **Controlador:** `app/Http/Controllers/Informes/ComprasVencidasController.php` (tabla `PANTALLAS` por tipo).
* **Servicio:** `app/Services/Informes/VencidosService.php` (`parametros`).
* **Vistas:** `resources/views/informes/vencidos/formulario.blade.php` y `script.blade.php` (JS original sin cambios, con nonce).

## 4. Diferencias con el original

* Ninguna en el resultado. **H-05** (`docs/HALLAZGOS.md`): caracteres de control junto a "Parámetros", conservados.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/ComprasVencidasTest.php` (4): permiso por pantalla, parámetros escapados y botones de remate según 38, vehículos con grupo oculto, aviso "Sin registros".
* Paridad `tests/Paridad/casos/1-compras-vencidas.php` (11): las tres pantallas con administrador, cajero (negado en 61/62, en sesión aparte) y sin sesión; aviso sin registros; POST.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 11/11 iguales; suite completa 115/115. Captura `capturas/2026-12-21/14-laravel-compras-vencidas.png`.
* **Activación:** agregar las tres rutas al `location` de Laravel en Nginx. **Revertir:** quitarlas.
