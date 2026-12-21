# Hallazgos sobre el sistema en producción (diciembre de 2026)

Auditoría del código original y del respaldo de la base que entregó el dueño el 2026-12-21. Todas las cifras salen de consultas de solo lectura sobre una copia restaurada en un laboratorio aislado; aquí no hay datos de clientes, solo conteos, ids técnicos y totales.

## 1. Material recibido

| | Respaldo | Código |
|---|---|---|
| Archivo | `dmnd_2026-12-19.backup` | `diamond_nuevo.rar` |
| SHA-256 | `33a146bb844ad76f680bb73c9f7f7858cd9f2dfcfc55b3fcf9c82a89ebfa03b3` | `a3347fe7a76f0124c0b09858bad66c65aa66f5cc21b6a7b360a0ec3b159f9db4` |
| Detalle | `pg_dump` formato custom, base `diamond`, PostgreSQL 11.1, creado 2026-12-19 10:31 UTC, 178 MB (1,6 GB restaurado) | Repositorio Git del proveedor anterior (Bitbucket `diamondteampei/diamond`), rama `developer`, último commit `fada4a86` del 2026-04-08, 1 061 commits, con cambios locales sin commit en 102 archivos y fotos de contratos en `public/imagen/` |

Las copias originales quedaron de solo lectura en el laboratorio y se verificó su checksum. Ninguno de los dos archivos se sube al repositorio.

## 2. Hallazgo estructural: producción no es la base sobre la que se construyó la migración (P0)

| | Respaldo de producción | Copias `wolfcore_*` usadas hasta ahora (`INVENTARIO.md`) |
|---|---:|---:|
| Tablas en `dipei` | 51 | 75 |
| Funciones | 39 | 61 |
| Disparadores | 2 | 205 |

* Producción corre el código original (`diamond`), sin las mejoras del fork "WolfCore Diamantes 3.8.0" ni sus migraciones SQL (consecutivos con bloqueo, auditoría de 42 tablas, medio de pago, remates, configuración, CSP...).
* Consecuencia directa: el login de Laravel llama `dipei.loguear` con 5 parámetros y `dipei.login_bloqueo_segundos`; en producción `loguear` tiene 3 y la otra no existe. **Laravel no puede conectarse hoy a producción tal como está.**
* Decisión necesaria: llevar primero las migraciones SQL de WolfCore a producción (probadas en copia) o adaptar Laravel al esquema original. Ver `STATE.md`.

## 3. Consecutivos repetidos (P0, fase 9)

Causa raíz, confirmada en el código de `dipei.fn_prorroga_nueva` y similares: el número se calcula con `MAX(numero) + 1` sin bloqueo. Dos cajeros que guardan al mismo tiempo obtienen el mismo número.

| Desde 2025-01-01 | Casos |
|---|---:|
| Facturas con el mismo número en la misma resolución (todas en la resolución 178, 7 fechas entre 2025-05-30 y 2026-10-03) | 7 |
| Prórrogas con el mismo consecutivo en el mismo negocio y tipo | 1 |
| Grupo de prórrogas sin consecutivo (negocio 29, 189 prórrogas) | 1 |

La restricción única de `factura` incluye `globus_clase`, que es NULL en las facturas nuevas; como PostgreSQL considera distintos los NULL, la restricción no impide el duplicado. Las facturas repetidas son documentos tributarios: hay que revisarlas con el contador antes de cualquier corrección (no se renumera nada sin autorización).

**Revisión 2026-12-21 (solo lectura, pedida por el dueño):** los 101.481 registros importados de Globus (2001-2019) repiten 18.252 números dentro de una resolución, pero son únicos con la clave de Globus (sede + clase): es historia válida y no se toca. Los 7 repetidos de Diamond son de una sede, dos cajeros guardando a la vez (1 a 12 s), con contratos y valores distintos; en 6 parejas una factura ya está anulada y solo una pareja tiene las dos activas. Detalle (sin datos de clientes) en la carpeta del proyecto `analisis/2026-12-21/`, fuera del repositorio.

## 4. Operaciones duplicadas por doble clic (P0, fase 8)

Prórrogas activas del mismo contrato, mismo valor y mismos meses, creadas con menos de 60 segundos de diferencia, desde 2025-01-01: **94 casos por 3 877 000 COP**. Distribución por segundos entre la primera y la segunda: 7 en menos de 5 s, 86 entre 5 y 60 s. Con más margen (misma fecha, misma compra) hay 356 pares; los de más de un minuto pueden ser pagos legítimos y no se cuentan.

