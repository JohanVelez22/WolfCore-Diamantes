# Estado del proyecto

> Actualizar después de cada avance relevante. Lo primero que lee cualquier agente que continúe.

## Ahora

| | |
|---|---|
| Fecha | 2026-12-21 |
| Etapa | E0 terminada; E1 hecha en laboratorio con el respaldo de producción; E2 (auditoría financiera) iniciada |
| Rama | `claude/project-thread-cjm2vh` |
| Objetivo de la etapa | Contexto consolidado, línea base y protección de datos antes de tocar lógica de negocio |
| Próxima acción | Aprobar ventana para desplegar migraciones + CodeIgniter de Proyectodiamantes en producción (SCHEMA-ALIGNMENT §4). En paralelo, ola 1: siguiente: estado del sistema (decisión: se queda en CodeIgniter, ver nota) |

## Línea base (2026-12-21)

| Medición | Resultado |
|---|---|
| PHPUnit antes de cambios | 22/22, 85 aserciones |
| PHPUnit después | 34/34, 109 aserciones |
| `composer audit` antes / después | 54 avisos en 11 paquetes (3 de severidad alta en `symfony/http-foundation`, 1 en `guzzle`, 1 en `laravel/framework`) / 0 |
| `pint --test` | 8 archivos existentes con diferencias de estilo (no se reformatean en esta entrega para no mezclar cambios; ver WCD-REF-001 propuesto) |
| Secretos o respaldos en el historial de Git | Ninguno |
| Módulos migrados | Ola 0 + piloto (Acumulado por usuario) + Tablero + Informe de Caja + Búsqueda global + Vencidos (pantallas) + Inventario + Consulta de compras + Imprimir vencidos + Facturas + Ficha del Cliente + Otras compraventas + Flujo de caja + Vitrina + Pre-vencimientos + Oro en desuso + Score de clientes + Indicadores y metas + Herramientas gerenciales + Avalúo (lectura) + Eventos + Sistema de diseño; todos alineados con Proyectodiamantes 3.9.0 |
| PHPUnit (2026-12-21, tras avalúo de joyas (lectura)) | 110/110 con PostgreSQL |
| Paridad Diamantes (2026-12-21) | 326/326 igual contra Proyectodiamantes 3.9.0 (usuarios de prueba: perfil 1 administrador de mayores y perfil 4 estándar; laboratorio: `php -S` en 8201/8202 sobre `diamond_app_prueba`) |

## Cambios de esta entrega

