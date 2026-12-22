# Auditoría y protección de la base

## 1. Protección contra comandos destructivos (WCD-SEC-002)

`App\Support\ProteccionBase` escucha el inicio de cada comando de Artisan. Si el comando está en la lista y la base de la conexión por defecto no es desechable, lo detiene **antes de conectarse**.

* Comandos bloqueados: `db:wipe`, `db:seed`, `migrate`, `migrate:fresh`, `migrate:install`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `schema:dump`.
* Base desechable: SQLite en memoria, o nombre que cumpla `WOLFCORE_PATRON_BASE_DESECHABLE` (por defecto `/_(prueba|test|sintetica)$/`). Un patrón vacío o inválido vuelve al de por defecto.
* Pruebas: `tests/Feature/ProteccionBaseTest.php` (12 casos).
* Límite conocido: protege a Laravel. No impide que alguien ejecute SQL a mano con `psql`; para eso, el rol de la aplicación no debe ser dueño del esquema (recomendación de `PLAN_MIGRACION.md` §9, pendiente para Diamantes).

## 2. Auditoría de exposición del repositorio (2026-12-21)

Revisión del historial completo (14 commits, todas las ramas):

| Qué se buscó | Resultado |
|---|---|
| Archivos `.env*`, `.sql`, `.dump`, `.backup`, `.bak`, llaves y credenciales en cualquier commit | Solo `.env.instancia.example` (plantilla sin valores) |
| `APP_KEY`, `DB_PASSWORD`, claves en arreglos de configuración, llaves privadas, tokens de GitHub, OpenAI, Meta y Telegram en los diffs | Ningún hallazgo |
| Direcciones IP distintas de 127.0.0.1 | Ningún hallazgo (solo un número de versión de un paquete) |

`.gitignore` excluye `.env.*` (salvo `*.example`), bases SQLite y `tests/Paridad/salida/`. No se requiere remediación.

## 3. Laboratorio PostgreSQL (pendiente, bloqueo B-03)

Se hace en el computador del dueño. Registro que debe quedar aquí (sin datos de clientes):

| Campo | Valor |
|---|---|
| Archivo de respaldo original (nombre, no ruta pública) | `dmnd_2026-12-19.backup` (entregado por el dueño el 2026-12-21) |
| Fecha y procedencia | 2026-12-19 10:31 UTC, base `diamond` (producción, código original) |
| Formato (`pg_dump -Fc`, plano, etc.) y versión de PostgreSQL | Custom (`-Fc`), gzip, 548 entradas; PostgreSQL 11.1 |
| Tamaño y SHA-256 | 186 577 473 bytes · `33a146bb844ad76f680bb73c9f7f7858cd9f2dfcfc55b3fcf9c82a89ebfa03b3` |
| Copia de solo lectura del original (permisos del archivo) | Sí, `0444` en el laboratorio; checksum verificado después de copiar |
| Restauración verificada en base aislada | Sí, en PostgreSQL 16.15 como `diamond_ref_prueba` (`--no-owner --no-acl`), 12 s, sin errores: 51 tablas, 39 funciones, 2 disparadores, 1,6 GB. Zona horaria del laboratorio: UTC |

El laboratorio de esta entrega es temporal (contenedor en la nube). La copia de referencia permanente debe quedar en el computador del dueño, con el mismo checksum.

Auditoría de solo lectura: rol `auditor_lectura` con solo `SELECT` sobre `dipei`, más `php artisan wolfcore:integridad` (transacción READ ONLY). Resultados en [`FINDINGS-2026-12.md`](FINDINGS-2026-12.md).

Comprobaciones de `wolfcore:integridad` (todas de solo lectura; `--detalle` lista cada caso con ids técnicos, sin datos de clientes; sale con código 1 si hay casos P0):

| Comprobación | Sev. | Desde | Resultado en `diamond_app_prueba` (2026-12-22, desde 2000-01-01) |
|---|---|---|---|
| `facturas_numero_repetido`, `prorrogas_numero_repetido`, `prorrogas_sin_numero`, `prorrogas_probable_doble_clic`, `caja_fecha_futura`, `abono_capital_sin_contrato_nuevo` | P0/P1 | WCD-FIN-001 | historia de Globus y Diamond: se revisa al final con FE (decisión del dueño) |
| `separado_abono_descuadrado` | P1 | WCD-FIN-006 | 28 (los mismos de la auditoría E2) |
| `abono_de_separado_anulado_con_caja_activa` | P1 | WCD-FIN-006 | 1 (A-1 histórico; desde la opción 3 no debería crecer) |
| `retiro_vehiculo_anulado_con_caja_activa` | P0 | WCD-FIN-006 | 0 |
| `separado_cancelado_sin_egreso` | P0 | WCD-FIN-006 | 0 |
| `compra_separada_sin_separado_activo` | P1 | WCD-FIN-006 | 1 (compra sintética 990204 que deja la paridad de Anular; no es de clientes) |

Ninguna corrige datos: los casos se concilian con el dueño.

Bases propuestas por instancia, a partir de lo que ya existe (`wolfcore_diamantes`, `wolfcore_diamantes_prueba`, ídem Dollar):

| Uso | Nombre propuesto | Quién escribe |
|---|---|---|
| Referencia del sistema anterior (CodeIgniter) | `wolfcore_<inst>_ref_prueba` | Solo CodeIgniter en pruebas de paridad |
| Candidata Laravel | `wolfcore_<inst>_cand_prueba` | Solo Laravel en pruebas de paridad |
| Sintética (sin datos reales, para CI y capturas) | `wolfcore_<inst>_sintetica` | Pruebas automáticas |
| Comparación y conciliación | `wolfcore_<inst>_conc_prueba` | Scripts de comparación |

Todas terminan en `_prueba` o `_sintetica` para que la protección de §1 las reconozca. Comprobaciones al restaurar: tablas, funciones, disparadores, secuencias, extensiones, restricciones, índices, dueños, codificación y zona horaria (`SHOW timezone`).
