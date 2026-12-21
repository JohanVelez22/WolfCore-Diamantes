# Ola 3 · Gerencia: recalcular Score, metas de Indicadores y precios del Avalúo

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (precios por gramo que sugieren el avalúo; metas; score de todos los clientes del negocio) |
| Permisos | 115 recalcular Score · 114 metas · 112 precios y purezas |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* `score_recalcular` (POST) → `gerencia/C_Score::recalcular` → `M_Score::recalcular` (`dipei.fn_cliente_score_recalcular`).
* `metas_guardar` (POST) → `gerencia/C_Indicadores::guardarMetas` → `M_Indicadores::guardarMetas` (`gerencia_meta`).
* `precios_oro_guardar`, `precios_oro_subgrupo` (POST) → `gerencia/C_Avaluo` → `M_PreciosOro` (`oro_precio`, `oro_dolar`, `oro_precio_historial`, `oro_pureza_subgrupo`).

## 2. Especificación (sin cambios de regla)

* Las tres pantallas ya estaban en Laravel desde la ola 1 (lectura); esto migra sus escrituras con las mismas validaciones y mensajes.
* Todas exigen AJAX (si no, 404) y luego el permiso (403 JSON), en ese orden, como el original. Por GET dan 404.
* Score: recalcula a la fecha de trabajo; responde clientes y tiempo.
* Metas: mes AAAA-MM (si no es válido, el de la fecha de trabajo); pesos y cantidades sin decimales, porcentajes con coma o punto (hasta 1000); vacío borra la meta; todo en una transacción.
* Precios: valores por gramo entre $0 y $10.000.000 por pureza (contrato y compra), dólar entre $0 y $100.000 (acepta coma decimal o punto); solo se escribe lo que cambia y cada cambio queda en el historial con la observación (hasta 200 caracteres); en una transacción con bloqueo de las filas.
* Pureza de subgrupo: solo subgrupos de joyería; 0 quita la asignación.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-score.php`, `1-indicadores.php`, `1-avaluo.php`.
* **Controladores:** `ScoreController::recalcular`, `IndicadoresController::guardarMetas`, `AvaluoController::guardar` y `subgrupo` (`app/Http/Controllers/Gerencia`).
* **Servicios:** `ScoreService::recalcular`, `IndicadoresService::guardarMetas`, `PreciosOroService::guardar` y `asignarSubgrupo`.

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/GerenciaEscriturasTest.php` (3): AJAX y permisos, metas y precios inválidos.
* Paridad `tests/Paridad/casos/3-gerencia-escrituras.php` (26 casos, 18 con verificación de lo escrito: score de los 25.981 clientes del negocio por huella, metas, precios, dólar, historial, purezas y eventos de cada petición). Todo se devuelve al estado inicial con copias en tablas temporales de la conexión de la prueba.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 44/44 iguales (26 respuestas + 18 efectos en la base).
