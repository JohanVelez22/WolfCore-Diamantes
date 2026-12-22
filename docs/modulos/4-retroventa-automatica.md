# Ola 4 · Retiro automático de vencidos y consultas sueltas de vencidos y clientes

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (factura los retiros por remate y cambia su caja; usa el consecutivo de facturas del negocio) |
| Permisos | 37 (retiro automático); 29, 37, 38 u 80 (retiros por remate del día); 51 (consulta de clientes) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `guardar_retroventa_vencida_auto` → `compras/C_RetroventaCompras::guardarRetroventaVencidaAutomatico`; por ruteo automático `compras/C_ComprasVencidas/consultarRetirosVencidos` (AJAX de Imprimir vencidos) y `clientes/C_Clientes/consultaClientes` (la abre `diamond.js`; es la misma pantalla `consulta_clientes`).
* **Modelos:** `compras/M_Retroventas::retroventaVencidosAutomatica` (`dipei.fn_retiro_vencidos_tico1`), `compras/M_ComprasVencidas::consultarRetiros`, `misc/M_GlobalMisc::getFactura` / `getFacturaDetalles`. **Vista:** `imprimibles/plantillas/facturaVencidos`.
* `guardar_clientes` apunta a `clientes/C_Clientes/guardarClientes`, que no existe en CI (404): no se migra.

## 2. Especificación

* Retiro automático: los campos `idRetiroN` del formulario (en su orden) van como lista de enteros a `fn_retiro_vencidos_tico1(lista, negocio, usuario, fechaVencidos, 0)` en una transacción. La función pasa cada retiro R a D, factura los de contratos (tipo 1, si el negocio factura) con la resolución S vigente y cambia la caja 22 del contrato a 19 «RETROVENTA» con el número de la factura. Se imprimen las facturas devueltas («[0:n]={…}»). Sin retiros marcados: `imprimir_vencidos?respuesta=0`.
* Si solo se marcan mayores (sin factura) CI imprime el tiquete en blanco; Laravel igual (la vista usa `?->`).
* Retiros por remate del día: solo AJAX, con fecha y tipo; JSON con la casilla de impresión, número, primer artículo y valores.

## 3. Implementación (Laravel)

* `RetroventasController::guardarVencidaAutomatica`, `RetroventasService::vencidosAutomatica`, vista `resources/views/imprimibles/tiquetes/facturaVencidos.blade.php`; `TiquetesService::factura` acepta `null` (sin filtro de negocios, como CI aquí).
* `ComprasVencidasController::retirosVencidos`, `ComprasVencidasService::retirosRemate`; ruta alias en `routes/ci/3-clientes.php`.

## 4. Diferencias con el original

* Ninguna en lo comparado. La fórmula de la factura (subtotal e IVA) es de la función de la base y no se tocó (ADR-002).

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/RetroventaAutomaticaTest.php` (3): sin retiros marcados, facturas devueltas en orden, sin permiso 37.
* Paridad `tests/Paridad/casos/4-retroventa-automatica.php` (7 casos con efecto en retiros, facturas, detalles, caja y estado de las compras): dos contratos y un mayor, uno solo, solo mayores (tiquete en blanco), sin marcados, cajero (tiene el 37 en el laboratorio), jefe y por GET. Contratos sintéticos fijos 990010–990012 con retiros R del mismo id; todo se borra después y las secuencias vuelven al máximo.
* `tests/Paridad/casos/4-compras-vencidas.php` (+6: retiros por remate del negocio 16 de la copia) y `3-clientes.php` (+1: ruta de `diamond.js`).

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 4-retroventa-automatica sin diferencias (13 comparaciones), 4-compras-vencidas y 3-clientes sin diferencias; PHPUnit 3/3 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