| Id | Fecha | Fase | Descripción | Archivos | Pruebas | Commit | Reversión |
|---|---|---|---|---|---|---|---|
| WCD-SEC-001 | 2026-12-21 | 0 | Actualización de los 11 paquetes con avisos de seguridad (parches y menores, dentro de `composer.json`) | `composer.lock` | 22/22 con el `vendor` reinstalado; `composer audit` = 0 | `78b5400` | `git revert 78b5400` + `composer install` |
| WCD-DOC-001 | 2026-12-21 | 0 | Laravel Boost (pedido por CLAUDE.md) e instrucciones del proyecto para Claude Code y Antigravity | `CLAUDE.md`, `AGENTS.md`, `.claude/skills`, `boost.json`, `composer.*` | 22/22 | `971aabe` | `git revert 971aabe` |
| WCD-SEC-002 | 2026-12-21 | 1 | Comandos destructivos bloqueados fuera de bases desechables | `app/Support/ProteccionBase.php`, `AppServiceProvider`, `config/wolfcore.php`, `tests/Feature/ProteccionBaseTest.php` | 34/34 | `83a6767` | `git revert 83a6767` |
| WCD-DOC-002 | 2026-12-21 | 0 | Documentación persistente `docs/enterprise/` y `CHANGELOG.md` | `docs/enterprise/*`, `CHANGELOG.md`, `README.md` | — | `cfbabe7` | `git revert cfbabe7` |
| WCD-FIN-001 | 2026-12-21 | 1-2 | `php artisan wolfcore:integridad`: auditoría de solo lectura (consecutivos repetidos, doble clic, abonos huérfanos, fechas imposibles) | `app/Services/Auditoria/IntegridadService.php`, `app/Console/Commands/AuditarIntegridad.php`, `tests/Feature/IntegridadTest.php` | 38/38 con PostgreSQL (4 nuevas sobre base sintética); sin PostgreSQL las 4 se omiten | (este commit) | `git revert` |
| WCD-DB-001 | 2026-12-21 | 1 | Migraciones SQL de WolfCore (31) probadas sobre la copia de producción: sin errores, totales idénticos, 22/22 reglas de dinero, 0 consecutivos repetidos bajo concurrencia (el original repite 12 prórrogas y 46 facturas) | `SCHEMA-ALIGNMENT.md` | Evidencia en el documento | (este commit) | Solo documentación; en producción, restaurar el respaldo |
| WCD-DOC-003 | 2026-12-21 | 1-2 | Hallazgos sobre producción y comportamiento actual de las fórmulas | `FINDINGS-2026-12.md`, `BUSINESS-RULES.md`, `DATABASE-AUDIT.md`, `RISK-REGISTER.md` | Cifras reproducidas con `wolfcore:integridad` sobre la copia | (este commit) | `git revert` |
| WCD-FIX-001 | 2026-12-21 | E3 | Marco común, cierre de sesión (solo POST) y piloto Acumulado alineados con Proyectodiamantes 3.9.0; 404 como `show_404()` | `resources/views/ci/*`, `informes/usuario/*`, `IngresoController`, `AcumuladoUsuario*`, `bootstrap/app.php`, `app/helpers/vista.php`, `config/wolfcore.php` | 48/48; paridad 41/41 | (este commit) | `git revert` |
| WCD-FEAT-001 | 2026-12-21 | E3 (ola 1) | Tablero (Panel) en Laravel | `routes/ci/1-dashboard.php`, `app/Http/Controllers/Dashboard`, `app/Services/Dashboard`, `resources/views/dashboard`, `tests/Feature/Dashboard`, `tests/Paridad/casos/1-dashboard.php`, `docs/modulos/1-dashboard.md` | 9 PHPUnit + 9 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-002 | 2026-12-21 | E3 (ola 1) | Informes › Caja (Operaciones Diarias) en Laravel | `routes/ci/1-informe-caja.php`, `CajaDiarioController`, `CajaDiarioService`, `resources/views/informes/caja`, `tests/Feature/Informes/CajaDiarioTest.php`, `tests/Paridad/casos/1-informe-caja.php`, `docs/modulos/1-informe-caja.md` | 7 PHPUnit + 29 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-003 | 2026-12-21 | E3 (ola 1) | Búsqueda global (Ctrl+K) en Laravel | `routes/ci/1-busqueda-global.php`, `BusquedaGlobalController`, `BusquedaGlobalService`, `tests/Feature/Busqueda/BusquedaGlobalTest.php`, `tests/Paridad/casos/1-busqueda-global.php`, `docs/modulos/1-busqueda-global.md`, H-04 | 6 PHPUnit + 34 paridad | (este commit) | `git revert`; en Nginx, quitar la ruta |
| WCD-FEAT-004 | 2026-12-21 | E3 (ola 1) | Vencidos › Proceso de remate (3 pantallas) en Laravel | `routes/ci/1-compras-vencidas.php`, `ComprasVencidasController`, `VencidosService`, `resources/views/informes/vencidos`, `tests/Feature/Informes/ComprasVencidasTest.php`, `tests/Paridad/casos/1-compras-vencidas.php`, `tests/Paridad/paridad.php` (sesión aparte para accesos negados), `docs/modulos/1-compras-vencidas.md`, H-05 | 4 PHPUnit + 11 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-005 | 2026-12-21 | E3 (ola 1) | Informes › Inventario (5 formularios, detallado y acumulado) en Laravel | `routes/ci/1-inventario.php`, `InventarioController`, `InventarioService`, `resources/views/informes/inventario`, `tests/Feature/Informes/InventarioTest.php`, `tests/Paridad/casos/1-inventario.php`, `docs/modulos/1-inventario.md`, H-06 | 8 PHPUnit + 38 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-006 | 2026-12-21 | E3 (ola 1) | Consultas › Compras (5 pantallas) en Laravel; AJAX siguen en CodeIgniter | `routes/ci/1-consulta-compras.php`, `ConsultaComprasController`, `resources/views/compras`, `tests/Feature/Compras/ConsultaComprasTest.php`, `tests/Paridad/casos/1-consulta-compras.php`, `docs/modulos/1-consulta-compras.md` | 3 PHPUnit + 19 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-007 | 2026-12-21 | E3 (ola 1) | Vencidos › Imprimir vencidos (37) e Informes › Facturación (69) en Laravel; búsqueda, guardado, zeta y comprobante siguen en CodeIgniter | `routes/ci/1-imprimir-vencidos-facturas.php`, `ImprimirVencidosController`, `FacturacionController`, `resources/views/informes/{vencidos/imprimir,facturacion}`, `tests/Feature/Informes/ImprimirVencidosFacturasTest.php`, `tests/Paridad/casos/1-imprimir-vencidos-facturas.php`, `docs/modulos/1-imprimir-vencidos-facturas.md` | 2 PHPUnit + 8 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-008 | 2026-12-21 | E3 (ola 1) | Consultas › Ficha del Cliente en Laravel; el marco acepta `sinModalNegocio` | `routes/ci/1-ficha-cliente.php`, `FichaClienteController`, `FichaClienteService`, `resources/views/clientes/ficha.blade.php`, `resources/views/layouts/ci.blade.php`, `tests/Feature/Clientes/FichaClienteTest.php`, `tests/Paridad/casos/1-ficha-cliente.php`, `docs/modulos/1-ficha-cliente.md` | 3 PHPUnit + 11 paridad | (este commit) | `git revert`; en Nginx, quitar la ruta |
| WCD-FEAT-009 | 2026-12-21 | E3 (ola 1) | Consultas › Otras Compraventas (pantalla y búsqueda AJAX) en Laravel; corrige la inyección SQL del original (H-07) | `routes/ci/1-articulos-otras.php`, `ArticulosOtrasController`, `ArticulosOtrasService`, `resources/views/compras/consultas/articulos_otras.blade.php`, `tests/Feature/Compras/ArticulosOtrasTest.php`, `tests/Paridad/casos/1-articulos-otras.php`, `docs/modulos/1-articulos-otras.md`, H-07 | 4 PHPUnit + 15 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-010 | 2026-12-21 | E3 (ola 1) | Gerencia › Flujo de Caja (pantalla y datos) en Laravel; base común de Gerencia (`App\Support\Gerencia\Gerencia`); Excel sigue en CodeIgniter | `routes/ci/1-flujo-caja.php`, `FlujoCajaController`, `FlujoCajaService`, `app/Support/Gerencia/Gerencia.php`, `resources/views/gerencia/flujo_caja.blade.php`, `tests/Feature/Gerencia/FlujoCajaTest.php`, `tests/Paridad/casos/1-flujo-caja.php`, `docs/modulos/1-flujo-caja.md` | 3 PHPUnit + 13 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-011 | 2026-12-21 | E3 (ola 1) | Gerencia › Vitrina y Etiquetas (pantalla y datos) en Laravel; Excel y PDF de etiquetas siguen en CodeIgniter; H-08 | `routes/ci/1-vitrina.php`, `VitrinaController`, `VitrinaService`, `resources/views/gerencia/vitrina.blade.php`, `tests/Feature/Gerencia/VitrinaTest.php`, `tests/Paridad/casos/1-vitrina.php`, `docs/modulos/1-vitrina.md` | 4 PHPUnit + 15 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-012 | 2026-12-21 | E3 (ola 1) | Gerencia › Pre-vencimientos (pantalla y datos) en Laravel; aviso, envío y Excel siguen en CodeIgniter | `routes/ci/1-prevencimientos.php`, `PrevencimientosController`, `PrevencimientosService`, `Gerencia::sqlClase`, `resources/views/gerencia/prevencimientos.blade.php`, `tests/Feature/Gerencia/PrevencimientosTest.php`, `tests/Paridad/casos/1-prevencimientos.php`, `docs/modulos/1-prevencimientos.md` | 3 PHPUnit + 11 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-013 | 2026-12-21 | E3 (ola 1) | Gerencia › Oro en Desuso (pantalla y datos) en Laravel; retirar y Excel siguen en CodeIgniter | `routes/ci/1-oro-desuso.php`, `OroDesusoController`, `OroDesusoService`, `resources/views/gerencia/oro_desuso.blade.php`, `tests/Feature/Gerencia/OroDesusoTest.php`, `tests/Paridad/casos/1-oro-desuso.php`, `docs/modulos/1-oro-desuso.md` | 3 PHPUnit + 9 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-014 | 2026-12-21 | E3 (ola 1) | Gerencia › Score de Clientes (pantalla, ranking y chip) en Laravel; recalcular y Excel siguen en CodeIgniter | `routes/ci/1-score.php`, `ScoreController`, `ScoreService`, `resources/views/gerencia/score.blade.php`, `tests/Feature/Gerencia/ScoreTest.php`, `tests/Paridad/casos/1-score.php`, `docs/modulos/1-score.md` | 3 PHPUnit + 17 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-015 | 2026-12-21 | E3 (ola 1) | Gerencia › Indicadores y Metas (pantalla y datos) en Laravel; guardar metas sigue en CodeIgniter | `routes/ci/1-indicadores.php`, `IndicadoresController`, `IndicadoresService`, `GerenciaService`, `resources/views/gerencia/indicadores.blade.php`, `tests/Feature/Gerencia/IndicadoresTest.php`, `tests/Paridad/casos/1-indicadores.php`, `docs/modulos/1-indicadores.md` | 3 PHPUnit + 13 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-016 | 2026-12-21 | E3 (ola 1) | Gerencia › Herramientas Gerenciales (pantalla y las cuatro pestañas) en Laravel; Excel y PDF siguen en CodeIgniter | `routes/ci/1-herramientas-gerenciales.php`, `HerramientasGerencialesController`, `GerenciaService`, `resources/views/gerencia/herramientas.blade.php`, `tests/Feature/Gerencia/HerramientasGerencialesTest.php`, `tests/Paridad/casos/1-herramientas-gerenciales.php`, `docs/modulos/1-herramientas-gerenciales.md` | 4 PHPUnit + 17 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-017 | 2026-12-21 | E3 (ola 1) | Gerencia › Avalúo de Joyas (pantalla y precios vigentes de la cinta) en Laravel; guardar precios y purezas sigue en CodeIgniter | `routes/ci/1-avaluo.php`, `AvaluoController`, `PreciosOroService`, `resources/views/gerencia/avaluo.blade.php`, `tests/Feature/Gerencia/AvaluoTest.php`, `tests/Paridad/casos/1-avaluo.php`, `docs/modulos/1-avaluo.md` | 2 PHPUnit + 7 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-018 | 2026-12-21 | E3 (ola 1) | Administración › Eventos (operaciones, detalle técnico y línea de tiempo) en Laravel | `routes/ci/1-eventos.php`, `EventosController`, `EventosService`, `EventosNegocio`, `resources/views/admin/eventos.blade.php`, `tests/Feature/Admin/EventosTest.php`, `tests/Paridad/casos/1-eventos.php`, `docs/modulos/1-eventos.md` | 3 PHPUnit + 17 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |
| WCD-FEAT-019 | 2026-12-21 | E3 (ola 1) | Página de referencia del sistema de diseño en Laravel (permiso 84) | `routes/ci/1-eventos.php`, `SistemaDisenoController`, `resources/views/admin/sistema_diseno.blade.php`, `tests/Feature/Admin/EventosTest.php`, `tests/Paridad/casos/1-eventos.php`, `docs/modulos/1-eventos.md` §7 | 1 PHPUnit + 2 paridad | (este commit) | `git revert`; en Nginx, quitar las rutas |

