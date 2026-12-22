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

* Ninguna en lo comparado.
* Se conserva de CI: la cadena «hacia adelante» del historial de abonos une `compra_fk_abono` con el número del contrato (`compra_compra`) y no con su id, así que casi nunca encuentra contratos posteriores. Queda anotado para revisarlo con el dueño; no se cambió.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/ConsultasCompraTest.php` (4): cálculo de un vigente, retirado, negocio no permitido, sin permiso operativo.
* Paridad `tests/Paridad/casos/4-consultas-compra.php` (37 casos, solo lectura): compras de los cinco tipos, retirada, separada, futura, de otro negocio y no permitida, meses a otra fecha, detalle, vehículo, renovaciones, retiros, historial de abonos (negocio 22), separados y abonos, sin AJAX, cajero.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 37/37 iguales; PHPUnit 4/4 del módulo; `4-modificar-compras` repetida tras el cambio de `compra()`.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx junto con las pantallas que las usan. Reversión: quitarlas.
