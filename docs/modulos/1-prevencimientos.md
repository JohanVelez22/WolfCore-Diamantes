# Ola 1 · Gerencia › Pre-vencimientos

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; el envío de avisos sigue en CodeIgniter) |
| Permisos | 116; tipos de compra según 52/9/3 (normal), 53/10/4 (mayores), 54/11/5 (vehículos); 107 enlaza a la ficha; envío con 88 e integraciones activas |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `prevencimientos` → `gerencia/C_Prevencimientos::index`; `prevencimientos_datos` (GET JSON) → `datos`; `prevencimientos_exportar`, `prevencimientos_aviso`, `prevencimientos_enviar`.
* **Modelo:** `gerencia/M_Prevencimientos::lista`. **Vistas:** `gerencia/V_Prevencimientos` y `V_Script_Prevencimientos` (sin modal de negocio).

## 2. Especificación

* Contratos vigentes (estado 1) de los tipos permitidos que vencen en los próximos 30 días o vencieron en los últimos `vencidos` días (por defecto 90, entre 0 y 3650; un texto cuenta 0).
* Grupo: vencido, urgente (0-7), alerta (8-15), preventivo (16-30). Valor de prórroga = capital × sobrecosto mensual (redondeado), como el original.
* `prevencimientos_datos` solo responde a AJAX o `Accept: application/json` (si no, 404).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-prevencimientos.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/PrevencimientosController.php`.
* **Servicio:** `app/Services/Gerencia/PrevencimientosService.php` (mismo SQL; tipos validados contra 1, 3, 4; días como parámetro entero).
* **Común:** `Gerencia::sqlClase()` (port de `ger_sql_clase`).
* **Vista:** `resources/views/gerencia/prevencimientos.blade.php` (convertida).
* **Siguen en CodeIgniter:** texto del aviso y envío por SMS o WhatsApp (mensajes reales: solo con autorización). `prevencimientos_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* Ninguna en lo que se ve. Si `INTEGRACIONES_EXTERNAS` no está definida, CodeIgniter la toma como activa y Laravel como apagada (más seguro); en las instancias reales está definida.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/PrevencimientosTest.php` (3): permiso 116, tipos según permisos y días de vencidos (por defecto, tope, negativo), envío apagado y solo AJAX.
* Paridad `tests/Paridad/casos/1-prevencimientos.php` (11): pantalla (normal, negada, sin sesión) y datos (por defecto, 0, 365, tope, negativo, texto, sin AJAX, negado).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 11/11 iguales; suite completa 244/244. Captura `capturas/2026-12-21/23-laravel-prevencimientos.png` (datos anonimizados).
* **Activación:** agregar `prevencimientos` y `prevencimientos_datos` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
