# Plan maestro (ejecución)

Versión operativa del [plan maestro v3](PROMPT-MAESTRO-V3.md), ajustada a lo que ya existe en el repositorio y a las decisiones vigentes ([`DECISIONES.md`](../DECISIONES.md)). El plan v3 completo sigue siendo la referencia de alcance; este documento dice **en qué orden** y **con qué dependencias** se ejecuta.

## 1. Principio

No se reinicia nada. El plan v3 se monta sobre la migración por olas que ya está aprobada (ADR-001): cada módulo de CodeIgniter se reescribe en Laravel con paridad, y las fases del plan v3 (finanzas, idempotencia, consecutivos, remates, autorizaciones, diseño) se aplican **dentro** de la ola en la que migra cada módulo, no como una capa aparte.

## 2. Reglas no negociables

Las de la §5 del plan v3, más las vigentes del proyecto:

* Base `dipei` intacta; dinero por `dipei.fn_*` (ADR-002). Comandos destructivos bloqueados fuera de bases desechables (WCD-SEC-002).
* Nada de datos reales en Git, capturas o documentos compartidos.
* Ninguna fórmula ni regla financiera sin confirmación ([`BUSINESS-RULES.md`](BUSINESS-RULES.md) §Preguntas).
* Las dudas comerciales se le preguntan a dirección juntas, numeradas y por módulo. Cada una trae un ejemplo de la compraventa con fechas y dinero, opciones A a D, lo que hace hoy el programa, una recomendación y las consecuencias. Antes se revisa si ya está respondida. Lo técnico no se pregunta, y el trabajo sigue mientras responden. El registro de decisiones se lleva fuera de este repositorio público.
* Nada en producción, ningún mensaje real y nada de Mekano sin aprobación expresa.
* Cada cambio: id `WCD-*`, prueba, commit pequeño, `CHANGELOG.md` y [`STATE.md`](STATE.md).

## 3. Etapas

| Etapa | Fases del plan v3 | Contenido | Depende de | Estado |
|---|---|---|---|---|
| E0 | 0 | Inventario, línea base, contexto, matriz de requisitos | — | **Hecha en lo que se puede sin el computador del dueño** |
| E1 | 1 | Respaldo inmutable con checksum, cinco bases aisladas, protección de conexiones, auditoría de exposición | Acceso al computador (B-03) | Parcial: protección (WCD-SEC-002) y auditoría de Git hechas |
| E2 | 4, 5, 6, 7, 9 (auditoría, sin cambios) | Leer las 61 funciones `dipei` y los controladores de dinero; documentar cada fórmula con ejemplo manual; responder Q-01 a Q-05 con el dueño | E1, código CI (B-02) | Hecha (WCD-DOC-005..008; observaciones para el dueño en `FINANCIAL-FORMULAS.md`) |
| E3 | 2, 3, 22 | Ola 1 completa (17 controladores de solo lectura) con servicios, Form Requests, pruebas y paridad. Incluye informes de caja y dashboard, que dan la línea base de cifras | E1 | Hecha en laboratorio (WCD-FEAT-001..019, 056, 061) |
| E4 | 8, 9 | Idempotencia y consecutivos como infraestructura común (clave de idempotencia persistente, bloqueos, pruebas de concurrencia contra PostgreSQL real) antes de migrar cualquier escritura | E2 | Hecha (WCD-FEAT-037, `IDEMPOTENCIA-CONSECUTIVOS.md`) |
| E5 | 2, 3 | Olas 2 y 3: impresiones, clientes, usuarios, catálogos | E3 | Hecha en laboratorio salvo `actualizar_resoluciones` (va con FE) |
| E6 | 5, 6, 7, 10, 11, 12 | Ola 4: contratos, abonos, retroventas, separados, ventas, anulaciones, caja, cierre, remates; pagos entre compraventas; centro de remates; centro de autorizaciones | E2, E4 | Hecha en laboratorio (WCD-FEAT-038..055); esperan decisiones del dueño (A-1, retiro de vehículo) |
| E7 | 14, 15, 16 | Sistema de diseño (ADR-005), rediseño pantalla por pantalla, responsive y accesibilidad, documentos e impresiones | C-01 confirmado; pantalla ya migrada | Pendiente |
| E8 | 13, 17 | Auditoría de seguridad y rendimiento completas | E6 | En curso: auditorías de dependencias, validador y medición de 305 pantallas (2026-12-22) |
| E9 | 18, 19, 20, 21 | Diamantes AI, cola, WhatsApp/Telegram, automatizaciones | E6, B-04 | Pendiente |
| E10 | 23, 24, 25 | Paridad completa, convivencia, preparación para producción, manuales | E6 a E9 | En curso: generador del bloque de Nginx y guía `CONVIVENCIA-DESPLIEGUE.md` (2026-12-22); activación en producción espera autorización |
| E11 | 26 | Mekano y facturación electrónica | Autorización expresa | Reservada |
| E12 | 27 | Auditoría independiente final | Todo | Pendiente |

## 4. Orden de prioridad

El de la §20 del plan v3. En la práctica: nada de diseño ni IA mientras caja, contratos, idempotencia y consecutivos no estén migrados y probados.

## 5. Cómo se trabaja cada módulo

1. Ficha en `docs/modulos/` (plantilla en [`modulos/README.md`](../modulos/README.md)).
2. Especificación desde el código original y, si toca dinero, fórmulas en `FINANCIAL-FORMULAS.md` con ejemplo manual independiente.
3. Implementación limpia (controlador delgado, Form Request, servicio, Blade por componentes).
4. Pruebas PHPUnit + paridad en bases `_prueba`; concurrencia e idempotencia si escribe.
5. Diferencias D-xx registradas y aprobadas.
6. Activación en Nginx con su procedimiento de reversión.
7. `STATE.md`, `CHANGELOG.md` y matriz de requisitos actualizados.
