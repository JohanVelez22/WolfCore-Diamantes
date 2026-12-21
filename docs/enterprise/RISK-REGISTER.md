# Registro de riesgos

Severidad: P0 crítico · P1 alto · P2 medio · P3 bajo · P4 mejora.

| Id | Riesgo | Sev. | Evidencia | Mitigación | Estado |
|---|---|---|---|---|---|
| RK-01 | Fórmulas de dinero, distribución de pagos y pagos entre compraventas sin confirmar: implementarlas a ciegas cambiaría saldos reales | P0 | BUSINESS-RULES Q-01 a Q-05 | No se toca ninguna escritura de dinero hasta tener el código CI y la confirmación del dueño (etapa E2) | Abierto |
| RK-02 | Operaciones duplicadas por doble clic en el sistema original | P0 | Confirmado: 94 prórrogas probables duplicadas desde 2025 por 3 877 000 COP (FINDINGS §4) | Idempotencia como infraestructura común antes de migrar escrituras (E4). Mientras tanto CodeIgniter sigue igual | Abierto |
| RK-03 | Consecutivos repetidos en el original | P0 | Confirmado: 7 facturas y 1 prórroga repetidas desde 2025; causa `MAX + 1` sin bloqueo (FINDINGS §3) | Auditar funciones de consecutivos en `dipei` (E2) y probar concurrencia en bases `_prueba` | Abierto |
| RK-04 | Un comando de Laravel borra o reescribe una base con datos reales | P0 | `dipei` contiene datos de clientes | WCD-SEC-002 | Mitigado |
| RK-05 | Dependencias con vulnerabilidades conocidas | P1 | 54 avisos en 11 paquetes (2026-12-21) | WCD-SEC-001; repetir `composer audit` en cada entrega | Mitigado |
| RK-06 | En Diamantes el rol de la base es dueño del esquema: un error de SQL podría alterar estructura | P1 | `PLAN_MIGRACION.md` §9 | Pasar al modelo de Dollar (permisos mínimos). Requiere aprobación y ventana de despliegue | Abierto |
| RK-07 | Permisos posicionales que chocan entre empresas (130/131) | P1 | `DIFERENCIAS_D_L.md` | Mapa por instancia (hecho); permisos con nombre al unificar | Parcial |
| RK-08 | Alcance del plan v3 (~74 000 líneas por migrar más funciones nuevas) frente a la urgencia comercial | P1 | Tamaño en `PLAN_MIGRACION.md` §7.1 | Entregas por ola con paridad; prioridad a caja y contratos; cada entrega usable por sí sola | Abierto |
| RK-09 | Contexto histórico incompleto (conversación anterior no disponible) | P2 | B-01 | Exportar la conversación; mientras tanto, las decisiones salen solo de documentos versionados | Abierto |
| RK-10 | H-01: "Acumulado propio" sale vacío en Dollar | P2 | `HALLAZGOS.md` | D-05 propuesta, espera decisión | Abierto |
| RK-12 | Producción usa el esquema original (39 funciones, 2 disparadores), no el de WolfCore: Laravel no puede conectarse hoy (login con otra firma) | P0 | FINDINGS §2 | Decidido: migraciones de WolfCore, probadas en copia (SCHEMA-ALIGNMENT). Falta desplegar | Mitigado en copia |
| RK-13 | Interés y valores de pago llegan del navegador sin recálculo en el servidor | P0 | FINDINGS §5 | En Laravel el servidor calcula y la base valida; nunca se confía en el total del formulario | Abierto |
| RK-14 | Abono a capital fuera de transacción: el original puede quedar retirado sin contrato nuevo | P0 | FINDINGS §6 | Detección diaria con `wolfcore:integridad`; corrección al migrar (una sola transacción) | Abierto (detectado) |
| RK-15 | SQL armado con texto en la creación de contratos por abono | P1 | FINDINGS §6 | Parámetros enlazados en Laravel | Abierto |
| RK-11 | Si PHP muere por error fatal, Laravel no guarda la sesión compartida | P3 | `PARIDAD.md` | Aceptado: solo se pierde lo de esa petición | Aceptado |
