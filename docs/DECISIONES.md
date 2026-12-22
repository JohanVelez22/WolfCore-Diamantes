# Registro de decisiones (ADR)

Cada decisión importante del proyecto: el contexto, lo que se decidió, quién lo aprobó y sus consecuencias. Una decisión no se borra: si cambia, se agrega una nueva que la reemplaza.

---

## ADR-001 · Reescritura limpia por módulos (no traducción línea por línea)

* **Fecha:** 2026-11-18 · **Aprobó:** el usuario (dueño del producto) · **Reemplaza:** el método "migrar igual y luego refactorizar" del plan (§7.1, versión del 17-11).
* **Contexto:** traducir CodeIgniter línea por línea copia también sus errores (p. ej. H-01) y su deuda técnica. El usuario quiere un sistema saneado, con trazabilidad desde el inicio, sin el riesgo de un cambio total de un día para otro.
* **Decisión:**
  * Cada módulo se **escribe desde cero** en Laravel 13. El código original es la **referencia de comportamiento**, no se copia.
  * Convenciones de WolfCore System, Rents y Coffe: controladores delgados, Form Requests, autorización con permisos con nombre, servicios por módulo, componentes Blade y pruebas desde el primer commit.
  * La convivencia con CodeIgniter se mantiene: misma sesión, mismo CSRF, misma CSP. Cada módulo se activa en Nginx cuando está verificado.
  * La verificación contra CodeIgniter sigue, pero el criterio ya no es "idéntico". Es **"idéntico salvo las diferencias aprobadas"**, cada una registrada en [`DIFERENCIAS_APROBADAS.md`](DIFERENCIAS_APROBADAS.md).
* **Consecuencias:**
  * Cada módulo tiene una ficha de trazabilidad en [`modulos/`](modulos/README.md): origen, especificación, diferencias, pruebas, verificación y activación.
  * Un error del original no se copia: se corrige con un registro D-xx aprobado. Mientras no esté aprobado, se conserva el comportamiento original para no cambiarles las cifras a los usuarios sin aviso.
  * La ola 0 ya hecha (sesión, seguridad, layout, login) se conserva: es infraestructura de convivencia, no lógica de negocio. Se sanea al migrar cada parte que toca (p. ej. H-03 al migrar "cambiar negocio").

## ADR-002 · La base de datos se conserva y se llama

* **Fecha:** 2026-11-18 · **Aprobó:** el usuario · **Confirma:** la regla inicial del encargo.
* **Decisión:**
  * Se mantienen el esquema `dipei`, las 61 funciones PL/pgSQL y los ~200 disparadores (operaciones de dinero, consecutivos con bloqueo, auditoría de 42 tablas).
  * Laravel los usa desde servicios. No hay migraciones de Laravel sobre `dipei` ni se migran datos de clientes.
* **Consecuencias:**
  * Las escrituras de dinero siempre van por `dipei.fn_*`.
  * Para leer se puede usar Eloquent o el *query builder*, siempre que el resultado esté verificado contra el original.
  * Limpiar la base por dentro es un proyecto aparte, función por función, y requiere su propio ADR.

## ADR-003 · La interfaz se mantiene igual al principio

* **Fecha:** 2026-11-18 · **Aprobó:** el usuario.
* **Decisión:**
  * Las pantallas migradas se ven igual que hoy: skin v10 de Diamantes, migas en Dollar, mismos ids y mismo JS. Así las cajeras no notan el cambio y la verificación puede comparar el HTML.
  * El rediseño se hace después, pantalla por pantalla, con su propio ADR y sus pruebas de diseño, cuando la lógica de esa pantalla ya esté en Laravel.
* **Consecuencias:** el código Blade se organiza en componentes desde ya (layout, tarjetas, tablas, formularios), aunque produzca el mismo HTML. Así el rediseño posterior cambia los componentes y no cada pantalla.

## ADR-004 · Una base de código para las dos empresas

* **Fecha:** 2026-11-17 · **Aprobó:** el usuario (plan inicial).
* **Decisión:**
  * `WOLFCORE_INSTANCIA=diamantes|dollar` elige el `.env`.
  * Marca, banderas de funciones y mapa de permisos están en `config/marca.php` y `config/funciones.php`.
  * Cada regla distinta entre empresas conserva por defecto el comportamiento actual de cada una (ver [`DIFERENCIAS_D_L.md`](DIFERENCIAS_D_L.md)).

## ADR-006 · El Dollar es una sede de la base de Diamond

* **Fecha:** 2026-12-21 · **Aprobó:** Johan Velez (respuesta 9 en el hilo del plan maestro).
* **Contexto:** ADR-004 preveía dos instancias (Diamantes y Dollar) con bases separadas. El respaldo de producción (`dmnd_2026-12-19.backup`, del código `diamond_nuevo`) ya trae al Dollar como el negocio 18, "JOYERIAS EL DOLLAR S.A.S" (código D14).
* **Decisión:** el Dollar se trata como una sede más de la base de Diamond, no como sistema aparte. No hace falta un respaldo separado de Dollar. El repositorio `eldollar` sigue siendo solo referencia.
* **Consecuencias:** la instancia `WOLFCORE_INSTANCIA=dollar` de ADR-004 deja de ser necesaria para producción; se conserva en el código hasta revisar `DIFERENCIAS_D_L.md` y decidir regla por regla (por defecto, la de Proyectodiamantes). Las cifras por sede siguen separadas por `fk_negocio`.