## Bloqueos

| Id | Bloqueo | Qué destraba | Qué se necesita |
|---|---|---|---|
| B-01 | La conversación "Proyecto Diamantes replica con base de datos" no es accesible desde la sesión en la nube | Solicitudes históricas del dueño | Exportarla (o abrir una sesión en el computador del dueño) |
| B-02 | Resuelto en parte: llegó el código original de producción. Falta el fork WolfCore (`C:\Proyectos\WolfCore Diamantes`) con sus migraciones SQL | Aplicar a producción las mejoras de base de WolfCore | Subir esa carpeta o sus migraciones SQL |
| B-03 | Resuelto: respaldo de producción restaurado en laboratorio (`DATABASE-AUDIT.md` §3). Falta el respaldo de Dollar | Fase 1 de Dollar | Respaldo de Dollar |
| B-04 | `JohanVelez22/wolfcore-dev` no está entre los repositorios de la sesión | Fase 18 (IA) | Agregarlo como repositorio de solo lectura cuando lleguemos a E9 |

## Decisiones pendientes del dueño

* ~~Estrategia de esquema~~: **decidido 2026-12-21**, llevar las mejoras de WolfCore. Probado en copia (SCHEMA-ALIGNMENT.md). Falta aprobar la ventana de despliegue en producción.
* Q-03: cómo se registran y liquidan los pagos de intereses recibidos en otra compraventa (hoy todo queda en el negocio del contrato).
* Revisión con el contador de las 7 facturas con número repetido (FINDINGS §3) y de los 94 probables dobles cobros (FINDINGS §4).

