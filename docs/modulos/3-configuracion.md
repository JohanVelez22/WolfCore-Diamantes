# Ola 3 · Opciones › Centro de Configuración (acciones)

| | |
|---|---|
| Estado | Acciones AJAX verificadas en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx. La pantalla sigue en CodeIgniter |
| Riesgo | Medio (ajustes del sistema, reglas que deciden qué contratos van a remate y conceptos de remate) |
| Permisos | 128 (todas); 129 además para guardar ajustes, reglas y conceptos |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `configuracion_guardar`, `configuracion_vista_previa`, `configuracion_vencidos_guardar`, `configuracion_vencidos_activo`, `configuracion_conceptos_guardar`, `configuracion_conceptos_activo` (solo POST, AJAX) → `sistema/C_Configuracion`.
* **Modelos:** `sistema/M_Configuracion` (`guardar`, `guardarParametroVencido`, `activarParametroVencido`, `solape`), `informes/M_Remates` (`guardarConcepto`, `activarConcepto`), `gerencia/M_Prevencimientos::textoAviso`, librería `Configuracion` (`validar`).
* **Tablas:** `dipei.configuracion`, `configuracion_historial` (solo inserción), `parametros_vencidos`, `remate_concepto`.

## 2. Especificación

* Guardar ajustes: todo o nada (si un valor no es válido no se guarda ninguno), solo escribe los que cambian, bloquea la fila y deja antes/después y motivo en el historial.
* Vista previa: el aviso de vencimiento con la plantilla enviada, para un contrato por vencer (5 días) y uno vencido (3 días), validada como al guardar.
* Reglas de vencidos: tipo 1, 3 o 4; meses pagados 0 a 999 (hasta ≥ desde); meses vencidos 1 a 120; sin cruzarse con otra regla activa del mismo tipo (un contrato saldría dos veces). Activar exige «hasta» y sin cruces.
* Conceptos de remate: nombre de 3 a 80 caracteres sin repetir, orden 0 a 999; activar o desactivar.
* Sin AJAX: página 404. Por GET: 404. Sin el permiso: acceso negado (JSON 403 por AJAX).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-configuracion.php`.
* **Controlador:** `app/Http/Controllers/Sistema/ConfiguracionController.php`.
* **Servicios:** `app/Services/Sistema/ConfiguracionService.php`, `app/Services/Remates/ConceptosRemateService.php`; `PrevencimientosService::textoAviso` (agregado).

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).
* **Siguen en CodeIgniter:** la pantalla `centro_configuracion` y `configuracion_estado`. Su panel reúne comprobaciones de Copias de Seguridad, Estado del Sistema, facturación electrónica y Plan de Cuentas; se migran cuando esas áreas estén en Laravel.

## 5. Pruebas

* PHPUnit `tests/Feature/Sistema/ConfiguracionTest.php` (3): reglas inválidas sin tocar la base, texto del aviso, permisos 128/129 y solo AJAX.
* Paridad `tests/Paridad/casos/3-configuracion.php` (34 casos, 20 con verificación de lo escrito y del evento). El historial no admite borrado: se compara lo agregado después de una marca de la sesión de prueba.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 54/54 iguales (34 respuestas + 20 efectos en la base).
