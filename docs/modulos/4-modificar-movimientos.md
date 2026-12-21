# Ola 4 · Modificar > Movimientos

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (cambia dinero ya registrado en caja) |
| Permisos | 105 (pantalla y todas las acciones); 109 autoriza corregir un periodo exportado a plano o de un mes anterior |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `modificar_movimientos` (GET), `modificar_movimientos_buscar`, `modificar_movimientos_detalle`, `modificar_movimientos_tercero`, `modificar_movimientos_guardar` (POST AJAX, JSON) → `movimientos/C_ModificarMovimientos`.
* **Modelo:** `movimientos/M_ModificarMovimientos` (`buscar`, `obtener`, `bloqueo`, `cierreDesde`, `conceptos`, `terceroPorCedula`, `historial`, `modificar`).
* **Vistas:** `movimientos/V_ModificarMovimientos`, `V_Script_ModificarMovimientos`.
* **Base:** `dipei.fn_movimiento_modificar` (todas las reglas, la fila de caja en la misma transacción y el evento `MODIFICA MOVIMIENTO` con motivo y antes/después), `fn_caja_cerrada`, `plano_exportacion` (`sql/2026-11_modificar_movimientos.sql`).

## 2. Especificación

* Corrige un ingreso o egreso manual (pantallas 26, 27 y 28) sin anularlo: concepto del mismo signo, tercero existente, observación, valor y fecha, con motivo obligatorio.
* Reglas (las aplica la función; la pantalla las adelanta en `bloqueo` para avisar): movimiento activo, de este punto, con caja activa y no generado por otra operación (conceptos 68 y 126); fecha actual y nueva dentro del rango de la sesión; sin cierre de caja activo en esa fecha o después; periodo exportado o de un mes anterior solo con el permiso 109 y confirmación.
* Guardar valida antes de llamar a la base: valor entero mayor que cero (se quitan puntos, comas, `$` y espacios), fecha `AAAA-MM-DD`, motivo de al menos 10 caracteres (espacios repetidos se juntan). Observación y motivo van en mayúsculas (`mb_strtoupper`). Sin el permiso 109 la confirmación se ignora y el mensaje explica que solo un administrador puede autorizar. Si la base falla: `{"ok":false,"codigo":"error","mensaje":"No se pudo guardar la modificación."}`.
* Búsqueda: hasta 200 filas, filtros por número, clase, tipo de compra, fechas, concepto, tercero (documento o nombre), texto y estado.
* Heredado (se conserva): el escape de `LIKE` duplica comillas y antepone `!` a `!`, `%` y `_`, pero la consulta no declara `ESCAPE '!'`, así que esos caracteres buscan un `!` literal. Laravel da los mismos resultados.
* Cualquier acción sin AJAX responde 404.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-movimientos.php` (grupo `ci.sesion` + `ci.permiso:105`).
* **Controlador:** `app/Http/Controllers/Movimientos/ModificarMovimientosController.php`.
* **Servicio:** `app/Services/Movimientos/ModificarMovimientosService.php` (mismo SQL; llamada a la función con tipos explícitos dentro de `DB::transaction`).
* **Vistas:** `resources/views/movimientos/{modificar,modificar_script}.blade.php` (convertidas literal, `sinModalNegocio`).

## 4. Diferencias con el original

* Ninguna en pantalla, búsqueda, detalle, tercero, lo escrito (movimiento, caja y evento) ni respuestas JSON.
* El error de base no se puede comparar en el laboratorio (CodeIgniter corre con db_debug y responde 500); se prueba en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Movimientos/ModificarMovimientosTest.php` (6): sin AJAX, validaciones sin tocar la base, error de base, sin y con permiso 109, comprobante.
* Paridad `tests/Paridad/casos/4-modificar-movimientos.php` (27 casos; 9 escrituras). Antes de cada aplicación se crea con `fn_movimiento_nuevo` un ingreso de hoy ("PARIDAD MOV EDITAR", tercero sintético 990301) con id fijo 990380; después se borra con su caja y las secuencias vuelven al máximo. El efecto compara movimiento, caja y el último evento `MODIFICA MOVIMIENTO` de ese id.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** módulo completo igual.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
