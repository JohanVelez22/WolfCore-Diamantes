# Reglas del dueño sobre sede cerrada, caja, bajas y descargas

Respuestas de Johan Velez del 2026-12-26 (`docs/enterprise/BUSINESS-RULES.md`): **R-004** (WCD-NEG-001), **R-006** (WCD-REQ-004), **R-009** (WCD-REQ-005) y **R-010** (WCD-SEC-014).
Valen igual en CodeIgniter y en Laravel porque viven en la base: `database/sql/2026-12_reglas_caja_bajas_permisos.sql`. Sin esa migración las reglas de caja y bajas no existen (todo sigue como antes) y **nadie descarga copias**.

## 1. Qué hace cada regla

| Regla | Qué pasa | Dónde se ve |
|---|---|---|
| R-004 | La sede de solo consulta (D14) la habilita para operar un administrador con motivo (mínimo 10 caracteres), y la devuelve a consulta igual. Queda quién, cuándo y por qué. Una sede normal no se puede cerrar desde aquí | Opciones › Sedes en Consulta (`sedes_consulta`, permiso 155 **y** administrador). La franja «solo consulta» lleva el enlace |
| R-006 | Todo cierre de caja con diferencia (desde medio peso, el límite que ya pedía observación) crea una petición. La aprueba un administrador de la sede o de otra sede de su lista (la oficina). Rechazarla reabre el cierre con ese motivo | Cierre de Caja, su PDF, Peticiones y la campana |
| R-009 | Dar de baja es una solicitud con motivo. El artículo sigue en el inventario y se puede vender hasta que un administrador la apruebe; ahí corre `dipei.fn_compra_baja`, que vuelve a revisar el estado | Dar de Baja, Peticiones, constancia e Informes › Bajas de Artículos (`informe_bajas`, permiso 154, con Excel) |
| R-010 | Descargar una copia es un permiso por persona. Lo da y lo quita el dueño; el 102 ya no alcanza. Cada descarga y cada intento quedan anotados, y sin anotación no hay descarga | Copias de Seguridad › Quién puede descargar (solo el dueño ve la lista y el registro) |

Nadie aprueba lo suyo: la diferencia o la baja de un administrador la aprueba otro. Lo comprueba también la base (`tr_peticion_resuelve_admin`).

## 2. Interruptores

En el Centro de Configuración, grupo Operaciones: `cierre_diferencia_aprueba` y `baja_con_aprobacion`. Vienen prendidos; apagarlos devuelve el comportamiento anterior y queda en el historial. Los cambia quien tiene el permiso 129.

## 3. Activación

1. `2026-12_peticiones.sql` y luego `2026-12_reglas_caja_bajas_permisos.sql`, como `postgres`. Las dos se pueden repetir.
2. Nombrar al dueño, una sola vez y como `postgres` (la aplicación no puede): `SELECT dipei.fn_respaldo_fijar_dueno('<usuario>');`
3. Volver a iniciar sesión: el menú y los permisos 153 (Peticiones), 154 y 155 se cargan al entrar.
4. En Nginx, a Laravel: `peticiones`, `peticiones/aprobar`, `peticiones/rechazar`, `sedes_consulta`, `sedes_consulta_cambiar`, `informe_bajas`, `informe_bajas_exportar`, `respaldos`, `respaldos_autorizar` y `respaldos_desautorizar`. CodeIgniter no tiene esas pantallas nuevas.
5. Publicar a la vez Proyectodiamantes: sus pantallas de cierre, baja y copias siguen las mismas reglas.

Reversión: apagar los dos interruptores y revertir los commits. Las tablas nuevas se pueden dejar.

## 4. Límites y pendientes

* El asiento contable de la baja espera a Mekano.
* El oro en desuso conserva su propio proceso (`3-oro-desuso-retirar.md`); el informe lo muestra como «Sin solicitud».
* Los informes globales siguen sin sumar la sede de consulta aunque esté habilitada.
* Falta que el dueño nombre a la segunda persona que puede descargar.

## 5. Pruebas

* `tests/Feature/ReglasDuenoTest.php` (PostgreSQL, base sintética), `ReglasDuenoPantallasTest`, `BajaTest`, `CierreCajaTest`, `RespaldosAccionesTest`.
* Paridad `4-baja`, `4-cierre-caja` y `4-sistema`, con las reglas apagadas y prendidas.
* Navegador: `node tests/Interfaz/reglas_dueno.cjs` (`ACTUAL=1`, `MOVIL=1`, `CI_URL=...`).
