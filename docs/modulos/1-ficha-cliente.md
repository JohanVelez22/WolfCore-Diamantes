# Ola 1 · Consultas › Ficha del Cliente

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | 107; los números de contrato enlazan a la Consulta del tipo si hay 52, 53 o 54 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Ruta:** `ficha_cliente` (GET `?cedula=`) → `clientes/C_FichaCliente::index`. La abre también la búsqueda global (Ctrl+K).
* **Modelo:** `clientes/M_FichaCliente` (persona, totales, contratos, renovaciones, retiros, separados, facturas, movimientos).
* **Vista:** `clientes/V_Ficha_Cliente` (sin modal de negocio ni scripts propios).

## 2. Especificación

* El documento se recorta y solo se consulta si cumple `^[0-9A-Za-z\-]{3,20}$`; si no existe o no es válido, aviso "No hay un cliente con el documento …".
* Todo se filtra por el negocio de la sesión; cada lista trae como máximo 300 filas (las más recientes); los totales cuentan todo.
* Las renovaciones del KPI cuentan solo las activas; la pestaña lista todas (igual que el original).

## 3. Implementación (Laravel)

* **Ruta:** `routes/ci/1-ficha-cliente.php`.
* **Controlador:** `app/Http/Controllers/Clientes/FichaClienteController.php`.
* **Servicio:** `app/Services/Clientes/FichaClienteService.php`: el mismo SQL que `M_FichaCliente`, con parámetros.
* **Vista:** `resources/views/clientes/ficha.blade.php` (convertida). El marco común acepta `sinModalNegocio` para no pintar el modal de negocio cuando el original no lo cargaba.

## 4. Diferencias con el original

* Ninguna en lo que se ve.

## 5. Pruebas

* PHPUnit `tests/Feature/Clientes/FichaClienteTest.php` (3): permiso 107, documento inválido sin consultar la base, negocio de la sesión y enlaces según permiso (sin modal).
* Paridad `tests/Paridad/casos/1-ficha-cliente.php` (11): buscador, clientes con historial largo, cajero (menos enlaces), cliente de otro negocio, inexistente, formato inválido, espacios, HTML en el documento, POST y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 11/11 iguales; suite completa 190/190. Captura `capturas/2026-12-21/19-laravel-ficha-cliente.png` (datos anonimizados).
* **Activación:** agregar `ficha_cliente` al `location` de Laravel en Nginx. **Revertir:** quitarla.
