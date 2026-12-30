# Plan de despliegue y de reversión (E10)

Plan para el día en que el dueño autorice llevar Laravel a producción. **Nada de esto se ha ejecutado en producción.** Cada paso dice cómo se comprobó en el laboratorio de la nube (copia `diamond_app_prueba`, 2026-12-22). Complementa, no reemplaza:

* `CONVIVENCIA-DESPLIEGUE.md`: Nginx, configuración de Laravel en el servidor y tareas programadas.
* `DEPLOY_CHECKLIST.md` de Proyectodiamantes: publicación de CodeIgniter y sus migraciones SQL.
* `GUIA-PRUEBA-LOCAL.md`: instalación y prueba en el equipo del dueño.
* `INSTALACION-SUCURSALES.md`: piloto en una sucursal y paso a las demás. `LISTA-PRUEBAS-FISICAS.md`: cámara, impresora, Windows y personas.

## 1. Quién decide y cuándo

| Punto | Decide | Estado |
|---|---|---|
| Ventana de publicación (fuera del horario de caja) | Dueño | pendiente |
| Aplicar `2026-12_indice_retiro_movimiento.sql` y `2026-12_anular_retiro_vehiculo.sql` en producción | Dueño | pendiente |
| Qué módulos se activan en cada fase (§4) | Dueño, con esta propuesta | pendiente |
| Pasar las tareas programadas de CodeIgniter a Laravel | Dueño | pendiente; mientras, siguen en CodeIgniter |
| Facturación electrónica, Mekano y mensajería | Dueño | reservadas: siguen en CodeIgniter |

## 2. Antes del día

1. Paridad completa (`tests/Paridad/paridad.php`), PHPUnit completo y las tres pruebas de `tests/Financiero/` en verde contra una copia `_prueba` **reciente** de producción.
2. Recorrido visual en navegador (`tests/Interfaz/recorrido_visual.cjs`): sin diferencias nuevas contra CodeIgniter.
3. Versiones exactas anotadas: commit de `main` de WolfCore-Diamantes y de Proyectodiamantes que se publican. Se publica una etiqueta, no una rama que pueda moverse.
4. Respaldo de producción probado (§3) y copia de la carpeta del sitio de CodeIgniter con `public/imagen/` y `public/planos/`.

## 3. Respaldo y recuperación (comprobado en el laboratorio)

| Paso | Comando | Resultado en el laboratorio (2026-12-22) |
|---|---|---|
| Respaldo | `php artisan wolfcore:tareas respaldo sin_archivos --ejecutar` (o `php index.php tareas respaldo`) | respaldo #10 de la copia (3,5 GB en disco): 184,8 MB en 36 s; SHA-256 correcta y `pg_restore` lee 1362 objetos |
| Prueba de restauración | `php artisan wolfcore:tareas restaurar_prueba 10 --ejecutar` | restaurado en una base nueva en 47 s: 76 tablas y 8.570.668 filas iguales al respaldo; la base de verificación se borró sola |
| Restauración real (solo si hay que volver atrás con datos) | `pg_restore --clean --if-exists -d <base> <archivo.dump>` con las aplicaciones detenidas | no se ejecuta sobre una base real sin autorización; la prueba anterior demuestra que el archivo sirve |

### 3.1 Restaurar en otro servidor (WCD-OPS-012)

Si el respaldo se restaura en un servidor de PostgreSQL distinto del que lo produjo (equipo nuevo, recuperación después de un daño, laboratorio), hay un paso obligatorio **antes de abrir el programa y antes de cualquier migración**, con el dueño de la base:

```
psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/tras_restaurar.sql
```

