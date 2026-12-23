# Ola 4 · Consultas AJAX de una compra

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (solo lee, pero calcula lo que debe el cliente: sobrecosto y valor de retroventa que ven las pantallas de cobro) |
| Permisos | Sesión y permiso operativo (cualquiera de 1–70 o de la lista operativa), como el constructor de CI |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `consultarCompras` y, por ruteo automático, `compras/C_ConsultaCompras/{obtenerMesesVencidos, consultarDetallesCompra, consultarDetallesCompraVehiculo, consultarRenovacionesCompra, consultarRetirosCompra, consultarHistorialAbono, consultarSeparadosCompra, consultarAbonosCompra}`.
* **Controlador:** `compras/C_ConsultaCompras`. **Modelo:** `compras/M_ConsultaCompras` (`consultarCompra`, `consultarAbono`, `consultarTiempoTranscurrido`, detalle, vehículo, renovaciones, retiros, historial de abonos, separados, abonos).
* **Quién las usa:** Consultas › Compras, Renovaciones, Retroventas, Separados, Ventas, Modificar (JS `assets/js/consultaCompras.js`, `compras/V_Script_Compras`).

## 2. Especificación

* `consultarCompras`: compra por número y tipo del negocio de la sesión o del `negocio_id` permitido (si no es del usuario, acceso negado). En contratos (1, 3, 4) vigentes o en remate: meses a la fecha de trabajo (todo mes empezado cuenta), sobrecosto = meses × valor × porcentaje − renovaciones pagadas, retroventa = valor + sobrecosto (nunca menos que el valor) y renovaciones = pagado ÷ sobrecosto del mes; retirados: meses hasta el retiro activo y no debe. Agrega el contrato de origen si nació de un abono a capital. Fórmulas documentadas en `docs/enterprise/FINANCIAL-FORMULAS.md` (no se cambiaron).
* `obtenerMesesVencidos`: lo mismo a la fecha elegida (si no es AAAA-MM-DD válida, la de trabajo), meses hasta el día anterior + 1.
* Las demás devuelven las filas tal como las trae la base (texto, `t`/`f`), solo por AJAX; sin compra o tipo, lista vacía.
* Todas responden el JSON como texto HTML (CI hace `echo`/`die(json_encode())`).

## 3. Implementación (Laravel)

* `routes/ci/4-consultas-compra.php`, métodos AJAX en `app/Http/Controllers/Compras/ConsultaComprasController.php`, `app/Services/Compras/ConsultaComprasService.php`.
* `ModificarComprasService::compra()` usa ahora `ConsultaComprasService::compra()` (misma consulta, a hoy).

## 4. Diferencias con el original

* `obtenerMesesVencidos` en contratos del 29, 30 o 31 después de un mes corto (WCD-FIX-007, §6).
* Se conserva de CI: la cadena «hacia adelante» del historial de abonos une `compra_fk_abono` con el número del contrato (`compra_compra`) y no con su id, así que casi nunca encuentra contratos posteriores. Queda anotado para revisarlo con el dueño; no se cambió.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/ConsultasCompraTest.php` (4): cálculo de un vigente, retirado, negocio no permitido, sin permiso operativo.
* Paridad `tests/Paridad/casos/4-consultas-compra.php` (37 casos, solo lectura): compras de los cinco tipos, retirada, separada, futura, de otro negocio y no permitida, meses a otra fecha, detalle, vehículo, renovaciones, retiros, historial de abonos (negocio 22), separados y abonos, sin AJAX, cajero.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 37/37 iguales; PHPUnit 4/4 del módulo; `4-modificar-compras` repetida tras el cambio de `compra()`.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx junto con las pantallas que las usan. Reversión: quitarlas.
* **2026-12-23 (WCD-FIX-007):** `obtenerMesesVencidos` cuenta los meses con `dipei.fn_compra_liquidacion`. CodeIgniter restaba fechas en PHP y, después de un mes corto, mostraba un mes menos en contratos del 29, 30 o 31: del 31 de enero al 1 de marzo decía 1 y la base cobra 2 (92 de 146.000 combinaciones de 2025 y 2026). La base valida lo que guarda: una retroventa con ese valor se rechazaba y una renovación cobraba bien el mes elegido, pero no se veía que faltaba otro. Ver D-10.

## 7. Consulta de contratos en la vista previa (WCD-CON-001)

* `GET contrato_buscar?q=&tipo=&negocio_id=&abiertos=` y `GET contrato_ficha?numero=&tipo=&negocio_id=`: JSON de solo lectura (`ConsultaContratoService`). Exigen el permiso de consulta de ese tipo (52, 53 o 54) y una sucursal de la lista del usuario; si no, 403.
* La deuda sale de `dipei.fn_compra_liquidacion`. Retirar cuesta el capital más lo que debe. Comparado con `consultarCompras` de CodeIgniter en 239 contratos abiertos de los tres tipos: iguales.
* La historia une la creación con su egreso de caja, renovaciones (y dónde se pagaron), abonos a capital y retiros, incluidos los anulados.
* Un contrato de otra sucursal se puede renovar desde aquí; retirar, fotos e historial impreso siguen siendo de la suya.
* El historial de abonos anterior ahora filtra por sucursal (WCD-SEC-011).
