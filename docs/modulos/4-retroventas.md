# Ola 4 · Compras › Retroventas

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (cobra capital e intereses, factura el sobrecosto, egreso por descuento, abono a capital crea un contrato nuevo) |
| Permisos | 13 contratos, 14 mayores, 15 vehículos; vencidos 31, 32, 33; botón Retirar de Consultas y guardar: el del tipo guardado del contrato; con abono a capital sirve también el de renovar ese tipo (WCD-SEC-018); guardar vencida 31, 32 o 33 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `retroventa_compras`, `retroventa_compras_mayores`, `retroventa_compras_vehiculos`, `vencidos_compras`, `vencidos_compras_mayores`, `vencidos_compras_vehiculos`, `retirar_compras` (POST desde Consultas), `guardar_retroventa`, `guardar_retroventa_vencida` → `compras/C_RetroventaCompras`.
* **Modelos:** `compras/M_Retroventas`, `compras/M_Facturas::consultaNumeroFactura`; para el abono a capital `M_ConsultaCompras` (cabecera y artículos), `M_IngresoCompras::getNumeroContrato`, `M_GuardarCompras` (`guardarCompra`, `guardarRelAbono`), `libraries/Configuracion` (`abono_capital_meses_min`), `helpers/subida::fotos_heredar`; `helpers/pagos_helper`; `facte/M_FacturasFE::sendFactura` (Mekano).
* **Vistas:** `compras/retroventas/V_Retroventa_Compras_Vigentes`, `compras/vencidos/V_Retroventa_Compras_Vigentes_Vencidas`, `compras/V_Medio_Pago`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_retiro_nuevo` (valida capital, sobrecosto, meses y descuento contra `fn_compra_liquidacion`; escribe histórico, retiro C, detalle, caja, factura de sobrecosto y su detalle, egreso del descuento con `fn_movimiento_nuevo`; compra a estado 2), `dipei.fn_compra_vencida_retiro_manual` (retiro R a nombre del negocio, caja tipo 22). Fórmulas en `docs/enterprise/FINANCIAL-FORMULAS.md` §4.
* **Se queda en CodeIgniter:** `guardar_retroventa_vencida_auto` (permiso 37, formulario de Imprimir vencidos, plantilla `facturaVencidos`).

## 2. Especificación

* Guardar retroventa, en una transacción: medio de pago; fecha dentro del rango de trabajo y al menos un contrato; una llamada a `fn_retiro_nuevo` por contrato (la factura de la primera la usan las demás). Si en un pago mixto el banco supera lo cobrado, se deshace todo.
* Abono a capital (`abonoCapital_i`): de a un contrato por operación. Si el contrato ya nació de un abono (sufijo > 1) debe tener los meses mínimos de configuración. Se retira el contrato y se crea uno nuevo con el siguiente consecutivo, por capital − abono (artículos iguales con el valor repartido en centavos), plazo 4, sufijo siguiente, mismo cliente, avaluador y porcentaje, y la relación en `compra_rel_abono`. El abono debe ser mayor que cero y menor que el capital. Si algo falla se deshace también el retiro y vuelve a Compras. Al confirmar hereda las fotos y abre la impresión del contrato nuevo.
* Respuesta: vuelve a la pantalla con `limpiarSessionStorage=ok`, los egresos de descuento (`movimiento=ok&idMovimiento=...`) y la factura (`tipo=SOBRECOSTO`) o el comprobante del retiro.
* Vencida manual: una llamada por contrato a `fn_compra_vencida_retiro_manual` (la fecha la valida antes `ci.fecha_operacion:fechaRetiro`, como el gancho `Fecha_operacion` de CodeIgniter); vuelve con el comprobante del último retiro o "No se pudo guardar la retroventa.".

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-retroventas.php`.
* **Controlador:** `app/Http/Controllers/Compras/RetroventasController.php`.
* **Servicio:** `app/Services/Compras/RetroventasService.php`; `ComprasService::guardarCompra` admite los 18 parámetros de `fn_compra_nueva` (sufijo y fecha real); `ImagenesService::heredarFotos` (antes privado en ComprasController).
* **Vistas:** `resources/views/compras/retroventas/vigentes.blade.php`, `resources/views/compras/vencidos/retroventa_vencidas.blade.php`.

## 4. Diferencias con el original