* Debe terminar en «LISTO: la auditoría no choca con el historial».
* Por qué: la auditoría numera sus eventos con el contador de transacciones del servidor, que en uno nuevo empieza de cero. Sin este paso, parte de las operaciones (contratos, renovaciones, retiros) se rechaza con «evento_pkey» hasta que el contador alcance el historial. No se pierde ni se duplica dinero, porque la operación completa se devuelve, pero el cajero no puede guardar.
* Medido el 2026-12-30 en el laboratorio: contador en 5.591 contra un historial hasta 464.686; cuatro de los trece programas financieros fallaban y después del paso pasan los trece. Tarda 14 segundos.
* También actualiza las estadísticas: sin ellas, `2026-12_centro_remates.sql` llevaba más de cinco minutos; con ellas, medio segundo.
* Restaurar en el mismo servidor, como hace «Probar restauración», no lo necesita. Repetirlo no hace daño.

El respaldo #10 era solo para esta prueba: después se borró su fila y su archivo del laboratorio (la paridad de Copias de Seguridad cuenta con que el respaldo sintético 990001 sea el último automático).

Regla: si el respaldo o su prueba de restauración fallan, **no se publica**.

## 4. Despliegue por fases

Cada fase se activa agregando solo sus rutas al bloque de Nginx (`php artisan wolfcore:nginx`, `CONVIVENCIA-DESPLIEGUE.md` §1) y recargando Nginx. Ninguna fase cambia datos por sí misma.

| Fase | Qué se activa en Laravel | Por qué en este orden | Verificación después de activar |
|---|---|---|---|
| 0 | Nada: Laravel instalado (`composer install --no-dev`, `.env.<instancia>`, `php artisan optimize`, OPcache) y bloque de Nginx sin rutas | comprobar que el servidor sirve Laravel sin afectar a nadie | `php artisan wolfcore:tareas estado` en 0; `nginx -t` |
| 1 | Ola 1 (lectura: tablero, informes, consultas, gerencia) y ola 2 (impresiones y QR) | no escriben en la base | abrir cada pantalla con un usuario de cada perfil; comparar cifras del tablero con CodeIgniter |
| 2 | Ola 3 (administración: usuarios, avaluadores, clientes, configuración, imágenes) | escrituras que no mueven dinero | crear y editar un registro de prueba y verlo en Eventos |
| 3 | Ola 4 (dinero: contratos, renovaciones, retroventas, abonos, separados, ventas, anulaciones, caja, cierre) | mueven dinero: al final y en un día de poco movimiento | una operación de cada tipo con valores mínimos, cuadre de caja del día y `php artisan wolfcore:integridad` sin hallazgos nuevos |
| 4 (opcional) | Tareas programadas con `php artisan wolfcore:tareas ... --ejecutar` | se programa una sola aplicación por tarea | primer respaldo automático y su prueba de restauración |

Entre fases se deja al menos un día de operación normal. Ante cualquier diferencia de dinero, se vuelve atrás (§5, nivel 1) antes de investigar.

### 4.1 Orden de los archivos SQL

Como `postgres`, con respaldo probado. Todos se pueden repetir. Producción requiere autorización de dirección.

1. Las migraciones de Proyectodiamantes (`DEPLOY_CHECKLIST.md`).
2. De WolfCore, `database/sql/2026-12_*`: `peticiones`, `reglas_caja_bajas_permisos`, `dias_atras`, `renovacion_adelantada`, `abono_capital_mismo_contrato`, `contrato_alto_y_precontratos`, `anular_compra_indice`, `inventario_indice`, `anular_venta_caja`, `contrato_valor_sugerido`, `descuento_retiro`, `descuento_dias_gracia`, `prorrogas_entre_sedes`, `inventario_traslados_faltantes` (deja apagado el Traslado de Artículos, R-076) y `controles_contratos`.
3. `sql/rol_aplicacion.sql` de Proyectodiamantes.
4. `2026-12_centro_remates.sql`, siempre de última. Si después se corre otra migración o `rol_aplicacion.sql`, se repite.

Comprobación, en una copia `_prueba` y con el usuario del programa: `php tests/Financiero/remates.php` y `php tests/Financiero/salida_remate.php`, sin fallas.

Si el paso 3 se corrió antes que el 2, el paso 4 lo compensa: da a sus funciones acceso a las tablas nuevas (WCD-FIX-036). Aun así, conviene correr otra vez el 3 y luego el 4, para que todo quede con el mismo dueño.

