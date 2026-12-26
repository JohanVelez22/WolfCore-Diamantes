# Ola 3 · Opciones › Centro de Configuración

| | |
|---|---|
| Estado | Pantalla, panel de estado y acciones AJAX verificados en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (ajustes del sistema, reglas que deciden qué contratos van a remate y conceptos de remate) |
| Permisos | 128 (todas); 129 además para guardar ajustes, reglas y conceptos |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `centro_configuracion` (pantalla), `configuracion_estado` (solo GET, AJAX), `configuracion_guardar`, `configuracion_vista_previa`, `configuracion_vencidos_guardar`, `configuracion_vencidos_activo`, `configuracion_conceptos_guardar`, `configuracion_conceptos_activo` (solo POST, AJAX) → `sistema/C_Configuracion`.
* **Modelos:** `sistema/M_Configuracion` (`estado`, `historial`, `parametrosVencidos`, `contratosPorParametro`, `guardar`, `guardarParametroVencido`, `activarParametroVencido`, `solape`), `informes/M_Remates` (`conceptos`, `guardarConcepto`, `activarConcepto`), para el panel: `facte/M_Facturas` (`getAlertasResolucion`, `getIndicadores`, solo lectura), `sistema/M_Respaldos::ultimo` y `Respaldos::estado`, `sistema/M_EstadoSistema::basico` (PHP y migraciones), `M_PreciosOro::vigentes`, `M_Indicadores::metas`, `M_PlanCuentas::revisar`, `gerencia/M_Prevencimientos::textoAviso`, librería `Configuracion` (`validar`).
* **Tablas:** `dipei.configuracion`, `configuracion_historial` (solo inserción), `parametros_vencidos`, `remate_concepto`.

## 2. Especificación

* Pantalla: panel de estado (resoluciones y facturas electrónicas por enviar, reglas de vencidos, último respaldo, precios del oro, metas del mes, revisión contable, versión de PHP y migraciones de `sql/`), accesos a las pantallas de configuración según permisos, ajustes por grupo, reglas de vencidos con los contratos que enviaría hoy cada una, conceptos de remate, datos que se imprimen e historial (50). Cada bloque del panel está aislado: si uno falla queda en «Comprobación no disponible».
* `configuracion_estado`: el panel recalculado en JSON, con el enlace de cada tarjeta si el usuario tiene el permiso.
* Guardar ajustes: todo o nada (si un valor no es válido no se guarda ninguno), solo escribe los que cambian, bloquea la fila y deja antes/después y motivo en el historial.
* Vista previa: el aviso de vencimiento con la plantilla enviada, para un contrato por vencer (5 días) y uno vencido (3 días), validada como al guardar.
* Reglas de vencidos: tipo 1, 3 o 4; meses pagados 0 a 999 (hasta ≥ desde); meses vencidos 1 a 120; sin cruzarse con otra regla activa del mismo tipo (un contrato saldría dos veces). Activar exige «hasta» y sin cruces.
* El número de contratos de cada regla sale de una sola consulta para todas (WCD-PERF-002).
* Conceptos de remate: nombre de 3 a 80 caracteres sin repetir, orden 0 a 999; activar o desactivar.
* Sin AJAX: página 404. Por GET: 404. Sin el permiso: acceso negado (JSON 403 por AJAX).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-configuracion.php`.
* **Controlador:** `app/Http/Controllers/Sistema/ConfiguracionController.php` (pantalla y panel: WCD-FEAT-041).
* **Vistas:** `resources/views/sistema/{configuracion,configuracion_script}.blade.php` (convertidas literal, `sinModalNegocio`).
* **Servicios:** `app/Services/Sistema/ConfiguracionService.php`, `app/Services/Remates/ConceptosRemateService.php`; `PrevencimientosService::textoAviso` (agregado); panel: `app/Services/Sistema/EstadoConfiguracionService.php` y `app/Support/Sistema/EstadoSistema.php` (listas de PHP y de migraciones copiadas de `application/config/sistema.php`: al cambiarlas allá, cambiarlas aquí; las migraciones se buscan en `sql/` de la instalación de CodeIgniter, `CI_RUTA_PUBLICA`).

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).
* Las pantallas a las que enlaza el panel (Copias de Seguridad, Estado del Sistema, Listar Facturas) siguen en CodeIgniter; el panel solo lee sus tablas. La versión de PHP es la del proceso que sirve la página.

## 5. Pruebas

* PHPUnit `tests/Feature/Sistema/ConfiguracionTest.php` (3): reglas inválidas sin tocar la base, texto del aviso, permisos 128/129 y solo AJAX; `tests/Unit/EstadoSistemaTest.php` (1): versión de PHP frente a la lista.
* Paridad `tests/Paridad/casos/3-configuracion.php` (44 casos, 20 con verificación de lo escrito y del evento; 10 de pantalla y panel, con reglas completas, incompletas y sin reglas). El historial no admite borrado: se compara lo agregado después de una marca de la sesión de prueba.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 54/54 iguales (34 respuestas + 20 efectos en la base).
* **2026-12-22, Diamantes, laboratorio:** 64/64 iguales con la pantalla y el panel (WCD-FEAT-041).
