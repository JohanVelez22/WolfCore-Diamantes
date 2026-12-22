# Tablero de avance WolfCore Diamantes

Actualizado: 2026-12-22 14:15 (hora de Colombia). Versión examinada: `main` = `31d19c2` (WolfCore) y `main` de Proyectodiamantes con los PRs 1 a 10.
Estado vivo para retomar el trabajo: [`CONTINUIDAD_AUTONOMA.md`](CONTINUIDAD_AUTONOMA.md). Detalle de cada cambio: [`STATE.md`](STATE.md) y `CHANGELOG.md`.

## Indicadores

🟢 Terminado, integrado y verificado · 🔵 En desarrollo · 🟡 Parcial · 🟠 Bloqueado · 🔴 Error crítico · ⚪ Sin comenzar

«Integrado» significa fusionado en `main` de GitHub. **Ningún módulo de Laravel está desplegado en producción**: activarlo es agregar sus rutas al bloque de Nginx (`php artisan wolfcore:nginx`), con autorización del dueño.

## Niveles de avance (sobre 260 rutas reales de Proyectodiamantes)

Se cuentan las rutas de `application/config/routes.php`: 264 claves, menos 3 de configuración (`default_controller`, `404_override`, `translate_uri_dashes`) y 1 ruta muerta (`guardar_clientes`). Comparación automática contra `php artisan route:list` el 2026-12-22. `tareas` y `tareas/(.+)` solo se usan por consola: en Laravel las cubre `php artisan wolfcore:tareas` (WCD-FEAT-066). (Informes anteriores decían 245/263 con otro conteo; este es el que vale desde ahora.)

| Nivel | Rutas | % |
|---|---|---|
| Diseñada (especificada en `docs/modulos/`) | 244 | 94 % |
| Programada en Laravel | 244 | 94 % |
| Probada (paridad exacta contra CodeIgniter + PHPUnit) | 244 | 94 % |
| Integrada en `main` de GitHub | 244 | 94 % |
| Disponible en el equipo del dueño | 244 si hizo `git pull` después del 2026-12-22 13:45 | sin confirmar |
| Preparada para producción (falta la ventana y las migraciones SQL) | 244 | 94 % |
| Desplegada en producción | 0 | 0 % |

Siguen solo en CodeIgniter (16 rutas), todas por decisión del dueño o porque envían cosas reales:

| Grupo | Rutas | Motivo |
|---|---|---|
| Mekano | `pendientes_mekano`, `pendientes_mekano_soporte`, `pendientes_mekano_notas` | etapa final (FE, Mekano, DIAN) |
| Facturación electrónica | `facteSend`, `facte_estado`, `actualizar_resoluciones` | etapa final |
| Mensajería | `mensajes`, `api/whatsapp/*` (4), `api/mensajes-auto`, `api/exchangeCode`, `listarWabas`, `cargarCuentasMeta`, `prevencimientos_enviar` | envían SMS/WhatsApp reales: no se activan sin autorización |

## Módulos

