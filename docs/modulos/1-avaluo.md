# Ola 1 · Gerencia › Avalúo de Joyas (partes de lectura)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (guardar precios y purezas, desde la ola 3) |
| Permisos | 111 (pantalla; 112 habilita los campos); precios vigentes: 111, 112, 91 o 3-7 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `avaluo_joyas`, `precios_oro_vigentes` (JSON, cinta de la barra superior, compras y Precios Almacén) → `gerencia/C_Avaluo`; `precios_oro_guardar` y `precios_oro_subgrupo` (POST AJAX, 112).
* **Modelo:** `gerencia/M_PreciosOro` (`vigentes`, `dolar`, `referencias`, `historial`, `subgruposJoyeria`, `mapaSubgrupos`).
* **Vistas:** `gerencia/V_Avaluo` y `V_Script_Avaluo` (sin modal de negocio).

## 2. Especificación

* Pantalla: precios por pureza (Contrato / Compra directa), dólar, calculadora peso x pureza, referencia histórica (mediana de 180 días), historial de cambios (200) y pureza por subgrupo. Sin 112, "Solo consulta".
* `precios_oro_vigentes`: primero exige AJAX (404) y después uno de los permisos de lectura (403 JSON); responde purezas, dólar, último cambio, mapa subgrupo → pureza y `editar` (112). `Cache-Control: private, no-store`.
* Igual que el original, leer crea en 0 las filas de precio y dólar que falten del negocio (no cambia precios existentes).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-avaluo.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/AvaluoController.php`.
* **Servicio:** `app/Services/Gerencia/PreciosOroService.php` (parte de lectura de `M_PreciosOro`, mismo SQL).
* **Vista:** `resources/views/gerencia/avaluo.blade.php` (convertida).
* `precios_oro_guardar` y `precios_oro_subgrupo` pasaron a Laravel en la ola 3 (WCD-FEAT-032, ficha [3-gerencia-escrituras.md](3-gerencia-escrituras.md)).

## 4. Diferencias con el original

* Ninguna en el cuerpo. Laravel agrega `no-cache, must-revalidate` a `Cache-Control` (sigue siendo `private, no-store`).

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/AvaluoTest.php` (2): AJAX antes que el permiso, 403 sin permisos de lectura, lectura con 91 sin `editar`, `editar` con 112 y mapa vacío como objeto.
* Paridad `tests/Paridad/casos/1-avaluo.php` (7): pantalla (normal, negada, sin sesión) y precios vigentes (administrador, cajero con 3 y 6, sin AJAX, sin sesión).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 7/7 iguales. Captura `capturas/2026-12-21/28-laravel-avaluo.png` (datos anonimizados).