* **Mekano:** igual que en Renovaciones, la factura queda por enviar (ver `4-renovaciones.md` §4).
* `retirar_compras` con un tipo distinto de 1, 3 o 4: CodeIgniter falla por variables sin definir; Laravel vuelve al tablero (sin permiso del tipo).
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción. Se prueba en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/RetroventasTest.php` (5): motivo de la base, pago mixto mayor que lo cobrado, factura compartida y nunca enviada con egreso de descuento, abono a capital con retiro rechazado (no crea contrato), botón de Consultas sin permiso.
* Paridad `tests/Paridad/casos/4-retroventas.php`: 6 pantallas, botón de Consultas, y 18 escrituras con verificación de lo escrito (efectivo, banco, mixto, mixto mayor, medio inválido, descuento, dos contratos con una factura, mayores, fecha fuera de rango, sin contratos, ruta externa, cajero, abono a capital válido, igual al capital, con otro contrato, meses mínimos, vencida manual y sus errores). Tres contratos sintéticos fijos 990400–990402: retirarlos deja una fila en `historial_estado_compra` (disparador, la aplicación no la puede borrar), así que se crean una vez y vuelven a vigentes antes de cada aplicación; el contrato del abono (990403+) se borra.
* Pendiente para Anulaciones (aviso del hilo de conciliación): las pruebas de anulación deben incluir un retiro de vehículo (tipo 4 no tiene `retiro_detalle`; ver `sql/2026-12_anular_retiro_vehiculo.sql` de Proyectodiamantes, sin publicar).

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 80/80 iguales (36 casos); PHPUnit 215/215.
* Activación: agregar las rutas de §1 (salvo `guardar_retroventa_vencida_auto`) al bloque de Laravel en Nginx. Reversión: quitarlas.

## Abono a capital en el mismo contrato (WCD-FIN-007)

Regla Q-02 B del dueño. Con `abono_capital_mismo_contrato` encendido (lo crea `database/sql/2026-12_abono_capital_mismo_contrato.sql`), Terminar con un abono **no retira** el contrato: conserva número y fecha y baja `compra_valactual` y `compra_valorico`. Apagado, o sin la migración, se usa el flujo de CodeIgniter descrito arriba.

* **Día de corte:** sale siempre de la fecha original. Un contrato del 31 de enero corta el 28 de febrero (29 en bisiesto), el 31 de marzo y el 30 de abril.
* **Interés (WCD-FIN-017, R-021):** los meses que debe se cobran en la misma operación, sobre el capital anterior y con una prórroga normal. En el diseño nuevo el cajero escribe cuánto trae el cliente y la pantalla lo reparte: primero el interés y el resto a capital. El tiquete los muestra por separado.
* **Mínimos (WCD-FIN-016, R-022):** `abono_capital_minimo` y `abono_capital_restante_min` en Configuración, $10.000 cada uno al empezar; 0 = sin mínimo. Los exige `fn_abono_capital_calcular`.
* **Vigencia:** El capital nuevo rige desde el corte siguiente al último mes cobrado.
* **Meses pagados:** `compra_valpro` se reexpresa con el valor del mes nuevo, porque la liquidación multiplica todos los meses por el capital actual. Por eso "Renovaciones Pagadas" baja después de un abono; lo que realmente pagó el cliente sigue en sus prórrogas.
* **Artículos:** su valor baja en la misma proporción y suma el capital nuevo exacto.
* **Caja:** concepto propio ABONO A CAPITAL (no es sobrecosto). Sin descuento.
* **Pantallas:** vista previa antes de Terminar, tiquete, lista `abonos_capital` y anulación (permiso 49; solo el último abono y sin renovaciones posteriores). La anulación devuelve el abono; el interés se anula aparte en Anular.
* **Informes históricos (WCD-FIX-053):** `App\Support\CapitalContrato` devuelve el capital que tenía el contrato en una fecha (capital actual más los abonos vigentes posteriores) y el valor original. Lo usan Gerencia, Indicadores, tablero, avisos, Recibidos, Inventario, ficha del cliente, consultas y el contrato impreso. Un informe nuevo que lea `compra_valorico` de una fecha pasada debe usarlo. Prueba: `tests/Financiero/abono_historial.php`.
* **Error corregido del flujo anterior:** la fecha del contrato nuevo se pasaba al mes siguiente cuando el mes no tenía ese día (contrato del 31 abonado el 19 de junio quedaba el 1 de julio en vez del 30 de junio). Diferencia D-08.

* **Mes mínimo entre abonos (WCD-FIX-006):** se mide por cortes del contrato, no por días de calendario. Antes, un contrato del 29, 30 o 31 abonado el 28 de febrero no podía volver a abonar en su corte de marzo.
* **Corte y festivos:** el corte contractual no se mueve. Si el día cae en domingo o festivo, `fn_vencimiento` corre solo la fecha de vencimiento al siguiente día hábil; el mes siguiente vuelve al día original.
* **Mes con centavos (WCD-FIX-060):** después de un abono el mes puede valer $23.111,15 y se cobra en pesos enteros. El disparador `tr_compra_meses_exactos` anota meses exactos en `compra_valpro` cuando lo pagado queda a un peso o menos de completarlos; sin eso, a los pocos meses aparecía un mes de más por cobrar. No toca la caja, las facturas ni los contratos cuyo mes vale pesos exactos.
* **Fechas (WCD-FIX-060):** no se acepta un abono anterior a la fecha del contrato ni a la del último abono. Con la caja del día cerrada no se abona ni se anula.
* **Contabilidad:** el abono usa la operación de caja 0, la misma de la retroventa, y por eso las mismas cuentas de cada sede. Da en los tres planos lo mismo que retirar y volver a recibir por el saldo.
* **Contratos históricos:** los que ya nacieron de un abono con el flujo anterior no se tocan. Con el interruptor apagado el flujo anterior crea un contrato nuevo y su día puede quedar recortado.

Verificación del día (16 contratos de días 28, 29, 30 y 31, bisiesto, no bisiesto y cambio de año, con 14 abonos mensuales seguidos cada uno): todos conservan número, fecha y día.

Pruebas: `tests/Financiero/abono_y_sedes.php`, `abono_situaciones.php` (historias al azar), `abono_contabilidad.php` (cuentas, caja e informes por sede), `tests/Interfaz/abono_seguido.cjs` y `tests/Feature/Compras/AbonoCapitalTest.php`.

## Confirmar el abono (WCD-REN-003)

Con la vista previa, Terminar abre un resumen del abono (capital y valor del mes antes y después, intereses, total, medio de pago y próximos cortes) y guarda solo al confirmar. La fila de la lista muestra lo que se cobra, no el retiro completo.

## Descuento con aprobación (WCD-FIN-014, 2026-12-26)

Regla R-007 del dueño: todo descuento en un retiro lo aprueba un administrador. Necesita `2026-12_peticiones.sql`, `2026-12_reglas_caja_bajas_permisos.sql` y `2026-12_descuento_retiro.sql`, en ese orden; se apaga con `descuento_retiro_aprobado` en 0.

| Paso | Qué pasa |
|---|---|
| Pedir | Con el diseño nuevo, el cajero consulta el contrato y escribe el descuento y el motivo. El campo Descuento no se puede escribir a mano. |
| Resolver | El administrador ve en Peticiones el contrato, el descuento, el sobrecosto, lo que pagaría el cliente y el motivo. |
| Usar | La pantalla del cajero pregunta cada 20 segundos: si se aprobó, el descuento queda puesto; si se rechazó, muestra el motivo. |

* La base es la que manda: `fn_retiro_descuento_usar`, llamada por `fn_retiro_nuevo`, rechaza un descuento sin aprobación, mayor al aprobado, ya usado o con otro sobrecosto. Vale igual para CodeIgniter y Laravel.
* Si el retiro lo hace un administrador, su descuento queda registrado a su nombre, sin petición.
* `dipei.retiro_descuento` guarda quién aprobó, la petición, el retiro y lo descontado.
* Con el motivo «días de gracia» el administrador da los días y la aprobación vence (WCD-FIN-019, ver `4-renovaciones.md`).
* Pagado por banco, al banco entra el valor ya descontado (WCD-FIX-027).
* Con un abono a capital no hay descuento.
* El diseño de siempre no tiene cómo pedirlo: muestra por qué no se guardó y conserva la lista.

| Ruta | Para qué |
|---|---|
| `GET retiro_descuento` | Estado del descuento de un contrato |
| `POST retiro_descuento_pedir` | Crear la petición |

Pruebas: las mismas de los meses adelantados.
