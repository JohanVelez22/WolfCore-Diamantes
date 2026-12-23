# Ola 4 · Compras › Renovaciones

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (cobra intereses, factura el sobrecosto y mueve el vencimiento) |
| Permisos | 9 contratos, 10 mayores, 11 vehículos; botón Renovar de Consultas: el del tipo o 9 + consulta del tipo (52, 53, 54) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `renovacion_compras`, `renovacion_compras_mayores`, `renovacion_compras_vehiculos`, `renovar_compras` (POST desde Consultas), `guardar_renovacion` → `compras/C_RenovacionCompras`.
* **Modelos:** `compras/M_Renovaciones` (número, resolución de sobrecostos, `fn_prorroga_nueva`), `compras/M_Facturas::consultaNumeroFactura`; `helpers/pagos_helper` (medio de pago); `facte/M_FacturasFE::sendFactura` (Mekano).
* **Vistas:** `compras/renovaciones/V_Renovacion_Compras_Vigentes`, `compras/V_Medio_Pago`, `compras/V_Script_Compras` (usa `reglas_vencimiento_js()`).
* **Base:** `dipei.fn_prorroga_nueva` (bloquea el contrato, valida meses y valor contra `fn_compra_liquidacion`, escribe histórico, prórroga, factura de sobrecosto con su detalle y caja, mueve el vencimiento con `fn_vencimiento_mover`); disparador `tr_caja_medio_pago`. Fórmulas en `docs/enterprise/FINANCIAL-FORMULAS.md` §3.

## 2. Especificación

* Guardar, en una transacción: medio de pago (efectivo, banco o mixto con valor por banco); negocio del selector solo si está en la lista de la sesión; renovación de contratos (ruta `renovacion_compras`) solo si el negocio que factura tiene resolución de sobrecostos activa; fecha dentro del rango de trabajo y al menos un contrato. Una llamada a `fn_prorroga_nueva` por contrato; la factura de la primera se suma con las demás. Si en un pago mixto el banco supera lo cobrado, se deshace todo con el aviso.
* Respuesta: vuelve a la pantalla con `limpiarSessionStorage=ok` y la factura (`clase=factura&idFactura=...&tipo=PRORROGA`) o el comprobante (`clase=comprobante&tipo=Renovación`).
* Error de la base: vuelve con el motivo `DL: ...` o "No se pudo guardar la renovación. No se registró ningún cambio; intente de nuevo."

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-renovaciones.php`.
* **Controlador:** `app/Http/Controllers/Compras/RenovacionesController.php`.
* **Servicio:** `app/Services/Compras/RenovacionesService.php`; medio de pago `app/Support/Pagos/MedioPago.php` (para retroventas, separados y abonos también); `app/Support/Facturacion/EnvioMekano.php`; helper `reglas_vencimiento_js()` en `app/helpers/compras.php`.
* **Vistas:** `resources/views/compras/renovaciones/vigentes.blade.php`, `resources/views/compras/medio_pago.blade.php`.

## 4. Diferencias con el original

* **Mekano (decisión del dueño: al final):** CodeIgniter informa la factura a Mekano después de confirmar. WolfCore nunca la envía: hace las mismas revisiones y la deja por enviar, igual que CodeIgniter con `INTEGRACIONES_EXTERNAS=0` (mismo texto en la respuesta). Con el envío encendido el texto dice que se activa en la etapa de facturación electrónica. Estas rutas no se activan en producción hasta migrar el envío, o se activan sabiendo que las facturas quedan por enviar desde el panel de facturación de CodeIgniter.
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/RenovacionesTest.php` (3): motivo de la base, pago mixto mayor que lo cobrado (no confirma), factura compartida y nunca enviada.
* Paridad `tests/Paridad/casos/4-renovaciones.php`: pantallas, botón de Consultas con y sin permiso, y 13 escrituras con verificación de lo escrito (un mes en efectivo, dos por banco, mixto, mixto mayor, sin banco, medio inválido, dos contratos con una factura, mayores, fecha fuera de rango, sin contratos, negocio no permitido, ruta externa, cajero). Tres contratos sintéticos 990500+ creados con `fn_compra_nueva` antes de cada aplicación y borrados después con todo lo que escribió la renovación.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 52/52 iguales (26 casos); regresión completa 1304/1304, PHPUnit 205/205.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx (ver §4 Mekano). Reversión: quitarlas.

## Contratos de otra sede (WCD-FIN-008 y 009)

Si el negocio elegido no es el de la sesión, la plata y su medio de pago entran a la caja de la sesión y quedan por entregar. Ver [`4-cuentas-entre-sedes.md`](4-cuentas-entre-sedes.md).