* C-01: confirmar que el rediseño Liquid Glass se hace después de la paridad de cada pantalla (ADR-003), con un ADR-005 para el sistema de diseño.
* Q-01 a Q-07 de [`BUSINESS-RULES.md`](BUSINESS-RULES.md).
* D-05 (H-01) y D-06 (H-03), ya propuestas.
* RK-06: rol sin dueño del esquema en Diamantes.
* H-07: autorizar la corrección de la inyección SQL de Otras compraventas en Proyectodiamantes antes de desplegarlo.
* Preguntas Q-01 a Q-07 y aprobaciones enviadas al dueño en el hilo el 2026-12-21 (numeradas 1 a 11).

## Propuestas listas para hacer

* **Estado del Sistema (`estado_sistema`, permiso 101) se queda en CodeIgniter por ahora (2026-12-21).** No es una pantalla de datos: revisa el PHP, el servidor web, las carpetas, los registros, el `.htaccess`, la configuración y los respaldos (`pg_dump`) de la instalación CodeIgniter que la sirve. Copiada a Laravel con paridad estaría revisando otra aplicación. Propuesta: hacer la versión Laravel en la fase de observabilidad (salud de las dos aplicaciones y de la base en una sola pantalla), junto con Copias de Seguridad (ola de administración, escribe en disco). Con esto la ola 1 de lectura queda completa salvo `inventarios_app_movil` y las exportaciones (Excel/PDF), que siguen en CodeIgniter.

* WCD-REF-001: aplicar Pint a los 8 archivos existentes en un commit aparte, solo formato.
* E3: empezar la ola 1 (consultas e informes de solo lectura), que no toca dinero y da la línea base de cifras de caja. Requiere B-02/B-03 para la paridad.