| Ola | Módulo | Desarrollo | Pruebas | Integración | Estado | Pendientes | Prioridad |
|---|---|---|---|---|---|---|---|
| 0 | Sesión, inicio y cierre de sesión, layout, seguridad | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Informes › Acumulado por usuario (piloto) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | D-05 ya corregida en el original | — |
| 1 | Tablero (Panel) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Informes › Caja (Operaciones Diarias) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Búsqueda global (Ctrl+K) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Vencidos › Proceso de remate (pantallas) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Informes › Inventario | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Consultas › Compras | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Vencidos › Imprimir vencidos e Informes › Facturación | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Consultas › Ficha del Cliente | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Consultas › Otras Compraventas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Flujo de Caja | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Vitrina y Etiquetas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Pre-vencimientos | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Oro en Desuso | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Score de Clientes | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Indicadores y Metas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Herramientas Gerenciales | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Gerencia › Avalúo de Joyas (lectura) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Administración › Eventos | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 1 | Administración › Sistema de diseño | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Movimientos › Ingresos, egresos y movimientos M | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Modificar › Movimientos | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Movimientos › Cierre de Caja | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Compras › Contratos y compra directa | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Compras › Renovaciones | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | factura sin enviar a Mekano | — |
| 4 | Compras › Retroventas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | factura sin enviar a Mekano; retiro automático de vencidos sigue en CI | — |
| 4 | Compras › Separados y abonos | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | factura sin enviar a Mekano; A-1 decidida: opción 3, WCD-FIN-005 | — |
| 4 | Compras › Venta de compra directa | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | factura sin enviar a Mekano | — |
| 4 | Compras › Anular | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | retiro de vehículo: migración SQL sin aplicar en producción | — |
| 4 | Operaciones › Dar de baja | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Vencidos › botones de Proceso de remate | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Vencidos › Retirar vencidos y decisión de remate | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Operaciones › Modificar compras y Corregir datos | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Consultas AJAX de una compra | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Consultas AJAX compartidas y cambio de negocio y de fecha | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Retiro automático de vencidos y consultas sueltas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Informes › Inventario con la app móvil | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Páginas de error y mantenimiento | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Herramientas › Copias de Seguridad y Estado del Sistema (solo lectura) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 0 | Pantalla de inicio de sesión | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Gerencia › Retirar oro en desuso | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Gerencia › PDF del resumen ejecutivo y etiquetas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Gerencia › Exportaciones a Excel | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Compras › Imágenes | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Gerencia › Escrituras (Score, metas, precios del oro) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Herramientas › Exportar a Plano, Parámetros y Plan de Cuentas | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Centro de Configuración | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Precios Almacén | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Información del Punto | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Clientes (consulta y actualización) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Administración › Usuarios | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 3 | Administración › Avaluadores | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 2 | Imprimibles › PDF (FPDF) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 2 | Imprimibles › Tiquetes POS | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 2 | Consulta pública por QR | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 2 | Imprimibles › Duplicados | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 2 | Vencidos › Imprimir contratos vencidos (fechas) | 🟢 | 🟢 paridad + PHPUnit | 🟢 en `main` | 🟢 | — | — |
| 4 | Tareas programadas (todas: respaldos, `estado`, `remate_semanal`, `fotos_heredadas`) | 🟢 | 🟢 comparadas con CI + PHPUnit | 🟢 en `main` | 🟢 | el dueño decide cuándo programar Laravel en lugar de CI | — |
| 5 | Facturación electrónica, Mekano, DIAN | ⚪ | ⚪ | ⚪ | 🟠 | decisión del dueño: al final | P1 |
| 5 | Mensajería (SMS, WhatsApp) | ⚪ | ⚪ | ⚪ | 🟠 | envíos reales sin autorizar | P2 |

## Integridad del dinero (sección 7 de la orden maestra)

Cada punto con su evidencia en el laboratorio (copia anonimizada `diamond_app_prueba`). Ninguna prueba corrige saldos históricos.

| Punto | Evidencia | Estado |
|---|---|---|
| Una operación se registra una sola vez | `tests/Financiero/http_doble_envio.php` (6 envíos simultáneos, CI ↔ Laravel); middleware `EnvioUnico` (WCD-FEAT-037) | 🟢 |
| Consecutivos correctos y operaciones simultáneas | `tests/Financiero/integridad_concurrencia.php` (contratos y renovaciones a la vez) | 🟢 |
| Saldos, caja, pagos y comprobantes coinciden | `tests/Financiero/e2e_operaciones.php` 42/42; paridad con efecto en la base (caja, movimientos, facturas) | 🟢 |
| Anulaciones con su efecto | paridad de Anular 72/72 (cada `fn_*_inactivar`, doble envío) | 🟢 |
| Operación fallida sin registros a medias | funciones `dipei.fn_*` en una transacción; PHPUnit de motivo de la base (`AnularTest`, `MovimientosTest`) | 🟢 |
| Cálculos, redondeos, vencimientos y festivos | `FINANCIAL-FORMULAS.md` §1-§4: 65.500 cálculos sin diferencias; 26.200 vencimientos con 124 festivos | 🟢 |
| Permisos financieros | paridad con cajero y jefe; validador de seguridad 103/107 (4 = permisos del cajero de laboratorio) | 🟢 |
| Historial y trazabilidad (empleado, fecha, sede) | `ContextoAuditoria` fija usuario, IP y ruta en cada escritura de Laravel; eventos comparados en la paridad | 🟢 |
| Anulación de retiros de vehículos | paridad + `retiro_vehiculo_anulado_con_caja_activa` = 0 (WCD-FIN-006) | 🟢 en laboratorio; SQL sin aplicar en producción |
| Separados cancelados | `separado_cancelado_sin_egreso` = 0 | 🟢 |
| Abonos activos después de anular | A-1 opción 3 (WCD-FIN-005); `abono_de_separado_anulado_con_caja_activa` = 1 histórico | 🟢 hacia adelante; histórico documentado |
| Separados con abonado distinto de sus abonos | `separado_abono_descuadrado` = 28 (observación E2, sin regla del dueño) | 🟡 documentado, sin corregir |
| Cierres y reaperturas | paridad de Cierre de Caja 39/39 y permisos de reabrir (WCD-FIN-004) | 🟢 |
| Facturación relacionada | facturas iguales en la paridad; envío a Mekano y FE apagado hasta la etapa final | 🟡 hasta FE |

