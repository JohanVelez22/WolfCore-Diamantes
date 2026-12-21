# Fuentes de contexto

Qué se consultó para reconstruir el contexto, con qué resultado y qué falta. Los requisitos de [`REQUIREMENTS-MATRIX.md`](REQUIREMENTS-MATRIX.md) citan estas fuentes por su id.

| Id | Fuente | Fecha | Acceso | Qué aporta |
|---|---|---|---|---|
| F-01 | Plan maestro WolfCore Diamantes Enterprise v3.0 ([`PROMPT-MAESTRO-V3.md`](PROMPT-MAESTRO-V3.md)) | 2026-12-21 | Leído completo | Alcance de 28 fases, reglas no negociables, pruebas obligatorias, estructura de documentación |
| F-02 | [`docs/DECISIONES.md`](../DECISIONES.md) (ADR-001 a ADR-004) | 2026-11-17/18 | Leído | Decisiones aprobadas por el dueño: reescritura limpia por módulo, base `dipei` intacta, interfaz igual al principio, un código para dos empresas |
| F-03 | [`docs/PLAN_MIGRACION.md`](../PLAN_MIGRACION.md) | 2026-11-17 | Leído | Arquitectura strangler con Nginx, sesión compartida, olas 0 a 5, criterio de apagado de CodeIgniter |
| F-04 | [`docs/INVENTARIO.md`](../INVENTARIO.md) | 2026-11-17 | Leído | 73 controladores, 53 modelos, 159 vistas, 61 funciones PL/pgSQL, ~200 disparadores, 75 tablas; riesgo y ola de cada pieza |
| F-05 | [`docs/DIFERENCIAS_D_L.md`](../DIFERENCIAS_D_L.md) | 2026-11-17 | Leído | Diferencias Diamantes/Dollar, reglas de negocio comparadas, choque de permisos 130/131, migraciones SQL |
| F-06 | [`docs/HALLAZGOS.md`](../HALLAZGOS.md), [`DIFERENCIAS_APROBADAS.md`](../DIFERENCIAS_APROBADAS.md), [`PARIDAD.md`](../PARIDAD.md), [`modulos/`](../modulos/README.md) | 2026-11-17/18 | Leído | H-01 a H-03, D-01 a D-06, 31 casos de paridad iguales en las dos instancias, revisión de seguridad independiente |
| F-07 | Historial Git del repositorio (14 commits, `5e77ac7` a `ddf78e7`) | 2026-11-17 a 2026-11-18 | Leído | Qué está hecho y cuándo |
| F-08 | Código Laravel del repositorio (`app/`, `config/`, `routes/`, `tests/`) | 2026-12-21 | Leído | Estado real: ola 0 + piloto, 22 pruebas |
| F-09 | Memoria del proyecto en Claude (notas de sesiones anteriores) | 2026-12-21 | Leído | Confirma: Laravel 13 strangler de dos apps CodeIgniter 3; recomendación de no reiniciar desde cero |
| F-10 | Conversación de Claude Code "Proyecto Diamantes replica con base de datos" | — | **Sin acceso** desde esta sesión en la nube | Bloqueo B-01: hay que exportarla o abrirla desde el computador del dueño |
| F-11 | Repositorios del fork WolfCore en GitHub: `JohanVelez22/Proyectodiamantes` (`54bbbcd`, 3.9.0) y `JohanVelez22/eldollar` (`36781e1`) | 2026-12-21 | Clonados | Migraciones SQL y pruebas de dinero y concurrencia (SCHEMA-ALIGNMENT.md) |
| F-11b | Código original en producción (`diamond_nuevo.rar`, Bitbucket `diamondteampei/diamond`, rama `developer`) | 2026-12-21 | Leído (laboratorio, no se versiona) | Fórmulas, abono a capital, pagos entre negocios, consecutivos (`FINDINGS-2026-12.md`) |
| F-12 | Respaldo PostgreSQL de producción `dmnd_2026-12-19.backup` | 2026-12-21 | Restaurado en laboratorio aislado | Fase 1 y auditoría de datos (`DATABASE-AUDIT.md` §3) |
| F-13 | Repositorio de referencia `JohanVelez22/wolfcore-dev` | — | **Sin acceso**: no está entre los repositorios de esta sesión | Bloqueo B-04: arquitectura de IA (fase 18); no bloquea las fases 0 a 17 |
| F-14 | Referencia competitiva gestionshop.co | — | No consultada todavía | Se revisa en la fase 3 (inventario funcional), sin copiar código ni interfaces |

## Notas

* Las fuentes F-02 a F-06 citan el código CodeIgniter con archivo y línea (commits `c959d37` de Diamantes y `36781e1` de Dollar). Son la mejor evidencia disponible del sistema original mientras no haya acceso a F-11.
* No se leyeron credenciales, `.env` ni conversaciones ajenas al proyecto.
