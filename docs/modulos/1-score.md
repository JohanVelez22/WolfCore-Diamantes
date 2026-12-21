# Ola 1 · Gerencia › Score de Clientes

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (lectura; recalcular, desde la ola 3) |
| Permisos | 115 (pantalla y ranking); el chip `score_cliente` acepta 115, 3-7 o 51-56 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `score_clientes`, `score_lista` (JSON), `score_cliente` (JSON, chip de compras y consultas) → `gerencia/C_Score`; `score_recalcular` (POST), `score_exportar` (Excel).
* **Modelo:** `gerencia/M_Score` (`resumen`, `lista`, `cliente`). Reglas del puntaje en `dipei.fn_cliente_score_calcular` (no se tocan).
* **Vistas:** `gerencia/V_Score` y `V_Script_Score` (sin modal de negocio).

## 2. Especificación

* Resumen del negocio (clientes, promedio, máximo, mínimo, segmentos, último cálculo).
* Ranking: segmento (MINIMO, BAJO, MEDIO, ALTO; otro = todos), búsqueda por cédula (prefijo) o nombre (3 caracteres o más), mínimo de contratos (0-1000), orden (mayor, menor, capital, contratos; otro = mayor), 100 por página.
* Chip: por `cedula` (solo letras, números y guion) o `persona`; sin datos responde 400; usa la fila guardada o el cálculo al vuelo (función estable, sin escrituras).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-score.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/ScoreController.php`.
* **Servicio:** `app/Services/Gerencia/ScoreService.php` (mismo SQL; orden de una lista fija; escape del LIKE igual a CodeIgniter).
* **Vista:** `resources/views/gerencia/score.blade.php` (convertida).
* **Ya en Laravel:** `score_recalcular` (WCD-FEAT-032, ficha [3-gerencia-escrituras.md](3-gerencia-escrituras.md)) y `score_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* Ninguna. `ms` se normaliza en la paridad.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/ScoreTest.php` (3): permisos de ranking y chip, cédula saneada y textos del chip, filtros normalizados, chip sin datos (400).
* Paridad `tests/Paridad/casos/1-score.php` (17): pantalla (normal, negada, sin sesión), ranking (por defecto, página 3, segmento, búsqueda por nombre y cédula, valores inválidos, sin AJAX, negado) y chip (con score, al vuelo, sin historial, inexistente, sin datos, cajero con 52).

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 17/17 iguales; suite completa 270/270. Captura `capturas/2026-12-21/25-laravel-score.png` (datos anonimizados).
* **Activación:** agregar `score_clientes`, `score_lista` y `score_cliente` al `location` de Laravel en Nginx. **Revertir:** quitarlas.
