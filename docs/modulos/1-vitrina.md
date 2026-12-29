# Ola 1 · Gerencia › Vitrina y Etiquetas

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 117 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `vitrina` → `gerencia/C_Vitrina::index`; `vitrina_datos` (GET JSON) → `datos`; `vitrina_exportar` (Excel); `vitrina_etiquetas` (POST, PDF).
* **Modelo:** `gerencia/M_Vitrina`. **Helpers:** `gerencia_helper`, `etiquetas_helper` (plantillas).
* **Vistas:** `gerencia/V_Vitrina` y `V_Script_Vitrina` (sin modal de negocio).

## 2. Especificación

* Compras directas (tipos 2 y 5, incluye lo rematado) del negocio: disponible (estado 3), separado (5) o vendido (4). Vista desconocida = disponible.
* Búsqueda (2 caracteres o más): código exacto o descripción (ILIKE con comodines escapados). Tipo 2 o 5. Vendidos: rango de fecha de venta, por defecto los 90 días hasta la fecha de trabajo; invertido se ordena.
* Totales de disponibles y separados (cantidad, valor y peso). Formato y plantilla de etiqueta propuestos desde el Centro de Configuración.
* `vitrina_datos` solo responde a AJAX o `Accept: application/json` (si no, 404). Hasta 2.000 filas.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-vitrina.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/VitrinaController.php` (plantillas de etiqueta como constante).
* **Servicio:** `app/Services/Gerencia/VitrinaService.php` (mismo SQL, con parámetros; escape del LIKE igual al de CodeIgniter).
* **Vista:** `resources/views/gerencia/vitrina.blade.php` (convertida; el formulario de etiquetas lleva el CSRF compartido).
* **Ya en Laravel:** `vitrina_etiquetas` (WCD-FEAT-036, ficha [3-gerencia-pdf.md](3-gerencia-pdf.md)). `vitrina_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* D-24: el QR de la etiqueta lleva la dirección del artículo (WCD-REQ-017). **H-08:** buscar con comilla simple no encuentra nada (se conserva por paridad). `ms` se normaliza en la paridad.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/VitrinaTest.php` (4): permiso 117 en pantalla y AJAX, totales y formulario de etiquetas hacia CodeIgniter con CSRF, filtros por defecto y vista inválida, solo AJAX, escape del LIKE.
* Paridad `tests/Paridad/casos/1-vitrina.php` (15): pantalla (normal, negada, sin sesión) y datos (disponible, tipo 5, código, texto, comodines, comilla, separados, vendidos por defecto y con rango invertido, vista inválida, sin AJAX, negado).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 15/15 iguales; suite completa 233/233. Captura `capturas/2026-12-21/22-laravel-vitrina.png`.
* **Activación:** agregar `vitrina` y `vitrina_datos` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
