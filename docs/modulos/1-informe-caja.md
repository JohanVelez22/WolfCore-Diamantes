# Ola 1 · Informes › Caja (Operaciones Diarias)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura), pero son cifras de caja: cualquier diferencia se trata como P1 |
| Permisos | 58 (Operaciones Diarias) para las dos rutas; 5 (mayores) para el informe "Mayor" |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `operaciones_diarias` → `informes/C_Informes::informeCajaDiario` (formulario); `informe_caja` → `informes/C_InformesCaja::informeCaja` (resultado).
* **Modelo:** `informes/M_CajaDiario` (detallado, acumulado, acumulado por fechas, detallado por gramo, saldos inicial y final, renovaciones, retroventas, ventas, recibidos, movimientos).
* **Vistas:** `informes/caja/V_InformesCaja`, `V_CajaDiario` (+ 4 tablas), `V_CajaOperaciones` (+ 5 tablas), `V_Script_Caja`.
* **Tablas:** `dipei.caja`, `caja_tipo`, `usuario`, `prorroga`, `retiro`, `retiro_detalle`, `compra`, `persona`, `avaluador`, `negocio`, `deco`, `subgrupo`, `tipo_compra`, `movimiento`, `movimiento_tipo`. No escribe nada.

## 2. Especificación

* **Formulario:** tipo de informe (detallado, acumulado, acumulado por fechas, detallado por gramo, por operación), operación (1 renovaciones … 6 egresos), tipo Menor/Mayor (solo con permiso 5) y rango de fechas.
* **Resultado:** cajaDiaria y fechaDesde obligatorios (si faltan, vuelve con `Refresh`). Informe u operación desconocidos → aviso "Elija un tipo de informe válido."; fechas mal escritas → "Las fechas del informe no son válidas.".
* **Tipo Mayor sin permiso 5:** se trata como Menor.
* **Filtro de tipos (criterio único de caja):** Mayor = todos; Menor = tipos de compra 1 y 2. Cada informe por operación conserva su propio filtro del original (p. ej. renovaciones Menor = solo tipo 1; recibidos Mayor = 1, 3 y 4).
* **Saldos inicial y final:** efectivo total del negocio, sin filtro por tipo (con el informe Menor, saldo inicial + movimientos no da el saldo final; es lo esperado en el original). El saldo inicial solo se muestra en el informe Mayor.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-informe-caja.php` con `ci.sesion` y `ci.permiso:58`.
* **Controlador:** `app/Http/Controllers/Informes/CajaDiarioController.php`.
* **Servicio:** `app/Services/Informes/CajaDiarioService.php`, consultas parametrizadas (las listas de tipos son enteros fijos del código).
* **Vistas:** `resources/views/informes/caja/*` (formulario, diario y operaciones con sus tablas, script). Convertidas de las vistas originales conservando su lógica de sumas por día.

## 4. Diferencias con el original

* Ninguna.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/CajaDiarioTest.php` (7): sin permiso 58, opción Mayor según permiso 5, campos faltantes, informe y fecha inválidos, Mayor sin permiso 5, saldos del acumulado, egresos = movimientos tipo −1.
* Paridad `tests/Paridad/casos/1-informe-caja.php` (29): formulario (administrador, cajero, sin sesión), los 4 informes con saldo y las 6 operaciones en Menor y Mayor, cajero pidiendo Mayor, y 5 rechazos.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 29/29 iguales (cuerpo completo, con datos reales anonimizados: hasta 166 filas por informe); suite completa 70/70.
* **Activación:** agregar `operaciones_diarias` e `informe_caja` al `location` de Laravel en Nginx, junto con el Tablero.
* **Revertir:** quitar las dos rutas del `location`.
