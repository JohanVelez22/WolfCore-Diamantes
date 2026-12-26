# Reglas del dueño sobre sede cerrada, caja, bajas, descargas y días hacia atrás

Respuestas de Johan Velez del 2026-12-26 (`docs/enterprise/BUSINESS-RULES.md`): **R-004** (WCD-NEG-001), **R-006** (WCD-REQ-004), **R-009** (WCD-REQ-005) **R-010** (WCD-SEC-014 y WCD-SEC-015) y **R-057** (WCD-REQ-006).
Valen igual en CodeIgniter y en Laravel porque viven en la base: `database/sql/2026-12_reglas_caja_bajas_permisos.sql` y `database/sql/2026-12_dias_atras.sql`. Sin la primera las reglas de caja y bajas no existen (todo sigue como antes) y **nadie descarga copias**. Sin la segunda, los días hacia atrás siguen saliendo del usuario, sin máximo ni ampliaciones.

## 1. Qué hace cada regla

| Regla | Qué pasa | Dónde se ve |
|---|---|---|
| R-004 | La sede de solo consulta (D14) la habilita para operar un administrador con motivo (mínimo 10 caracteres), y la devuelve a consulta igual. Queda quién, cuándo y por qué. Una sede normal no se puede cerrar desde aquí | Opciones › Sedes en Consulta (`sedes_consulta`, permiso 155 **y** administrador). La franja «solo consulta» lleva el enlace |
| R-006 | Todo cierre de caja con diferencia (desde medio peso, el límite que ya pedía observación) crea una petición. La aprueba un administrador de la sede o de otra sede de su lista (la oficina). Rechazarla reabre el cierre con ese motivo | Cierre de Caja, su PDF, Peticiones y la campana |
| R-009 | Dar de baja es una solicitud con motivo. El artículo sigue en el inventario y se puede vender hasta que un administrador la apruebe; ahí corre `dipei.fn_compra_baja`, que vuelve a revisar el estado | Dar de Baja, Peticiones, constancia e Informes › Bajas de Artículos (`informe_bajas`, permiso 154, con Excel) |
| R-010 | Descarga todo administrador activo (`usuario_admin`). Un administrador le da el permiso a otra persona, con motivo, y se lo quita; el 102 ya no alcanza. Cada descarga y cada intento quedan anotados, y sin anotación no hay descarga | Copias de Seguridad › Quién puede descargar (solo un administrador ve la lista y el registro) |
| R-057 | Nadie registra ni anula con más de 3 días hacia atrás (`dias_atras_maximo`), tampoco un administrador. Quien tenía menos días en su usuario conserva los suyos. Un administrador amplía el plazo de una sede, una persona o todas, con motivo y fecha de fin; al vencer o al quitarla vuelven los 3 días. Funciona sin volver a iniciar sesión | Opciones › Días hacia Atrás (`dias_atras`, permiso 156 **y** administrador) |

**Lo que pide el propio administrador (WCD-REQ-009, dueño 2026-12-26).** Hay una sola cuenta administradora, así que su diferencia de caja o su baja la puede aprobar ella misma, solo si escribe el motivo (mínimo 10 caracteres). La nota queda como «Aprobada por quien la pidió: …» y se ve en Peticiones, en el cierre, en su PDF y en la constancia de baja. Lo exige y lo anota la base (`fn_peticion_resuelve_admin`), también a quien escriba directo. Los demás tipos de petición siguen sin poder aprobarse por quien los pidió: el administrador hace esos cambios en su pantalla.

Si `2026-12_reglas_caja_bajas_permisos.sql` ya estaba aplicado, repetirlo **antes** de actualizar el programa: con la versión anterior la base rechaza esa aprobación.

## 2. Interruptores

En el Centro de Configuración, grupo Operaciones: `cierre_diferencia_aprueba` y `baja_con_aprobacion`. Vienen prendidos; apagarlos devuelve el comportamiento anterior y queda en el historial. Los cambia quien tiene el permiso 129.

`dias_atras_maximo` (0 a 30, viene en 3) está en el mismo grupo, pero solo lo cambia un administrador; lo comprueba también la base.

### Ampliaciones de días

* De 4 a 365 días hacia atrás. Se guarda la fecha más antigua permitida, no el número: el plazo no se corre con el paso de los días.
* Sirven hasta 30 días como máximo. Motivo de 10 caracteres o más.
* Si a una persona le sirven varias, vale la que llega más atrás.
* Un día con la caja cerrada sigue cerrado: primero hay que reabrir ese cierre.
* No se borran: queda quién la dio, quién la quitó y cuándo.
* `dipei.fn_fecha_minima(usuario, negocio)` da la fecha; las dos aplicaciones la leen en cada petición.

## 3. Activación

1. `2026-12_peticiones.sql`, `2026-12_reglas_caja_bajas_permisos.sql` y `2026-12_dias_atras.sql`, en ese orden y como `postgres`. Se pueden repetir. Después, otra vez `rol_aplicacion.sql` de Proyectodiamantes.
2. Revisar en Usuarios quiénes son administradores: todos ellos podrán descargar copias y ampliar los días. Regla del dueño (2026-12-26): solo la cuenta de administrador actual; contabilidad y consulta ven todas las sedes sin serlo. Ya no hay que nombrar a un dueño en la base.
3. Volver a iniciar sesión: el menú y los permisos 153 (Peticiones), 154, 155 y 156 se cargan al entrar.
4. En Nginx, a Laravel: `peticiones`, `peticiones/aprobar`, `peticiones/rechazar`, `sedes_consulta`, `sedes_consulta_cambiar`, `informe_bajas`, `informe_bajas_exportar`, `respaldos`, `respaldos_autorizar`, `respaldos_desautorizar`, `dias_atras`, `dias_atras_ampliar` y `dias_atras_quitar`. CodeIgniter no tiene esas pantallas nuevas.
5. Publicar a la vez Proyectodiamantes: sus pantallas de cierre, baja y copias siguen las mismas reglas.

Reversión: apagar los dos interruptores y revertir los commits. Las tablas nuevas se pueden dejar.

## 4. Límites y pendientes

* El asiento contable de la baja espera a Mekano.
* El oro en desuso conserva su propio proceso (`3-oro-desuso-retirar.md`); el informe lo muestra como «Sin solicitud».
* Los informes globales siguen sin sumar la sede de consulta aunque esté habilitada.
* El límite hacia adelante (la fecha de mañana) no cambia: es la pregunta 060.

## 5. Pruebas

* `tests/Feature/ReglasDuenoTest.php` (PostgreSQL, base sintética), `ReglasDuenoPantallasTest`, `BajaTest`, `CierreCajaTest`, `RespaldosAccionesTest`.
* Paridad `4-baja`, `4-cierre-caja`, `3-usuarios` y `4-sistema`, con las reglas apagadas y prendidas.
* Navegador: `node tests/Interfaz/reglas_dueno.cjs` (`ACTUAL=1`, `MOVIL=1`, `CI_URL=...`).
