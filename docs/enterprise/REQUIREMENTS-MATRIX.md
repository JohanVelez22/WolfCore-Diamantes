# Matriz de requisitos

Requisitos consolidados de todas las fuentes ([`CONTEXT-SOURCES.md`](CONTEXT-SOURCES.md)). Prioridad: P0 crítico · P1 alto · P2 medio · P3 bajo · P4 mejora. Estado: **Hecho** (con evidencia) · **Parcial** · **Pendiente** · **Bloqueado** · **Por confirmar** (regla de negocio sin confirmar).

Esta primera versión no incluye la conversación "Proyecto Diamantes replica con base de datos" (F-10, bloqueo B-01). Cuando esté disponible, sus solicitudes se agregan con su fecha; si contradicen algo de aquí, gana la más reciente salvo en reglas financieras, que se confirman con el dueño.

## Base y convivencia

| Id | Requisito | Fuente | Módulo | P | Estado | Evidencia / trabajo pendiente | Criterio de aceptación |
|---|---|---|---|---|---|---|---|
| R-001 | Una base de código para Diamantes y Dollar; diferencias como configuración | F-02 ADR-004, F-01 §3 | Plataforma | P1 | Hecho (ola 0) | `config/marca.php`, `config/funciones.php` | Ningún `if` por nombre de establecimiento |
| R-002 | No migrar ni rediseñar `dipei`; dinero y consecutivos por `dipei.fn_*` | F-02 ADR-002, F-01 §5 | Base | P0 | Hecho (regla vigente) | WCD-SEC-002 bloquea comandos destructivos | Ningún `migrate` sobre bases reales; pruebas `ProteccionBaseTest` |
| R-003 | Convivencia con CodeIgniter: misma sesión, CSRF y CSP | F-03 §3, F-01 §5 | Ola 0 | P0 | Hecho | 31 casos de paridad (`PARIDAD.md`) | Paridad igual en las dos instancias |
| R-004 | Migración por módulos con paridad antes de activar cada ruta | F-02 ADR-001, F-03 §6 | Todos | P0 | Parcial (ola 0 + piloto) | ~74 000 líneas pendientes (olas 1 a 5) | Ficha por módulo + paridad igual |
| R-005 | Errores del original se corrigen solo con registro D-xx aprobado | F-02 ADR-001, F-01 fase 23 | Todos | P1 | Hecho (mecanismo) | `DIFERENCIAS_APROBADAS.md` | Cada diferencia con aprobación, commit y prueba |
| R-006 | Separación de datos por empresa y negocio; consultas consolidadas solo con permiso | F-01 §3 | Plataforma | P0 | Pendiente | Definir alcance consolidado y permisos | Matriz de permisos con pruebas |

## Protección de datos (fase 1)

| Id | Requisito | Fuente | Módulo | P | Estado | Evidencia / trabajo pendiente | Criterio |
|---|---|---|---|---|---|---|---|
| R-010 | Respaldo PostgreSQL original inmutable, con checksum, fecha, formato y tamaño | F-01 fase 1 | Base | P0 | Bloqueado (B-03) | Requiere el computador del dueño | Registro en `DATABASE-AUDIT.md` |
| R-011 | Cinco entornos aislados: respaldo, referencia CI, candidata Laravel, sintética, conciliación | F-01 fase 1 | Base | P0 | Bloqueado (B-03) | Hoy existen `wolfcore_*` y `wolfcore_*_prueba` (`PARIDAD.md`) | Bases creadas y verificadas |
| R-012 | Pruebas destructivas imposibles sobre conexiones no autorizadas | F-01 fase 1 | Base | P0 | Hecho | WCD-SEC-002 | `ProteccionBaseTest` |
| R-013 | Sin respaldos, `.env`, credenciales ni datos personales en Git | F-01 fase 1 | Repositorio | P0 | Hecho (auditado) | Historial completo revisado el 2026-12-21: sin hallazgos | Revisión repetida antes de cada entrega |

## Dinero (fases 4 a 9)

