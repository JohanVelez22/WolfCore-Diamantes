# Ola 1 · Gerencia › Flujo de Caja

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 118; con 5 se incluyen todos los tipos de compra, sin él solo 1 y 2 (como el Informe de Caja) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `flujo_caja` → `gerencia/C_FlujoCaja::index`; `flujo_caja_datos` (GET JSON) → `datos`; `flujo_caja_exportar` (Excel).
* **Modelo:** `gerencia/M_FlujoCaja`. **Helpers:** `gerencia_helper` (período, JSON, solo AJAX) y `caja_helper` (tipos de compra).
* **Vistas:** `gerencia/V_FlujoCaja` y `V_Script_FlujoCaja` (sin modal de negocio).

## 2. Especificación

* Período: `desde`/`hasta` válidos o, por defecto, el mes de la fecha de trabajo; invertidos se intercambian; los datos cubren como máximo 92 días (se recorta `desde`).
* Saldo inicial = ingresos − egresos activos antes de `desde`; con un usuario elegido el saldo empieza en 0 y solo cuenta sus movimientos.
* Débito = `caja_ingreso`, crédito = `caja_egreso`; resumen por día y totales (final = inicial + débitos − créditos).
* `flujo_caja_datos` solo responde a AJAX o `Accept: application/json` (si no, 404).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-flujo-caja.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/FlujoCajaController.php`.
* **Servicio:** `app/Services/Gerencia/FlujoCajaService.php` (mismo SQL y cálculo, con parámetros).
* **Común de Gerencia:** `app/Support/Gerencia/Gerencia.php` (port de `gerencia_helper`: JSON, solo AJAX, fecha de trabajo, período). Lo usarán Vitrina y las demás pantallas de Gerencia.
* **Vista:** `resources/views/gerencia/flujo_caja.blade.php` (convertida; JS sin cambios, con nonce).
* **Ya en Laravel:** `flujo_caja_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* Ninguna. El campo `ms` (tiempo de la consulta) cambia en cada petición; la paridad lo normaliza.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/FlujoCajaTest.php` (3): permiso 118 en pantalla y AJAX, tipos 1 y 2 sin el permiso 5, recorte a 92 días y totales, solo AJAX.
* Paridad `tests/Paridad/casos/1-flujo-caja.php` (13): pantalla (por defecto, con rango, negada, sin sesión) y datos (mes por defecto, rango, invertido, más de 92 días, un usuario, fechas inválidas, sin AJAX, negado, sin sesión).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 13/13 iguales; suite completa 218/218. Captura `capturas/2026-12-21/21-laravel-flujo-caja.png`.
* **Activación:** agregar `flujo_caja` y `flujo_caja_datos` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
