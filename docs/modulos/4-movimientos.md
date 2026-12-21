# Ola 4 · Movimientos de caja (ingresos, egresos y movimientos M)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (escribe dinero en caja) |
| Permisos | 26 (Ingresos), 27 (Egresos), 28 (Movimientos M); guardar con cualquiera de los tres; catálogos AJAX con un permiso operativo |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `ingresos`, `egresos`, `movimientos_m`, `guardar_movimientos`, `obtener_movimientos`, `obtener_negocios_ingreso`, `obtener_negocios_egreso`, `obtener_ingreso_mi_negocio`, `obtener_egreso_mi_negocio` → `movimientos/C_Ingresos`, `C_Egresos`, `C_Movimientos`, `C_GuardarMovimientos`.
* **Modelos:** `movimientos/M_Movimientos`, `misc/M_GlobalMisc` (`consultarCliente`, `guardarCliente`, `actualizarCliente`, `getestados`, `getciudad`), `M_ModificarMovimientos::cierreDesde`.
* **Vistas:** `movimientos/V_Ingresos`, `V_Egresos`, `V_Movimientos`, `V_Script_Movimientos`.
* **Ganchos:** `Validar_documento`, `Envio_unico` y `Fecha_operacion` (`Fecha_Movimiento`).
* **Base:** `dipei.fn_movimiento_nuevo` (número con el turno del negocio, caja con el tipo según signo y tipo de compra, medio de pago), `fn_caja_cerrada`. Fórmulas en `docs/enterprise/FINANCIAL-FORMULAS.md` §7.

## 2. Especificación

* Pantallas: formulario del tercero, concepto, fecha (rango de trabajo de la sesión), descripción y valor. Ingresos y Egresos son de compras (tipo 1) y muestran el próximo número; Movimientos M (tipo 3) elige ingreso o egreso y carga los conceptos por AJAX. Los conceptos 127 a 130 (renovación entre negocios) piden el otro negocio.
* Guardar, en este orden: fecha válida (gancho), día sin cierre de caja, valor entero mayor que cero (se quitan puntos, comas y espacios). En una transacción: grupo abierto entre los dos negocios (o uno nuevo para el concepto 128), el tercero (se actualiza si llega `idCliente`; si no, se busca por documento y, si no existe, se crea) y `fn_movimiento_nuevo`. Si sale bien abre `imprimir_movimientos?idMovimiento=`; si la función no devuelve movimiento, aviso "El tipo de movimiento no es válido." (el tercero queda guardado, como hoy); si la base rechaza, se deshace todo y se muestra su motivo (`DL: ...`) o el aviso por defecto.
* Heredado (se conserva): el tipo de documento se lee de `tipo_documento` y el formulario lo envía como `Tipo_Documento`, así que siempre queda 1; la observación pasa a mayúsculas con `strtoupper` (sin tildes ni Ñ).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-movimientos.php` (`ci.fecha_operacion:Fecha_Movimiento` después del permiso, como el gancho después del constructor).
* **Controlador:** `app/Http/Controllers/Movimientos/MovimientosController.php`.
* **Servicio:** `app/Services/Movimientos/MovimientosService.php` (mismo SQL; parámetros con tipo explícito en la llamada a la función).
* **Vistas:** `resources/views/movimientos/{ingresos,egresos,movimientos_m,script}.blade.php` (convertidas literal).
* **Común nuevo:** `App\Support\ErrorOperacion` (= `error_operacion()` de CodeIgniter).

## 4. Diferencias con el original

* Ninguna en pantallas, catálogos, lo escrito (movimiento, caja, tercero) ni avisos.
* El laboratorio corre CodeIgniter en desarrollo: cuando la base rechaza la operación muestra la página de error de base de datos (db_debug). En producción db_debug está apagado y vuelve con el aviso, que es lo que hace Laravel; esos dos casos se prueban en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Movimientos/MovimientosTest.php` (6): motivo `DL:` de la base, aviso por defecto, función sin movimiento, comprobante, caja cerrada y motivo de negocio cerrado.
* Paridad `tests/Paridad/casos/4-movimientos.php` (26 casos; 11 escrituras con verificación de lo escrito y de los avisos). Movimientos de prueba con descripción "PARIDAD MOV ..." que se borran con su caja; las secuencias vuelven al máximo para que las dos aplicaciones den el mismo id.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 46/46 iguales.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