Causa raíz: `C_RenovacionCompras::guardarRenovacion` no tiene ninguna protección de idempotencia; el botón puede enviarse dos veces y cada envío crea prórroga, caja y factura.

**Estos 94 casos son "probables", no confirmados**: cada uno debe revisarlo el negocio antes de anular nada.

**Revisión 2026-12-21:** en los 94 el mismo usuario registró las dos y el vencimiento se corrió dos veces; 85 son de 1 mes y 59 tienen entre 31 y 60 s, así que muchos pueden ser un cliente que pagó dos meses registrados por separado. Los más sospechosos son 6 de 2 s o menos. Lista por sede en `analisis/2026-12-21/` (carpeta del proyecto).

## 5. Cálculos que vienen del navegador (P0, fase 4)

* **Interés de la renovación (FIN-01):** se calcula en JavaScript (`assets/js/renovacionInfo.js:23`) como `valor × porcentaje / 100 × meses`, con números de punto flotante, y el servidor guarda lo que llega en `valor_N` sin recalcularlo ni validarlo (`C_RenovacionCompras.php:162`). Un valor manipulado, negativo o en cero se registra tal cual en prórroga, caja y factura.
* **Porcentaje:** la base guarda la tasa como fracción (`compra_sobre` = 0.05); la pantalla la convierte a porcentaje quitando el punto del texto ("0.05" → "005" → 5). Funciona solo porque todas las tasas tienen dos decimales; una tasa de 0.075 daría 75 %.
* **Negocio del pago:** el `negocio_id` del formulario no se valida contra los negocios del usuario. Cualquier usuario puede registrar una renovación en otro negocio cambiando ese campo.

## 6. Abono a capital (fase 5)

Cómo funciona hoy (`C_RetroventaCompras::guardarRetroventa`):

1. Se hace una **retroventa completa** del contrato original (ingresa a caja capital + intereses + sobrecosto).
2. Se crea un **contrato nuevo** (sufijo + 1) por `suma del valor de los artículos − abono`, con la misma tasa, y se relaciona en `compra_rel_abono`.

Efecto neto en caja: lo pagado por la retroventa menos el préstamo del contrato nuevo = intereses + abono. Es coherente si los dos pasos ocurren.

Defectos encontrados:

* **Transacción incompleta:** `trans_complete()` se llama dentro del ciclo, antes de crear el contrato nuevo. Si la creación falla, el original queda retirado y el cliente sin contrato. En la copia: 37 abonos a capital (2025-03-17 a 2025-10-27, 14 140 000 COP) y ninguno huérfano hoy, pero el riesgo existe.
* **Varios contratos con abono en una sola operación:** solo el último recibe contrato nuevo (las variables se sobrescriben en el ciclo).
* **SQL armado con texto:** la llamada a `fn_compra_nueva` se construye con `sprintf` y la observación del contrato entre comillas sin escapar. Una observación con apóstrofo rompe la operación; es además una vía de inyección SQL.
* El contrato nuevo queda a nombre del usuario que creó el original, no del cajero que hizo el abono.

## 7. Pagos de intereses entre compraventas (fase 6)

No existe un flujo propio. Un usuario con varios negocios elige en la pantalla de renovación el **negocio del contrato**, y la prórroga, la factura y el movimiento de caja se registran en ese negocio. No queda registro de qué negocio recibió físicamente el dinero: la caja del negocio propietario muestra un ingreso que no está en su cajón, y la del receptor tiene dinero sin registro. Desde 2025 hay 6 renovaciones (530 000 COP) hechas por usuarios de otro negocio; las hechas por administradores que cambian de negocio no se pueden distinguir.

Esto confirma la necesidad de la fase 6; cómo se liquida entre negocios es una decisión del dueño (Q-03).

## 8. Otros

* Movimientos de caja con año 5018 a 9416 (7 casos, todos inactivos hoy): fechas mal digitadas sin validación.
* Llamadas a Mekano dentro de la transacción de la renovación: si Mekano tarda, la transacción queda abierta.
* Zona horaria de la base restaurada: UTC (la del servidor de producción no viene en el respaldo; confirmar).

## 9. Qué se hizo con esto

* `php artisan wolfcore:integridad` (WCD-FIN-001): repite las comprobaciones 3, 4, 6 y 8 en cualquier base, en una transacción de solo lectura. Sobre la copia devuelve exactamente las cifras de este documento.
* Las correcciones (bloqueo de consecutivos, idempotencia, cálculo en el servidor) se diseñan en `MASTER-PLAN.md` etapa E4 y esperan la decisión del §2.
