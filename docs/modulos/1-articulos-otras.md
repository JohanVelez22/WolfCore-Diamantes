# Ola 1 · Consultas › Otras Compraventas

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 130 (pantalla y búsqueda) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `articulos_otras_compraventas` → `compras/C_ArticulosOtras::index`; `articulos_otras_buscar` (GET, AJAX) → `buscar`.
* **Modelo:** `compras/M_ArticulosOtras` (negocios, grupos, buscar). **Vista:** `compras/consultas/V_Articulos_Otras` (sin modal de negocio).

## 2. Especificación

* Negocios activos (y no de solo consulta, si existe la columna), sin el de la sesión; sin marcar ninguno, busca en todos los demás.
* Estado: para venta (estado 3, valor = precio de venta) o en contrato (estado 1, valor = valor prestado). Filtros: grupo, texto (mayúsculas, 60 caracteres, en descripción o subgrupo), peso real y valor con rango.
* Rangos: se quitan puntos, espacios y `$`; coma decimal. Letras o negativos: "Revise los rangos…"; desde > hasta: "En los rangos, el "desde"…".
* Hasta 300 filas; `mas` avisa si hay más.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-articulos-otras.php`.
* **Controlador:** `app/Http/Controllers/Compras/ArticulosOtrasController.php`.
* **Servicio:** `app/Services/Compras/ArticulosOtrasService.php`: mismo SQL, todo como parámetros.
* **Vista:** `resources/views/compras/consultas/articulos_otras.blade.php` (convertida; JS sin cambios, con nonce).

## 4. Diferencias con el original

* **H-07:** el original pega el texto en el SQL sin escapar (inyección). Laravel lo manda como dato. Con textos normales el resultado es idéntico (los comodines `%` y `_` funcionan igual); con una comilla, CodeIgniter ejecuta lo escrito y Laravel lo busca como texto.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/ArticulosOtrasTest.php` (4): permiso en pantalla y AJAX, negocio de la sesión fuera de la lista (sin modal), rangos inválidos sin consultar, filtros normalizados y texto con comillas como dato.
* Paridad `tests/Paridad/casos/1-articulos-otras.php` (15): pantalla (administrador, cajero, POST, sin sesión) y búsquedas JSON (todas, grupo y texto, rangos con formato, contrato por negocios, comodines, rangos inválidos, cajero, sin sesión).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 15/15 iguales; suite completa 205/205. Captura `capturas/2026-12-21/20-laravel-otras-compraventas.png`.
* **Activación:** agregar las 2 rutas al `location` de Laravel en Nginx. **Revertir:** quitarlas.
