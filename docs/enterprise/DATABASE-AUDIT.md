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
| Archivo de respaldo original (nombre, no ruta pública) | pendiente |
| Fecha y procedencia | pendiente |
| Formato (`pg_dump -Fc`, plano, etc.) y versión de PostgreSQL | pendiente |
| Tamaño y SHA-256 | pendiente |
| Copia de solo lectura del original (permisos del archivo) | pendiente |
| Restauración verificada en base aislada | pendiente |

Bases propuestas por instancia, a partir de lo que ya existe (`wolfcore_diamantes`, `wolfcore_diamantes_prueba`, ídem Dollar):

| Uso | Nombre propuesto | Quién escribe |
|---|---|---|
| Referencia del sistema anterior (CodeIgniter) | `wolfcore_<inst>_ref_prueba` | Solo CodeIgniter en pruebas de paridad |
| Candidata Laravel | `wolfcore_<inst>_cand_prueba` | Solo Laravel en pruebas de paridad |
| Sintética (sin datos reales, para CI y capturas) | `wolfcore_<inst>_sintetica` | Pruebas automáticas |
| Comparación y conciliación | `wolfcore_<inst>_conc_prueba` | Scripts de comparación |

Todas terminan en `_prueba` o `_sintetica` para que la protección de §1 las reconozca. Comprobaciones al restaurar: tablas, funciones, disparadores, secuencias, extensiones, restricciones, índices, dueños, codificación y zona horaria (`SHOW timezone`).
