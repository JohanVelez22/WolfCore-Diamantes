# Idempotencia y consecutivos (E4, WCD-FEAT-037)

Infraestructura común que toda escritura de dinero migrada a Laravel (ola 4) debe usar. No se inventa nada:
Laravel usa los mismos mecanismos que ya tiene Proyectodiamantes 3.9.0, sobre las mismas tablas y funciones,
para que una operación quede protegida igual la haga CodeIgniter o Laravel durante la convivencia.

## 1. Envío único de formularios (doble clic, F5, volver atrás)

| | CodeIgniter | Laravel |
|---|---|---|
| Código | gancho `Envio_unico` (post_controller_constructor) | middleware `App\Http\Middleware\EnvioUnico`, en el grupo `ci` después de la sesión y la CSP |
| Clave | campo `dl_envio`: UUID que `assets/js/seguridad.js` pone a cada formulario POST normal al abrir la pantalla | el mismo (las pantallas de Laravel cargan el mismo `seguridad.js`) |
| Registro | `INSERT ... ON CONFLICT DO NOTHING` en `dipei.envio_formulario` (llave primaria = UUID) | la misma tabla: un formulario recibido por una aplicación tampoco lo acepta la otra |
| Repetido | vuelve a la página de origen (Referer interno, si no el tablero) con el aviso en `error` | igual (303 en POST, como `redirect()` de CodeIgniter) |
| Sin efecto | AJAX, sin sesión, campo ausente o que no es UUID | igual |
| Limpieza | 1 de cada 200 envíos borra los registros de más de 2 días | igual |

El campo se quita de la petición antes del controlador, como en CodeIgniter. Antes de WCD-FEAT-037 los
controladores de Laravel que recorren todo el POST (`AvaluoController`, `InventarioController`) lo veían.

La concurrencia la resuelve PostgreSQL: con 8 envíos simultáneos del mismo UUID, solo uno inserta
(prueba `test_envios_simultaneos_del_mismo_formulario_solo_aceptan_uno`).

## 1 bis. Documento del cliente

El primer gancho de CodeIgniter, `Validar_documento`, también es middleware del grupo `ci` (`ValidarDocumento`, WCD-FIX-002): limpia `Cedula_Cliente` / `cedula` o rechaza un documento nuevo con caracteres no válidos antes del controlador, y por eso antes que el envío único (el formulario se puede corregir y volver a enviar).

## 2. Fecha de la operación

`ci.fecha_operacion:<campo>` (middleware `FechaOperacion`) es el gancho `Fecha_operacion`: el campo debe traer
AAAA-MM-DD exacta dentro de `fechaMin..fechaMax` de la sesión. Si no, vuelve con el aviso (422 JSON por AJAX).
En CodeIgniter aplica a estas rutas; al migrarlas en la ola 4 se les pone el middleware con el mismo campo:

| Ruta CodeIgniter | Campo |
|---|---|
| `c_ventacompras/guardarventa` | `fechaVenta` |
| `c_separarcompras/separarcompra` | `fechaSeparado` |
| `c_separarcompras/abonarcompra` | `fechaAbono` |
| `c_guardarmovimientos/guardarmovimiento` | `Fecha_Movimiento` |
| `c_retroventacompras/guardarretroventavencida` | `fechaRetiro` |

Compras, retroventas y renovaciones validan la fecha en su controlador; se migrará igual. Los días con caja
cerrada los rechaza además la base (disparador `tr_caja_dia_cerrado`, §8 de `FINANCIAL-FORMULAS.md`).

## 3. Consecutivos

Los números (prórroga, factura, retiro, movimiento, separado, contrato) los calcula la base dentro de cada
`dipei.fn_*`. Desde `sql/2026-11_consecutivos.sql`, cada función toma primero el turno del negocio:

* `dipei.fn_consecutivo_esperar(negocio)`: `pg_advisory_xact_lock(20261103, negocio)`, espera máxima 30 s. Un
  solo candado por negocio para todos los consecutivos (sin orden de candados, no hay bloqueos muertos). Se
  suelta al confirmar o deshacer la transacción.
* `fn_compra_nueva` y `fn_separado_nuevo`: si el número que llega del formulario ya está usado, toman el siguiente.
* Índices únicos parciales (solo filas nuevas; la historia tiene repetidos que no se tocan, respuesta 10):

| Tabla | Índice |
|---|---|
| factura | `ux_factura_numero_nuevo`, `ux_factura_fe_numero_nuevo` |
| movimiento | `ux_movimiento_numero_nuevo` |
| prorroga | `ux_prorroga_numero_nuevo` |
| retiro | `ux_retiro_numero_nuevo` |
| separado | `ux_separado_consecutivo_nuevo` |
| caja_cierre | `ux_caja_cierre_activo` (un cierre activo por día) |
| remate_lote / remate_decision | un lote abierto por negocio; una decisión activa por contrato |

Otra cola, la de caja (`pg_advisory_xact_lock(20261105, negocio)`), la usan `fn_movimiento_modificar` y el
cierre de caja.

**Reglas para Laravel (ola 4):**

1. Llamar la `dipei.fn_*` dentro de `DB::transaction()` (o `beginTransaction`/`commit` explícitos si hay medio
   de pago, como `OroDesusoService::retirar`), con todos los pasos de la operación en la misma transacción.
2. No calcular números en PHP ni con `MAX() + 1` fuera de la función.
3. Bloquear con `FOR UPDATE` la fila del contrato antes de validar su estado, como hacen las funciones.
4. Nunca reintentar sola una operación de dinero que falló: se informa el error ("DL: ..." de la base) y la
   persona decide. El envío único impide que el reintento manual la duplique.

La prueba `test_el_turno_del_negocio_evita_consecutivos_repetidos_en_paralelo` lanza 6 procesos que leen el
máximo y guardan máximo + 1 con una pausa a propósito: con el turno salen 1 a 6 sin repetidos.
Proyectodiamantes tiene además `tests/concurrencia/consecutivos.php` (20 cajeras simultáneas sobre las
funciones reales).

## 4. Pruebas

`tests/Feature/Sistema/EnvioUnicoTest.php`: base sintética propia en PostgreSQL (`wolfcore_e4_sintetica`), nunca
una con datos. Sin servidor PostgreSQL se omite y lo dice.
