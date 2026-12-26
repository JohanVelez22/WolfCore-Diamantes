# Ola 4 · Vencidos › Retirar vencidos y decisión de remate

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (el retiro final crea retiros y caja y devuelve a vigentes lo no seleccionado; la prórroga cambia el estado) |
| Permisos | pantallas 38, 61, 62; consulta la de la pantalla del tipo (29 o 38, 61, 62); prórroga y remate 29 o 38; historial 29, 37 o 38 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `retirar_vencidos`, `retirar_vencidos_mayores`, `retirar_vencidos_vehiculos`, `informes/C_RetirarComprasVencidas/getComprasVencidas`, `informes/C_RetirarComprasVencidas/actualizarEstadoCompra/<número>` → `informes/C_RetirarComprasVencidas`; `remate_contratos`, `remate_conceptos` (GET), `remate_decidir`, `remate_retirar`, `remate_historial`, `remate_imprimir_decision` → `informes/C_Remates`.
* **Modelos:** `informes/M_Vencidos` (contratos en remate, prórroga), `informes/M_Remates`. **Vistas:** `informes/vencidos/V_Retirar_Vencidos` y `V_Script_Vencidos` (ya migrada). **PDF:** `listadoDecisionRemate` de `remates_helper` (copiado en `app/Support/Pdf/Terceros/remates.php`).
* **Base:** `dipei.fn_remate_lote_actual`, `dipei.fn_remate_decidir`, `dipei.fn_remate_retirar` (llama a `fn_compras_vencidas_retiro_automatico`).

## 2. Especificación

* Pantalla de normales con la fecha (mal escrita: hoy y aviso) y la barra de decisión; mayores y vehículos sin ella.
* Consulta AJAX: contratos en estado 8 del tipo, con lo que debe a la fecha. Fecha mal escrita: `{"error": ...}`.
* Prórroga: el contrato normal en remate vuelve a vigente con la observación agregada; si hay lote, queda APLAZAR de origen PRORROGA. Si no está en remate, `false`. Solo por POST: con GET responde 405 y `false` sin tocar nada (WCD-SEC-012, en las dos aplicaciones).
* Remate: contratos con su decisión y aplazamientos anteriores (solo POST; crea el lote si falta), conceptos, decidir (validaciones de decisión, concepto, motivo, fecha y lote vigente; errores de la base como texto), retiro final, historial (decisiones y cambios de estado) y listado de decisión en PDF (sin lote, vuelve a `retirar_vencidos?respuesta=0`).

## 3. Implementación (Laravel)

* `routes/ci/4-remates.php`, `app/Http/Controllers/Informes/RetirarVencidosController.php`, `app/Http/Controllers/Informes/RematesController.php`, `app/Services/Informes/RematesService.php`, vista `resources/views/informes/vencidos/retirar.blade.php`.

## 4. Diferencias con el original

* Ninguna en lo comparado. Las pantallas de mayores y vehículos no reciben fecha: el CodeIgniter del laboratorio pinta el aviso de PHP de la variable indefinida (producción no); la paridad lo normaliza.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/RematesTest.php` (5): contratos por GET, aplazar sin motivo, lote cambiado, aviso de la base, contratos limpios.
* Paridad `tests/Paridad/casos/4-remates.php` (43 casos): pantallas, consulta, prórroga, contratos, conceptos, 13 de decidir, 3 de retiro final, historial, PDF y cajero sin permiso. Negocio 24 con los contratos sintéticos fijos 990100–990103; compara estados, observación, fecha de retiro, lotes, decisiones, retiros y caja.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 79/79 iguales; PHPUnit 5/5 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
