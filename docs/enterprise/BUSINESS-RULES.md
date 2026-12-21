# Reglas de negocio

Solo se registran reglas con evidencia. Lo que no está confirmado aparece en la sección de preguntas abiertas y **no** se implementa hasta que el dueño lo confirme (plan v3 §5: no inventar fórmulas ni reglas).

## Confirmadas

| Id | Regla | Fuente | Dónde vive |
|---|---|---|---|
| BR-01 | Las operaciones de dinero, los consecutivos y la auditoría se ejecutan en PostgreSQL (`dipei.fn_*` y disparadores); las aplicaciones solo las llaman | ADR-002 | 61 funciones, ~200 disparadores |
| BR-02 | Cálculo de intereses y sobrecosto: igual en Diamantes y Dollar | `DIFERENCIAS_D_L.md` §1 | Funciones de renovación y retroventa |
| BR-03 | Abono en remate: si el cliente paga, el contrato se aplaza del remate | `DIFERENCIAS_D_L.md` §1 | Disparador `tr_remate_aplazar_si_paga` |
| BR-04 | Conceptos de remate obligatorios; concepto + detalle hasta 300 caracteres | `DIFERENCIAS_D_L.md` §1 (P-5) | `C_Remates` |
| BR-05 | Fotos mínimas por contrato: 1 | `DIFERENCIAS_D_L.md` §1 (P-3) | `configuracion.fotos_minimas` |
| BR-06 | Medio de pago: efectivo, banco o mixto | `DIFERENCIAS_D_L.md` §0 y §1 | Migración de medio de pago |
| BR-07 | Documento soporte de Mekano: todas las compras activas en Diamantes; solo contratos tipos 1 y 3 en Dollar ("confirmado por el negocio el 16-nov-2026") | `DIFERENCIAS_D_L.md` §1 | `M_PendientesMekano` |
| BR-08 | Bloqueo de login por usuario (`dipei.loguear`) y por IP: ventana fija en Diamantes, deslizante en Dollar | H-02 | `IngresoService`, `config/wolfcore.php` |
| BR-09 | Remate semanal automático solo en Diamantes (`remate_lote_semanal`) | `DIFERENCIAS_D_L.md` §1 | Tarea `remate_semanal` |
| BR-10 | Un negocio puede estar "cerrado: solo consulta" (Diamantes) | `config/funciones.php` | Columna `negocio_solo_consulta` |

## Preguntas abiertas (necesitan al dueño o el código original)

| Id | Pregunta | Por qué importa | Cómo se responde |
|---|---|---|---|
| Q-01 | Cuando un cliente paga más que los intereses pendientes, ¿cómo se distribuye el pago? ¿Primero intereses y el resto a capital? | Fase 5. El ejemplo del plan (500.000 / 50.000 / 150.000) es explícitamente sintético | Leer `fn_retiro_*`, `fn_prorroga_nueva` y `C_RetroventaCompras` (B-02) y confirmarlo con el dueño |
| Q-02 | ¿Un abono a capital cambia los intereses futuros? ¿Cómo se calcula el interés del periodo siguiente? | Fase 5 | Idem |
| Q-03 | ¿Hoy se reciben pagos de intereses de un contrato de otra compraventa? ¿En qué caja queda el dinero y cómo se liquida entre negocios? | Fase 6, prioridad máxima del plan | Conversación histórica (B-01) + código CI (B-02) + dueño |
| Q-04 | ¿El negocio exige numeración sin saltos en algún consecutivo (contratos, facturas)? | Fase 9: una secuencia no garantiza ausencia de saltos | Dueño + auditoría de `dipei` |
| Q-05 | Fórmula de caja esperada y arqueo que usa hoy el cierre | Fase 7 | `M_CierreCaja`, `C_CierreCaja` (B-02) |
| Q-06 | H-01: ¿qué debe mostrar "Acumulado propio"? | Cambia cifras visibles | Dueño, por empresa |
| Q-07 | ¿Zona horaria de negocio America/Bogota en todas las sedes? | Fase 21 y cierres de caja | Dueño |
