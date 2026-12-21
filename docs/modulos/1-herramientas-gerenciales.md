# Ola 1 · Gerencia › Herramientas Gerenciales (Análisis Gerencial)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 113 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `herramientas_gerenciales`, `gerencia_datos` (JSON) → `gerencia/C_Gerencia`; `gerencia_exportar` (Excel) y `gerencia_pdf`.
* **Modelo:** `gerencia/M_Gerencia` (`porClase`, `cartera`, `resumenPeriodo`, `serieMensual`, `rankings`, `operacional`, `insights`, `calificacion`).
* **Vistas:** `gerencia/V_Gerencia` y `V_Script_Gerencia` (sin modal de negocio).

## 2. Especificación

* Período `desde`/`hasta` (`ger_periodo`: por defecto el mes de la fecha de trabajo, fechas invertidas se ordenan, máximo 732 días; el anterior tiene la misma duración o es el mes anterior).
* Pestañas: `resumen` (actual, anterior, cartera, clases, calificación, frases automáticas), `temporal` (12 meses que terminan en "hasta"), `rankings` (20 por tabla) y `operacional` (por usuario). Otra pestaña: 400.
* Cada respuesta trae `tiempos` (ms por consulta y total).
* Definiciones, umbrales de las frases y calificación: las del original (documentadas en `GerenciaService`); no se cambió ninguna.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-herramientas-gerenciales.php`.
* **Controlador:** `app/Http/Controllers/Gerencia/HerramientasGerencialesController.php`.
* **Servicio:** `app/Services/Gerencia/GerenciaService.php` (port de `M_Gerencia`, compartido con Indicadores); clases en `Gerencia::CLASES`.
* **Vista:** `resources/views/gerencia/herramientas.blade.php` (convertida).
* **Ya en Laravel:** `gerencia_pdf` (WCD-FEAT-036, ficha [3-gerencia-pdf.md](3-gerencia-pdf.md)). `gerencia_exportar`: Excel migrado en la ola 3 (WCD-FEAT-034, ficha [3-gerencia-excel.md](3-gerencia-excel.md)).

## 4. Diferencias con el original

* Ninguna. Los valores de `tiempos` se normalizan en la paridad.

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/HerramientasGerencialesTest.php` (4): permiso 113, solo AJAX y pestaña conocida, período ordenado y tiempos, calificación por umbrales y frases automáticas.
* Paridad `tests/Paridad/casos/1-herramientas-gerenciales.php` (17): pantalla (mes, período, fechas invertidas, negada, sin sesión), resumen (mes, octubre, rango libre, sin movimientos, rango largo), temporal, rankings, operacional, pestaña desconocida o ausente, sin AJAX y negado.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 17/17 iguales. Captura `capturas/2026-12-21/27-laravel-herramientas-gerenciales.png` (datos anonimizados).
