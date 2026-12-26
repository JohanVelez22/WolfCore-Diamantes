# Ola 4 · Movimientos de Caja › Cierre de Caja

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Crítico (bloquea la caja del día; arqueo del efectivo) |
| Permisos | 106 (pantalla, guardar, comprobante); 108 reabrir y autorizar el cierre con compras sin fotos |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `cierre_caja` (GET `?fecha=`), `cierre_caja_guardar`, `cierre_caja_reabrir` (POST AJAX, JSON), `cierre_caja_imprimir` (GET `?id=`, PDF) → `movimientos/C_CierreCaja`.
* **Modelo:** `movimientos/M_CierreCaja` (`resumen`, `cierreActivo`, `obtener`, `lista`, `guardar`, `comprasSinFotos`, `reabrir`, `diasSinCierre`, `negocio`).
* **Vistas:** `movimientos/V_Cierre_Caja`, `V_Script_Cierre_Caja`. PDF con FPDF y `documentos_helper`.
* **Base:** tabla `dipei.caja_cierre` (índice único de un cierre activo por negocio y día; auditoría por disparador), cola `pg_advisory_xact_lock(20261105, negocio)` compartida con `fn_movimiento_modificar`, disparador `fn_caja_dia_cerrado`. Fórmulas en `docs/enterprise/FINANCIAL-FORMULAS.md` §8.

## 2. Especificación

* Pantalla: cifras del sistema del día (saldo inicial, ingresos, egresos, saldo, lo cobrado por banco, efectivo esperado), arqueo por billetes y monedas o el cierre ya hecho (con aviso si el saldo cambió después), operaciones por tipo de caja, días sin cerrar (15) e historial (30). Fecha permitida: de `fechaMin` de la sesión a hoy (nunca futura); si no, la fecha de trabajo.
* Guardar: fecha permitida; cantidades enteras de 0 a 100.000 por denominación; otros (vales, cheques) en pesos; con diferencia de 50 centavos o más, observación de 10+ caracteres. Si el ajuste `fotos_minimas` es mayor que cero y hay compras del día sin esas fotos: se pide la autorización (permiso 108, si no 403) con motivo de 10+ caracteres, que queda en `cierre_fotos_pendientes`. Las cifras del sistema se recalculan dentro de la transacción; si ya hay cierre activo: "La caja de ese día ya está cerrada."
* Reabrir (108, si no 403): motivo de 10+ caracteres; inactiva el cierre con usuario, hora y motivo.
* Observación y motivos: espacios juntos, sin bordes, en mayúsculas.
* Sin AJAX, guardar y reabrir responden 404. Comprobante inexistente: página de error 404.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/4-movimientos.php` (grupo `ci.sesion` + `ci.permiso:106`).
* **Controlador:** `app/Http/Controllers/Movimientos/CierreCajaController.php` (incluye el PDF, copia del de CodeIgniter con `Documentos::enLinea`).
* **Servicio:** `app/Services/Movimientos/CierreCajaService.php` (mismo SQL; transacción y cola en `DB::transaction`).
* **Vistas:** `resources/views/movimientos/{cierre,cierre_script}.blade.php` (convertidas literal, `sinModalNegocio`).

## 4. Diferencias con el original

* Ninguna en pantalla, respuestas JSON, lo escrito (cierre y su auditoría) ni el PDF.
* Error de base: CodeIgniter en el laboratorio corre con db_debug (500); Laravel responde lo que da producción ("No se pudo guardar el cierre." / "El cierre no existe o ya estaba reabierto."). Se prueba en PHPUnit.

## 5. Pruebas

* PHPUnit `tests/Feature/Movimientos/CierreCajaTest.php` (4): contado y denominaciones, observación obligatoria, autorización de fotos con y sin 108, error de base al guardar y reabrir.
* Paridad `tests/Paridad/casos/4-cierre-caja.php` (33 casos; 7 con verificación de lo escrito). Los cierres de prueba usan id 990400+; después se borran todos (la copia no tiene cierres) y la secuencia vuelve a 1.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 39/39 iguales.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
* WCD-UX-020 (2026-12-26): con el diseño nuevo, en el celular cada denominación va en su renglón y el conteo cabe sin deslizar la tabla. Las tablas «Movimiento del día por operación» y «Cierres anteriores» todavía se deslizan.
* 2026-12-26: todo cierre con diferencia lo aprueba un administrador; ver `7-reglas-caja-bajas-permisos.md`.
