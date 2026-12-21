# Estado del proyecto

> Actualizar después de cada avance relevante. Lo primero que lee cualquier agente que continúe.

## Ahora

| | |
|---|---|
| Fecha | 2026-12-21 |
| Etapa | E0 (fase 0) terminada en lo posible sin el computador del dueño; E1 (fase 1) parcial |
| Rama | `claude/project-thread-cjm2vh` |
| Objetivo de la etapa | Contexto consolidado, línea base y protección de datos antes de tocar lógica de negocio |
| Próxima acción | Con acceso al computador del dueño: registrar y proteger el respaldo PostgreSQL (DATABASE-AUDIT §3) y leer el código CodeIgniter de dinero para responder Q-01 a Q-05 (BUSINESS-RULES) |

## Línea base (2026-12-21)

| Medición | Resultado |
|---|---|
| PHPUnit antes de cambios | 22/22, 85 aserciones |
| PHPUnit después | 34/34, 109 aserciones |
| `composer audit` antes / después | 54 avisos en 11 paquetes (3 de severidad alta en `symfony/http-foundation`, 1 en `guzzle`, 1 en `laravel/framework`) / 0 |
| `pint --test` | 8 archivos existentes con diferencias de estilo (no se reformatean en esta entrega para no mezclar cambios; ver WCD-REF-001 propuesto) |
| Secretos o respaldos en el historial de Git | Ninguno |
| Módulos migrados | Ola 0 + piloto (Acumulado por usuario); ~5 % del código de CodeIgniter |

## Cambios de esta entrega

| Id | Fecha | Fase | Descripción | Archivos | Pruebas | Commit | Reversión |
|---|---|---|---|---|---|---|---|
| WCD-SEC-001 | 2026-12-21 | 0 | Actualización de los 11 paquetes con avisos de seguridad (parches y menores, dentro de `composer.json`) | `composer.lock` | 22/22 con el `vendor` reinstalado; `composer audit` = 0 | `78b5400` | `git revert 78b5400` + `composer install` |
| WCD-DOC-001 | 2026-12-21 | 0 | Laravel Boost (pedido por CLAUDE.md) e instrucciones del proyecto para Claude Code y Antigravity | `CLAUDE.md`, `AGENTS.md`, `.claude/skills`, `boost.json`, `composer.*` | 22/22 | `971aabe` | `git revert 971aabe` |
| WCD-SEC-002 | 2026-12-21 | 1 | Comandos destructivos bloqueados fuera de bases desechables | `app/Support/ProteccionBase.php`, `AppServiceProvider`, `config/wolfcore.php`, `tests/Feature/ProteccionBaseTest.php` | 34/34 | `83a6767` | `git revert 83a6767` |
| WCD-DOC-002 | 2026-12-21 | 0 | Documentación persistente `docs/enterprise/` y `CHANGELOG.md` | `docs/enterprise/*`, `CHANGELOG.md`, `README.md` | — | (este commit) | `git revert` |

## Bloqueos

| Id | Bloqueo | Qué destraba | Qué se necesita |
|---|---|---|---|
| B-01 | La conversación "Proyecto Diamantes replica con base de datos" no es accesible desde la sesión en la nube | Solicitudes históricas del dueño | Exportarla (o abrir una sesión en el computador del dueño) |
| B-02 | Código CodeIgniter de Diamantes y Dollar solo en `C:\Proyectos` | Fórmulas, pagos entre compraventas, caja, consecutivos (E2) | Acceso a la carpeta desde Claude (conectar el computador) |
| B-03 | Respaldo PostgreSQL y copias locales solo en el computador del dueño | Fase 1 completa, paridad, pruebas con PostgreSQL real | Igual que B-02 |
| B-04 | `JohanVelez22/wolfcore-dev` no está entre los repositorios de la sesión | Fase 18 (IA) | Agregarlo como repositorio de solo lectura cuando lleguemos a E9 |

## Decisiones pendientes del dueño

* C-01: confirmar que el rediseño Liquid Glass se hace después de la paridad de cada pantalla (ADR-003), con un ADR-005 para el sistema de diseño.
* Q-01 a Q-07 de [`BUSINESS-RULES.md`](BUSINESS-RULES.md).
* D-05 (H-01) y D-06 (H-03), ya propuestas.
* RK-06: rol sin dueño del esquema en Diamantes.

## Propuestas listas para hacer

* WCD-REF-001: aplicar Pint a los 8 archivos existentes en un commit aparte, solo formato.
* E3: empezar la ola 1 (consultas e informes de solo lectura), que no toca dinero y da la línea base de cifras de caja. Requiere B-02/B-03 para la paridad.
