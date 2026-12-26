# Ola 4 · Operaciones › Dar de baja

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (saca artículos del inventario; no mueve caja) |
| Permisos | 40 almacén, 41 mayores (pantalla, dar de baja y constancia según el tipo) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `baja_compras_almacen`, `baja_compras_almacen_mayores`, `dar_baja_compra` (AJAX), `constancia_baja?compra=` → `compras/C_BajaCompras`.
* **Modelo:** `compras/M_BajaCompras`. **Vistas:** `compras/baja/V_Baja_Compras_Almacen`, `compras/baja/V_Constancia_Baja`, `compras/V_Script_Compras`.
* **Base:** `dipei.fn_compra_baja` (estado 6, histórico, evento con el motivo; -996 a -999 si no procede).

## 2. Especificación

* Solo compra directa (2 o 5) del negocio, activa y PARA VENTA, con motivo de 10 a 200 caracteres (en mayúsculas con `mb_strtoupper` y espacios simples). Responde JSON con `exito` y `compra_id`, o `error` con el motivo (vigente, retirada, vendida, separada, de baja, anulada, en remate).
* La constancia muestra la compra, sus artículos, el motivo, quién y cuándo; sin baja del negocio, 404.

## 3. Implementación (Laravel)

* `routes/ci/4-baja.php`, `app/Http/Controllers/Compras/BajaController.php`, `app/Services/Compras/BajaService.php`, vistas `resources/views/compras/baja/baja.blade.php` y `constancia.blade.php`.

## 4. Diferencias con el original

* Ninguna en lo comparado.

## 5. Pruebas

* PHPUnit `tests/Feature/Compras/BajaTest.php` (3): permiso por tipo, respuesta negativa de la base, baja hecha.
* Paridad `tests/Paridad/casos/4-baja.php`: 2 pantallas y cajero, 8 bajas (almacén, mayores con espacios, vendida, inexistente, motivo corto, número y tipo inválidos, cajero) con verificación de compra, histórico, caja y evento, y 3 de constancia. Compras sintéticas fijas 990250–990252.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 27/27 iguales (14 casos); PHPUnit 3/3 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
* 2026-12-26: la baja es una solicitud que aprueba un administrador; ver `7-reglas-caja-bajas-permisos.md`.
