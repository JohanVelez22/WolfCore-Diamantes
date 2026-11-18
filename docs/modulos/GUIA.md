# Guía para migrar un módulo (ADR-001)

Cada módulo se **reescribe limpio** en Laravel usando CodeIgniter solo como referencia de comportamiento. El resultado se verifica contra el original y se activa en Nginx cuando da igual, salvo las diferencias aprobadas.

## Reglas que no se negocian

* **Nunca** se modifican `C:\Proyectos\WolfCore Diamantes` ni `C:\Proyectos\WolfCore Dollar`; solo se leen. Las pruebas usan las bases `wolfcore_*_prueba`, nunca `wolfcore_diamantes` ni `wolfcore_dollar`.
* **La base no cambia (ADR-002).** El SQL sale de los modelos de CI, traducido a consultas **parametrizadas** (`ConsultaCi::filas/fila` con `?`). Las escrituras de dinero van siempre por `dipei.fn_*`. Nada de interpolar valores en el SQL.
* **El HTML sale igual (ADR-003)**, con la única diferencia aceptada de D-01 (`nonce` en los `<script>` también en Dollar). Cada vista de CI se traduce a Blade: `<?=html_escape($x)?>` pasa a `{{ $x }}`, `<?=$x?>` (sin escapar) pasa a `{!! $x !!}`, y solo donde CI tampoco escapaba.
* **Mismo comportamiento:** permisos, redirecciones (`Respuestas::refrescar/redirigir`), códigos HTTP, JSON (`Respuestas::json`, con el `Content-Type` de CI), mensajes y flashdata (`SesionCi::flash`).
* Si el original tiene un error, **no se copia en silencio ni se corrige en silencio**. Se conserva el comportamiento y se anota en `docs/HALLAZGOS.md`, con una fila "Propuesta" en `docs/DIFERENCIAS_APROBADAS.md`.

## Estructura del código (limpio, al estilo de WolfCore System/Rents/Coffe)

| Pieza | Dónde | Notas |
|---|---|---|
| Rutas | `routes/ci/<ola>-<modulo>.php` | Mismas URL que `application/config/routes.php`. Si el JS de las vistas llama `carpeta/C_Controlador/metodo` directo, esas URL también. `Route::match(['GET','HEAD','POST'], ...)` (o solo GET/POST si CI exige uno). Middleware `ci.sesion` y `ci.permiso:<n>` |
| Controlador | `app/Http/Controllers/<Area>/<Nombre>Controller.php` | Delgado: valida, llama al servicio, devuelve la vista o el JSON. Inyecta `SesionCi`, `Permisos`, `Configuracion` |
| Validación | `app/Http/Requests/<Area>/...` cuando CI usa `form_validation` | El fallo debe responder igual que CI (normalmente `redirect(..., 'refresh')`), así que se sobrescribe `failedValidation` |
| Consultas | `app/Services/<Area>/<Nombre>Service.php` | Un método por cada método del modelo de CI que se usa. Resultados con `ConsultaCi` (tipos de CI: texto y 't'/'f') |
| Vistas | `resources/views/<area>/<modulo>/...blade.php` con `@extends('layouts.ci')` | `@section('contenido')` (vistas antes del pie) y `@section('scripts')` (los `V_Script_*` que CI carga después del modal). Si CI cargaba en otro orden, se incluyen los parciales `ci.*` en ese orden |
| Helpers de vista | `app/helpers/<modulo>.php` | Solo si una vista de CI usa un helper global (`ger_fecha_trabajo()`...). Cada función con `function_exists`. Si ya existe en otro archivo, se reutiliza |
| Permisos en vistas | `tiene_permiso(85)` | En lugar de `$this->verificar->tienePermiso()` |
| Sesión | `app(SesionCi::class)->get('negocioId')` | Mismas claves que CI |
| Configuración | `app(Configuracion::class)->entero('clave', defecto)` | Librería `configuracion` de CI |
| Marca | `config('marca.*')` | Textos que difieren entre Diamantes y Dollar |

**Archivos compartidos que un módulo NO toca:**

* `routes/ci.php` y `app/helpers.php`;
* `resources/views/layouts/*` y `resources/views/ci/*`;
* `app/Support/*` y `app/Http/Middleware/*`;
* `config/*` y `bootstrap/*`;
* `tests/Paridad/paridad.php`;
* `docs/PARIDAD.md`, `docs/DIFERENCIAS_APROBADAS.md` y `docs/modulos/README.md`.

Si el módulo necesita algo ahí, lo propone en su ficha, en una sección "Cambios compartidos pedidos".

## Verificación

1. **Casos de paridad** en `tests/Paridad/casos/<ola>-<modulo>.php`, con el formato documentado en `paridad.php`.
   * Cada pantalla, cada consulta AJAX y cada combinación de filtros que use el JS.
   * Además: sin permiso (`'usuario' => 'cajero'`) y AJAX sin permiso.
   * Usar fechas con datos reales en las copias. En Diamantes hay caja hasta 2026-10-30; en Dollar, del negocio 18 hasta 2026-10-30.
2. **Servidores:** `sh tests/Paridad/servidores.sh iniciar`.
3. **Ejecución:**
   ```sh
   php tests/Paridad/paridad.php diamantes http://127.0.0.1:8201/ http://127.0.0.1:8202/ --modulo=<ola>-<modulo> --detalle
   php tests/Paridad/paridad.php dollar    http://127.0.0.1:8211/ http://127.0.0.1:8212/ --modulo=<ola>-<modulo> --detalle
   ```
   Las dos tienen que dar `TODO IGUAL`. `normalizar` solo vale para lo que cambia en cada petición (hora actual, valores aleatorios). Nunca se usa para tapar una diferencia real.
4. **Pruebas PHPUnit** en `tests/Feature/<Area>/<Modulo>Test.php`, sin base de datos (ver `SeguridadTest`): sin sesión, sin permiso y validaciones. `php vendor/bin/phpunit` tiene que pasar entero.
5. **Ficha** `docs/modulos/<ola>-<modulo>.md` con la plantilla de `docs/modulos/README.md`.

PHP: `C:/Users/Zen-Pas/AppData/Local/Programs/FlyEnv-Data/app/php-8.3.36/php.exe`. Git: `C:/Program Files/Git/cmd`. Los commits los hace la sesión principal, después de revisar.
