# Alinear la base de producción con WolfCore (ADR-005 propuesto)

* **Decisión del dueño (2026-12-21):** llevar a producción las mejoras de base de WolfCore, probándolas primero en una copia. No hay que adaptar Laravel al esquema original.
* **Fuente de las migraciones:** repositorio `JohanVelez22/Proyectodiamantes` (commit `54bbbcd`, versión 3.9.0), carpeta `sql/`, en el orden de su `DEPLOY_CHECKLIST.md` §3. Son 31 archivos.
* **Problema que resuelve:** RK-12. Producción tiene el esquema original y Laravel no puede iniciar sesión contra él (FINDINGS §2).

## 1. Prueba sobre la copia de producción (2026-12-21)

Base `diamond_cand_prueba`, clonada de la restauración de `dmnd_2026-12-19.backup` (SHA-256 `33a146bb…`), en PostgreSQL 16.15.

| Comprobación | Resultado |
|---|---|
| 31 migraciones en orden, con `ON_ERROR_STOP` | Sin errores ni `WARNING`, en dos pasadas seguidas (son idempotentes) |
| Esquema `dipei` antes → después | 51 → 76 tablas · 39 → 64 funciones · 2 → 206 disparadores |
| Totales de dinero antes y después (filas y sumas de caja, compras, prórrogas, retiros, facturas; filas de movimientos, abonos y personas) | **Idénticos**: las migraciones no cambian datos históricos |
| `tests/finanzas/integridad_dinero.sql` (reglas de dinero en la base) | 22/22 en el negocio 13 y 22/22 en el 16 (la prueba se deshace sola) |
| Login de Laravel (`IngresoService`) | Esquema original: `function dipei.loguear(...) does not exist`. Esquema migrado: funciona |
| `wolfcore:integridad` | Mismas cifras que en el original (las migraciones no corrigen el pasado; ver §3) |

## 2. Prueba de concurrencia (consecutivos)

En copias desechables aparte, con `pgbench`, 20 cajeras simultáneas y 10 operaciones cada una:

| | Original (producción) | Con las migraciones |
|---|---|---|
| Renovaciones simultáneas sobre contratos al azar del negocio 13 | 196 renovaciones → **12 números de prórroga repetidos y 46 números de factura repetidos** | Prueba del repositorio (`tests/concurrencia/consecutivos.php`, renovaciones, retroventas, compras y movimientos): 55 contratos, 50 prórrogas, 99 facturas, 50 retiros y 38 movimientos nuevos, **0 números repetidos**, 0 bloqueos muertos |

La prueba del repositorio termina con la palabra "FALLA" porque 2 de los 20 clientes se detuvieron: dos cajeras eligieron el mismo contrato y la base rechazó la segunda operación con "El contrato … está retirado". Es el comportamiento correcto (la base no deja retirar dos veces), no un error de consecutivos.

Esto confirma la causa raíz de FINDINGS §3 y que las migraciones la corrigen.

## 3. Lo que las migraciones no hacen

* No corrigen datos pasados: las 7 facturas repetidas, la prórroga repetida y los 94 probables dobles cobros siguen ahí. Su corrección es una decisión contable, caso por caso.
* **Cambian reglas de dinero en la base:** `2026-11_integridad_dinero.sql` hace que `fn_prorroga_nueva`, `fn_retiro_nuevo` y otras rechacen valores que no coincidan con `fn_compra_liquidacion`. El código original (`diamond`) manda valores calculados en el navegador. Por eso **las migraciones y el código CodeIgniter de WolfCore (Proyectodiamantes) deben desplegarse juntos**. Desplegar solo la base dejaría a las cajeras con operaciones rechazadas.

## 4. Despliegue propuesto (requiere aprobación y ventana)

Sigue `DEPLOY_CHECKLIST.md` de Proyectodiamantes, con estos agregados:

1. Respaldo `pg_dump -Fc` de producción y verificación de su SHA-256 y de su restauración en otra base, **antes** de empezar.
2. Ventana fuera del horario de atención.
3. Migraciones en el orden de §1, como `postgres`, con `ON_ERROR_STOP=1`; si una falla, se detiene y se restaura el respaldo.
4. `integridad_dinero.sql` con un negocio que opera: debe dar 22/22.
5. Código CodeIgniter de Proyectodiamantes (3.9.0) en lugar de `diamond`, con su `.env` y el rol sin superusuario (`rol_aplicacion.sql`).
6. Laravel sigue sirviendo solo las rutas ya verificadas (ola 0 y piloto).
7. `php artisan wolfcore:integridad` el mismo día y al siguiente.

**Reversión:** restaurar el respaldo del paso 1 y volver a la carpeta anterior del sitio. Las operaciones hechas después de la migración se pierden con la restauración, por eso la verificación del paso 4 se hace antes de abrir caja.

## 5. Pendiente

* Repetir esta prueba con el respaldo de Dollar y el repositorio `eldollar` (falta el respaldo).
* Paridad de pantallas entre `diamond` (producción) y Proyectodiamantes: el código cambia lo que ve la cajera (por ejemplo, el valor de la renovación lo calcula la base). Lo revisa el dueño en un piloto con la copia.
