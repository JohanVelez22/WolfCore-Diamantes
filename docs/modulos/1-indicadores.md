# Ola 1 · Gerencia › Indicadores y Metas

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (lectura; guardar metas, desde la ola 3) |
| Permisos | 114 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `indicadores`, `indicadores_datos` (JSON) → `gerencia/C_Indicadores`; `metas_guardar` (POST AJAX).
* **Modelos:** `gerencia/M_Indicadores` (`valores`, `vencimientosMes`, `metas`, `historialMetas`, `indicadores`) y `gerencia/M_Gerencia::serieMensual` (serie de 12 meses).
* **Vistas:** `gerencia/V_Indicadores` y `V_Script_Indicadores` (sin modal de negocio).

## 2. Especificación

* Mes `AAAA-MM` (GET y luego POST; años 2000-2100); si no es válido, el de la fecha de trabajo.
* Cinco indicadores con su meta (la del mes o la última anterior), cumplimiento (cartera vencida: meta / valor), variación contra el mes anterior (hasta el mismo día si el mes está en curso) y vencimientos pendientes del mes.
* `serie=0` omite la serie de 12 meses (contratos, capital, ventas, valor de ventas).
* Las fórmulas son las del original (documentadas en `IndicadoresService`); no se cambió ninguna.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-indicadores.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/IndicadoresController.php`.
* **Servicios:** `app/Services/Gerencia/IndicadoresService.php` y `app/Services/Gerencia/GerenciaService.php` (port completo de `M_Gerencia`, compartido con Herramientas Gerenciales).
* **Vista:** `resources/views/gerencia/indicadores.blade.php` (convertida).
* `metas_guardar` pasó a Laravel en la ola 3 (WCD-FEAT-032, ficha [3-gerencia-escrituras.md](3-gerencia-escrituras.md)).

## 4. Diferencias con el original

* Ninguna. `ms` se normaliza en la paridad.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/IndicadoresTest.php` (3): permiso 114 y solo AJAX, mes inválido y `serie=0`, cumplimiento directo e inverso, variación y corte del mes anterior.
* Paridad `tests/Paridad/casos/1-indicadores.php` (13): pantalla (mes en curso, octubre, mes inválido, negada, sin sesión) y datos (mes en curso, mes pasado con metas propias, meta heredada, sin serie, futuro, mes inválido, sin AJAX, negado).
* Laboratorio: 7 metas sintéticas del negocio 13 (octubre y diciembre de 2026) en `diamond_app_prueba`.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 13/13 iguales. Captura `capturas/2026-12-21/26-laravel-indicadores.png` (datos anonimizados).