## 5. Reversión

Niveles de menor a mayor. Se usa el menor que resuelva el problema.

| Nivel | Cuándo | Cómo | Tiempo | Datos |
|---|---|---|---|---|
| 1. Rutas | una pantalla o módulo de Laravel falla | quitar sus rutas del bloque de Nginx y recargar Nginx: esas pantallas vuelven a CodeIgniter con la misma sesión | segundos | no se tocan: las dos aplicaciones escriben con las mismas funciones `dipei.fn_*` |
| 2. Código de Laravel | un cambio de Laravel publicado causa el problema | volver a la etiqueta anterior (`git checkout <etiqueta>`), `composer install --no-dev`, `php artisan optimize`, recargar PHP | minutos | no se tocan |
| 3. Código de CodeIgniter | un cambio de Proyectodiamantes causa el problema | restaurar la carpeta del sitio del §2 (o `git checkout` de la etiqueta anterior) | minutos | no se tocan. Excepción conocida: los usuarios que ya ingresaron con la versión nueva tienen la contraseña en bcrypt (`DEPLOY_CHECKLIST.md` §7) |
| 4. Función SQL | `2026-12_anular_retiro_vehiculo.sql` da problemas | volver a correr la definición anterior de `dipei.fn_retiro_inactivar`, que está en `sql/2026-11_integridad_dinero.sql` (solo ese bloque de la función) | minutos | no se tocan; vuelve el defecto original (anular un retiro de vehículo deja la caja activa) |
| 5. Índice | `2026-12_indice_retiro_movimiento.sql` da problemas | `DROP INDEX CONCURRENTLY dipei.ix_retiro_movimiento;` | segundos | no se tocan; Modificar movimientos vuelve a ser lento |
| 5a. Anular contratos | `2026-12_anular_compra_indice.sql` da problemas | correr `database/sql/reversion/2026-12_anular_compra_indice_revertir.sql`: deja la función idéntica a la anterior | segundos | no se tocan; anular un contrato vuelve a ser lento |
| 5a bis. Inventario | `2026-12_inventario_indice.sql` da problemas | correr `database/sql/reversion/2026-12_inventario_indice_revertir.sql`: quita el índice | segundos | no se tocan; el informe de inventario vuelve a ser lento |
| 5a ter. Anular ventas | `2026-12_anular_venta_caja.sql` da problemas | correr `database/sql/reversion/2026-12_anular_venta_caja_revertir.sql`: deja las dos funciones idénticas a las anteriores | segundos | no se tocan; anular una venta vuelve a quitar la caja de otra operación con el mismo número |
| 5b. Centro de Remates | el remate nuevo da problemas | correr `database/sql/reversion/2026-12_centro_remates_revertir.sql`: apaga sus menús, permisos (159 a 170) y disparadores. Probado en una copia el 2026-12-29 y vuelto a encender con `2026-12_centro_remates.sql` | menos de un minuto | no se tocan. Las pantallas de siempre dejan de respetar los aplazamientos y el plazo de quien pagó: hay que apartarlos a mano |
| 6. Base completa | datos dañados | restaurar el respaldo del §3 con las aplicaciones detenidas | ≈1 minuto por cada 3,5 GB en el laboratorio, más la copia del archivo | **se pierde lo hecho después del respaldo**: requiere autorización del dueño y registrar a mano las operaciones de ese lapso |

Las migraciones SQL de WolfCore solo agregan (columnas, índices, funciones, disparadores) y nunca borran datos: por eso los niveles 1 a 5 no necesitan restaurar la base.

## 6. Después de cada fase

* Anotar en `STATE.md` la fase, la fecha, las etiquetas publicadas y el resultado de la verificación.
* Revisar Eventos (auditoría) y los registros de Laravel (`storage/logs/`) del día.
* `php artisan wolfcore:integridad` comparado con el resultado anterior: solo deben aparecer hallazgos conocidos (historia de Globus y Diamond, documentada en `DATABASE-AUDIT.md`).