## Etapas del plan maestro

| Etapa | Contenido | Avance | Base |
|---|---|---|---|
| E0 | Inventario y línea base | 100 % | hecha |
| E1 | Respaldo y bases aisladas | 70 % | faltan las cinco bases en el equipo del dueño |
| E2 | Auditoría financiera | 100 % | `FINANCIAL-FORMULAS.md` §1-§10 |
| E3 | Ola 1 (lectura) | 100 % | paridad completa |
| E4 | Idempotencia y consecutivos | 100 % | envío único, fecha de operación, concurrencia |
| E5 | Olas 2 y 3 | 97 % | falta `actualizar_resoluciones` (va con FE) |
| E6 | Ola 4 (dinero) | 100 % | A-1 y vehículo resueltos en código |
| E7 | Diseño y accesibilidad | 60 % | la skin Liquid Glass v10 de Proyectodiamantes cubre todas las pantallas de las dos aplicaciones; recorrido en navegador (WCD-UI-001): 166 de 166 vistas iguales, 0 desbordes en celular, fallas de axe de 3.693 a 650. Faltan las referencias visuales del dueño para ir más allá de la skin, las fallas menores de axe y las impresiones |
| E8 | Seguridad y rendimiento | 60 % | auditorías y medición; falta revisión especializada |
| E9 | IA, cola y mensajería | 0 % | depende de autorización de envíos |
| E10 | Paridad, convivencia y producción | 70 % | plan de despliegue por fases y de reversión (WCD-DOC-011); respaldo y restauración comprobados. Faltan la prueba con una copia reciente de producción y adaptar la guía de uso (`docs/GUIA_DE_USO.md` de Proyectodiamantes, válida porque las pantallas son iguales) |
| E11 | Mekano y facturación electrónica | 0 % | reservada |
| E12 | Auditoría final | 0 % | al final |

Promedio simple de las 13 etapas: **≈ 66 %**. El porcentaje por rutas (94 %) mide solo la migración del código.

## Criterios de finalización (sección 18 de la orden maestra)

| Criterio | Estado |
|---|---|
| Inventario completo de funcionalidades | 🟢 `docs/INVENTARIO.md`, rutas contadas arriba |
| Olas del plan atendidas | 🟡 olas 0-4 sí; FE, Mekano y mensajería reservadas |
| Reglas financieras verificadas | 🟢 E2 + `tests/Financiero` |
| Caja, contratos, renovaciones, retroventas, separados, abonos, ventas, anulaciones, remates | 🟢 paridad con efecto en la base |
| Informes, exportaciones e impresiones | 🟢 paridad (PDF, Excel, planos byte a byte) |
| Usuarios y permisos | 🟢 paridad + validador 103/107 (4 = permisos del cajero de laboratorio) |
| Controles defensivos y dependencias | 🟢 `composer audit` / `npm audit` en 0 |
| Interfaz gráfica revisada | 🟡 accesibilidad base; rediseño pendiente (E7) |
| Rendimiento medido | 🟡 medido; falta optimizar con producción en mente |
| Pruebas de navegador | 🟡 capturas y Playwright puntual; falta batería de navegador |
| Laboratorio local actualizado | 🟠 depende del `git pull` del dueño |
| Integración de Codex | 🟠 la rama `codex/control-paridad` no está accesible desde la nube |
| Manual de usuario | ⚪ |
| Instalación reproducible | 🟡 `GUIA-PRUEBA-LOCAL.md` y `laboratorio/LEEME.md` |
| Respaldo y recuperación probados en laboratorio | 🟢 WCD-FEAT-064 (restauración real en base nueva) |
| Plan de despliegue y de reversión | 🟡 `CONVIVENCIA-DESPLIEGUE.md`; falta el ensayo |
| Informe final de aceptación | ⚪ |
