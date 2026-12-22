# Contexto maestro de WolfCore Diamantes

> Documento de entrada para cualquier persona o agente que continúe el proyecto. Resume lo que está **verificado**; lo que no lo está aparece como pendiente o bloqueado. Fuentes en [`CONTEXT-SOURCES.md`](CONTEXT-SOURCES.md).
> Última actualización: 2026-12-21.

## 1. Qué es

WolfCore Diamantes es el sistema de compraventa con contratos de retroventa y joyería de la organización: **El Diamante** y **Joyerías El Dólar**, con sus negocios y sucursales (Diamantes: 17 negocios y 72 usuarios en la copia local; Dollar: 8 y 11, F-04).

Hoy funciona con **dos aplicaciones CodeIgniter 3** (Diamantes 3.8.0 y Dollar) sobre PostgreSQL, cada una con su base y el esquema `dipei` (75 tablas, 61 funciones PL/pgSQL, ~200 disparadores). Este repositorio es su reemplazo en **Laravel 13**, que crece módulo por módulo mientras las dos conviven (F-03).

## 2. Un solo ecosistema (ADR-004 + plan v3 §3)

* **Un código, varias instancias.** `WOLFCORE_INSTANCIA=diamantes|dollar` elige el `.env`. Marca, banderas y permisos por instancia en `config/marca.php` y `config/funciones.php`. No hay condiciones por nombre de establecimiento en el código.
* **Datos separados.** Cada empresa conserva su base, cajas, consecutivos, usuarios y reportes. Unir bases o esquemas requiere análisis de impacto, pruebas y aprobación (plan v3 §3, ADR-002).
* **Diferencias legítimas como configuración**, con el comportamiento actual de cada empresa como valor por defecto (8 reglas distintas, F-05).

## 3. Arquitectura vigente

```mermaid
flowchart LR
  N[Navegador] --> X[Nginx por instancia]
  X -- rutas migradas --> L[Laravel 13<br/>public/index.php]
  X -- el resto --> C[CodeIgniter 3]
  L <-- misma sesión ci_session_* y CSRF --> C
  L --> D[(PostgreSQL<br/>esquema dipei)]
  C --> D
  D --- F[61 funciones fn_* y ~200 disparadores:<br/>dinero, consecutivos, auditoría]
```

* La base es la fuente autorizada del dinero: Laravel **llama** a `dipei.fn_*`, no reescribe esos cálculos (ADR-002).
* Versiones comprobadas (2026-12-21, `composer.lock` y entorno): PHP 8.3 (plataforma fijada en `composer.json`), Laravel 13.48.0, PHPUnit 12, PostgreSQL 15 en el computador del dueño (README), Node 22 solo para Vite. Frontend actual: el de CodeIgniter (Bootstrap 4.6.2, jQuery 3.7.1, DataTables, skin v10).

## 4. Qué está hecho (verificado)

| Pieza | Evidencia |
|---|---|
| Ola 0: sesión compartida, login/logout, layout, CSRF, CSP con nonce, permisos | 31 casos de paridad iguales en Diamantes y Dollar (`PARIDAD.md`), revisión de seguridad independiente con 11 hallazgos corregidos |
| Piloto: Informes › Acumulado por usuario (permiso 85) | Paridad igual; activo en el sitio local de Diamantes desde 2026-11-18 |
| 22 pruebas PHPUnit sin base (sesión, CSRF, CSP, permisos, escapado) | Pasan el 2026-12-21 |
| Línea base del plan v3 (esta sesión) | 54 avisos de seguridad en dependencias corregidos (WCD-SEC-001); bloqueo de comandos destructivos fuera de bases desechables (WCD-SEC-002); 34 pruebas pasan |

Tamaño pendiente: ~74 000 líneas de CodeIgniter en las olas 1 a 5 (F-03, F-09). Lo migrado es aproximadamente el 5 %.

## 5. Contradicciones entre el plan v3 y decisiones anteriores

Se resuelven a favor de la instrucción más reciente del dueño **solo si no afecta dinero**; las demás esperan confirmación.

| Id | Tema | Antes | Plan v3 (2026-12-21) | Propuesta |
|---|---|---|---|---|
| C-01 | Interfaz | ADR-003: las pantallas migradas se ven igual que hoy; el rediseño va después, por pantalla, con ADR | Rediseño Liquid Glass en todo el proyecto (fase 14) | Compatible si se respeta el orden de ADR-003: primero lógica y paridad, después rediseño por pantalla. Necesita un ADR-005 que fije el sistema de diseño. **Pide confirmación** |
| C-02 | Corrección de errores del original | ADR-001: un error del original se corrige con un registro D-xx aprobado; mientras tanto se conserva | "No copies errores del sistema anterior" (fase 23) | No hay conflicto real: se sigue el mecanismo D-xx. Los que cambian cifras (H-01) siguen esperando aprobación |
| C-03 | Fórmulas en PHP | ADR-002: las escrituras de dinero van por `dipei.fn_*` | "El backend debe ser la fuente autorizada" (fase 4) | Compatible: la base es parte del backend. No se duplican cálculos en PHP |

## 6. Bloqueos activos

Ver [`STATE.md`](STATE.md) §Bloqueos. Lo esencial: el código CodeIgniter, el respaldo PostgreSQL y la conversación histórica están en el computador del dueño; sin ellos no se pueden confirmar fórmulas ni pagos entre compraventas, y la regla es no inventarlos.
