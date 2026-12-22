# Ola 1 · Búsqueda global (Ctrl+K)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; las acciones solo enlazan a pantallas que ya validan sus permisos) |
| Permisos | Solo sesión. Pantallas: las del menú de la sesión. Contratos/compras: tipos que el usuario puede consultar (52–56), operar (9–11, 13–15, 17–18, 20–21, 23–24) o modificar (43–47). Clientes: 51, 86 o 107 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Ruta:** `buscar_global` → `misc/C_BusquedaGlobal::buscar` (GET, solo AJAX o `Accept: application/json`).
* **Modelo:** `misc/M_BusquedaGlobal` (`clientes`, `compras`).
* **Interfaz:** `assets/js/busquedaGlobal.js` y `herramientas/V_Busqueda_Global` (ya forman parte del marco; no cambian).
* **Tablas:** `dipei.persona`, `compra`, `deco`, `estado_compra`. No escribe nada.

## 2. Especificación

* La consulta se recorta (espacios repetidos a uno, máximo 60 caracteres). Con menos de 2 caracteres no busca.
* **Pantallas:** opciones con enlace del menú de la sesión cuyo nombre (corto o largo, sin tildes) contiene todas las palabras; máximo 6.
* **Contratos y compras:** solo si la consulta es un número; compras activas del negocio con ese número, de los tipos que el usuario puede ver, máximo 10. Acciones: Consultar, Renovar/Retirar (vigente), Vender/Separar (en venta), Abonar (separado), Ficha del cliente; cada una con la regla de `Verificar::verificarPermisoBoton`.
* **Clientes:** con 51, 86 o 107 y al menos 3 caracteres. Número = documento que empieza así; texto = nombre que contiene hasta 4 palabras (los comodines `%`, `_` y `!` se escapan igual que `escape_like_str`). Máximo 6, con sus contratos vigentes.
* **Sin AJAX:** 404. **Sin sesión:** 401 JSON como el resto del marco.

## 3. Implementación (Laravel)

* **Ruta:** `routes/ci/1-busqueda-global.php` con `ci.sesion`.
* **Controlador:** `app/Http/Controllers/Busqueda/BusquedaGlobalController.php` (mismas tablas de permisos que el original).
* **Servicio:** `app/Services/Busqueda/BusquedaGlobalService.php`, SQL parametrizado; los tipos van como lista de enteros.
* **JSON:** mismas banderas que `json_encode` del original (HTML escapado como `\u003C`), `Cache-Control: no-store`.

## 4. Diferencias con el original

* Ninguna en el resultado.
* **H-04** (`docs/HALLAZGOS.md`): con más de 6 homónimos, el orden de clientes no es fijo, en los dos sistemas. Conservado.

## 5. Pruebas

* PHPUnit `tests/Feature/Busqueda/BusquedaGlobalTest.php` (6): 404 sin AJAX, consulta corta, tipos visibles y acciones por permiso, sin permisos de compra, acciones de cliente y HTML escapado, pantallas desde el menú sin tildes.
* Paridad `tests/Paridad/casos/1-busqueda-global.php` (34): 15 búsquedas (pantallas, contratos de cada tipo, documento, nombres, comodines, espacios, sin resultados) con administrador y cajero, más sin `q`, sin AJAX, POST y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 34/34 iguales contra Proyectodiamantes 3.9.0; suite completa 104/104. Captura `capturas/2026-12-21/13-laravel-busqueda-contrato.png`.
* **Activación:** agregar `buscar_global` a la lista del `location` de Laravel en Nginx.
* **Revertir:** quitar la ruta del `location`.
