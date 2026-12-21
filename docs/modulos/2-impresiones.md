# Ola 2 · Impresiones y QR

| | |
|---|---|
| Estado | En curso. Fechas de contratos vencidos verificada en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; los PDF siguen en CodeIgniter hasta pasarlos con FPDF) |
| Permisos | 37 (fechas de contratos vencidos) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `contratos_vencidos_fechas` → `informes/C_ImprimirContratosVencidos::cargarFechas`; `imprimir_contratos_vencidos` (PDF FPDF).
* **Modelo:** `M_Vencidos::getFechas` (fechas distintas de `dipei.retiro` tipo `D` del negocio, 500, más reciente primero).
* **Vista:** `informes/V_Buscar_Fechas_Vencidos` con el script de vencidos.

## 2. Especificación

* Botón por fecha de remate; cada uno abre en otra pestaña el PDF de contratos vencidos de esa fecha.
* Sin permiso 37 vuelve al tablero; sin sesión, al inicio de sesión.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/2-impresiones.php`.
* **Controlador:** `app/Http/Controllers/Informes/ContratosVencidosFechasController.php` (mismo SQL).
* **Vista:** `resources/views/informes/vencidos/fechas.blade.php` (convertida; reutiliza `informes.vencidos.script`).
* **Siguen en CodeIgniter:** el PDF `imprimir_contratos_vencidos` (se pasa a Laravel con FPDF, aprobado por el dueño el 2026-12-21).

## 4. Diferencias con el original

* Ninguna.

## 5. Pruebas

* PHPUnit `tests/Feature/Informes/ContratosVencidosFechasTest.php` (1): permiso 37, consulta con el negocio de la sesión, orden y enlace al PDF.
* Paridad `tests/Paridad/casos/2-impresiones.php` (3): administrador, cajero sin permiso y sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 3/3 iguales (214 fechas).