| Id | Requisito | Fuente | Módulo | P | Estado | Evidencia / trabajo pendiente | Criterio |
|---|---|---|---|---|---|---|---|
| R-020 | Inventario de todas las fórmulas con fuente autorizada y ejemplo manual | F-01 fase 4 | Finanzas | P0 | Bloqueado (B-02) | Las fórmulas viven en `dipei.fn_*` y controladores CI | `FINANCIAL-FORMULAS.md` con pruebas independientes |
| R-021 | Distinguir pago de intereses, abono a capital y pago combinado; política de distribución | F-01 fase 5 | Contratos | P0 | Por confirmar | Ejemplo 500.000/50.000/150.000 del plan **no** es la política real | Política confirmada por el dueño + pruebas 4 y 5 |
| R-022 | Pagos de intereses de contratos entre compraventas, sin doble ingreso | F-01 fase 6 | Contratos / caja | P0 | Por confirmar | Pista: "Otras Compraventas" (solo D, permiso 130) consulta artículos de otros negocios; no se sabe si hay pagos cruzados hoy | Flujo confirmado + prueba 6 |
| R-023 | Caja: efectivo esperado, arqueo, medios de pago; transferencias no son efectivo | F-01 fase 7 | Caja | P0 | Por confirmar | Medio de pago efectivo/banco/mixto ya existe en CI (F-05) | Fórmula confirmada + prueba 15 |
| R-024 | Idempotencia: doble clic y reintentos producen una sola operación | F-01 fase 8 | Todas las escrituras | P0 | Pendiente | Problema reportado en el original (F-01) | Pruebas 1, 2 y 14 |
| R-025 | Consecutivos sin duplicados bajo concurrencia | F-01 fase 9 | Consecutivos | P0 | Pendiente | CI usa funciones con bloqueo (F-03); falta auditar alcance real | Prueba 3 y prueba de estrés |
| R-026 | Interés y sobrecosto iguales en Diamantes y Dollar | F-05 | Finanzas | P0 | Hecho (comparación de código) | Funciones y controladores iguales | Se re-verifica con paridad de la ola 4 |

## Operaciones (fases 10 a 12)

| Id | Requisito | Fuente | P | Estado | Nota |
|---|---|---|---|---|---|
| R-030 | Máquina de estados de contratos y artículos (no vender dos veces, no rematar retirados) | F-01 fase 10 | P0 | Pendiente | Pruebas 12 y 13 |
| R-031 | Centro de remates: pestañas, búsqueda por código, aplazamiento masivo con historial | F-01 fase 11 | P1 | Pendiente | CI ya tiene remate por lote, decisión SÍ/NO/APLAZAR y disparador `tr_remate_aplazar_si_paga` (F-04, F-05) |
| R-032 | Remate semanal automático | F-05 | P2 | Hecho en CI (solo D) | Bandera por instancia al migrar |
| R-033 | Centro de solicitudes y autorizaciones (precio mínimo, anulaciones, ajustes) | F-01 fase 12 | P1 | Pendiente | Pruebas 8, 9 y 10 |
| R-034 | Acumulado por usuario "propio" corregido (H-01) | F-06 D-05 | P2 | Por confirmar | Dollar sale siempre vacío; cambia cifras |

## Seguridad, interfaz, IA e integraciones

| Id | Requisito | Fuente | P | Estado | Nota |
|---|---|---|---|---|---|
| R-040 | OWASP Top 10 / ASVS, autorización en backend, auditoría de acciones | F-01 fase 13 | P0 | Parcial | Ola 0 revisada (F-06); dependencias sin avisos (WCD-SEC-001) |
| R-041 | Permisos con nombre en lugar de posiciones 130/131 que chocan | F-05 | P1 | Parcial | Mapa por instancia en `config/funciones.php` |
| R-042 | Sistema de diseño Liquid Glass, tema claro, colores de marca | F-01 fase 14 | P2 | Por confirmar (C-01) | Después de la paridad de cada pantalla (ADR-003) |
| R-043 | Responsive en todos los módulos, WCAG 2.2 AA | F-01 fase 15 | P2 | Pendiente | |
| R-044 | Diamantes AI con herramientas tipadas, sin SQL libre, opcional | F-01 fases 18-19 | P3 | Bloqueado (B-04) | Después de caja y contratos |
| R-045 | WhatsApp Business y Telegram por API oficial | F-01 fase 20 | P3 | Pendiente | CI ya usa WhatsApp (Meta) y SMS (AWS SNS) |
| R-046 | Automatizaciones y reportes programados con deduplicación | F-01 fase 21 | P3 | Pendiente | |
| R-047 | Mekano y facturación electrónica al final, con autorización expresa | F-01 fase 26 | P4 | Pendiente (reservada) | CI ya integra Mekano; se conserva sin tocar |
| R-048 | Documentación, trazabilidad WCD-*, CHANGELOG y STATE en cada avance | F-01 §7-15 | P1 | Hecho (iniciado) | Este conjunto de documentos |
| R-049 | Centro de Remates: tres pasos, aplazamientos con autorización, contrato completo y compra posterior | Orden de dirección, 28-dic-2026 | P1 | Hecho en laboratorio (WCD-REQ-011 y 015) | Preguntas 073 a 075 respondidas |
| R-051 | Renovar y retirar exige el permiso del tipo de contrato | Dirección, 29-dic-2026 (066) | P1 | Hecho en laboratorio (WCD-SEC-018) | |
| R-050 | Renovar al menos un mes saca el contrato de remate y conserva los meses que debe | Dirección, 28-dic-2026 (072) | P1 | Hecho en laboratorio (WCD-REQ-012, 014 y 016) | Preguntas 073 y 075 respondidas |
