# Continuidad del trabajo autónomo

Punto de retome para cualquier agente (Claude, Codex u otro). Se actualiza al terminar cada etapa. Leer antes `STATE.md` y `REPORTE_AVANCES.md`.

## Última actualización: 2026-12-22 14:15 (hora de Colombia)

| | |
|---|---|
| Última tarea completada | WCD-FIN-006: integridad del dinero de la sección 7 revisada punto por punto (`REPORTE_AVANCES.md`) y 5 comprobaciones nuevas en `wolfcore:integridad` |
| Trabajo en ejecución | Orden maestra del 2026-12-22 14:04: revisión de integridad del dinero (sección 7), tareas `remate_semanal` y `fotos_heredadas`, rediseño (E7) y manuales (E10) |
| Último commit en GitHub | `main` = `31d19c2` (WolfCore). Proyectodiamantes `main` con PRs 1 a 10 |
| Publicación | **Autorizada por el dueño el 2026-12-22 14:07 para cada etapa validada**: rama `claude/project-thread-cjm2vh` → PR → fusión a `main`, y aviso en el reporte de la etapa. Producción, bases reales y envíos siguen requiriendo autorización aparte |
| Laboratorio de la nube | PostgreSQL 16 en 127.0.0.1:5432, base `diamond_app_prueba`; CodeIgniter en 8201 (rama local `lab/integracion` = `main`), Laravel en 8202, proxy en 8200 (`/home/user/lab/scripts/proxy.js`). Si el contenedor se reinicia: `pg_ctlcluster 16 main start` y arrancar los tres (ver `GUIA-PRUEBA-LOCAL.md` §4) |
| Laboratorio del dueño | Windows, `C:\Proyectos\WolfCore-Diamantes\.lab` (CI 8201, Laravel 8202, PostgreSQL 5434). No accesible desde la nube; versión sin confirmar |
| Últimas pruebas (sobre lo fusionado) | Paridad 2077 sin diferencias; PHPUnit 287/287 (1367 aserciones); `e2e_operaciones` 42/42; concurrencia y doble envío HTTP sin diferencias; validador 103/107 (4 = permisos del cajero de laboratorio); Proyectodiamantes `verificar_todo.sh` en orden |

## Problemas pendientes

| Prioridad | Problema | Siguiente paso |
|---|---|---|
| P1 | `remate_semanal` y `fotos_heredadas` solo en seco en Laravel | Portar la ejecución real con paridad (cambian estados de contratos y copian fotos) |
| P2 | Rediseño de pantallas (E7) sin empezar | Tablero, menú y caja primero; sin cambiar ids, names ni respuestas |
| P2 | Manuales de uso (E10) | Uno por módulo, desde las fichas de `docs/modulos/` |
| P3 | Observaciones del dueño abiertas (Corregir datos parcial, historial de abonos, tiquete en blanco de mayores, `codificar_password`, rematar fija fecha) | Documentadas; no cambiar reglas sin su confirmación |

## Dependencias

* Rama de Codex `codex/control-paridad` (`3caa211`, `7aeab35`, `0f703ca`): no está en GitHub ni en los archivos del proyecto. Para integrarla: `git bundle create codex.bundle codex/control-paridad` en el equipo del dueño y subirla a `laboratorio/`.

## Decisiones pendientes del dueño

1. Hacer privado el repositorio WolfCore-Diamantes.
2. Autorizar la publicación y fusión de cada etapa nueva.
3. Ventana para aplicar en producción `2026-12_indice_retiro_movimiento.sql` y `2026-12_anular_retiro_vehiculo.sql`.
4. Quién tiene el permiso 102 (descargar la base) en producción.
5. Facturación electrónica, Mekano y DIAN: al final.

## Próxima acción concreta

Portar `remate_semanal` y `fotos_heredadas` (tareas programadas) con ejecución real y paridad contra `php index.php tareas`.
