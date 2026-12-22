# Ola 3 · Gerencia › Oro en desuso: retirar un lote para fundición

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (da de baja artículos del inventario con `dipei.fn_compra_baja`) |
| Permisos | 119 (pantalla) y Dar de Baja: 40 compra directa (tipo 2), 41 directa mayor (tipo 5) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* `oro_desuso_retirar` (POST, AJAX) → `gerencia/C_OroDesuso::retirar` → `M_OroDesuso::retirar`.

## 2. Especificación (sin cambios de regla)

* Observación de 10 a 200 caracteres (espacios repetidos se juntan); de 1 a 500 artículos; el perfil debe poder dar de baja.
* En una transacción: bloquea las compras (`FOR UPDATE`) y revalida que sigan PARA VENTA, sean de oro y de un tipo permitido; si una falla, no se retira ninguna.
* Guarda el lote (`oro_desuso_lote`) y su detalle, y da de baja cada compra con `dipei.fn_compra_baja` (estado 6, `historico`, evento) con el motivo «ORO EN DESUSO PARA FUNDICIÓN, LOTE n: …».

## 3. Implementación (Laravel)

* **Ruta:** `routes/ci/1-oro-desuso.php`.
* **Controlador:** `OroDesusoController::retirar`.
* **Servicio:** `OroDesusoService::retirar` y `candidatosPorId` (mismo SQL; `IN` con un `?` por id).

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (lote, detalle, `historico`, estado de las compras y eventos).

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/GerenciaEscriturasTest.php::test_retirar_oro_valida_antes_de_la_base`.
* Paridad `tests/Paridad/casos/3-oro-desuso-retirar.php` (15 casos, 5 con verificación de lo escrito): validaciones, artículo inexistente o ya no PARA VENTA (no retira ninguno), retiro de dos y de uno, accesos. Todo se devuelve al estado inicial.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 20/20 iguales (15 respuestas + 5 efectos en la base).
